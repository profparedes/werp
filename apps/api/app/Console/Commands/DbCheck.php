<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

final class DbCheck extends Command
{
    protected $signature = 'werp:db-check
        {--database= : Nome da conexão definida em config/database.php (padrão: conexão default)}';

    protected $description = 'Valida a conexão com o PostgreSQL/banco configurado e exibe versão, role e parâmetros de sessão sem expor segredos';

    public function handle(): int
    {
        $name = (string) ($this->option('database') ?: config('database.default'));
        $config = config("database.connections.{$name}");

        if (! is_array($config)) {
            $this->components->error("Conexão [{$name}] não encontrada em config/database.php.");

            return self::FAILURE;
        }

        $driver = (string) ($config['driver'] ?? $name);

        $this->components->info("WERP — verificação de banco ({$name}, driver {$driver})");

        try {
            $connection = DB::connection($name);
            $connection->select('select 1');
        } catch (Throwable $exception) {
            $this->components->error(sprintf(
                'Falha ao conectar em [%s]: %s',
                $name,
                $this->sanitize($exception->getMessage(), $config),
            ));

            return self::FAILURE;
        }

        $rows = [
            ['Conexão', $name],
            ['Driver', $driver],
            ['Host', $this->hostLabel($config)],
            ['Banco', (string) $connection->getDatabaseName()],
            ['SELECT 1', 'OK'],
            ['SSL configurado', (string) ($config['sslmode'] ?? 'n/d')],
        ];

        foreach ($this->diagnostics($connection, $driver) as $label => $value) {
            $rows[] = [$label, $value];
        }

        $this->table(['Item', 'Valor'], $rows);
        $this->components->info('Conexão verificada com sucesso.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function hostLabel(array $config): string
    {
        if (! empty($config['url'])) {
            return 'definido por URL';
        }

        if (($config['driver'] ?? null) === 'sqlite') {
            return 'arquivo local';
        }

        $host = (string) ($config['host'] ?? 'n/d');
        $port = (string) ($config['port'] ?? 'n/d');

        return "{$host}:{$port}";
    }

    /**
     * @return array<string, string>
     */
    private function diagnostics(Connection $connection, string $driver): array
    {
        return match ($driver) {
            'pgsql' => $this->pgsqlDiagnostics($connection),
            'sqlite' => $this->sqliteDiagnostics($connection),
            default => [
                'Versão do servidor' => $this->scalar($connection, 'select version()') ?? 'n/d',
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    private function pgsqlDiagnostics(Connection $connection): array
    {
        $version = $this->scalar($connection, 'select version()');
        $version = $version !== null ? (explode(' on ', $version)[0] ?? $version) : null;

        $ssl = $this->scalar(
            $connection,
            'select ssl from pg_stat_ssl where pid = pg_backend_pid()',
        );

        return [
            'PostgreSQL' => $version ?? 'n/d',
            'Role atual' => $this->scalar($connection, 'select current_user') ?? 'n/d',
            'Banco atual' => $this->scalar($connection, 'select current_database()') ?? 'n/d',
            'Schema atual' => $this->scalar($connection, 'select current_schema()') ?? 'n/d',
            'search_path' => $this->scalar($connection, 'show search_path') ?? 'n/d',
            'Timezone' => $this->scalar($connection, 'show timezone') ?? 'n/d',
            'SSL no backend' => $ssl === null ? 'n/d' : ($ssl === 'on' || $ssl === 't' || $ssl === '1' ? 'ativo' : 'inativo'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function sqliteDiagnostics(Connection $connection): array
    {
        return [
            'SQLite' => $this->scalar($connection, 'select sqlite_version()') ?? 'n/d',
            'Chave estrangeira' => $this->scalar($connection, 'pragma foreign_keys') === '1' ? 'ativa' : 'inativa',
        ];
    }

    private function scalar(Connection $connection, string $sql): ?string
    {
        try {
            $row = $connection->selectOne($sql);

            if ($row === null) {
                return null;
            }

            $values = array_values((array) $row);

            return isset($values[0]) ? (string) $values[0] : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function sanitize(string $message, array $config): string
    {
        $password = $config['password'] ?? null;

        if (is_string($password) && $password !== '') {
            $message = str_replace($password, '***', $message);
            $message = str_replace(rawurlencode($password), '***', $message);
        }

        $url = $config['url'] ?? null;

        if (is_string($url) && preg_match('#://([^:/@\s]+):([^@\s]+)@#', $url, $matches) === 1) {
            $message = str_replace($matches[2], '***', $message);
            $message = str_replace(rawurlencode($matches[2]), '***', $message);
        }

        return (string) preg_replace('#(://[^:/@\s]+):[^@\s]+@#', '$1:***@', $message);
    }
}
