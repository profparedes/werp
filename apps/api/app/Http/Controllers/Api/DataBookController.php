<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\DataBookService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Exportação básica de Data Book por Projeto/OS (`GET /api/projects/{id}/data-book`).
 *
 * Requer autenticação e valida o projeto no tenant atual (projeto de outro
 * tenant ou excluído responde 404 via global scope de tenant/soft delete).
 * Retorna um ZIP binário com PDF-resumo, manifesto de links assinados,
 * resumo JSON, LEIA-ME e os PDFs vinculados incluídos dentro dos limites.
 */
final class DataBookController extends Controller
{
    public function __construct(private readonly DataBookService $dataBookService) {}

    public function export(string $id): Response
    {
        $project = Project::query()->findOrFail($id);
        Gate::authorize('view', $project);

        $package = $this->dataBookService->export($project);
        $zipPath = $package['zip_path'];

        try {
            $contents = file_get_contents($zipPath);

            if ($contents === false) {
                throw new RuntimeException('Não foi possível ler o arquivo ZIP gerado do Data Book.');
            }
        } finally {
            @unlink($zipPath);
        }

        $warnings = base64_encode(json_encode(
            $package['warnings'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ));

        return response($contents, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => sprintf('attachment; filename="%s"', $package['filename']),
            'Content-Length' => (string) strlen($contents),
            'Cache-Control' => 'no-store, private',
            'X-WERP-DataBook-Files-Included' => (string) $package['pdfs_included'],
            'X-WERP-DataBook-Files-Omitted' => (string) $package['pdfs_omitted'],
            'X-WERP-DataBook-Warnings' => $warnings,
        ]);
    }
}
