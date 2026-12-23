<?php

namespace App\Jobs;

use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\SolverJobState;
use App\Models\SolverLog;
use App\Services\JobExecutionGuard;
use App\Services\RoomAllocationPayloadBuilder;
use App\Services\AllocationStateService;
use App\Services\SkuldPredictionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProcessRoomDistribution implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $schoolTermId;
    public array $roomIds;
    public array $solverConfig;
    public bool $syncEnrollment;
    public bool $useSkuldPrediction;
    public string $dispatchUuid;

        public int $timeout = 300;
    public int $tries = 3;
    public int $uniqueFor = 3600;

    /**
     * Create a new job instance.
     */
    public function __construct(int $schoolTermId, array $roomIds, array $solverConfig = [], bool $syncEnrollment = false, bool $useSkuldPrediction = false, ?string $dispatchUuid = null)
    {
        $this->schoolTermId = $schoolTermId;
        $this->roomIds = $roomIds;
        $this->solverConfig = $solverConfig;
        $this->syncEnrollment = $syncEnrollment;
        $this->useSkuldPrediction = $useSkuldPrediction;
        $this->dispatchUuid = $dispatchUuid ?: (string) Str::uuid();
        $this->onQueue('long');
    }

    /**
     * The unique ID of the job.
     */
    public function uniqueId(): string
    {
        return 'room-distribution-' . $this->schoolTermId;
    }

    public function idempotencyKey(): string
    {
        return 'distribution:' . $this->schoolTermId . ':' . $this->dispatchUuid;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $term = SchoolTerm::findOrFail($this->schoolTermId);

        $state = JobExecutionGuard::reserve(
            'distribution',
            $this->schoolTermId,
            $this->idempotencyKey(),
            null,
            'Aguardando envio ao solver'
        );

        if (! $state->wasRecentlyCreated) {
            Log::info('ProcessRoomDistribution: idempotent dispatch already registered', [
                'school_term_id' => $this->schoolTermId,
                'state_id' => $state->id,
                'status' => $state->status,
            ]);

            return;
        }

        if ($this->syncEnrollment) {
            Log::info('ProcessRoomDistribution: syncing enrollment from Replicado', [
                'school_term_id' => $this->schoolTermId,
            ]);

            SchoolClass::whereBelongsTo($term)
                ->chunkById(100, function ($classes) {
                    foreach ($classes as $class) {
                        $class->calcEstimadedEnrollment();
                        $class->save();
                    }
                });
        }

        $skuldPredicoes = $this->resolveSkuldPredicoes($term);

        $payload = (new RoomAllocationPayloadBuilder())
            ->build($term, $this->roomIds, $this->solverConfig, $skuldPredicoes);

        $solverUrl = rtrim(config('alocacao.solver.url'), '/');
        $apiToken = config('alocacao.solver.api_token');
        $timeout = config('alocacao.solver.timeout', 60);

        $webhookUrl = route('webhooks.allocation.result');
        $progressWebhookUrl = route('webhooks.allocation.progress');

        Log::info('ProcessRoomDistribution: dispatching to solver', [
            'school_term_id' => $this->schoolTermId,
            'solver_url' => $solverUrl,
            'webhook_url' => $webhookUrl,
            'progress_webhook_url' => $progressWebhookUrl,
        ]);

        $http = Http::withHeaders([
                'X-Webhook-Token' => $apiToken,
                'Accept' => 'application/json',
            ])
            ->timeout($timeout);

        if (! config('alocacao.solver.verify_ssl', true)) {
            $http = $http->withoutVerifying();
        }

        // Injeta as URLs de webhook para dentro do bloco meta do JSON
        $payload['meta']['webhook_url'] = $webhookUrl;
        $payload['meta']['progress_webhook_url'] = $progressWebhookUrl;

        // Envia o payload raiz para o Python. A reserva duravel ja foi
        // confirmada em transacao curta antes desta chamada de rede.
        try {
            $response = $http->post("{$solverUrl}/api/v1/solve", $payload);
        } catch (\Throwable $e) {
            $this->markStateError($state->id, 'Falha de comunicacao com o solver');
            throw $e;
        }

        if (! $response->successful()) {
            Log::error('ProcessRoomDistribution: solver returned error', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
            $this->markStateError($state->id, 'Solver retornou HTTP ' . $response->status());
            throw new \RuntimeException('Solver returned HTTP ' . $response->status() . ': ' . $response->body());
        }

        $jobId = $response->json('job_id');

        if (empty($jobId)) {
            Log::error('ProcessRoomDistribution: solver response missing job_id', [
                'body' => $response->json(),
            ]);
            $this->markStateError($state->id, 'Resposta do solver sem job_id');
            throw new \RuntimeException('Solver response missing job_id');
        }

        $startedAt = now();

        DB::transaction(function () use ($state, $jobId, $startedAt) {
            SolverJobState::whereKey($state->id)->update([
                'job_id' => $jobId,
                'status' => 'solving',
                'progress' => 0,
                'message' => 'Job enviado ao solver',
                'started_at' => $startedAt,
                'finished_at' => null,
            ]);
        });

        Cache::put(
            "allocation:{$this->schoolTermId}",
            [
                'job_id' => $jobId,
                'status' => 'solving',
                'progress' => 0,
                'message' => 'Job enviado ao solver',
                'started_at' => $startedAt->toIso8601String(),
            ],
            now()->addHours(4)
        );

        // Secondary index to map job_id back to school_term_id (compatibilidade)
        Cache::put(
            "allocation:job:{$jobId}",
            $this->schoolTermId,
            now()->addHours(4)
        );

        // Conta as alocações manuais existentes antes do envio: turmas do
        // semestre (não externas) que já têm sala fixada manualmente. Lemos do
        // banco e não do payload porque turmas excluídas do solver (ex. MAE0116)
        // também podem ter alocação manual e devem ser contabilizadas.
        $manualCount = SchoolClass::whereBelongsTo($term)
            ->where('externa', false)
            ->whereNotNull('room_id')
            ->count();

        // Persist the payload for later debugging via admin view
        $solverLog = SolverLog::create([
            'school_term_id' => $this->schoolTermId,
            'job_id' => $jobId,
            'payload' => $payload,
            'status' => 'solving',
            'manual_count' => $manualCount,
            'dispatched_at' => now(),
        ]);

        // Auto-save the current allocation state before the solver runs
        AllocationStateService::capture(
            $term,
            'Pré-Solver - ' . now()->format('d/m/Y H:i:s'),
            $solverLog->id
        );

        Log::info('ProcessRoomDistribution: job dispatched successfully', [
            'school_term_id' => $this->schoolTermId,
            'job_id' => $jobId,
        ]);
    }

    public function failed(\Throwable $exception): void
    {
        $state = SolverJobState::findByIdempotencyKey($this->idempotencyKey());

        if ($state !== null && ! $state->isTerminal()) {
            DB::transaction(function () use ($state) {
                SolverJobState::whereKey($state->id)
                    ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                    ->update([
                        'status' => 'error',
                        'message' => 'Execucao encerrada sem resposta do solver',
                        'finished_at' => now(),
                    ]);
            });
        }

        Log::error('ProcessRoomDistribution: failed', [
            'school_term_id' => $this->schoolTermId,
            'error' => $exception->getMessage(),
        ]);
    }

    private function markStateError(int $stateId, string $message): void
    {
        DB::transaction(function () use ($stateId, $message) {
            SolverJobState::whereKey($stateId)
                ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                ->update([
                    'status' => 'error',
                    'message' => $message,
                    'finished_at' => now(),
                ]);
        });
    }

    /**
     * Resolve as predições do Skuld para o semestre. So ativa a previsão
     * (e desliga a estimativa histórica no payload) quando o resultado tipado
     * está em `ok` com predições; em `vazio`/`falha` preserva o
     * historical_estimation_method configurado pelo operador e o estmtr local.
     *
     * @return array<string, int> Mapa coddis|codtur => estmtr previsto.
     */
    private function resolveSkuldPredicoes(SchoolTerm $term): array
    {
        if (! $this->useSkuldPrediction) {
            return [];
        }

        $resultado = (new SkuldPredictionService())->predictResult($term);

        if ($resultado->isOk() && ! empty($resultado->predictions())) {
            $this->solverConfig['historical_estimation_method'] = 'none';

            Log::info('ProcessRoomDistribution: skuld predictions resolved', [
                'school_term_id' => $this->schoolTermId,
                'skuld_state' => $resultado->state(),
                'skuld_status' => $resultado->status(),
                'skuld_predictions' => count($resultado->predictions()),
            ]);

            return $resultado->predictions();
        }

        Log::warning('ProcessRoomDistribution: skuld fallback local', [
            'school_term_id' => $this->schoolTermId,
            'skuld_state' => $resultado->state(),
            'skuld_status' => $resultado->status(),
            'skuld_reason' => $resultado->reason(),
        ]);

        return [];
    }
}
