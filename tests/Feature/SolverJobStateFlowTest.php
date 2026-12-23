<?php

namespace Tests\Feature;

use App\Jobs\ProcessAlgorithmComparison;
use App\Jobs\ProcessRoomDistribution;
use App\Models\AllocationState;
use App\Models\ClassSchedule;
use App\Models\ComparisonReport;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\SolverJobState;
use App\Models\SolverLog;
use App\Models\User;
use App\Services\JobExecutionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SolverJobStateFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['alocacao.solver.url' => 'http://solver.test']);
        config(['alocacao.solver.api_token' => 'webhook-secret']);
    }

    private function withWebhookToken(): self
    {
        return $this->withHeader('X-Webhook-Token', 'webhook-secret');
    }

    private function actingAsOperator(): self
    {
        Role::firstOrCreate(['name' => 'Operador', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Operador');

        return $this->actingAs($user);
    }

    private function makeAllocatable(SchoolTerm $term, ?Room $room = null): array
    {
        $room = $room ?: Room::factory()->create();

        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
            'externa' => false,
        ]);
        $schedule = ClassSchedule::factory()->seg()->morning()->create();
        $class->classschedules()->attach($schedule);

        return [$room, $class];
    }

    private function seedState(
        SchoolTerm $term,
        string $jobId,
        string $status = 'solving',
        string $jobType = 'distribution',
        ?string $key = null
    ): SolverJobState {
        return SolverJobState::create([
            'job_id' => $jobId,
            'idempotency_key' => $key ?: $jobType . ':' . $term->id . ':' . $jobId,
            'job_type' => $jobType,
            'school_term_id' => $term->id,
            'status' => $status,
            'progress' => 0,
            'started_at' => now(),
        ]);
    }

    /** @test */
    public function both_jobs_register_durable_state_before_post()
    {
        $term = SchoolTerm::factory()->create();
        [$room, $class] = $this->makeAllocatable($term);

        $distributionJob = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'flow-pre-post');

        $calls = 0;
        $observed = [];
        Http::fake([
            'http://solver.test/api/v1/solve' => function () use (&$calls, &$observed) {
                $calls++;
                $state = SolverJobState::query()->orderByDesc('id')->first();
                $observed[] = $state ? [$state->job_type, $state->status, $state->job_id] : null;

                return Http::response(['job_id' => $calls === 1 ? 'job-dist-flow' : 'job-comp-flow'], 202);
            },
        ]);

        $distributionJob->handle();
        $this->assertSame(['distribution', 'pending', null], $observed[0]);

        $distState = SolverJobState::findByIdempotencyKey($distributionJob->idempotencyKey());
        $this->assertSame('solving', $distState->status);
        $this->assertSame('job-dist-flow', $distState->job_id);
        $distState->update(['status' => 'completed', 'progress' => 100, 'finished_at' => now()]);

        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base',
            'allocations' => [$class->id => null],
            'solver_log_id' => null,
        ]);

        $comparisonJob = new ProcessAlgorithmComparison($term->id, $baseState->id, [$room->id]);
        $comparisonJob->handle();
        $this->assertSame(['comparison', 'pending', null], $observed[1] ?? null);

        $report = ComparisonReport::first();
        $compState = SolverJobState::findByIdempotencyKey('comparison-report:' . $report->id);
        $this->assertNotNull($compState);
        $this->assertSame('solving', $compState->status);
        $this->assertSame('job-comp-flow', $compState->job_id);
    }

    /** @test */
    public function distribution_flow_recovers_progress_and_result_without_cache()
    {
        $term = SchoolTerm::factory()->create();
        [$room, $class] = $this->makeAllocatable($term);

        Http::fake([
            'http://solver.test/api/v1/solve' => Http::response(['job_id' => 'job-nocache'], 202),
        ]);

        $job = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'nocache-uuid');
        $job->handle();

        Cache::flush();

        $state = SolverJobState::findByIdempotencyKey($job->idempotencyKey());
        $this->assertSame('job-nocache', $state->job_id);

        $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'job-nocache',
            'progress' => 60,
            'message' => 'Otimizando',
        ])->assertOk();

        $state->refresh();
        $this->assertSame(60, $state->progress);
        $this->assertSame('Otimizando', $state->message);
        $this->assertSame('solving', $state->status);

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-nocache',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [],
            'suggestions' => [],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Results applied']);

        $state->refresh();
        $this->assertSame('completed', $state->status);
        $this->assertSame('job-nocache', $state->job_id);
        $this->assertNotNull($state->finished_at);
        $this->assertSame($room->id, (int) $class->fresh()->room_id);
        $this->assertSame('optimal', SolverLog::where('job_id', 'job-nocache')->first()->status);
    }

    /** @test */
    public function comparison_flow_recovers_report_and_state_without_cache()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create(['nome' => 'A120', 'assentos' => 120]);
        $class = SchoolClass::factory()
            ->withSchoolTerm($term)
            ->withoutRoom()
            ->create(['estmtr' => 100, 'tiptur' => 'Pós Graduação']);

        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base',
            'allocations' => [],
            'solver_log_id' => null,
        ]);
        $report = ComparisonReport::create([
            'school_term_id' => $term->id,
            'base_allocation_state_id' => $baseState->id,
            'status' => 'processing',
        ]);
        $state = $this->seedState(
            $term,
            'job-comp-nocache',
            'solving',
            'comparison',
            'comparison-report:' . $report->id
        );

        Cache::flush();

        $this->withWebhookToken()->postJson('/api/webhooks/comparison-result', [
            'job_id' => 'job-comp-nocache',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
            'solve_time_seconds' => 2.5,
        ])->assertOk();

        $report->refresh();
        $state->refresh();
        $this->assertSame('completed', $report->status);
        $this->assertSame('completed', $state->status);
        $this->assertNotNull($state->finished_at);
        $this->assertNull($class->fresh()->room_id);
    }

    /** @test */
    public function repeated_key_reuses_state_and_new_execution_after_terminal_creates_new_key()
    {
        $term = SchoolTerm::factory()->create();
        [$room, $class] = $this->makeAllocatable($term);

        $calls = 0;
        Http::fake([
            'http://solver.test/api/v1/solve' => function () use (&$calls) {
                $calls++;

                return Http::response(['job_id' => 'job-' . $calls], 202);
            },
        ]);

        $sent = 0;
        DB::listen(function ($query) use (&$sent) {
            if (stripos($query->sql, 'insert') === 0 && str_contains($query->sql, 'solver_job_states')) {
                $sent++;
            }
        });

        $job = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'retry-uuid');
        $job->handle();
        $job->handle();

        $this->assertSame(1, $calls);
        $this->assertSame(1, $sent);
        $this->assertSame(1, SolverJobState::count());

        $state = SolverJobState::findByIdempotencyKey($job->idempotencyKey());
        $state->update(['status' => 'completed', 'progress' => 100, 'finished_at' => now()]);

        $next = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'next-uuid');
        $next->handle();

        $this->assertSame(2, $calls);
        $this->assertSame(2, SolverJobState::count());
        $this->assertSame('completed', $state->fresh()->status);
        $this->assertSame('solving', SolverJobState::findByIdempotencyKey($next->idempotencyKey())->status);
    }

    /** @test */
    public function simultaneous_dispatch_attempts_publish_exactly_one_solve_post()
    {
        $term = SchoolTerm::factory()->create();
        [$room, $class] = $this->makeAllocatable($term);

        $solveCalls = 0;
        Http::fake([
            'http://solver.test/health' => Http::response(['status' => 'ok'], 200),
            'http://solver.test/api/v1/solve' => function () use (&$solveCalls) {
                $solveCalls++;

                return Http::response(['job_id' => 'job-concurrent'], 202);
            },
        ]);

        $this->actingAsOperator()->patch('/rooms/distributes', ['rooms_id' => [$room->id]])->assertRedirect();
        $this->actingAsOperator()->patch('/rooms/distributes', ['rooms_id' => [$room->id]])->assertRedirect();

        $this->assertSame(1, $solveCalls);
        $this->assertSame(1, SolverJobState::where('job_type', 'distribution')->count());
    }

    /** @test */
    public function orphan_state_older_than_1120s_is_reconciled_without_blocking_semester()
    {
        $term = SchoolTerm::factory()->create();
        [$room, $class] = $this->makeAllocatable($term);

        $orphan = SolverJobState::create([
            'job_id' => 'orphan-flow',
            'idempotency_key' => 'distribution:' . $term->id . ':orphan',
            'job_type' => 'distribution',
            'school_term_id' => $term->id,
            'status' => 'solving',
            'started_at' => now()->subSeconds(1121),
        ]);

        $solveCalls = 0;
        Http::fake([
            'http://solver.test/health' => Http::response(['status' => 'ok'], 200),
            'http://solver.test/api/v1/solve' => function () use (&$solveCalls) {
                $solveCalls++;

                return Http::response(['job_id' => 'job-after-orphan'], 202);
            },
        ]);

        $this->actingAsOperator()->patch('/rooms/distributes', ['rooms_id' => [$room->id]])->assertRedirect();

        $orphan->refresh();
        $this->assertSame('timeout', $orphan->status);
        $this->assertNotNull($orphan->finished_at);
        $this->assertSame(1, $solveCalls);
        $this->assertTrue(SolverJobState::where('job_id', 'job-after-orphan')->where('status', 'solving')->exists());
    }

    /** @test */
    public function stop_and_rescue_use_durable_state_without_cache()
    {
        $term = SchoolTerm::factory()->create();
        [$room, $class] = $this->makeAllocatable($term);

        $solverLog = SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-stop-flow',
            'payload' => [],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);
        $state = $this->seedState($term, 'job-stop-flow');
        Cache::flush();

        Http::fake([
            'http://solver.test/api/v1/jobs/job-stop-flow/stop' => Http::response(['status' => 'ok'], 200),
        ]);

        $this->actingAsOperator()->post('/rooms/distribution/stop')->assertRedirect();

        $state->refresh();
        $this->assertSame('cancelled', $state->status);
        $this->assertNotNull($state->finished_at);
        $this->assertSame('cancelled', $solverLog->fresh()->status);
        $this->assertFalse(SolverJobState::query()->nonTerminal()->exists());

        $rescueState = $this->seedState($term, 'job-rescue-flow');
        $rescueLog = SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-rescue-flow',
            'payload' => [],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);

        Http::fake([
            'http://solver.test/api/v1/jobs/job-rescue-flow/result' => Http::sequence()
                ->push(['error' => 'processing'], 425)
                ->push([
                    'job_id' => 'job-rescue-flow',
                    'status' => 'optimal',
                    'allocations' => [
                        ['group_id' => $class->id, 'room_id' => $room->id],
                    ],
                    'unassigned_groups' => [],
                ], 200),
        ]);

        $this->actingAsOperator()->post('/rooms/distribution/fallback')->assertSessionHas('alert-warning');
        $this->assertSame('solving', $rescueState->fresh()->status);
        $this->assertNull($class->fresh()->room_id);

        $this->actingAsOperator()->post('/rooms/distribution/fallback')->assertSessionHas('alert-info');

        $rescueState->refresh();
        $this->assertSame('completed', $rescueState->status);
        $this->assertNotNull($rescueState->finished_at);
        $this->assertSame($room->id, (int) $class->fresh()->room_id);
        $this->assertSame('optimal', $rescueLog->fresh()->status);
    }

    /** @test */
    public function writer_and_state_transition_rollback_together_on_failure()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $state = $this->seedState($term, 'job-rollback');

        $failedOnce = false;
        DB::listen(function ($query) use (&$failedOnce) {
            if (! $failedOnce
                && stripos($query->sql, 'update') === 0
                && str_contains($query->sql, 'solver_job_states')) {
                $failedOnce = true;
                throw new \RuntimeException('simulated state update failure');
            }
        });

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-rollback',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [],
        ]);

        $response->assertStatus(500);
        $this->assertNull($class->fresh()->room_id);
        $state->refresh();
        $this->assertNotSame('completed', $state->status);
        $this->assertNotSame('partial', $state->status);
    }

    /** @test */
    public function progress_100_never_completes_and_abstract_states_follow_contract()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $classA = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $classB = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $progressState = $this->seedState($term, 'job-progress-100');
        $this->seedState($term, 'job-progress-other', 'completed');

        $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'job-progress-100',
            'progress' => 100,
            'message' => 'Finalizando',
        ])->assertOk();

        $progressState->refresh();
        $this->assertSame(100, $progressState->progress);
        $this->assertSame('solving', $progressState->status);

        $progressState->update(['status' => 'completed', 'finished_at' => now()]);

        $stoppedLog = SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-stopped-flow',
            'payload' => [],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);
        $stoppedState = $this->seedState($term, 'job-stopped-flow');

        $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-stopped-flow',
            'status' => 'stopped',
            'allocations' => [
                ['group_id' => $classA->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [$classB->id],
        ])->assertOk();

        $stoppedState->refresh();
        $this->assertSame('partial', $stoppedState->status);
        $this->assertNotNull($stoppedState->finished_at);
        $this->assertSame($room->id, (int) $classA->fresh()->room_id);
        $this->assertNull($classB->fresh()->room_id);
        $this->assertSame('stopped', $stoppedLog->fresh()->status);
        $this->assertTrue($stoppedLog->fresh()->response['partial']);

        foreach (['infeasible', 'error'] as $index => $solverStatus) {
            $jobId = 'job-fail-' . $index;
            $failState = $this->seedState($term, $jobId);
            $failLog = SolverLog::create([
                'school_term_id' => $term->id,
                'job_id' => $jobId,
                'payload' => [],
                'status' => 'solving',
                'dispatched_at' => now(),
            ]);

            $freshClass = SchoolClass::factory()->create([
                'school_term_id' => $term->id,
                'room_id' => null,
            ]);

            $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
                'job_id' => $jobId,
                'status' => $solverStatus,
                'allocations' => [
                    ['group_id' => $freshClass->id, 'room_id' => $room->id],
                ],
            ]);

            $response->assertOk();
            $this->assertNull($freshClass->fresh()->room_id);
            $this->assertSame('error', $failState->fresh()->status);
            $this->assertNotNull($failState->fresh()->finished_at);
            $this->assertSame('error', $failLog->fresh()->status);
        }

        $solveErrorState = $this->seedState($term, 'job-solve-error-flow');
        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-solve-error-flow',
            'error' => 'SolveErrorResponse',
            'allocations' => [
                ['group_id' => $classB->id, 'room_id' => $room->id],
            ],
        ]);
        $response->assertStatus(422);
        $this->assertSame('error', $solveErrorState->fresh()->status);
        $this->assertNotNull($solveErrorState->fresh()->finished_at);
        $this->assertNull($classB->fresh()->room_id);
    }

    /** @test */
    public function job_timeouts_stay_coherent_with_worker_settings()
    {
        $distribution = new ProcessRoomDistribution(1, [1]);
        $comparison = new ProcessAlgorithmComparison(1, 1, [1]);

        $this->assertSame(300, $distribution->timeout);
        $this->assertSame(780, $comparison->timeout);
    }
}
