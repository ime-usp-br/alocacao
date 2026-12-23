<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use RuntimeException;
use Tests\TestCase;

class EnvironmentContractTest extends TestCase
{
    private function contractFile(string $relativePath): ?string
    {
        $path = base_path($relativePath);

        return is_file($path) ? file_get_contents($path) : null;
    }

    private function envExampleValues(string $contents): array
    {
        $values = [];
        $lines = preg_split('/\r\n|\r|\n/', $contents);

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
                continue;
            }

            list($key, $value) = explode('=', $line, 2);
            $values[trim($key)] = trim($value);
        }

        return $values;
    }

    private function configBlock(string $path, string $key): string
    {
        $contents = file_get_contents(base_path($path));
        $start = strpos($contents, "'{$key}' => [");
        $this->assertNotFalse($start, "Bloco {$key} nao encontrado em {$path}");

        $end = strpos($contents, "\n        ],", $start);
        if ($end === false) {
            $end = strpos($contents, "\n    ],", $start);
        }
        $this->assertNotFalse($end, "Fim do bloco {$key} nao encontrado em {$path}");

        return substr($contents, $start, $end - $start);
    }

    private function runEntrypoint(array $env): array
    {
        $defaults = [
            'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
            'APP_ENV' => 'prod',
            'APP_KEY' => 'base64:test',
            'APP_DEBUG' => 'false',
            'RUN_SEEDERS' => 'false',
            'RUN_MIGRATIONS' => 'false',
            'SESSION_SECURE_COOKIE' => 'true',
            'WEB_PORT' => '8080',
            'CONTAINER_ROLE' => 'web',
            'DB_CONNECTION' => 'sqlite',
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open(
            '/bin/sh ' . escapeshellarg(base_path('docker/entrypoint.sh')),
            $descriptors,
            $pipes,
            base_path(),
            array_merge($defaults, $env)
        );

        $this->assertIsResource($process, 'Nao foi possivel executar docker/entrypoint.sh');

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        return [$exitCode, $stdout, $stderr];
    }

    /** @test */
    public function env_example_declares_safe_defaults_and_empty_sensitive_fields()
    {
        $contents = $this->contractFile('.env.example');

        if ($contents === null) {
            $this->assertFalse((bool) config('app.debug'));
            $this->assertStringContainsString(
                "env('APP_DEBUG', false)",
                file_get_contents(base_path('config/app.php'))
            );
            $this->assertSame('', (string) config('alocacao.skuld.api_key_query'));
            $this->assertSame('', (string) config('alocacao.solver.api_token'));

            $versionedFiles = array_merge(glob(base_path('config/*.php')) ?: [], [base_path('docker/entrypoint.sh')]);

            foreach ($versionedFiles as $file) {
                $this->assertDoesNotMatchRegularExpression(
                    '/base64:[A-Za-z0-9+\/]{20,}/',
                    file_get_contents($file),
                    "Arquivo versionado contem segredo literal: {$file}"
                );
            }

            return;
        }

        $values = $this->envExampleValues($contents);

        $this->assertSame('false', $values['APP_DEBUG'] ?? null);
        $this->assertSame('false', $values['RUN_SEEDERS'] ?? null);
        $this->assertSame('true', $values['SESSION_SECURE_COOKIE'] ?? null);
        $this->assertSame('v1', $values['SKULD_API_VERSION'] ?? null);

        $this->assertSame('', $values['APP_KEY'] ?? null);
        $this->assertSame('', $values['ALOCACAO_SOLVER_API_TOKEN'] ?? null);
        $this->assertSame('', $values['SKULD_API_KEY_QUERY'] ?? null);
        $this->assertSame('', $values['SALAS_API_PASSWORD'] ?? null);
        $this->assertSame('', $values['REPLICADO_PASSWORD'] ?? null);

        if (array_key_exists('SKULD_API_KEY_ADMIN', $values)) {
            $this->assertSame('', $values['SKULD_API_KEY_ADMIN']);
        }
        if (array_key_exists('DB_PASSWORD_URANO', $values)) {
            $this->assertSame('', $values['DB_PASSWORD_URANO']);
        }

        $this->assertTrue(
            in_array($values['DB_PASSWORD'] ?? null, ['', 'COLE_A_SENHA_NO_PORTAINER'], true),
            'DB_PASSWORD em .env.example deve permanecer placeholder ou vazio'
        );

        $this->assertDoesNotMatchRegularExpression('/base64:[A-Za-z0-9+\/]{20,}/', $contents);

        foreach (['SKULD_URL', 'SKULD_API_VERSION', 'SKULD_API_KEY_QUERY', 'ALOCACAO_SOLVER_URL', 'ALOCACAO_SOLVER_API_TOKEN'] as $variable) {
            $this->assertSame(
                1,
                preg_match_all('/^' . preg_quote($variable, '/') . '=/m', $contents),
                "Variavel {$variable} deve ser definida uma unica vez em .env.example"
            );
        }
    }

    /** @test */
    public function docker_compose_forwards_safe_defaults_without_versioned_secrets()
    {
        $compose = $this->contractFile('docker-compose.yml');

        if ($compose === null) {
            $this->assertSame('v1', config('alocacao.skuld.api_version'));
            $this->assertSame('https://skuld.dos.ime.usp.br', config('alocacao.skuld.url'));
            $this->assertSame('', (string) config('alocacao.skuld.api_key_query'));
            $this->assertSame('', (string) config('alocacao.solver.api_token'));
            $this->assertFalse((bool) config('app.debug'));
            $this->assertStringContainsString('APP_DEBUG:-false', file_get_contents(base_path('docker/entrypoint.sh')));
            $this->assertStringContainsString('SESSION_SECURE_COOKIE:-false', file_get_contents(base_path('docker/entrypoint.sh')));
            $this->assertStringContainsString('RUN_SEEDERS:-false', file_get_contents(base_path('docker/entrypoint.sh')));

            return;
        }

        $this->assertMatchesRegularExpression('/^\s*APP_DEBUG:\s*\$\{APP_DEBUG:\?/m', $compose);
        $this->assertStringContainsString('SESSION_SECURE_COOKIE: ${SESSION_SECURE_COOKIE:-true}', $compose);
        $this->assertStringContainsString('RUN_SEEDERS: ${RUN_SEEDERS:-false}', $compose);
        $this->assertStringContainsString('SKULD_API_VERSION: ${SKULD_API_VERSION:-v1}', $compose);
        $this->assertStringContainsString('SKULD_URL: ${SKULD_URL:-https://skuld.dos.ime.usp.br}', $compose);
        $this->assertStringContainsString('SKULD_API_KEY_QUERY: ${SKULD_API_KEY_QUERY:-}', $compose);
        $this->assertStringContainsString('ALOCACAO_SOLVER_URL: ${ALOCACAO_SOLVER_URL:-}', $compose);
        $this->assertStringContainsString('ALOCACAO_SOLVER_API_TOKEN: ${ALOCACAO_SOLVER_API_TOKEN:-}', $compose);
        $this->assertStringContainsString('APP_KEY: ${APP_KEY:?defina APP_KEY}', $compose);

        $this->assertDoesNotMatchRegularExpression('/base64:[A-Za-z0-9+\/]{20,}/', $compose);
        $this->assertStringNotContainsString('SKULD_API_KEY_ADMIN:', $compose);
    }

    /** @test */
    public function entrypoint_guard_is_declared_before_worker_and_web_startup()
    {
        $script = file_get_contents(base_path('docker/entrypoint.sh'));

        $guardPosition = strpos($script, 'is_true "${RUN_SEEDERS:-false}"');
        $workerPosition = strpos($script, 'if [ "$CONTAINER_ROLE" = "worker" ]');

        $this->assertNotFalse($guardPosition);
        $this->assertNotFalse($workerPosition);
        $this->assertLessThan($workerPosition, $guardPosition);
        $this->assertStringContainsString('is_true "${APP_DEBUG:-false}"', $script);
        $this->assertStringContainsString('! is_true "${SESSION_SECURE_COOKIE:-false}"', $script);
    }

    /** @test */
    public function entrypoint_rejects_insecure_combinations_outside_dev()
    {
        $cases = [
            'APP_DEBUG ativo em prod' => [['APP_ENV' => 'prod', 'APP_DEBUG' => 'true'], 'APP_DEBUG=true'],
            'RUN_SEEDERS ativo em homolog' => [['APP_ENV' => 'homolog', 'RUN_SEEDERS' => 'true'], 'RUN_SEEDERS=true'],
            'SESSION_SECURE_COOKIE false em prod' => [['APP_ENV' => 'prod', 'SESSION_SECURE_COOKIE' => 'false'], 'SESSION_SECURE_COOKIE'],
            'SESSION_SECURE_COOKIE ausente em prod' => [['APP_ENV' => 'prod', 'SESSION_SECURE_COOKIE' => ''], 'SESSION_SECURE_COOKIE'],
        ];

        foreach ($cases as $label => list($env, $expectedMessage)) {
            list($exitCode, $stdout, $stderr) = $this->runEntrypoint($env);

            $this->assertNotSame(0, $exitCode, "Entrypoint deveria recusar: {$label}");
            $this->assertStringContainsString($expectedMessage, $stderr, "Mensagem esperada para: {$label}");
            $this->assertStringContainsString('[entrypoint] ERRO:', $stderr);
            $this->assertSame('', trim($stdout));
        }
    }

    /** @test */
    public function entrypoint_does_not_apply_production_guard_in_dev()
    {
        list($exitCode, $stdout, $stderr) = $this->runEntrypoint([
            'PATH' => '/nonexistent',
            'APP_ENV' => 'dev',
            'APP_DEBUG' => 'true',
            'RUN_SEEDERS' => 'true',
            'SESSION_SECURE_COOKIE' => 'false',
        ]);

        $this->assertNotSame(0, $exitCode);
        $this->assertStringNotContainsString('[entrypoint] ERRO:', $stderr);
        $this->assertStringNotContainsString('APP_DEBUG=true somente', $stderr);
        $this->assertStringNotContainsString('RUN_SEEDERS=true somente', $stderr);
        $this->assertStringNotContainsString('SESSION_SECURE_COOKIE deve ser true', $stderr);
    }

    /** @test */
    public function app_service_provider_rejects_debug_outside_dev_on_boot()
    {
        config([
            'app.env' => 'prod',
            'app.debug' => true,
            'session.secure' => true,
        ]);

        try {
            (new AppServiceProvider($this->app))->boot();
            $this->fail('Boot deveria lançar RuntimeException com APP_DEBUG=true em prod');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('APP_DEBUG', $exception->getMessage());
        }
    }

    /** @test */
    public function app_service_provider_rejects_insecure_cookie_outside_dev_on_boot()
    {
        config([
            'app.env' => 'homolog',
            'app.debug' => false,
            'session.secure' => false,
        ]);

        try {
            (new AppServiceProvider($this->app))->boot();
            $this->fail('Boot deveria lançar RuntimeException com SESSION_SECURE_COOKIE=false em homolog');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('SESSION_SECURE_COOKIE', $exception->getMessage());
        }
    }

    /** @test */
    public function app_service_provider_allows_testing_and_dev_combinations()
    {
        config([
            'app.env' => 'testing',
            'app.debug' => true,
            'session.secure' => false,
        ]);

        (new AppServiceProvider($this->app))->boot();

        config([
            'app.env' => 'dev',
            'app.debug' => true,
            'session.secure' => false,
        ]);

        (new AppServiceProvider($this->app))->boot();

        $this->assertTrue(true);
    }

    /** @test */
    public function urano_connection_and_salas_config_follow_environment_contract()
    {
        $urano = config('database.connections.urano');
        $uranoSource = $this->configBlock('config/database.php', 'urano');

        $this->assertIsArray($urano);
        $this->assertArrayHasKey('url', $urano);
        $this->assertArrayHasKey('host', $urano);
        $this->assertArrayHasKey('port', $urano);
        $this->assertArrayHasKey('database', $urano);
        $this->assertArrayHasKey('username', $urano);
        $this->assertArrayHasKey('password', $urano);
        $this->assertArrayHasKey('unix_socket', $urano);

        foreach (['DATABASE_URL_URANO', 'DB_CONNECTION_URANO', 'DB_HOST_URANO', 'DB_PORT_URANO', 'DB_DATABASE_URANO', 'DB_USERNAME_URANO', 'DB_PASSWORD_URANO', 'DB_SOCKET_URANO'] as $variable) {
            $this->assertStringContainsString("env('{$variable}'", $uranoSource);
        }

        $this->assertStringNotContainsString('forge', $uranoSource);
        $this->assertStringNotContainsString('127.0.0.1', $uranoSource);
        $this->assertNotSame('forge', $urano['database']);
        $this->assertNotSame('forge', $urano['username']);
        $this->assertNotSame('127.0.0.1', $urano['host']);

        $salas = config('salas');
        $salasSource = file_get_contents(base_path('config/salas.php'));

        $this->assertArrayHasKey('use_api', $salas);
        $this->assertArrayNotHasKey('fallback_to_urano', $salas);
        $this->assertStringNotContainsString('fallback_to_urano', $salasSource);
        $this->assertStringNotContainsString('SALAS_FALLBACK_TO_URANO', $salasSource);
    }

    /** @test */
    public function skuld_config_keeps_safe_defaults_without_versioned_secret()
    {
        $skuld = config('alocacao.skuld');
        $alocacaoSource = file_get_contents(base_path('config/alocacao.php'));
        $skuldSource = $this->configBlock('config/alocacao.php', 'skuld');

        $this->assertSame('v1', $skuld['api_version']);
        $this->assertSame('https://skuld.dos.ime.usp.br', $skuld['url']);
        $this->assertTrue(
            $skuld['api_key_query'] === null || $skuld['api_key_query'] === '',
            'api_key_query nao deve conter segredo versionado por default'
        );
        $this->assertStringContainsString("env('SKULD_API_VERSION', 'v1')", $skuldSource);
        $this->assertStringContainsString("env('SKULD_API_KEY_QUERY')", $skuldSource);
        $this->assertStringNotContainsString('base64:', $skuldSource);

        $solver = config('alocacao.solver');
        $this->assertTrue($solver['api_token'] === null || $solver['api_token'] === '');
        $this->assertStringContainsString("env('ALOCACAO_SOLVER_API_TOKEN')", $alocacaoSource);
        $this->assertStringContainsString("env('ALOCACAO_SOLVER_URL')", $alocacaoSource);
    }
}
