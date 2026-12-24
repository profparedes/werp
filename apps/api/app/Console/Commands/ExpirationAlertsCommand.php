<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ExpirationAlertService;
use Illuminate\Console\Command;

final class ExpirationAlertsCommand extends Command
{
    protected $signature = 'werp:expiration-alerts
        {--days= : Janela em dias para "vencendo" (padrão: config expiration_alerts.window_days / 30)}
        {--json : Exibe o resumo completo em JSON}';

    protected $description = 'Verifica vencimentos e vencimentos próximos de RQS, inspetores e equipamentos, registrando auditoria por tenant';

    public function handle(ExpirationAlertService $expirationAlertService): int
    {
        $daysOption = $this->option('days');
        $windowDays = null;

        if ($daysOption !== null && $daysOption !== '') {
            if (! is_numeric($daysOption) || (int) $daysOption < 0) {
                $this->components->error('A opção --days deve ser um número inteiro maior ou igual a zero.');

                return self::FAILURE;
            }

            $windowDays = (int) $daysOption;
        }

        $result = $expirationAlertService->run(null, $windowDays);

        if ($this->option('json')) {
            $this->line((string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $alerts = $result['alerts'];
        $rows = [];

        foreach (ExpirationAlertService::MODULES as $module) {
            $moduleAlerts = array_values(array_filter(
                $alerts,
                static fn (array $alert): bool => ($alert['module'] ?? null) === $module,
            ));
            $expired = count(array_filter(
                $moduleAlerts,
                static fn (array $alert): bool => ($alert['bucket'] ?? null) === ExpirationAlertService::BUCKET_EXPIRED,
            ));
            $expiringSoon = count($moduleAlerts) - $expired;

            $rows[] = [$module, $expired, $expiringSoon, count($moduleAlerts)];
        }

        $this->components->info('Alertas de vencimento executados.');
        $this->line('Verificado em: '.$result['checkedAt']);
        $this->line('Janela de vencimento (dias): '.$result['windowDays']);
        $this->line('Tenants processados: '.$result['tenantsProcessed']);
        $this->line('Alertas gerados: '.count($alerts));
        $this->table(
            ['Módulo', 'Vencidos', 'Vencendo', 'Total'],
            $rows,
        );

        return self::SUCCESS;
    }
}
