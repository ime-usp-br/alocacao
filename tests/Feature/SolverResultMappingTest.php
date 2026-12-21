<?php

namespace Tests\Feature;

use App\Models\AllocationState;
use App\Models\ComparisonReport;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\SolverLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SolverResultMappingTest extends TestCase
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

    /** @test */
    public function optimal_result_applies_allocations_and_completes()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-optimal',
            'status' => 'solving',
            'progress' => 10,
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-optimal',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Results applied']);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'room_id' => $room->id]);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('completed', $cached['status']);
        $this->assertEquals(100, $cached['progress']);
    }

    /** @test */
    public function feasible_result_applies_allocations_and_completes()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-feasible',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-feasible',
            'status' => 'feasible',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Results applied']);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'room_id' => $room->id]);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('completed', $cached['status']);
    }

    /** @test */
    public function infeasible_result_records_failure_without_writing_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $manualRoom = Room::factory()->create();
        $otherRoom = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $manualRoom->id,
        ]);

        SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-infeasible',
            'payload' => [],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-infeasible',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-infeasible',
            'status' => 'infeasible',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $otherRoom->id],
            ],
            'unassigned_groups' => [$class->id],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Error recorded']);

        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'room_id' => $manualRoom->id]);
        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('error', SolverLog::where('job_id', 'job-infeasible')->first()->status);
    }

    /** @test */
    public function error_result_records_failure_without_writing_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-error',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-error',
            'status' => 'error',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Error recorded']);
        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
    }

    /** @test */
    public function solve_error_response_is_rejected_without_writing_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-solve-error',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-solve-error',
            'error_code' => 'SOLVER_ERROR',
            'error_message' => 'infeasible model',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
        ]);

        $response->assertStatus(422);
        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
    }

    /** @test */
    public function stopped_result_applies_partial_allocations_and_signals_partial_state()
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

        SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-stopped',
            'payload' => [
                'groups' => [
                    ['id' => $classA->id],
                    ['id' => $classB->id],
                ],
                'rooms' => [
                    ['id' => $room->id, 'available_for_auto' => true],
                ],
            ],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-stopped',
            'status' => 'solving',
        ], now()->addHour());

        $payload = [
            'job_id' => 'job-stopped',
            'status' => 'stopped',
            'allocations' => [
                ['group_id' => $classA->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [$classB->id],
        ];

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', $payload);

        $response->assertOk();
        $response->assertJson(['message' => 'Partial results applied']);

        $this->assertDatabaseHas('school_classes', ['id' => $classA->id, 'room_id' => $room->id]);
        $this->assertDatabaseHas('school_classes', ['id' => $classB->id, 'room_id' => null]);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('partial', $cached['status']);
        $this->assertTrue($cached['partial']);
        $this->assertNotNull($cached['finished_at']);
        $this->assertStringContainsString('parcial', $cached['message']);
        $this->assertStringContainsString('interrompida', $cached['message']);
        $this->assertNotEquals('completed', $cached['status']);

        $log = SolverLog::where('job_id', 'job-stopped')->first();
        $this->assertEquals('stopped', $log->status);
        $this->assertTrue($log->response['partial']);
        $this->assertEquals('job-stopped', $log->response['job_id']);
        $this->assertEquals('stopped', $log->response['status']);
        $this->assertEquals($payload['allocations'], $log->response['allocations']);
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
        Cache::put("comparison:job:job-comp-stopped", $report->id, now()->addHours(4));

        $response = $this->withWebhookToken()->postJson('/api/webhooks/comparison-result', [
            'job_id' => 'job-comp-stopped',
            'status' => 'stopped',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Comparison report partially evaluated']);

        $report->refresh();
        $this->assertEquals('partial', $report->status);
        $this->assertNotNull($report->solver_metrics);
        $this->assertArrayHasKey('allocation_rate', $report->solver_metrics);
        $this->assertNotNull($report->solver_raw_allocations);
        $this->assertEquals($room->id, $report->solver_raw_allocations[$class->id]);

        // Producao nao pode ser mutada pela comparacao.
        $this->assertNull($class->fresh()->room_id);
    }

    /** @test */
    public function comparison_infeasible_and_error_results_fail_without_solver_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()
            ->withSchoolTerm($term)
            ->withoutRoom()
            ->create(['estmtr' => 100, 'tiptur' => 'Pós Graduação']);

        $infeasibleReport = $this->createReport($term);
        Cache::put("comparison:job:job-comp-infeasible", $infeasibleReport->id, now()->addHours(4));

        $response = $this->withWebhookToken()->postJson('/api/webhooks/comparison-result', [
            'job_id' => 'job-comp-infeasible',
            'status' => 'infeasible',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Comparison marked as failed']);
        $this->assertEquals('failed', $infeasibleReport->fresh()->status);
        $this->assertNull($infeasibleReport->fresh()->solver_metrics);
        $this->assertNull($infeasibleReport->fresh()->solver_raw_allocations);
        $this->assertNull($class->fresh()->room_id);

        $errorReport = $this->createReport($term);
        Cache::put("comparison:job:job-comp-error", $errorReport->id, now()->addHours(4));

        $response = $this->withWebhookToken()->postJson('/api/webhooks/comparison-result', [
            'job_id' => 'job-comp-error',
            'status' => 'error',
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Comparison marked as failed']);
        $this->assertEquals('failed', $errorReport->fresh()->status);
        $this->assertNull($errorReport->fresh()->solver_metrics);
    }

    /** @test */
    public function comparison_solve_error_response_is_rejected_without_allocating()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()
            ->withSchoolTerm($term)
            ->withoutRoom()
            ->create(['estmtr' => 100, 'tiptur' => 'Pós Graduação']);

        $report = $this->createReport($term);
        Cache::put("comparison:job:job-comp-solve-error", $report->id, now()->addHours(4));

        $response = $this->withWebhookToken()->postJson('/api/webhooks/comparison-result', [
            'job_id' => 'job-comp-solve-error',
            'error' => 'solver failed',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
        ]);

        $response->assertStatus(422);
        $this->assertEquals('failed', $report->fresh()->status);
        $this->assertNull($class->fresh()->room_id);
    }

    /** @test */
    public function fallback_treats_425_as_processing_without_writing_database()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-425',
            'payload' => [],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-425',
            'status' => 'solving',
        ], now()->addHour());

        Http::fake([
            'http://solver.test/api/v1/jobs/job-425/result' => Http::response(['error' => 'still processing'], 425),
        ]);

        $response = $this->actingAsOperator()->post('/rooms/distribution/fallback');

        $response->assertRedirect();
        $response->assertSessionHas('alert-warning');

        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('solving', Cache::get("allocation:{$term->id}")['status']);
        $this->assertEquals('solving', SolverLog::where('job_id', 'job-425')->first()->status);
    }

    /** @test */
    public function fallback_does_not_apply_error_payloads_as_success()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-fallback-error',
            'status' => 'solving',
        ], now()->addHour());

        Http::fake([
            'http://solver.test/api/v1/jobs/job-fallback-error/result' => Http::response([
                'job_id' => 'job-fallback-error',
                'status' => 'infeasible',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
            ], 200),
        ]);

        $response = $this->actingAsOperator()->post('/rooms/distribution/fallback');

        $response->assertRedirect();
        $response->assertSessionHas('alert-danger');
        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
    }

    /** @test */
    public function fallback_rejects_solve_error_response_without_writing_database()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-fallback-solve-error',
            'status' => 'solving',
        ], now()->addHour());

        Http::fake([
            'http://solver.test/api/v1/jobs/job-fallback-solve-error/result' => Http::response([
                'job_id' => 'job-fallback-solve-error',
                'error' => 'solver crashed',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
            ], 200),
        ]);

        $response = $this->actingAsOperator()->post('/rooms/distribution/fallback');

        $response->assertRedirect();
        $response->assertSessionHas('alert-danger');
        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('error', Cache::get("allocation:{$term->id}")['status']);
    }

    /** @test */
    public function fallback_applies_partial_stopped_result_and_signals_partial()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-fallback-stopped',
            'payload' => [],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-fallback-stopped',
            'status' => 'solving',
        ], now()->addHour());

        Http::fake([
            'http://solver.test/api/v1/jobs/job-fallback-stopped/result' => Http::response([
                'job_id' => 'job-fallback-stopped',
                'status' => 'stopped',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
                'unassigned_groups' => [],
            ], 200),
        ]);

        $response = $this->actingAsOperator()->post('/rooms/distribution/fallback');

        $response->assertRedirect();
        $response->assertSessionHas('alert-warning');
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'room_id' => $room->id]);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('partial', $cached['status']);
        $this->assertTrue($cached['partial']);
        $this->assertNotNull($cached['finished_at']);

        $log = SolverLog::where('job_id', 'job-fallback-stopped')->first();
        $this->assertEquals('stopped', $log->status);
        $this->assertTrue($log->response['partial']);
    }

    /** @test */
    public function progress_100_does_not_complete_job()
    {
        $term = SchoolTerm::factory()->create();
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-progress-100',
            'status' => 'solving',
            'progress' => 40,
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'job-progress-100',
            'progress' => 100,
            'message' => 'Finalizando...',
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Progress updated']);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals(100, $cached['progress']);
        $this->assertEquals('solving', $cached['status']);
        $this->assertNotEquals('completed', $cached['status']);
    }

    /** @test */
    public function terminal_states_block_reapplication_and_progress_updates()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        foreach (['completed', 'partial', 'error', 'cancelled', 'timeout'] as $index => $terminalStatus) {
            $jobId = "job-terminal-{$index}";

            Cache::put("allocation:{$term->id}", [
                'job_id' => $jobId,
                'status' => $terminalStatus,
                'progress' => in_array($terminalStatus, ['completed', 'partial', 'error', 'timeout'], true) ? 100 : 50,
            ], now()->addHour());

            $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
                'job_id' => $jobId,
                'status' => 'optimal',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
            ]);

            $response->assertOk();
            $this->assertNotEquals('Results applied', $response->json('message'));
            $this->assertNull($class->fresh()->room_id);

            $progressResponse = $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
                'job_id' => $jobId,
                'progress' => 100,
            ]);

            $progressResponse->assertOk();
            $progressResponse->assertJson(['message' => 'Ignored. Stale progress.']);
        }
    }

    /** @test */
    public function comparison_terminal_partial_report_ignores_reapplication()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()
            ->withSchoolTerm($term)
            ->withoutRoom()
            ->create(['estmtr' => 100, 'tiptur' => 'Pós Graduação']);

        $report = $this->createReport($term, [
            'status' => 'partial',
            'solver_metrics' => ['allocation_rate' => 25.0],
            'solver_raw_allocations' => [$class->id => $room->id],
        ]);

        Cache::put("comparison:job:job-comp-terminal", $report->id, now()->addHours(4));

        $response = $this->withWebhookToken()->postJson('/api/webhooks/comparison-result', [
            'job_id' => 'job-comp-terminal',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Ignored. Report already finished.']);
        $this->assertEquals('partial', $report->fresh()->status);
        $this->assertEquals(['allocation_rate' => 25.0], $report->fresh()->solver_metrics);
    }

    /** @test */
    public function fallback_blocks_reapplication_after_terminal_state_without_http_call()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-fallback-terminal',
            'status' => 'partial',
            'partial' => true,
            'progress' => 100,
        ], now()->addHour());

        Http::fake();

        $response = $this->actingAsOperator()->post('/rooms/distribution/fallback');

        $response->assertRedirect();
        $response->assertSessionHas('alert-info');
        Http::assertNothingSent();
        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('partial', Cache::get("allocation:{$term->id}")['status']);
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
        $foreignClass = SchoolClass::factory()->create([
            'school_term_id' => $otherTerm->id,
            'room_id' => null,
        ]);

        SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-dispatch',
            'payload' => [
                'groups' => [
                    ['id' => $class->id],
                ],
                'rooms' => [
                    ['id' => $room->id, 'available_for_auto' => true],
                ],
            ],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-dispatch',
            'status' => 'solving',
        ], now()->addHour());

        // Turma de outro semestre.
        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-dispatch',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $foreignClass->id, 'room_id' => $room->id],
            ],
        ]);
        $response->assertStatus(422);
        $this->assertNull($foreignClass->fresh()->room_id);

        // Sala fora do dispatch.
        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-dispatch',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $otherRoom->id],
            ],
        ]);
        $response->assertStatus(422);
        $this->assertNull($class->fresh()->room_id);

        // Sala inexistente.
        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-dispatch',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => 999999],
            ],
        ]);
        $response->assertStatus(422);
        $this->assertNull($class->fresh()->room_id);

        // Estado permanece ativo (nenhuma escrita de alocacao).
        $this->assertEquals('solving', Cache::get("allocation:{$term->id}")['status']);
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

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-active',
            'status' => 'solving',
        ], now()->addHour());

        Http::fake([
            'http://solver.test/api/v1/jobs/job-active/result' => Http::response([
                'job_id' => 'job-other',
                'status' => 'optimal',
                'allocations' => [
                    ['group_id' => $class->id, 'room_id' => $room->id],
                ],
            ], 200),
        ]);

        $response = $this->actingAsOperator()->post('/rooms/distribution/fallback');

        $response->assertRedirect();
        $response->assertSessionHas('alert-danger');
        $this->assertNull($class->fresh()->room_id);
        $this->assertEquals('solving', Cache::get("allocation:{$term->id}")['status']);
    }
}
