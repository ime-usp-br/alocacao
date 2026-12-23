<?php

namespace App\Http\Controllers;

use App\Models\ComparisonReport;
use App\Models\SolverJobState;
use App\Services\AllocationEvaluatorService;
use App\Services\AllocationStateService;
use App\Services\ComparisonAllocationCollector;
use App\Services\SchoolClassAllocationWriter;
use App\Services\SolverResultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ComparisonResultWebhookController extends Controller
{
    /**
     * Recebe o resultado assincrono do Solver CP-SAT para fins de
     * Benchmarking (modulo de comparacao).
     *
     * Diferente do webhook de alocacao de producao, este controlador NUNCA
     * modifica permanentemente as turmas em `school_classes`. Ele adota a
     * mesma politica de coleta do motor legado: restaura o estado base,
     * escreve as alocacoes do solver em `school_classes` dentro de uma
     * transacao reversivel, coleta o mapa [class_id => room_id] do banco
     * (com precedencia de mestre de fusao) e entao REVERTE a transacao.
     * O mapa coletado em memoria e submetido ao motor de avaliacao isomorfo
     * `AllocationEvaluatorService` e o `ComparisonReport` e finalizado.
     *
     * Esta simetria garante que ambos os motores sejam avaliados a partir de
     * uma unica fonte de verdade (o banco de dados), eliminando a assimetria
     * que ocorria quando o solver era avaliado diretamente do payload — onde
     * turmas filhas de fusao apareciam como nao-alocadas por nao constarem
     * individualmente no array de alocacoes do solver.
     */
    public function __invoke(Request $request)
    {
        if (! SolverResultService::tokenIsValid($request)) {
            abort(401, 'Unauthorized');
        }

        $validated = $request->validate([
            'job_id' => 'required|string',
            'status' => 'nullable',
            'allocations' => 'nullable|array',
            'allocations.*.group_id' => 'required_with:allocations|integer',
            'allocations.*.room_id' => 'required_with:allocations|integer',
            'unassigned_groups' => 'nullable|array',
            'unassigned_groups.*' => 'integer',
            'solve_time_seconds' => 'nullable|numeric|min:0',
        ]);

        $payload = $request->all();
        $jobId = $validated['job_id'];
        $solveTimeSeconds = $validated['solve_time_seconds'] ?? null;

        $state = SolverJobState::findByJobId($jobId);
        $reportId = null;

        if ($state !== null && str_starts_with($state->idempotency_key, 'comparison-report:')) {
            $reportId = (int) substr($state->idempotency_key, strlen('comparison-report:'));
        }

        if ($reportId === null) {
            $reportId = $this->findComparisonReportIdByJobId($jobId);
        }

        if ($reportId === null) {
            Log::warning('ComparisonResultWebhook: received result for unknown job_id', [
                'job_id' => $jobId,
            ]);

            return response()->json(['message' => 'Job not found'], 404);
        }

        /** @var ComparisonReport|null $report */
        $report = ComparisonReport::find($reportId);

        if ($report === null) {
            Log::warning('ComparisonResultWebhook: comparison report not found for job_id', [
                'job_id' => $jobId,
                'report_id' => $reportId,
            ]);

            return response()->json(['message' => 'Job not found'], 404);
        }

        // Idempotency / zombie guard: estado duravel ou relatorio terminal
        // bloqueiam callbacks tardios/duplicados sem reaplicacao.
        if (($state !== null && $state->isTerminal()) || $report->status !== 'processing') {
            Log::info('ComparisonResultWebhook: ignoring result for already finished report', [
                'job_id' => $jobId,
                'report_id' => $report->id,
                'status' => $report->status,
                'state_status' => $state ? $state->status : null,
            ]);

            return response()->json(['message' => 'Ignored. Report already finished.'], 200);
        }

        $result = SolverResultService::applyResult($payload, [
            'mode' => 'comparison',
            'school_term_id' => $report->school_term_id,
            'active_job_id' => $jobId,
            'active_status' => $state !== null ? $state->status : $report->status,
            'apply' => false,
        ]);

        if ($result['outcome'] === 'ignored') {
            return response()->json(['message' => $result['message']], 200);
        }

        if ($result['outcome'] === 'rejected') {
            Log::warning('ComparisonResultWebhook: rejecting divergent solver result', [
                'job_id' => $jobId,
                'report_id' => $report->id,
                'reason' => $result['reason'],
            ]);

            return response()->json(['message' => 'Rejected. Invalid solver result.'], 422);
        }

        if ($result['outcome'] === 'failed') {
            $this->finalizeFailure($report, $state);

            $isInvalid = in_array($result['reason'], ['invalid_status', 'solve_error_response'], true);

            Log::error('ComparisonResultWebhook: solver reported failure for comparison', [
                'job_id' => $jobId,
                'report_id' => $report->id,
                'solver_status' => $result['solver_status'],
                'reason' => $result['reason'],
            ]);

            return response()->json([
                'message' => $isInvalid ? 'Comparison marked as failed: invalid solver result' : 'Comparison marked as failed',
            ], $isInvalid ? 422 : 200);
        }

        $solverAssignments = $result['assignments'];
        $unassignedGroups = $result['unassigned_groups'];

        $baseState = $report->baseAllocationState;

        if ($baseState === null) {
            $this->finalizeFailure($report, $state);

            Log::error('ComparisonResultWebhook: comparison report missing base allocation state', [
                'job_id' => $jobId,
                'report_id' => $report->id,
            ]);

            return response()->json(['message' => 'Failed to evaluate solver result'], 500);
        }

        try {
            // Politica simetrica ao motor legado: restaura o estado base,
            // escreve as alocacoes do solver via writer transacional no banco,
            // coleta o mapa pela mesma regua e reverte o banco de producao.
            DB::beginTransaction();

            AllocationStateService::restore($baseState);

            SchoolClassAllocationWriter::apply($solverAssignments, $unassignedGroups);

            $collector = new ComparisonAllocationCollector();
            $rawAllocations = $collector->collectFromDatabase($report->schoolTerm);

            DB::rollBack();
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }

            $this->finalizeFailure($report, $state);

            Log::error('ComparisonResultWebhook: failed to collect solver allocations from database', [
                'job_id' => $jobId,
                'report_id' => $report->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Failed to evaluate solver result'], 500);
        }

        try {
            $evaluator = new AllocationEvaluatorService($report->solver_config ?? []);
            // Alocações manuais preservadas do estado base não são decisões do
            // solver e portanto são excluídas da avaliação de métricas.
            $manualUnitIds = ComparisonAllocationCollector::manualUnitIds(
                $report->schoolTerm,
                $baseState->allocations ?? []
            );
            $metrics = $evaluator->evaluate(
                $report->schoolTerm,
                $rawAllocations,
                $solveTimeSeconds !== null ? (float) $solveTimeSeconds : null,
                $manualUnitIds
            );

            $reportStatus = $result['outcome'] === 'partial' ? 'partial' : 'completed';

            DB::transaction(function () use ($report, $state, $metrics, $rawAllocations, $reportStatus) {
                $report->update([
                    'solver_metrics' => $metrics,
                    'solver_raw_allocations' => $rawAllocations,
                    'status' => $reportStatus,
                ]);

                if ($state !== null) {
                    SolverJobState::whereKey($state->id)
                        ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                        ->update([
                            'status' => $reportStatus,
                            'progress' => 100,
                            'message' => $reportStatus === 'partial'
                                ? 'Comparacao parcial/interrompida'
                                : 'Comparacao concluida',
                            'finished_at' => now(),
                        ]);
                }
            });

            Log::info('ComparisonResultWebhook: comparison report evaluated', [
                'job_id' => $jobId,
                'report_id' => $report->id,
                'status' => $reportStatus,
                'allocations_count' => count($rawAllocations),
                'allocation_rate' => $metrics['allocation_rate'],
            ]);

            return response()->json([
                'message' => $reportStatus === 'partial' ? 'Comparison report partially evaluated' : 'Comparison report completed',
            ], 200);
        } catch (\Throwable $e) {
            $this->finalizeFailure($report, $state);

            Log::error('ComparisonResultWebhook: failed to evaluate solver result', [
                'job_id' => $jobId,
                'report_id' => $report->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['message' => 'Failed to evaluate solver result'], 500);
        }
    }

    private function finalizeFailure(ComparisonReport $report, ?SolverJobState $state): void
    {
        DB::transaction(function () use ($report, $state) {
            $report->update(['status' => 'failed']);

            if ($state !== null) {
                SolverJobState::whereKey($state->id)
                    ->whereNotIn('status', SolverJobState::TERMINAL_STATUSES)
                    ->update([
                        'status' => 'error',
                        'progress' => 100,
                        'message' => 'Falha na comparacao',
                        'finished_at' => now(),
                    ]);
            }
        });
    }

    /**
     * Resolve o job_id do solver para o id do ComparisonReport ativo via
     * indice secundario em Cache, mantido pelo Job
     * ProcessAlgorithmComparison no momento do disparo.
     */
    private function findComparisonReportIdByJobId(string $jobId): ?int
    {
        $reportId = Cache::get("comparison:job:{$jobId}");

        if ($reportId !== null) {
            return (int) $reportId;
        }

        return null;
    }
}
