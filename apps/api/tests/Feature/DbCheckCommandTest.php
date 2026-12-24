<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DbCheckCommandTest extends TestCase
{
    public function test_db_check_reports_success_using_the_default_test_connection(): void
    {
        $this->artisan('werp:db-check')
            ->expectsOutputToContain('sqlite')
            ->expectsOutputToContain('SELECT 1')
            ->expectsOutputToContain('SSL configurado')
            ->expectsOutputToContain('Conexão verificada com sucesso.')
            ->assertExitCode(0);
    }

    public function test_db_check_accepts_an_explicit_connection_option(): void
    {
        $this->artisan('werp:db-check', ['--database' => 'sqlite'])
            ->expectsOutputToContain('verificação de banco (sqlite, driver sqlite)')
            ->expectsOutputToContain('Conexão verificada com sucesso.')
            ->assertExitCode(0);
    }

    public function test_db_check_fails_for_an_unknown_connection(): void
    {
        $this->artisan('werp:db-check', ['--database' => 'missing'])
            ->expectsOutputToContain('Conexão [missing] não encontrada')
            ->assertExitCode(1);
    }

    public function test_db_check_fails_without_leaking_credentials_when_connection_is_unavailable(): void
    {
        config()->set('database.connections.unavailable_sqlite', [
            'driver' => 'sqlite',
            'database' => '/nonexistent-directory-werp-002/database.sqlite',
            'prefix' => '',
        ]);
        config()->set('database.connections.unavailable_secret', [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => 1,
            'database' => 'postgres',
            'username' => 'werp_app',
            'password' => 'very-secret-password',
            'sslmode' => 'require',
        ]);

        DB::purge('unavailable_sqlite');
        DB::purge('unavailable_secret');

        $this->artisan('werp:db-check', ['--database' => 'unavailable_sqlite'])
            ->expectsOutputToContain('Falha ao conectar em [unavailable_sqlite]')
            ->assertExitCode(1);

        $this->artisan('werp:db-check', ['--database' => 'unavailable_secret'])
            ->expectsOutputToContain('Falha ao conectar em [unavailable_secret]')
            ->doesntExpectOutputToContain('very-secret-password')
            ->assertExitCode(1);
    }

    public function test_pgsql_connections_define_ssl_search_path_timezone_and_migration_credentials(): void
    {
        $runtime = config('database.connections.pgsql');
        $migration = config('database.connections.pgsql_migration');

        $this->assertSame('pgsql', $runtime['driver']);
        $this->assertSame('require', $runtime['sslmode']);
        $this->assertSame('public', $runtime['server_options']['search_path']);
        $this->assertSame('UTC', $runtime['server_options']['timezone']);

        $this->assertSame('pgsql', $migration['driver']);
        $this->assertSame('require', $migration['sslmode']);
        $this->assertSame('public', $migration['search_path']);
        $this->assertSame('UTC', $migration['timezone']);
        $this->assertArrayHasKey('username', $runtime);
        $this->assertArrayHasKey('password', $runtime);
        $this->assertArrayHasKey('username', $migration);
        $this->assertArrayHasKey('password', $migration);
    }
}
