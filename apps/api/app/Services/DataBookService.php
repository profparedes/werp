<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuditAction;
use App\Enums\InspectionResult;
use App\Enums\JointStatus;
use App\Enums\RqsStatus;
use App\Models\Consumable;
use App\Models\Eps;
use App\Models\Equipment;
use App\Models\FileLink;
use App\Models\Ieis;
use App\Models\Inspection;
use App\Models\Inspector;
use App\Models\Joint;
use App\Models\Project;
use App\Models\Rqps;
use App\Models\Rqs;
use App\Models\StoredFile;
use App\Models\Welder;
use App\Support\DataBook\SimplePdfBuilder;
use App\Support\Files\FileLinkEntityResolver;
use App\Support\Files\StorageKey;
use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Exportação básica de Data Book por Projeto/OS (WERP-035).
 *
 * Consolida empresa, IEIS, EPS/RQPS, RQS dos soldadores envolvidos, juntas
 * (com soldador/EPS/consumível/equipamento), inspeções e arquivos vinculados
 * via `file_links`. Gera PDF-resumo + ZIP com os PDFs vinculados baixados do
 * Storage e manifesto de URLs assinadas temporárias (`StorageService`), tudo
 * sob demanda (sem fila/Redis) e com limites configuráveis (config/data_book).
 *
 * A exportação gera o evento `create` em `audit_log` com `entity_type =
 * data_books`, `entity_id = <project id>` e `diff.event = export` (a constraint
 * de `audit_log.action` no banco só admite create/update/delete/job).
 */
final class DataBookService
{
    public const ENTITY_TYPE = 'data_books';

    public const SEVERITY_ERROR = 'error';

    public const SEVERITY_WARNING = 'warning';

    public const SEVERITY_INFO = 'info';

