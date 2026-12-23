<?php

namespace Tests\Feature;

use App\Jobs\ProcessAlgorithmComparison;
use App\Jobs\ProcessLegacyRoomDistribution;
use App\Jobs\ProcessRoomDistribution;
use Tests\TestCase;

class QueueWorkerContractTest extends TestCase
{
    private function contractFile(string $relativePath): ?string
    {
        $path = base_path($relativePath);

        return is_file($path) ? file_get_contents($path) : null;
    }

    private function requiredContractFile(string $relativePath): string
    {
        $contents = $this->contractFile($relativePath);
        $this->assertNotNull($contents, "Arquivo de contrato ausente: {$relativePath}");

        return $contents;
    }

    private function composeServiceBlock(string $compose, string $service): string
    {
        $pattern = '/^  ' . preg_quote($service, '/') . ':\n(.*?)(?=^  [a-zA-Z0-9_-]+:\n|\z)/ms';
        $this->assertSame(1, preg_match($pattern, $compose, $matches), "Servico {$service} nao encontrado em docker-compose.yml");

        return $matches[1];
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
            'CONTAINER_ROLE' => 'invalid-role',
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
    public function entrypoint_rejects_container_role_outside_web_worker_and_worker_long()
    {
        [$exitCode, $stdout, $stderr] = $this->runEntrypoint(['CONTAINER_ROLE' => 'bogus']);

        $this->assertNotSame(0, $exitCode);
        $this->assertSame('', trim($stdout));
        $this->assertStringContainsString('[entrypoint] ERRO:', $stderr);
        $this->assertStringContainsString('CONTAINER_ROLE invalido', $stderr);
        $this->assertStringContainsString('web, worker ou worker-long', $stderr);
    }

    /** @test */
    public function entrypoint_declares_dedicated_workers_for_default_and_long_queues()
    {
        $script = $this->requiredContractFile('docker/entrypoint.sh');

        $this->assertStringContainsString('web|worker|worker-long)', $script);

        $this->assertSame(
            1,
            preg_match(
                '/if \[ "\$CONTAINER_ROLE" = "worker" \]; then(?<body>.*?)\nfi/s',
                $script,
                $worker
            ),
            'Branch do worker default nao encontrado'
        );
        $this->assertStringNotContainsString('migrate', $worker['body']);
        $this->assertStringNotContainsString('db:seed', $worker['body']);
        $this->assertMatchesRegularExpression(
            '/exec php artisan queue:work --queue=default --tries=3 --sleep=3 --timeout=900 --max-time=3600/',
            $worker['body']
        );

        $this->assertSame(
            1,
            preg_match(
                '/if \[ "\$CONTAINER_ROLE" = "worker-long" \]; then(?<body>.*?)\nfi/s',
                $script,
                $workerLong
            ),
            'Branch do worker long nao encontrado'
        );
        $this->assertStringNotContainsString('migrate', $workerLong['body']);
        $this->assertStringNotContainsString('db:seed', $workerLong['body']);
        $this->assertMatchesRegularExpression(
            '/exec php artisan queue:work --queue=long --tries=3 --sleep=3 --timeout=900 --max-time=3600/',
            $workerLong['body']
        );

        $this->assertStringNotContainsString('cache', strtolower($worker['body']));
        $this->assertStringNotContainsString('cache', strtolower($workerLong['body']));
    }

    /** @test */
    public function compose_declares_worker_long_service_alongside_worker()
    {
        $compose = $this->contractFile('docker-compose.yml');

        if ($compose === null) {
            $script = $this->requiredContractFile('docker/entrypoint.sh');
            $this->assertStringContainsString('web|worker|worker-long)', $script);
            $this->assertStringContainsString('--queue=long', $script);
            $this->assertSame(1000, config('queue.connections.database.retry_after'));

            return;
        }

        $worker = $this->composeServiceBlock($compose, 'worker');
        $workerLong = $this->composeServiceBlock($compose, 'worker-long');

        $this->assertStringContainsString('CONTAINER_ROLE: worker', $worker);
        $this->assertStringContainsString('stop_grace_period: 120s', $worker);
        $this->assertStringContainsString('storage:/var/www/storage', $worker);
        $this->assertStringContainsString('condition: service_healthy', $worker);

        $this->assertStringContainsString('image: ${APP_IMAGE:-alocacao-app:latest}', $workerLong);
        $this->assertStringContainsString('CONTAINER_ROLE: worker-long', $workerLong);
        $this->assertStringContainsString('stop_grace_period: 120s', $workerLong);
        $this->assertStringContainsString('storage:/var/www/storage', $workerLong);
        $this->assertStringContainsString('depends_on:', $workerLong);
        $this->assertStringContainsString('app:', $workerLong);
        $this->assertStringContainsString('condition: service_healthy', $workerLong);
    }

    /** @test */
    public function long_jobs_are_routed_to_long_queue_with_coherent_timeouts()
    {
        $roomDistribution = new ProcessRoomDistribution(1, []);
        $comparison = new ProcessAlgorithmComparison(1, 1, []);
        $legacy = new ProcessLegacyRoomDistribution(1, []);

        $this->assertSame('long', $roomDistribution->queue);
        $this->assertSame('long', $comparison->queue);
        $this->assertSame('long', $legacy->queue);

        $this->assertSame(300, $roomDistribution->timeout);
        $this->assertSame(780, $comparison->timeout);
        $this->assertSame(780, $legacy->timeout);

        $retryAfter = config('queue.connections.database.retry_after');
        $this->assertSame(1000, $retryAfter);

        foreach ([$roomDistribution, $comparison, $legacy] as $job) {
            $this->assertLessThan(900, $job->timeout);
            $this->assertLessThan($retryAfter, $job->timeout);
        }

        $queueConfig = $this->requiredContractFile('config/queue.php');
        $this->assertMatchesRegularExpression(
            "/'driver' => 'database',(?s).*?'retry_after' => 1000,/",
            $queueConfig
        );

        foreach (['ProcessRoomDistribution', 'ProcessAlgorithmComparison', 'ProcessLegacyRoomDistribution'] as $class) {
            $source = $this->requiredContractFile("app/Jobs/{$class}.php");
            $this->assertStringContainsString("\$this->onQueue('long');", $source);
            $this->assertDoesNotMatchRegularExpression('/queue\s*=\s*.*Cache::|Cache::.*\$queue/', $source);
        }
    }
}
