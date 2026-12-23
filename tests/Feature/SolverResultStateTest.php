<?php

namespace Tests\Feature;

use App\Models\AllocationState;
use App\Models\ComparisonReport;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\SolverJobState;
use App\Models\SolverLog;
use App\Models\User;
use App\Services\SchoolClassAllocationWriter;
use App\Services\SolverResultService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SolverResultStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['alocacao.solver.url' => 'http://solver.test']);
        config(['alocacao.solver.api_token' => 'webhook-secret']);
        Permission::firstOrCreate(['name' => 'admin']);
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

    private function seedState(SchoolTerm $term, string $jobId, string $status = 'solving', int $progress = 0): SolverJobState
    {
        return SolverJobState::create([
            'job_id' => $jobId,
            'idempotency_key' => 'distribution:' . $term->id . ':' . $jobId,
            'job_type' => 'distribution',
            'school_term_id' => $term->id,
            'status' => $status,
            'progress' => $progress,
            'started_at' => now(),
        ]);
    }

    private function seedLog(SchoolTerm $term, string $jobId, array $payload = [], string $status = 'solving'): SolverLog
    {
        return SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => $jobId,
            'payload' => $payload,
            'status' => $status,
            'dispatched_at' => now(),
        ]);
    }

    private function createReport(SchoolTerm $term, array $overrides = []): ComparisonReport
    {
        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base de Benchmarking',
            'allocations' => [],
            'solver_log_id' => null,
        ]);

        return ComparisonReport::create(array_merge([
            'school_term_id' => $term->id,
            'base_allocation_state_id' => $baseState->id,
            'status' => 'processing',
        ], $overrides));
    }

    private function seedComparisonState(ComparisonReport $report, string $jobId, string $status = 'solving'): SolverJobState
    {
        return SolverJobState::create([
            'job_id' => $jobId,
            'idempotency_key' => 'comparison-report:' . $report->id,
            'job_type' => 'comparison',
            'school_term_id' => $report->school_term_id,
            'status' => $status,
            'progress' => 0,
            'started_at' => now(),
        ]);
    }

    /** @test */
    public function optimal_and_feasible_results_apply_allocations_and_complete()
    {
        foreach (['optimal', 'feasible'] as $status) {
            $term = SchoolTerm::factory()->create();
            $room = Room::factory()->create();
            $class = SchoolClass::factory()->create([
                'school_term_id' => $term->id,
                'room_id' => null,
            ]);

            $jobId = "job-{$status}";
            $this->seedState($term, $jobId);
            $this->seedLog($term, $jobId);
            Cache::put("allocation:{$term->id}", [
                'job_id' => $jobId,
                'status' => 'solving',
                'progress' => 10,
            ], now()->addHour());

            $response = $this->withWebhookToken()->postJson(
                route('webhooks.allocation.result', [], false),
                [
                    'job_id' => $jobId,
                    'status' => $status,
                    'allocations' => [
                        ['group_id' => $class->id, 'room_id' => $room->id],
                    ],
                    'unassigned_groups' => [],
                ]
            );

            $response->assertOk();
            $response->assertJson(['message' => 'Results applied']);

            $this->assertDatabaseHas('school_classes', [
                'id' => $class->id,
                'room_id' => $room->id,
            ]);

            $cached = Cache::get("allocation:{$term->id}");
            $this->assertEquals('completed', $cached['status']);
            $this->assertEquals(100, $cached['progress']);

            $state = SolverJobState::findByJobId($jobId);
            $this->assertEquals('completed', $state->status);
            $this->assertNotNull($state->finished_at);

            $log = SolverLog::where('job_id', $jobId)->first();
            $this->assertEquals($status, $log->status);
            $this->assertNotNull($log->responded_at);
        }
    }

    /** @test */
    public function transaction_rolls_back_allocations_when_state_update_fails()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $jobId = 'job-rollback';
        $this->seedState($term, $jobId);
        $this->seedLog($term, $jobId);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if (! $armed) {
                return;
            }

            $sql = ltrim($query->sql);
            if (stripos($sql, 'update') === 0 && stripos($sql, 'solver_job_states') !== false) {
                $armed = false;
                throw new \RuntimeException('Simulated failure between allocation write and state update');
            }
        });

        $response = $this->withWebhookToken()->postJson(
            route('webhooks.allocation.result', [], false),
            [
                'job_id' => $jobId,
                'status' => 'optimal',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
                'unassigned_groups' => [],
            ]
        );

        $response->assertStatus(500);
        $response->assertJson(['message' => 'Failed to apply results']);

        $this->assertNull($class->fresh()->room_id);

        $state = SolverJobState::findByJobId($jobId);
        $this->assertEquals('error', $state->status);
        $this->assertNotEquals('completed', $state->status);
        $this->assertNotNull($state->finished_at);

        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
    }

    /** @test */
    public function stopped_result_applies_partial_allocations_and_signals_partial_state()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $manualRoom = Room::factory()->create();

        $classA = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $classB = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $classManual = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $manualRoom->id,
        ]);

        $jobId = 'job-stopped';
        $this->seedState($term, $jobId);
        $this->seedLog($term, $jobId, [
            'groups' => [
                ['id' => $classA->id],
                ['id' => $classB->id],
                ['id' => $classManual->id],
            ],
            'rooms' => [
                ['id' => $room->id, 'available_for_auto' => true],
            ],
        ]);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        $payload = [
            'job_id' => $jobId,
            'status' => 'stopped',
            'allocations' => [
                ['group_id' => $classA->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [$classB->id, $classManual->id],
            'metrics' => ['elapsed' => 3.2],
        ];

        $response = $this->withWebhookToken()->postJson(
            route('webhooks.allocation.result', [], false),
            $payload
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Partial results applied']);

        $this->assertDatabaseHas('school_classes', [
            'id' => $classA->id,
            'room_id' => $room->id,
        ]);
        $this->assertDatabaseHas('school_classes', [
            'id' => $classB->id,
            'room_id' => null,
        ]);
        $this->assertDatabaseHas('school_classes', [
            'id' => $classManual->id,
            'room_id' => $manualRoom->id,
        ]);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('partial', $cached['status']);
        $this->assertTrue($cached['partial']);
        $this->assertNotNull($cached['finished_at']);
        $this->assertEquals(100, $cached['progress']);
        $this->assertStringContainsString('parcial', $cached['message']);
        $this->assertStringContainsString('interrompida', $cached['message']);
        $this->assertNotEquals('completed', $cached['status']);
        $this->assertNotEquals('error', $cached['status']);

        $state = SolverJobState::findByJobId($jobId);
        $this->assertEquals('partial', $state->status);
        $this->assertEquals(100, $state->progress);
        $this->assertNotNull($state->finished_at);

        $log = SolverLog::where('job_id', $jobId)->first();
        $this->assertEquals('stopped', $log->status);
        $this->assertTrue($log->response['partial']);
        $this->assertEquals($payload['allocations'], $log->response['allocations']);
        $this->assertEquals($payload['unassigned_groups'], $log->response['unassigned_groups']);
        $this->assertEquals($payload['metrics'], $log->response['metrics']);
    }

    /** @test */
    public function stopped_comparison_result_marks_report_partial_with_metrics_and_raw_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create(['nome' => 'A120', 'assentos' => 120]);
        $class = SchoolClass::factory()
            ->withSchoolTerm($term)
            ->withoutRoom()
            ->create(['estmtr' => 100, 'tiptur' => 'Pós Graduação']);

        $report = $this->createReport($term);
        $jobId = 'job-comparison-stopped';
        $this->seedComparisonState($report, $jobId);
        Cache::put("comparison:job:{$jobId}", $report->id, now()->addHours(4));

        $response = $this->withWebhookToken()->postJson(
            route('webhooks.comparison.result', [], false),
            [
                'job_id' => $jobId,
                'status' => 'stopped',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
                'unassigned_groups' => [],
                'solve_time_seconds' => 2.5,
            ]
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Comparison report partially evaluated']);

        $report->refresh();
        $this->assertEquals('partial', $report->status);
        $this->assertNotEquals('completed', $report->status);
        $this->assertNotEquals('failed', $report->status);
        $this->assertNotNull($report->solver_metrics);
        $this->assertEquals(100.0, $report->solver_metrics['allocation_rate']);
        $this->assertEquals(2.5, $report->solver_metrics['solve_time_seconds']);
        $this->assertNotNull($report->solver_raw_allocations);
        $this->assertEquals($room->id, $report->solver_raw_allocations[$class->id]);

        $this->assertNull($class->fresh()->room_id);

        $state = SolverJobState::findByJobId($jobId);
        $this->assertEquals('partial', $state->status);
        $this->assertNotNull($state->finished_at);
    }

    /** @test */
    public function infeasible_result_records_failure_without_writing_or_clearing_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $manualRoom = Room::factory()->create();

        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $manualClass = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $manualRoom->id,
        ]);

        $jobId = 'job-infeasible';
        $this->seedState($term, $jobId);
        $this->seedLog($term, $jobId);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson(
            route('webhooks.allocation.result', [], false),
            [
                'job_id' => $jobId,
                'status' => 'infeasible',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                    ['group_id' => $manualClass->id, 'room_id' => $room->id],
                ],
                'unassigned_groups' => [$manualClass->id],
            ]
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Error recorded']);
        $this->assertNotEquals('Results applied', $response->json('message'));

        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals($manualRoom->id, $manualClass->fresh()->room_id);

        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('error', SolverJobState::findByJobId($jobId)->status);
        $this->assertEquals('error', SolverLog::where('job_id', $jobId)->first()->status);
    }

    /** @test */
    public function error_result_records_failure_without_writing_or_clearing_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $manualRoom = Room::factory()->create();

        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $manualClass = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $manualRoom->id,
        ]);

        $jobId = 'job-error';
        $this->seedState($term, $jobId);
        $this->seedLog($term, $jobId);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson(
            route('webhooks.allocation.result', [], false),
            [
                'job_id' => $jobId,
                'status' => 'error',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                    ['group_id' => $manualClass->id, 'room_id' => $room->id],
                ],
                'unassigned_groups' => [$manualClass->id],
            ]
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Error recorded']);
        $this->assertNotEquals('Results applied', $response->json('message'));

        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals($manualRoom->id, $manualClass->fresh()->room_id);

        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('error', SolverJobState::findByJobId($jobId)->status);
        $this->assertEquals('error', SolverLog::where('job_id', $jobId)->first()->status);
    }

    /** @test */
    public function solve_error_response_is_rejected_without_writing_or_clearing_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $manualRoom = Room::factory()->create();

        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $manualClass = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $manualRoom->id,
        ]);

        $jobId = 'job-solve-error';
        $this->seedState($term, $jobId);
        $this->seedLog($term, $jobId);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson(
            route('webhooks.allocation.result', [], false),
            [
                'job_id' => $jobId,
                'error_code' => 'SOLVER_ERROR',
                'error_message' => 'infeasible model',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                    ['group_id' => $manualClass->id, 'room_id' => $room->id],
                ],
                'unassigned_groups' => [$manualClass->id],
            ]
        );

        $response->assertStatus(422);
        $response->assertJson(['message' => 'Invalid solver result']);
        $this->assertNotEquals('Results applied', $response->json('message'));

        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals($manualRoom->id, $manualClass->fresh()->room_id);

        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('error', SolverJobState::findByJobId($jobId)->status);
        $this->assertEquals('error', SolverLog::where('job_id', $jobId)->first()->status);
    }

    /** @test */
    public function fallback_425_keeps_job_solving_and_informs_processing_without_database_write()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $jobId = 'job-fallback-425';
        $this->seedState($term, $jobId);
        $this->seedLog($term, $jobId);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        Http::fake([
            "http://solver.test/api/v1/jobs/{$jobId}/result" => Http::response([
                'detail' => 'Job still processing',
            ], 425),
        ]);

        $response = $this->actingAsOperator()->post(route('rooms.distribution.fallback', [], false));

        $response->assertRedirect();
        $response->assertSessionHas('alert-warning', 'O solver ainda está processando este job. Tente novamente em instantes.');

        Http::assertSent(function ($request) {
            return $request->url() === 'http://solver.test/api/v1/jobs/job-fallback-425/result'
                && $request->method() === 'GET'
                && $request->hasHeader('X-Webhook-Token', 'webhook-secret')
                && $request->hasHeader('Accept', 'application/json');
        });

        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('solving', SolverJobState::findByJobId($jobId)->status);
        $this->assertEquals('solving', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('solving', SolverLog::where('job_id', $jobId)->first()->status);
    }

    /** @test */
    public function fallback_does_not_apply_infeasible_error_or_solve_error_payloads()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $flavors = [
            'error' => ['status' => 'error'],
            'infeasible' => ['status' => 'infeasible'],
            'solve-error' => ['error' => 'solver crashed'],
        ];

        $stubs = [];
        foreach ($flavors as $flavor => $overrides) {
            $jobId = "job-fallback-{$flavor}";
            $stubs["http://solver.test/api/v1/jobs/{$jobId}/result"] = Http::response(array_merge([
                'job_id' => $jobId,
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
            ], $overrides), 200);
        }
        Http::fake($stubs);

        foreach ($flavors as $flavor => $overrides) {
            $jobId = "job-fallback-{$flavor}";
            $this->seedState($term, $jobId);
            $this->seedLog($term, $jobId);
            Cache::put("allocation:{$term->id}", [
                'job_id' => $jobId,
                'status' => 'solving',
            ], now()->addHour());

            $response = $this->actingAsOperator()->post(route('rooms.distribution.fallback', [], false));

            $response->assertRedirect();
            $response->assertSessionHas('alert-danger');

            $this->assertNull($class->fresh()->room_id);
            $this->assertEquals('error', SolverJobState::findByJobId($jobId)->status);
            $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
            $this->assertEquals('error', SolverLog::where('job_id', $jobId)->first()->status);
        }

        Http::assertSentCount(count($flavors));
        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->hasHeader('X-Webhook-Token', 'webhook-secret')
                && $request->hasHeader('Accept', 'application/json');
        });
    }

    /** @test */
    public function progress_100_does_not_complete_job()
    {
        $term = SchoolTerm::factory()->create();
        $jobId = 'job-progress-100';

        $this->seedState($term, $jobId, 'solving', 40);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
            'progress' => 40,
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson(
            route('webhooks.allocation.progress', [], false),
            [
                'job_id' => $jobId,
                'progress' => 100,
                'message' => 'Finalizando...',
            ]
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Progress updated']);

        $state = SolverJobState::findByJobId($jobId);
        $this->assertEquals('solving', $state->status);
        $this->assertEquals(100, $state->progress);
        $this->assertNull($state->finished_at);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('solving', $cached['status']);
        $this->assertEquals(100, $cached['progress']);
        $this->assertNotEquals('completed', $cached['status']);
    }

    /** @test */
    public function terminal_states_ignore_late_result_and_progress_without_reapplication()
    {
        foreach (['completed', 'partial', 'error', 'cancelled', 'timeout'] as $terminalStatus) {
            $term = SchoolTerm::factory()->create();
            $room = Room::factory()->create();
            $class = SchoolClass::factory()->create([
                'school_term_id' => $term->id,
                'room_id' => null,
            ]);

            $jobId = "job-terminal-{$terminalStatus}";
            $initialProgress = $terminalStatus === 'cancelled' ? 50 : 100;

            $this->seedState($term, $jobId, $terminalStatus, $initialProgress);
            Cache::put("allocation:{$term->id}", [
                'job_id' => $jobId,
                'status' => $terminalStatus,
                'progress' => $initialProgress,
            ], now()->addHour());

            $resultResponse = $this->withWebhookToken()->postJson(
                route('webhooks.allocation.result', [], false),
                [
                    'job_id' => $jobId,
                    'status' => 'optimal',
                    'allocations' => [
                        ['group_id' => $class->id, 'room_id' => $room->id],
                    ],
                ]
            );

            $resultResponse->assertOk();
            $this->assertStringContainsString('Ignored.', $resultResponse->json('message'));
            $this->assertNotEquals('Results applied', $resultResponse->json('message'));
            $this->assertNull($class->fresh()->room_id);

            $progressResponse = $this->withWebhookToken()->postJson(
                route('webhooks.allocation.progress', [], false),
                [
                    'job_id' => $jobId,
                    'progress' => 100,
                ]
            );

            $progressResponse->assertOk();
            $progressResponse->assertJson(['message' => 'Ignored. Stale progress.']);

            $state = SolverJobState::findByJobId($jobId);
            $this->assertEquals($terminalStatus, $state->status);
            $this->assertEquals($initialProgress, $state->progress);

            $cached = Cache::get("allocation:{$term->id}");
            $this->assertEquals($terminalStatus, $cached['status']);
            $this->assertEquals($initialProgress, $cached['progress']);
        }
    }

    /** @test */
    public function invalid_status_payload_is_rejected_without_allocation_write()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $jobId = 'job-invalid-status';
        $this->seedState($term, $jobId);
        $this->seedLog($term, $jobId);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson(
            route('webhooks.allocation.result', [], false),
            [
                'job_id' => $jobId,
                'status' => 'success',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
            ]
        );

        $response->assertStatus(422);
        $response->assertJson(['message' => 'Invalid solver result']);
        $this->assertNotEquals('Results applied', $response->json('message'));

        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
        $this->assertNotEquals('completed', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('error', SolverJobState::findByJobId($jobId)->status);
    }

    /** @test */
    public function divergent_group_room_and_dispatch_ids_reject_entire_payload()
    {
        $term = SchoolTerm::factory()->create();
        $otherTerm = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $otherRoom = Room::factory()->create();

        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $classOutsideDispatch = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $foreignClass = SchoolClass::factory()->create([
            'school_term_id' => $otherTerm->id,
            'room_id' => null,
        ]);

        $jobId = 'job-divergent-ids';
        $this->seedState($term, $jobId);
        $this->seedLog($term, $jobId, [
            'groups' => [
                ['id' => $class->id],
            ],
            'rooms' => [
                ['id' => $room->id, 'available_for_auto' => true],
            ],
        ]);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        $attempts = [
            ['group_id' => $foreignClass->id, 'room_id' => $room->id],
            ['group_id' => $classOutsideDispatch->id, 'room_id' => $room->id],
            ['group_id' => $class->id, 'room_id' => 999999],
            ['group_id' => $class->id, 'room_id' => $otherRoom->id],
        ];

        foreach ($attempts as $attempt) {
            $response = $this->withWebhookToken()->postJson(
                route('webhooks.allocation.result', [], false),
                [
                    'job_id' => $jobId,
                    'status' => 'optimal',
                    'allocations' => [$attempt],
                ]
            );

            $response->assertStatus(422);
            $response->assertJson(['message' => 'Rejected. Invalid solver result.']);
        }

        $this->assertNull($class->fresh()->room_id);
        $this->assertNull($classOutsideDispatch->fresh()->room_id);
        $this->assertNull($foreignClass->fresh()->room_id);

        $this->assertEquals('solving', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('solving', SolverJobState::findByJobId($jobId)->status);
    }

    /** @test */
    public function fallback_rejects_payload_job_id_diverging_from_active_dispatch()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $jobId = 'job-active';
        $this->seedState($term, $jobId);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'solving',
        ], now()->addHour());

        Http::fake([
            "http://solver.test/api/v1/jobs/{$jobId}/result" => Http::response([
                'job_id' => 'job-other',
                'status' => 'optimal',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
            ], 200),
        ]);

        $response = $this->actingAsOperator()->post(route('rooms.distribution.fallback', [], false));

        $response->assertRedirect();
        $response->assertSessionHas('alert-danger');

        Http::assertSent(function ($request) {
            return $request->method() === 'GET'
                && $request->hasHeader('X-Webhook-Token', 'webhook-secret');
        });

        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('solving', SolverJobState::findByJobId($jobId)->status);
        $this->assertEquals('solving', Cache::get("allocation:{$term->id}")['status']);
    }

    /** @test */
    public function fallback_blocks_reapplication_after_terminal_state_without_http_call()
    {
        $term = SchoolTerm::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $jobId = 'job-fallback-terminal';
        $this->seedState($term, $jobId, 'partial', 100);
        Cache::put("allocation:{$term->id}", [
            'job_id' => $jobId,
            'status' => 'partial',
            'partial' => true,
            'progress' => 100,
        ], now()->addHour());

        Http::fake();

        $response = $this->actingAsOperator()->post(route('rooms.distribution.fallback', [], false));

        $response->assertRedirect();
        $response->assertSessionHas('alert-info');

        Http::assertNothingSent();

        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('partial', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('partial', SolverJobState::findByJobId($jobId)->status);
    }

    /** @test */
    public function solver_result_service_classifies_states_and_rejects_divergent_payloads()
    {
        $term = SchoolTerm::factory()->create();
        $otherTerm = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $otherRoom = Room::factory()->create();

        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $foreignClass = SchoolClass::factory()->create([
            'school_term_id' => $otherTerm->id,
            'room_id' => null,
        ]);

        $dispatchPayload = [
            'groups' => [
                ['id' => $class->id],
            ],
            'rooms' => [
                ['id' => $room->id, 'available_for_auto' => true],
            ],
        ];

        $baseContext = [
            'school_term_id' => $term->id,
            'active_job_id' => 'job-service',
            'active_status' => 'solving',
            'apply' => false,
            'dispatch_payload' => $dispatchPayload,
        ];

        foreach (['optimal', 'feasible'] as $status) {
            $result = SolverResultService::applyResult([
                'job_id' => 'job-service',
                'status' => $status,
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
                'unassigned_groups' => [],
            ], $baseContext);

            $this->assertEquals('completed', $result['outcome']);
            $this->assertFalse($result['partial']);
            $this->assertEquals($status, $result['solver_status']);
            $this->assertEquals(
                [['group_id' => $class->id, 'room_id' => $room->id]],
                $result['assignments']
            );
        }

        $partial = SolverResultService::applyResult([
            'job_id' => 'job-service',
            'status' => 'stopped',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [],
        ], $baseContext);
        $this->assertEquals('partial', $partial['outcome']);
        $this->assertTrue($partial['partial']);

        foreach (['infeasible', 'error'] as $status) {
            $failed = SolverResultService::applyResult([
                'job_id' => 'job-service',
                'status' => $status,
                'allocations' => [],
            ], $baseContext);

            $this->assertEquals('failed', $failed['outcome']);
            $this->assertEquals($status, $failed['reason']);
        }

        $solveError = SolverResultService::applyResult([
            'job_id' => 'job-service',
            'status' => 'optimal',
            'error' => 'solver crashed',
            'allocations' => [],
        ], $baseContext);
        $this->assertEquals('failed', $solveError['outcome']);
        $this->assertEquals('solve_error_response', $solveError['reason']);

        $invalidStatus = SolverResultService::applyResult([
            'job_id' => 'job-service',
            'status' => 'success',
            'allocations' => [],
        ], $baseContext);
        $this->assertEquals('failed', $invalidStatus['outcome']);
        $this->assertEquals('invalid_status', $invalidStatus['reason']);

        $jobMismatch = SolverResultService::applyResult([
            'job_id' => 'job-other',
            'status' => 'optimal',
            'allocations' => [],
        ], $baseContext);
        $this->assertEquals('rejected', $jobMismatch['outcome']);
        $this->assertEquals('job_id_mismatch', $jobMismatch['reason']);

        $foreignGroup = SolverResultService::applyResult([
            'job_id' => 'job-service',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $foreignClass->id, 'room_id' => $room->id],
            ],
        ], $baseContext);
        $this->assertEquals('rejected', $foreignGroup['outcome']);
        $this->assertEquals('group_not_in_school_term', $foreignGroup['reason']);

        $roomOutsideDispatch = SolverResultService::applyResult([
            'job_id' => 'job-service',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $otherRoom->id],
            ],
        ], $baseContext);
        $this->assertEquals('rejected', $roomOutsideDispatch['outcome']);
        $this->assertEquals('room_not_in_dispatch', $roomOutsideDispatch['reason']);

        $terminal = SolverResultService::applyResult([
            'job_id' => 'job-service',
            'status' => 'optimal',
            'allocations' => [],
        ], array_merge($baseContext, ['active_status' => 'completed']));
        $this->assertEquals('ignored', $terminal['outcome']);
        $this->assertEquals('terminal', $terminal['reason']);

        $cancelled = SolverResultService::applyResult([
            'job_id' => 'job-service',
            'status' => 'optimal',
            'allocations' => [],
        ], array_merge($baseContext, ['active_status' => 'cancelled']));
        $this->assertEquals('ignored', $cancelled['outcome']);
        $this->assertEquals('cancelled', $cancelled['reason']);
    }

    /** @test */
    public function school_class_allocation_writer_applies_and_preserves_manual_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $solverRoom = Room::factory()->create();
        $manualRoom = Room::factory()->create();

        $autoClass = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $unassignedClass = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);
        $manualClass = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $manualRoom->id,
        ]);

        $counts = SchoolClassAllocationWriter::apply(
            [
                ['group_id' => $autoClass->id, 'room_id' => $solverRoom->id],
            ],
            [$unassignedClass->id, $manualClass->id]
        );

        $this->assertSame(['auto' => 1, 'manual' => 1, 'unassigned' => 1], $counts);
        $this->assertDatabaseHas('school_classes', [
            'id' => $autoClass->id,
            'room_id' => $solverRoom->id,
        ]);
        $this->assertDatabaseHas('school_classes', [
            'id' => $unassignedClass->id,
            'room_id' => null,
        ]);
        $this->assertDatabaseHas('school_classes', [
            'id' => $manualClass->id,
            'room_id' => $manualRoom->id,
        ]);
    }
}