    /**
     * @var array<string, int>
     */
    private const SEVERITY_ORDER = [
        self::SEVERITY_ERROR => 0,
        self::SEVERITY_WARNING => 1,
        self::SEVERITY_INFO => 2,
    ];

    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly StorageService $storageService,
        private readonly AuditService $auditService,
        private readonly ExpirationAlertService $expirationAlertService,
        private readonly FileLinkEntityResolver $entityResolver,
    ) {}

    /**
     * Gera o pacote do Data Book para um projeto do tenant atual.
     *
     * @return array{
     *     summary: array<string, mixed>,
     *     manifest: array<string, mixed>,
     *     filename: string,
     *     zip_path: string,
     *     pdfs_included: int,
     *     pdfs_omitted: int,
     *     warnings: list<string>
     * }
     */
    public function export(Project $project): array
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new LogicException('TenantContext não definido para exportação do Data Book.');
        }

        $generatedAt = Carbon::now();
        $project->loadMissing('company');

        $data = $this->collectProjectData($project, $tenantId);
        $fileData = $this->collectFiles($project, $data, $tenantId);
        $checklist = $this->buildChecklist($project, $data, $fileData);
        $summary = $this->buildSummary($project, $data, $fileData, $checklist, $generatedAt);
        $manifest = [
            'generated_at' => $summary['generated_at'],
            'project_id' => $summary['project']['id'],
            'project_code' => $summary['project']['code'],
            'project_name' => $summary['project']['name'],
            'files' => $summary['files'],
        ];
        $pdf = $this->renderPdf($summary);
        $zipPath = $this->buildZip($summary, $manifest, $pdf, $fileData['pdf_contents']);
        $filename = $this->filenameFor($project);

        try {
            $this->auditService->record(
                self::ENTITY_TYPE,
                (string) $project->getKey(),
                AuditAction::Create,
                [
                    'event' => 'export',
                    'project_id' => (string) $project->getKey(),
                    'project_code' => (string) $project->code,
                    'filename' => $filename,
                    'files_total' => $summary['counts']['files'],
                    'pdfs_included' => $fileData['pdfs_included'],
                    'pdfs_omitted' => $fileData['pdfs_omitted'],
                    'checklist' => $checklist['summary'],
                    'warnings' => $summary['warnings'],
                    'generated_at' => $summary['generated_at'],
                ],
            );
        } catch (Throwable $exception) {
            @unlink($zipPath);

            throw $exception;
        }

        return [
            'summary' => $summary,
            'manifest' => $manifest,
            'filename' => $filename,
            'zip_path' => $zipPath,
            'pdfs_included' => $fileData['pdfs_included'],
            'pdfs_omitted' => $fileData['pdfs_omitted'],
            'warnings' => $summary['warnings'],
        ];
    }

    /**
     * Carrega os registros vinculados ao projeto no tenant atual.
     *
     * @return array{
     *     ieis: Collection<int, Ieis>,
     *     eps: Collection<int, Eps>,
     *     rqps: Collection<int, Rqps>,
     *     rqs: Collection<int, Rqs>,
     *     joints: Collection<int, Joint>,
     *     inspections: Collection<int, Inspection>,
     *     welders: Collection<int, Welder>,
     *     consumables: Collection<int, Consumable>,
     *     equipments: Collection<int, Equipment>,
     *     inspectors: Collection<int, Inspector>
     * }
     */
    private function collectProjectData(Project $project, string $tenantId): array
    {
        $ieis = Ieis::query()
            ->where('tenant_id', $tenantId)
            ->where('project_id', $project->id)
            ->with(['eps.rqps'])
            ->orderBy('code')
            ->get();

        $joints = Joint::query()
            ->where('tenant_id', $tenantId)
            ->where('project_id', $project->id)
            ->with(['welder', 'eps.rqps', 'consumable', 'equipment', 'inspections.inspector'])
            ->orderBy('code')
            ->get();

        /** @var Collection<int, Inspection> $inspections */
        $inspections = $joints
            ->flatMap(static fn (Joint $joint): iterable => $joint->inspections)
            ->sortBy('code')
            ->values();

        $epsById = [];

        foreach ($ieis as $ieisRecord) {
            if ($ieisRecord->eps !== null) {
                $epsById[$ieisRecord->eps->id] = $ieisRecord->eps;
            }
        }

        foreach ($joints as $joint) {
            if ($joint->eps !== null) {
                $epsById[$joint->eps->id] = $joint->eps;
            }
        }

        $eps = collect($epsById)->sortBy('code')->values();
        $rqps = $eps
            ->map(static fn (Eps $epsRecord): ?Rqps => $epsRecord->rqps)
            ->filter(static fn (?Rqps $rqpsRecord): bool => $rqpsRecord !== null)
            ->unique('id')
            ->sortBy('code')
            ->values();

        $welderIds = $joints->pluck('welder_id')->filter()->unique()->values();
        $welders = $welderIds->isEmpty()
            ? new Collection
            : Welder::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $welderIds->all())
                ->orderBy('name')
                ->get();

        $rqs = $welderIds->isEmpty()
            ? new Collection
            : Rqs::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('welder_id', $welderIds->all())
                ->with('welder')
                ->orderBy('code')
                ->get();

        $consumableIds = $joints->pluck('consumable_id')->filter()->unique()->values();
        $consumables = $consumableIds->isEmpty()
            ? new Collection
            : Consumable::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $consumableIds->all())
                ->orderBy('name')
                ->get();

        $equipmentIds = $joints->pluck('equipment_id')->filter()->unique()->values();
        $equipments = $equipmentIds->isEmpty()
            ? new Collection
            : Equipment::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $equipmentIds->all())
                ->orderBy('name')
                ->get();

        $inspectorIds = $inspections->pluck('inspector_id')->filter()->unique()->values();
        $inspectors = $inspectorIds->isEmpty()
            ? new Collection
            : Inspector::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $inspectorIds->all())
                ->orderBy('name')
                ->get();

        return [
            'ieis' => $ieis,
            'eps' => $eps,
            'rqps' => $rqps,
            'rqs' => $rqs,
            'joints' => $joints,
            'inspections' => $inspections,
            'welders' => $welders,
            'consumables' => $consumables,
            'equipments' => $equipments,
            'inspectors' => $inspectors,
        ];
    }

    /**
     * Resolve vínculos de arquivos, URLs assinadas e PDFs incluídos no ZIP.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     files: list<array<string, mixed>>,
     *     pdf_contents: array<string, string>,
     *     pdfs_total: int,
     *     pdfs_included: int,
     *     pdfs_omitted: int,
     *     warnings: list<string>
     * }
     */
    private function collectFiles(Project $project, array $data, string $tenantId): array
    {
        $entities = [];

        $addEntity = static function (string $type, string $id, string $label) use (&$entities): void {
            $entities[$type][$id] = $label;
        };

        $addEntity('projects', (string) $project->id, $this->projectLabel($project));

        if ($project->company !== null) {
            $addEntity('companies', (string) $project->company->id, (string) $project->company->name);
        }

        foreach ($data['ieis'] as $record) {
            $addEntity('ieis', (string) $record->id, (string) $record->code);
        }

        foreach ($data['eps'] as $record) {
            $addEntity('eps', (string) $record->id, (string) $record->code);
        }

        foreach ($data['rqps'] as $record) {
            $addEntity('rqps', (string) $record->id, $this->joinCodeAndName($record, 'title'));
        }

        foreach ($data['rqs'] as $record) {
            $addEntity('rqs', (string) $record->id, (string) $record->code);
        }

        foreach ($data['joints'] as $record) {
            $addEntity('joints', (string) $record->id, (string) $record->code);
        }

        foreach ($data['inspections'] as $record) {
            $addEntity('inspections', (string) $record->id, (string) $record->code);
        }

        foreach ($data['welders'] as $record) {
            $addEntity('welders', (string) $record->id, (string) $record->name);
        }

        foreach ($data['consumables'] as $record) {
            $addEntity('consumables', (string) $record->id, (string) $record->name);
        }

        foreach ($data['equipments'] as $record) {
            $addEntity('equipments', (string) $record->id, (string) $record->name);
        }

        foreach ($data['inspectors'] as $record) {
            $addEntity('inspectors', (string) $record->id, (string) $record->name);
        }

        /** @var array<string, array{file: StoredFile, linked_to: list<array<string, mixed>>}> $groupedFiles */
        $groupedFiles = [];

        foreach ($entities as $entityType => $idLabels) {
            if (! $this->entityResolver->isSupported($entityType)) {
                continue;
            }

            foreach (array_chunk(array_keys($idLabels), 100) as $chunk) {
                $links = FileLink::query()
                    ->where('tenant_id', $tenantId)
                    ->where('entity_type', $entityType)
                    ->whereIn('entity_id', $chunk)
                    ->with('file')
                    ->orderBy('created_at')
                    ->orderBy('id')
                    ->get();

                foreach ($links as $link) {
                    $file = $link->file;

                    if (! $file instanceof StoredFile) {
                        continue;
                    }

                    $fileId = (string) $file->id;

                    if (! isset($groupedFiles[$fileId])) {
                        $groupedFiles[$fileId] = ['file' => $file, 'linked_to' => []];
                    }

                    $entityId = (string) $link->entity_id;
                    $groupedFiles[$fileId]['linked_to'][] = [
                        'entity_type' => $entityType,
                        'entity_id' => $entityId,
                        'entity_label' => $idLabels[$entityId] ?? null,
                        'module_label' => $this->entityResolver->moduleLabel($entityType),
                    ];
                }
            }
        }

        uasort($groupedFiles, static function (array $a, array $b): int {
            $byName = strcasecmp((string) $a['file']->name, (string) $b['file']->name);

            return $byName !== 0 ? $byName : strcmp((string) $a['file']->id, (string) $b['file']->id);
        });

        $limits = $this->limits();
        $warnings = [];
        $files = [];
        $pdfContents = [];
        $pdfsTotal = 0;
        $pdfsIncluded = 0;
        $pdfsOmitted = 0;
        $includedBytes = 0;
        $omittedByCount = 0;
        $omittedBySize = 0;

        foreach ($groupedFiles as $fileId => $entry) {
            $file = $entry['file'];
            $sizeBytes = (int) $file->size_bytes;
            $signedUrl = null;
            $urlExpiresAt = null;

            try {
                $signed = $this->storageService->createDownloadUrl(
                    (string) $file->storage_key,
                    $limits['signed_url_ttl_seconds'],
                );
                $signedUrl = $signed['url'];
                $urlExpiresAt = $signed['expires_at'];
            } catch (Throwable $exception) {
                $warning = sprintf(
                    'Não foi possível gerar a URL assinada do arquivo "%s".',
                    (string) $file->name,
                );
                $warnings[] = $warning;
                Log::warning('Falha ao gerar URL assinada no Data Book.', [
                    'file_id' => (string) $fileId,
                    'tenant_id' => $tenantId,
                    'reason' => $exception->getMessage(),
                ]);
            }

            $fileEntry = [
                'id' => (string) $fileId,
                'name' => (string) $file->name,
                'mime_type' => (string) $file->mime_type,
                'size_bytes' => $sizeBytes,
                'signed_url' => $signedUrl,
                'url_expires_at' => $urlExpiresAt,
                'included_in_zip' => false,
                'zip_path' => null,
                'reason' => null,
                'linked_to' => $entry['linked_to'],
            ];

            if (strtolower((string) $file->mime_type) !== StorageKey::MIME_PDF) {
                $fileEntry['reason'] = 'not_pdf';
                $files[] = $fileEntry;

                continue;
            }

            $pdfsTotal++;

            if ($sizeBytes > $limits['max_single_pdf_bytes']) {
                $fileEntry['reason'] = 'file_too_large';
                $warnings[] = sprintf(
                    'O PDF "%s" (%s) excede o limite individual de %s e ficou fora do ZIP; está disponível pelo link assinado no manifesto.',
                    (string) $file->name,
                    $this->formatBytes($sizeBytes),
                    $this->formatBytes($limits['max_single_pdf_bytes']),
                );
                $pdfsOmitted++;
                $files[] = $fileEntry;

                continue;
            }

            if ($pdfsIncluded >= $limits['max_pdf_files']) {
                $fileEntry['reason'] = 'max_files';
                $omittedByCount++;
                $pdfsOmitted++;
                $files[] = $fileEntry;

                continue;
            }

            if (($includedBytes + $sizeBytes) > $limits['max_total_pdf_bytes']) {
                $fileEntry['reason'] = 'max_total_bytes';
                $omittedBySize++;
                $pdfsOmitted++;
                $files[] = $fileEntry;

                continue;
            }

            try {
                $contents = $this->storageService->readObject((string) $file->storage_key);
            } catch (Throwable $exception) {
                $contents = null;
                Log::warning('Falha ao baixar PDF do Storage no Data Book.', [
                    'file_id' => (string) $fileId,
                    'tenant_id' => $tenantId,
                    'reason' => $exception->getMessage(),
                ]);
            }

            if ($contents === null) {
                $fileEntry['reason'] = 'missing_object';
                $warnings[] = sprintf(
                    'O PDF "%s" não foi encontrado no Storage e ficou fora do ZIP; está disponível pelo link assinado no manifesto.',
                    (string) $file->name,
                );
                $pdfsOmitted++;
                $files[] = $fileEntry;

                continue;
            }

            $zipPath = sprintf(
                'pdfs/%s-%s',
                (string) $fileId,
                $this->safeFilename((string) $file->name),
            );

            $fileEntry['included_in_zip'] = true;
            $fileEntry['zip_path'] = $zipPath;
            $pdfContents[$zipPath] = $contents;
            $includedBytes += strlen($contents);
            $pdfsIncluded++;
            $files[] = $fileEntry;
        }

        if ($omittedByCount > 0) {
            $warnings[] = sprintf(
                'Limite de %d PDF(s) por Data Book atingido; %d PDF(s) excedente(s) ficaram fora do ZIP e continuam disponíveis pelos links assinados no manifesto.',
                $limits['max_pdf_files'],
                $omittedByCount,
            );
        }

        if ($omittedBySize > 0) {
            $warnings[] = sprintf(
                'Limite total de %s de PDFs por Data Book atingido; %d PDF(s) ficaram fora do ZIP e continuam disponíveis pelos links assinados no manifesto.',
                $this->formatBytes($limits['max_total_pdf_bytes']),
                $omittedBySize,
            );
        }

        return [
            'files' => $files,
            'pdf_contents' => $pdfContents,
            'pdfs_total' => $pdfsTotal,
            'pdfs_included' => $pdfsIncluded,
            'pdfs_omitted' => $pdfsOmitted,
            'warnings' => $warnings,
        ];
    }

    /**
     * Monta o checklist de pendências do projeto.
     *
     * @param  array<string, mixed>  $data
     * @param  array{files: list<array<string, mixed>>}  $fileData
     * @return array{summary: array{total: int, errors: int, warnings: int, infos: int}, items: list<array<string, mixed>>}
     */
    private function buildChecklist(Project $project, array $data, array $fileData): array
    {
        $items = [];
        $today = Carbon::today();
        $todayString = $today->toDateString();
        $windowDays = $this->expirationAlertService->windowDays();

        $add = static function (
            string $code,
            string $severity,
            ?string $entityType,
            ?string $entityId,
            ?string $label,
            string $message,
        ) use (&$items): void {
            $items[] = [
                'code' => $code,
                'severity' => $severity,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'entity_label' => $label,
                'message' => $message,
            ];
        };

        $attachments = [];

        foreach ($fileData['files'] as $file) {
            foreach ($file['linked_to'] as $link) {
                $attachments[(string) $link['entity_type']][(string) $link['entity_id']] = true;
            }
        }

        $hasAttachment = static fn (string $entityType, string $entityId): bool => isset($attachments[$entityType][$entityId]);

        $rqsByWelder = $data['rqs']->groupBy('welder_id');

        foreach ($data['welders'] as $welder) {
            $welderRqs = $rqsByWelder->get((string) $welder->id);

            if ($welderRqs === null || $welderRqs->isEmpty()) {
                $add(
                    'welder_without_rqs',
                    self::SEVERITY_WARNING,
                    'welders',
                    (string) $welder->id,
                    (string) $welder->name,
                    sprintf('Soldador "%s" não possui RQS cadastrada no tenant.', (string) $welder->name),
                );
            }
        }

        foreach ($data['rqs'] as $rqs) {
            $date = $this->dateValue($rqs->expiration_date);
            $welderName = $rqs->welder !== null ? (string) $rqs->welder->name : 'soldador não encontrado';
            $label = (string) $rqs->code;
            $status = $rqs->status;

            if ($status === RqsStatus::Expired || ($date !== null && $date < $todayString)) {
                $add(
                    'rqs_expired',
                    self::SEVERITY_ERROR,
                    'rqs',
                    (string) $rqs->id,
                    $label,
                    sprintf(
                        'RQS %s do soldador "%s" está vencida%s.',
                        $label,
                        $welderName,
                        $date !== null ? ' (validade '.$date.')' : '',
                    ),
                );

                continue;
            }

            if ($status === RqsStatus::Suspended) {
                $add(
                    'rqs_suspended',
                    self::SEVERITY_WARNING,
                    'rqs',
                    (string) $rqs->id,
                    $label,
                    sprintf('RQS %s do soldador "%s" está suspensa.', $label, $welderName),
                );

                continue;
            }

            if ($date !== null) {
                $expiration = Carbon::createFromFormat('Y-m-d', $date, 'UTC');
                $days = (int) round(
                    ($expiration->startOfDay()->getTimestamp() - $today->getTimestamp()) / 86_400,
                );

                if ($days <= $windowDays) {
                    $add(
                        'rqs_expiring_soon',
                        self::SEVERITY_WARNING,
                        'rqs',
                        (string) $rqs->id,
                        $label,
                        sprintf(
                            'RQS %s do soldador "%s" %s.',
                            $label,
                            $welderName,
                            $days <= 0
                                ? 'vence hoje ('.$date.')'
                                : sprintf('vence em %d dia(s) (%s)', $days, $date),
                        ),
                    );
                }
            }
        }

        foreach ($data['joints'] as $joint) {
            $jointLabel = (string) $joint->code;

            if ($joint->status === JointStatus::Rejected) {
                $add(
                    'joint_rejected',
                    self::SEVERITY_ERROR,
                    'joints',
                    (string) $joint->id,
                    $jointLabel,
                    sprintf('Junta %s está reprovada.', $jointLabel),
                );
            }

            if ($joint->inspections->isEmpty()) {
                $add(
                    'joint_without_inspection',
                    self::SEVERITY_WARNING,
                    'joints',
                    (string) $joint->id,
                    $jointLabel,
                    sprintf('Junta %s não possui inspeção registrada.', $jointLabel),
                );
            }
        }

        foreach ($data['inspections'] as $inspection) {
            $label = (string) $inspection->code;

            if ($inspection->result === InspectionResult::Rejected) {
                $add(
                    'inspection_rejected',
                    self::SEVERITY_ERROR,
                    'inspections',
                    (string) $inspection->id,
                    $label,
                    sprintf('Inspeção %s foi reprovada.', $label),
                );
            } elseif ($inspection->result === InspectionResult::Pending) {
                $add(
                    'inspection_pending',
                    self::SEVERITY_WARNING,
                    'inspections',
                    (string) $inspection->id,
                    $label,
                    sprintf('Inspeção %s está pendente de resultado/laudo.', $label),
                );
            }
        }

        $requiredDocuments = [
            'ieis' => ['records' => $data['ieis'], 'label' => 'IEIS'],
            'eps' => ['records' => $data['eps'], 'label' => 'EPS'],
            'rqps' => ['records' => $data['rqps'], 'label' => 'RQPS'],
            'inspections' => ['records' => $data['inspections'], 'label' => 'Inspeção'],
        ];

        foreach ($requiredDocuments as $entityType => $config) {
            foreach ($config['records'] as $record) {
                if ($hasAttachment($entityType, (string) $record->id)) {
                    continue;
                }

                $label = (string) $record->code;
                $add(
                    'missing_attachment',
                    self::SEVERITY_WARNING,
                    $entityType,
                    (string) $record->id,
                    $label,
                    sprintf('%s %s está sem arquivo/anexo vinculado.', $config['label'], $label),
                );
            }
        }

        if ($fileData['files'] === []) {
            $add(
                'no_linked_files',
                self::SEVERITY_INFO,
                'projects',
                (string) $project->id,
                $this->projectLabel($project),
                'Nenhum arquivo está vinculado ao projeto ou aos registros consolidados.',
            );
        }

        usort($items, static function (array $a, array $b): int {
            $bySeverity = (self::SEVERITY_ORDER[$a['severity']] ?? 99)
                <=> (self::SEVERITY_ORDER[$b['severity']] ?? 99);

            if ($bySeverity !== 0) {
                return $bySeverity;
            }

            $byCode = strcmp((string) $a['code'], (string) $b['code']);

            if ($byCode !== 0) {
                return $byCode;
            }

            $byLabel = strcmp((string) ($a['entity_label'] ?? ''), (string) ($b['entity_label'] ?? ''));

            return $byLabel !== 0 ? $byLabel : strcmp((string) $a['message'], (string) $b['message']);
        });

        $summary = [
            'total' => count($items),
            'errors' => 0,
            'warnings' => 0,
            'infos' => 0,
        ];

        foreach ($items as $item) {
            match ($item['severity']) {
                self::SEVERITY_ERROR => $summary['errors']++,
                self::SEVERITY_WARNING => $summary['warnings']++,
                default => $summary['infos']++,
            };
        }

        return ['summary' => $summary, 'items' => $items];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $fileData
     * @param  array<string, mixed>  $checklist
     * @return array<string, mixed>
     */
    private function buildSummary(
        Project $project,
        array $data,
        array $fileData,
        array $checklist,
        Carbon $generatedAt,
    ): array {
        $company = $project->company;

        $ieis = $data['ieis']->map(fn (Ieis $record): array => [
            'id' => (string) $record->id,
            'code' => (string) $record->code,
            'revision' => (string) $record->revision,
            'description' => $record->description,
            'status' => $this->enumValue($record->status),
            'eps_id' => (string) $record->eps_id,
            'eps_code' => $record->eps?->code,
            'rqps_code' => $record->eps?->rqps?->code,
        ])->all();

        $eps = $data['eps']->map(fn (Eps $record): array => [
            'id' => (string) $record->id,
            'code' => (string) $record->code,
            'revision' => (string) $record->revision,
            'process' => $this->enumValue($record->process),
            'description' => $record->description,
            'status' => $this->enumValue($record->status),
            'rqps_id' => (string) $record->rqps_id,
            'rqps_code' => $record->rqps?->code,
        ])->all();

        $rqps = $data['rqps']->map(fn (Rqps $record): array => [
            'id' => (string) $record->id,
            'code' => (string) $record->code,
            'title' => (string) $record->title,
            'revision' => $record->revision,
            'process' => $this->enumValue($record->process),
            'standard' => $this->enumValue($record->standard),
            'issue_date' => $this->dateValue($record->issue_date),
            'expiration_date' => $this->dateValue($record->expiration_date),
            'status' => $this->enumValue($record->status),
        ])->all();

        $rqs = $data['rqs']->map(fn (Rqs $record): array => [
            'id' => (string) $record->id,
            'code' => (string) $record->code,
            'welder_id' => (string) $record->welder_id,
            'welder_name' => $record->welder?->name,
            'welder_sinete' => $record->welder?->sinete,
            'process' => $this->enumValue($record->process),
            'standard' => $this->enumValue($record->standard),
            'position' => $this->enumValue($record->position),
            'issue_date' => $this->dateValue($record->issue_date),
            'expiration_date' => $this->dateValue($record->expiration_date),
            'status' => $this->enumValue($record->status),
        ])->all();

        $joints = $data['joints']->map(fn (Joint $joint): array => [
            'id' => (string) $joint->id,
            'code' => (string) $joint->code,
            'welder_id' => (string) $joint->welder_id,
            'welder_name' => $joint->welder?->name,
            'welder_sinete' => $joint->welder?->sinete,
            'eps_id' => (string) $joint->eps_id,
            'eps_code' => $joint->eps?->code,
            'consumable_id' => $joint->consumable_id !== null ? (string) $joint->consumable_id : null,
            'consumable_name' => $joint->consumable?->name,
            'equipment_id' => $joint->equipment_id !== null ? (string) $joint->equipment_id : null,
            'equipment_name' => $joint->equipment?->name,
            'equipment_serial_number' => $joint->equipment?->serial_number,
            'joint_type' => $this->enumValue($joint->joint_type),
            'position' => $this->enumValue($joint->position),
            'weld_date' => $this->dateValue($joint->weld_date),
            'inspection_date' => $this->dateValue($joint->inspection_date),
            'status' => $this->enumValue($joint->status),
            'notes' => $joint->notes,
            'inspections' => $joint->inspections
                ->sortBy('code')
                ->values()
                ->map(fn (Inspection $inspection): array => [
                    'id' => (string) $inspection->id,
                    'code' => (string) $inspection->code,
                    'inspector_id' => (string) $inspection->inspector_id,
                    'inspector_name' => $inspection->inspector?->name,
                    'type' => $this->enumValue($inspection->type),
                    'inspection_date' => $this->dateValue($inspection->inspection_date),
                    'result' => $this->enumValue($inspection->result),
                    'notes' => $inspection->notes,
                ])
                ->all(),
        ])->all();

        $jointCodes = $data['joints']
            ->mapWithKeys(static fn (Joint $joint): array => [(string) $joint->id => (string) $joint->code])
            ->all();

        $inspections = $data['inspections']->map(fn (Inspection $inspection): array => [
            'id' => (string) $inspection->id,
            'code' => (string) $inspection->code,
            'joint_id' => (string) $inspection->joint_id,
            'joint_code' => $jointCodes[(string) $inspection->joint_id] ?? null,
            'inspector_id' => (string) $inspection->inspector_id,
            'inspector_name' => $inspection->inspector?->name,
            'type' => $this->enumValue($inspection->type),
            'inspection_date' => $this->dateValue($inspection->inspection_date),
            'result' => $this->enumValue($inspection->result),
            'notes' => $inspection->notes,
        ])->all();

        $limits = $this->limits();

        return [
            'generated_at' => $generatedAt->toIso8601String(),
            'project' => [
                'id' => (string) $project->id,
                'code' => (string) $project->code,
                'name' => (string) $project->name,
                'status' => $this->enumValue($project->status),
                'start_date' => $this->dateValue($project->start_date),
                'end_date' => $this->dateValue($project->end_date),
                'description' => $project->description,
                'notes' => $project->notes,
            ],
            'company' => $company === null ? null : [
                'id' => (string) $company->id,
                'name' => (string) $company->name,
                'document' => $company->document,
                'contact_name' => $company->contact_name,
                'email' => $company->email,
                'phone' => $company->phone,
                'address' => $company->address,
            ],
            'counts' => [
                'ieis' => count($ieis),
                'eps' => count($eps),
                'rqps' => count($rqps),
                'rqs' => count($rqs),
                'joints' => count($joints),
                'inspections' => count($inspections),
                'files' => count($fileData['files']),
                'pdfs_total' => $fileData['pdfs_total'],
                'pdfs_included' => $fileData['pdfs_included'],
                'pdfs_omitted' => $fileData['pdfs_omitted'],
            ],
            'ieis' => $ieis,
            'eps' => $eps,
            'rqps' => $rqps,
            'rqs' => $rqs,
            'joints' => $joints,
            'inspections' => $inspections,
            'files' => $fileData['files'],
            'checklist' => $checklist,
            'limits' => [
                'signed_url_ttl_seconds' => $limits['signed_url_ttl_seconds'],
                'max_pdf_files' => $limits['max_pdf_files'],
                'max_single_pdf_bytes' => $limits['max_single_pdf_bytes'],
                'max_total_pdf_bytes' => $limits['max_total_pdf_bytes'],
            ],
            'warnings' => $fileData['warnings'],
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function renderPdf(array $summary): string
    {
        $pdf = new SimplePdfBuilder;
        $project = $summary['project'];
        $company = $summary['company'];
        $checklist = $summary['checklist'];
        $counts = $summary['counts'];

        $pdf->title(sprintf('Data Book — %s', $project['code']));
        $pdf->subtitle((string) $project['name']);
        $pdf->subtitle(sprintf('Gerado em %s (UTC)', $summary['generated_at']));

        $pdf->heading('1. Identificação do projeto');
        $pdf->text(sprintf('Código: %s', $project['code']));
        $pdf->text(sprintf('Nome: %s', $project['name']));
        $pdf->text(sprintf('Status: %s', $project['status'] ?? '—'));
        $period = trim(implode(' a ', array_filter([
            $project['start_date'] ?? null,
            $project['end_date'] ?? null,
        ], static fn (?string $value): bool => $value !== null && $value !== '')));

        if ($period !== '') {
            $pdf->text(sprintf('Período: %s', $period));
        }

        if ($project['description']) {
            $pdf->text(sprintf('Descrição: %s', $project['description']));
        }

        if ($company !== null) {
            $pdf->text(sprintf(
                'Empresa: %s%s',
                $company['name'],
                $company['document'] ? ' ('.$company['document'].')' : '',
            ));

            $contact = array_filter([
                $company['contact_name'],
                $company['email'],
                $company['phone'],
            ]);
            if ($contact !== []) {
                $pdf->text('Contato: '.implode(' | ', $contact));
            }
        } else {
            $pdf->text('Empresa: não informada.');
        }

        $pdf->heading('2. Pendências');
        $pdf->text(sprintf(
            'Total: %d | Erros: %d | Avisos: %d | Informações: %d',
            $checklist['summary']['total'],
            $checklist['summary']['errors'],
            $checklist['summary']['warnings'],
            $checklist['summary']['infos'],
        ));

        if ($checklist['items'] === []) {
            $pdf->text('Nenhuma pendência identificada.');
        } else {
            foreach ($checklist['items'] as $item) {
                $severity = match ($item['severity']) {
                    self::SEVERITY_ERROR => 'ERRO',
                    self::SEVERITY_WARNING => 'AVISO',
                    default => 'INFO',
                };
                $suffix = $item['entity_label'] !== null
                    ? ' ('.(string) $item['entity_label'].')'
                    : '';
                $pdf->text(sprintf('[%s] %s%s', $severity, $item['message'], $suffix));
            }
        }

        $pdf->heading('3. Documentos técnicos');
        $pdf->text(sprintf('Resumo: %d IEIS, %d EPS, %d RQPS, %d RQS.', $counts['ieis'], $counts['eps'], $counts['rqps'], $counts['rqs']), true);

        if ($summary['ieis'] === []) {
            $pdf->text('Nenhuma IEIS vinculada ao projeto.');
        } else {
            $pdf->text('IEIS:', true);
            foreach ($summary['ieis'] as $record) {
                $pdf->text(sprintf(
                    '- %s (%s) — status: %s — EPS: %s — RQPS: %s',
                    $record['code'],
                    $record['revision'],
                    $record['status'] ?? '—',
                    $record['eps_code'] ?? '—',
                    $record['rqps_code'] ?? '—',
                ));
            }
        }

        if ($summary['eps'] === []) {
            $pdf->text('Nenhuma EPS relacionada.');
        } else {
            $pdf->text('EPS:', true);
            foreach ($summary['eps'] as $record) {
                $pdf->text(sprintf(
                    '- %s (%s) — processo: %s — status: %s — RQPS: %s',
                    $record['code'],
                    $record['revision'],
                    $record['process'] ?? '—',
                    $record['status'] ?? '—',
                    $record['rqps_code'] ?? '—',
                ));
            }
        }

        if ($summary['rqps'] === []) {
            $pdf->text('Nenhuma RQPS relacionada.');
        } else {
            $pdf->text('RQPS:', true);
            foreach ($summary['rqps'] as $record) {
                $pdf->text(sprintf(
                    '- %s (%s) — %s — processo: %s — norma: %s — status: %s — validade: %s',
                    $record['code'],
                    $record['revision'] ?? '—',
                    $record['title'],
                    $record['process'] ?? '—',
                    $record['standard'] ?? '—',
                    $record['status'] ?? '—',
                    $record['expiration_date'] ?? '—',
                ));
            }
        }

        if ($summary['rqs'] !== []) {
            $pdf->text('RQS dos soldadores do projeto:', true);
            foreach ($summary['rqs'] as $record) {
                $pdf->text(sprintf(
                    '- %s — soldador: %s%s — status: %s — validade: %s',
                    $record['code'],
                    $record['welder_name'] ?? '—',
                    $record['welder_sinete'] ? ' ('.$record['welder_sinete'].')' : '',
                    $record['status'] ?? '—',
                    $record['expiration_date'] ?? '—',
                ));
            }
        }

        $pdf->heading('4. Juntas e inspeções');
        $pdf->text(sprintf('Resumo: %d junta(s), %d inspeção(ões).', $counts['joints'], $counts['inspections']), true);

        if ($summary['joints'] === []) {
            $pdf->text('Nenhuma junta vinculada ao projeto.');
        } else {
            foreach ($summary['joints'] as $joint) {
                $pdf->text(sprintf(
                    '%s — status: %s — soldador: %s%s — EPS: %s — consumível: %s — equipamento: %s%s',
                    $joint['code'],
                    $joint['status'] ?? '—',
                    $joint['welder_name'] ?? '—',
                    $joint['welder_sinete'] ? ' ('.$joint['welder_sinete'].')' : '',
                    $joint['eps_code'] ?? '—',
                    $joint['consumable_name'] ?? '—',
                    $joint['equipment_name'] ?? '—',
                    $joint['equipment_serial_number'] ? ' ('.$joint['equipment_serial_number'].')' : '',
                ), true);

                $dates = array_filter([
                    $joint['weld_date'] ? 'solda '.$joint['weld_date'] : null,
                    $joint['inspection_date'] ? 'inspeção '.$joint['inspection_date'] : null,
                ]);
                if ($dates !== []) {
                    $pdf->text(implode(' | ', $dates));
                }

                if ($joint['inspections'] === []) {
                    $pdf->text('Sem inspeções registradas.');
                } else {
                    foreach ($joint['inspections'] as $inspection) {
                        $pdf->text(sprintf(
                            '  - %s — %s — inspetor: %s — data: %s — resultado: %s',
                            $inspection['code'],
                            $inspection['type'] ?? '—',
                            $inspection['inspector_name'] ?? '—',
                            $inspection['inspection_date'] ?? '—',
                            $inspection['result'] ?? '—',
                        ));
                    }
                }
            }
        }

        $pdf->heading('5. Arquivos e links assinados');
        $pdf->text(sprintf(
            'Arquivos vinculados: %d | PDFs no ZIP: %d | PDFs omitidos: %d.',
            $counts['files'],
            $counts['pdfs_included'],
            $counts['pdfs_omitted'],
        ), true);

        if ($summary['files'] === []) {
            $pdf->text('Nenhum arquivo vinculado aos registros do projeto.');
        } else {
            foreach ($summary['files'] as $file) {
                $location = $file['included_in_zip']
                    ? 'incluído no ZIP em '.$file['zip_path']
                    : 'fora do ZIP ('.($file['reason'] ?? 'motivo não informado').')';
                $pdf->text(sprintf(
                    '- %s — %s — %s — %s — URL assinada expira em %s (consulte links-assinados.json)',
                    $file['name'],
                    $file['mime_type'],
                    $this->formatBytes((int) $file['size_bytes']),
                    $location,
                    $file['url_expires_at'] ?? 'indisponível',
                ));
            }
        }

        $pdf->heading('6. Limitações e avisos');
        $pdf->text(sprintf(
            'Pacote gerado sob demanda (sem fila/Redis). Limites por exportação: até %d PDF(s), %s por arquivo e %s no total; URLs assinadas expiram em %d s. Arquivos omitidos por limite/ausência no Storage continuam disponíveis pelos links assinados do manifesto.',
            $summary['limits']['max_pdf_files'],
            $this->formatBytes((int) $summary['limits']['max_single_pdf_bytes']),
            $this->formatBytes((int) $summary['limits']['max_total_pdf_bytes']),
            $summary['limits']['signed_url_ttl_seconds'],
        ));

        if ($summary['warnings'] !== []) {
            foreach ($summary['warnings'] as $warning) {
                $pdf->text('- '.$warning);
            }
        } else {
            $pdf->text('Nenhum aviso de geração do pacote.');
        }

        return $pdf->build();
    }

    /**
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $manifest
     * @param  array<string, string>  $pdfContents
     */
    private function buildZip(array $summary, array $manifest, string $pdf, array $pdfContents): string
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'werp-data-book-');

        if ($tempPath === false) {
            throw new RuntimeException('Não foi possível criar o arquivo temporário do Data Book.');
        }

        $zip = new ZipArchive;
        $opened = $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($opened !== true) {
            @unlink($tempPath);

            throw new RuntimeException('Não foi possível abrir o ZIP do Data Book para escrita.');
        }

        try {
            $zip->addFromString('data-book.pdf', $pdf);
            $zip->addFromString(
                'resumo.json',
                json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            );
            $zip->addFromString(
                'links-assinados.json',
                json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            );
            $zip->addFromString('LEIA-ME.txt', $this->readme($summary));

            foreach ($pdfContents as $path => $contents) {
                $zip->addFromString($path, $contents);
            }

            if (! $zip->close()) {
                throw new RuntimeException('Não foi possível finalizar o ZIP do Data Book.');
            }
        } catch (Throwable $exception) {
            $zip->close();
            @unlink($tempPath);

            throw $exception;
        }

        return $tempPath;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function readme(array $summary): string
    {
        $lines = [
            'WERP — Data Book do projeto '.$summary['project']['code'].' — '.$summary['project']['name'],
            'Gerado em: '.$summary['generated_at'],
            '',
            'Conteúdo do pacote:',
            '- data-book.pdf: resumo/índice do projeto, pendências, documentos, juntas, inspeções e arquivos.',
            '- resumo.json: dados consolidados em JSON (inclui checklist e metadados dos arquivos).',
            '- links-assinados.json: URLs assinadas temporárias dos arquivos vinculados.',
            '- pdfs/: PDFs vinculados baixados do Storage e incluídos no ZIP.',
            '',
            'Resumo:',
            sprintf(
                '- %d IEIS, %d EPS, %d RQPS, %d RQS, %d junta(s), %d inspeção(ões).',
                $summary['counts']['ieis'],
                $summary['counts']['eps'],
                $summary['counts']['rqps'],
                $summary['counts']['rqs'],
                $summary['counts']['joints'],
                $summary['counts']['inspections'],
            ),
            sprintf(
                '- Pendências: %d (erros: %d, avisos: %d, informações: %d).',
                $summary['checklist']['summary']['total'],
                $summary['checklist']['summary']['errors'],
                $summary['checklist']['summary']['warnings'],
                $summary['checklist']['summary']['infos'],
            ),
            sprintf(
                '- Arquivos vinculados: %d (PDFs incluídos: %d, PDFs omitidos: %d).',
                $summary['counts']['files'],
                $summary['counts']['pdfs_included'],
                $summary['counts']['pdfs_omitted'],
            ),
            '',
            'Limitações:',
            sprintf(
                '- Geração sob demanda (sem fila/Redis), limitada a %d PDF(s), %s por arquivo e %s no total por exportação.',
                $summary['limits']['max_pdf_files'],
                $this->formatBytes((int) $summary['limits']['max_single_pdf_bytes']),
                $this->formatBytes((int) $summary['limits']['max_total_pdf_bytes']),
            ),
            sprintf(
                '- As URLs assinadas de links-assinados.json expiram em %d segundos; gere o Data Book novamente se expirarem.',
                $summary['limits']['signed_url_ttl_seconds'],
            ),
            '- PDFs omitidos por limite ou ausência no Storage permanecem listados no resumo/manifesto com seu link assinado.',
            '- Arquivos que não são PDF não entram no ZIP, apenas no manifesto de links.',
            '',
        ];

        if ($summary['warnings'] !== []) {
            $lines[] = 'Avisos desta exportação:';

            foreach ($summary['warnings'] as $warning) {
                $lines[] = '- '.$warning;
            }
        } else {
            $lines[] = 'Nenhum aviso de geração do pacote.';
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @return array{
     *     signed_url_ttl_seconds: int,
     *     max_pdf_files: int,
     *     max_single_pdf_bytes: int,
     *     max_total_pdf_bytes: int
     * }
     */
    private function limits(): array
    {
        $ttl = (int) config('data_book.signed_url_ttl_seconds', StorageService::DEFAULT_URL_TTL_SECONDS);

        return [
            'signed_url_ttl_seconds' => max(1, min(StorageService::MAX_URL_TTL_SECONDS, $ttl)),
            'max_pdf_files' => max(0, (int) config('data_book.max_pdf_files', 25)),
            'max_single_pdf_bytes' => max(0, (int) config('data_book.max_single_pdf_bytes', 10 * 1024 * 1024)),
            'max_total_pdf_bytes' => max(0, (int) config('data_book.max_total_pdf_bytes', 25 * 1024 * 1024)),
        ];
    }

    private function filenameFor(Project $project): string
    {
        $slug = Str::slug((string) $project->code);

        if ($slug === '') {
            $slug = Str::slug((string) $project->name);
        }

        if ($slug === '') {
            $slug = 'projeto-'.$project->id;
        }

        return 'data-book-'.$slug.'.zip';
    }

    private function safeFilename(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $base = preg_replace('/[^\pL\pN._-]+/u', '-', $base) ?? '';
        $base = trim($base, '.-');

        if ($base === '') {
            return 'documento.pdf';
        }

        if (strtolower(pathinfo($base, PATHINFO_EXTENSION)) !== 'pdf') {
            $base .= '.pdf';
        }

        return $base;
    }

    private function projectLabel(Project $project): string
    {
        return $this->joinCodeAndName($project, 'name');
    }

    private function joinCodeAndName(object $entity, string $nameAttribute): string
    {
        $code = trim((string) $entity->getAttribute('code'));
        $name = trim((string) $entity->getAttribute($nameAttribute));

        if ($code === '') {
            return $name;
        }

        if ($name === '') {
            return $code;
        }

        return $code.' — '.$name;
    }

    private function dateValue(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        if ($value === null) {
            return null;
        }

        $date = trim((string) $value);

        return $date === '' ? null : substr($date, 0, 10);
    }

    private function enumValue(BackedEnum|string|null $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return $value;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            return number_format($bytes / (1024 * 1024), 1, ',', '.').' MiB';
        }

        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1, ',', '.').' KiB';
        }

        return $bytes.' B';
    }
}
