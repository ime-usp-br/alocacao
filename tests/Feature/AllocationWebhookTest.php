<?php

namespace Tests\Feature;

use App\Models\ClassSchedule;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\SolverJobState;
use App\Models\Room;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AllocationWebhookTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['alocacao.solver.api_token' => 'webhook-secret']);
    }

    private function withWebhookToken(): self
    {
        return $this->withHeader('X-Webhook-Token', 'webhook-secret');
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

    /** @test */
    public function progress_webhook_updates_cache()
    {
        $term = SchoolTerm::factory()->create();
        $this->seedState($term, 'job-123', 'solving', 0);
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-123',
            'status' => 'solving',
            'progress' => 0,
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'job-123',
            'progress' => 45,
            'message' => 'Otimizando...',
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Progress updated']);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals(45, $cached['progress']);
        $this->assertEquals('Otimizando...', $cached['message']);
    }

    /** @test */
    public function progress_webhook_rejects_invalid_token()
    {
        $payload = [
            'job_id' => 'job-123',
            'progress' => 50,
        ];

        $this->postJson('/api/webhooks/allocation-progress', $payload)
            ->assertUnauthorized();

        $this->withHeader('X-Webhook-Token', 'wrong')
            ->postJson('/api/webhooks/allocation-progress', $payload)
            ->assertUnauthorized();

        config(['alocacao.solver.api_token' => '']);
        $this->withHeader('X-Webhook-Token', 'webhook-secret')
            ->postJson('/api/webhooks/allocation-progress', $payload)
            ->assertUnauthorized();
    }

    /** @test */
    public function result_webhook_rejects_invalid_token()
    {
        $payload = [
            'job_id' => 'job-456',
            'status' => 'optimal',
            'allocations' => [],
        ];

        $this->postJson('/api/webhooks/allocation-result', $payload)
            ->assertUnauthorized();

        $this->withHeader('X-Webhook-Token', 'wrong')
            ->postJson('/api/webhooks/allocation-result', $payload)
            ->assertUnauthorized();

        config(['alocacao.solver.api_token' => '']);
        $this->withHeader('X-Webhook-Token', 'webhook-secret')
            ->postJson('/api/webhooks/allocation-result', $payload)
            ->assertUnauthorized();

        config(['alocacao.solver.api_token' => 'webhook-secret']);
        $this->withWebhookToken()
            ->postJson('/api/webhooks/allocation-result', $payload)
            ->assertNotFound();
    }

    /** @test */
    public function progress_webhook_returns_404_for_unknown_job()
    {
        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'unknown-job',
            'progress' => 50,
        ]);

        $response->assertNotFound();
    }

    /** @test */
    public function progress_webhook_ignores_stale_lower_progress()
    {
        $term = SchoolTerm::factory()->create();
        $this->seedState($term, 'job-123', 'solving', 70);
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-123',
            'status' => 'solving',
            'progress' => 70,
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'job-123',
            'progress' => 15,
            'message' => 'Passo 1...',
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Ignored. Stale progress.']);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals(70, $cached['progress']);
    }

    /** @test */
    public function progress_webhook_ignores_obsolete_jobs()
    {
        $term = SchoolTerm::factory()->create();
        $this->seedState($term, 'old-job', 'completed', 100);
        $this->seedState($term, 'new-job', 'solving', 50);
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'new-job',
            'status' => 'solving',
            'progress' => 50,
        ], now()->addHour());

        // Simulate stale secondary index mapping old job to the same term
        Cache::put("allocation:job:old-job", $term->id, now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'old-job',
            'progress' => 80,
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Ignored. Obsolete job.']);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals(50, $cached['progress']);
    }

    /** @test */
    public function progress_webhook_ignores_progress_after_terminal_status()
    {
        $term = SchoolTerm::factory()->create();
        $this->seedState($term, 'job-123', 'completed', 100);
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-123',
            'status' => 'completed',
            'progress' => 100,
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'job-123',
            'progress' => 85,
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Ignored. Stale progress.']);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals(100, $cached['progress']);
    }

    /** @test */
    public function progress_webhook_ignores_progress_for_cancelled_jobs()
    {
        $term = SchoolTerm::factory()->create();
        $this->seedState($term, 'job-cancel', 'cancelled', 50);
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-cancel',
            'status' => 'cancelled',
            'progress' => 50,
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-progress', [
            'job_id' => 'job-cancel',
            'progress' => 80,
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Ignored. Stale progress.']);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals(50, $cached['progress']);
    }

    /** @test */
    public function result_webhook_applies_assignments_atomically()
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

        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-456',
            'status' => 'solving',
            'progress' => 99,
        ], now()->addHour());

        $this->seedState($term, 'job-456', 'solving', 99);
        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-456',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $classA->id, 'room_id' => $room->id],
                ['group_id' => $classB->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [],
            'suggestions' => [],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Results applied']);

        $this->assertDatabaseHas('school_classes', [
            'id' => $classA->id,
            'room_id' => $room->id,
        ]);
        $this->assertDatabaseHas('school_classes', [
            'id' => $classB->id,
            'room_id' => $room->id,
        ]);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('completed', $cached['status']);
        $this->assertEquals(100, $cached['progress']);
    }

    /** @test */
    public function result_webhook_clears_unassigned_groups()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        $classA = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $room->id,
        ]);
        $classB = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $this->seedState($term, 'job-789');
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-789',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-789',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $classA->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [$classB->id],
            'suggestions' => [],
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('school_classes', [
            'id' => $classA->id,
            'room_id' => $room->id,
        ]);
        $this->assertDatabaseHas('school_classes', [
            'id' => $classB->id,
            'room_id' => null,
        ]);
    }

    /** @test */
    public function result_webhook_preserves_manual_allocations_in_unassigned_groups_even_for_rooms_outside_distribution_list()
    {
        $term = SchoolTerm::factory()->create();
        $manualRoom = Room::factory()->create();

        $manualClass = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $manualRoom->id,
        ]);

        $this->seedState($term, 'job-manual-outside');
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-manual-outside',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-manual-outside',
            'status' => 'optimal',
            'allocations' => [],
            'unassigned_groups' => [$manualClass->id],
            'suggestions' => [],
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('school_classes', [
            'id' => $manualClass->id,
            'room_id' => $manualRoom->id,
        ]);
    }

    /** @test */
    public function result_webhook_ignores_obsolete_jobs()
    {
        $term = SchoolTerm::factory()->create();

        $this->seedState($term, 'old-job', 'completed', 100);
        $this->seedState($term, 'new-job', 'solving');
        // Old index still points to this term, but the active cache was overwritten
        Cache::put("allocation:job:old-job", $term->id, now()->addHour());
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'new-job',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'old-job',
            'status' => 'optimal',
            'allocations' => [],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Ignored. Obsolete job.']);
    }

    /** @test */
    public function result_webhook_ignores_cancelled_jobs()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $this->seedState($term, 'cancel-job', 'cancelled', 100);
        Cache::put("allocation:job:cancel-job", $term->id, now()->addHour());
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'cancel-job',
            'status' => 'cancelled',
            'progress' => 100,
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'cancel-job',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Ignored. Job was cancelled.']);

        // Ensure no allocation was applied
        $this->assertNull($class->fresh()->room_id);
    }

    /** @test */
    public function result_webhook_stores_suggestions_in_cache()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create(['nome' => 'B01']);
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
            'tiptur' => 'Graduação',
            'codtur' => '0123T14',
        ]);
        $schedule = ClassSchedule::factory()->seg()->morning()->create();

        \App\Models\SolverLog::create([
            'school_term_id' => $term->id,
            'job_id' => 'job-sugg',
            'payload' => [
                'timeslots' => [
                    ['id' => 0, 'label' => 'seg_0800_1000'],
                ],
            ],
            'status' => 'solving',
            'dispatched_at' => now(),
        ]);

        $this->seedState($term, 'job-sugg');
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-sugg',
            'status' => 'solving',
        ], now()->addHour());

        $suggestions = [
            ['group_id' => $class->id, 'timeslot_id' => 0, 'suggested_room_id' => $room->id],
        ];

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-sugg',
            'status' => 'optimal',
            'allocations' => [],
            'unassigned_groups' => [],
            'suggestions' => $suggestions,
        ]);

        $response->assertOk();

        $cachedSuggestions = Cache::get("allocation_suggestions:{$term->id}");
        $this->assertEquals($suggestions, $cachedSuggestions['raw']);
        $this->assertContains('Turma T.14 - Seg: B01', $cachedSuggestions['formatted']);
    }

    /** @test */
    public function result_webhook_handles_error_status()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $this->seedState($term, 'job-err');
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-err',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-err',
            'status' => 'error',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Error recorded']);
        $this->assertNotEquals('Results applied', $response->json('message'));

        $this->assertNull($class->fresh()->room_id);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('error', $cached['status']);
        $this->assertNotEquals('completed', $cached['status']);

        $state = SolverJobState::findByJobId('job-err');
        $this->assertEquals('error', $state->status);
        $this->assertNotNull($state->finished_at);
    }

    /** @test */
    public function result_webhook_handles_infeasible_status_without_applying_allocations()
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

        $this->seedState($term, 'job-infeasible');
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-infeasible',
            'status' => 'solving',
        ], now()->addHour());

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', [
            'job_id' => 'job-infeasible',
            'status' => 'infeasible',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
                ['group_id' => $manualClass->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [$manualClass->id],
        ]);

        $response->assertOk();
        $response->assertJson(['message' => 'Error recorded']);
        $this->assertNotEquals('Results applied', $response->json('message'));

        $this->assertNull($class->fresh()->room_id);
        $this->assertDatabaseHas('school_classes', [
            'id' => $manualClass->id,
            'room_id' => $manualRoom->id,
        ]);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('error', $cached['status']);
        $this->assertEquals('error', SolverJobState::findByJobId('job-infeasible')->status);
    }

    /** @test */
    public function result_webhook_applies_partial_allocations_on_stopped_status()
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

        \App\Models\SolverLog::create([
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

        $this->seedState($term, 'job-stopped');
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
            'metrics' => ['elapsed' => 1.5],
        ];

        $response = $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', $payload);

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

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('partial', $cached['status']);
        $this->assertTrue($cached['partial']);
        $this->assertNotNull($cached['finished_at']);
        $this->assertStringContainsString('parcial', $cached['message']);
        $this->assertStringContainsString('interrompida', $cached['message']);
        $this->assertNotEquals('completed', $cached['status']);

        $state = SolverJobState::findByJobId('job-stopped');
        $this->assertEquals('partial', $state->status);
        $this->assertNotNull($state->finished_at);

        $log = \App\Models\SolverLog::where('job_id', 'job-stopped')->first();
        $this->assertEquals('stopped', $log->status);
        $this->assertTrue($log->response['partial']);
        $this->assertEquals($payload['allocations'], $log->response['allocations']);
        $this->assertEquals(['elapsed' => 1.5], $log->response['metrics']);
    }

    /** @test */
    public function result_webhook_rejects_solve_error_response_without_applying_allocations()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $this->seedState($term, 'job-solve-error');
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
        $response->assertJson(['message' => 'Invalid solver result']);

        $this->assertNull($class->fresh()->room_id);

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertEquals('error', $cached['status']);
        $this->assertNotEquals('completed', $cached['status']);
        $this->assertEquals('error', SolverJobState::findByJobId('job-solve-error')->status);
    }

    /** @test */
    public function result_webhook_is_idempotent()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
        ]);

        $this->seedState($term, 'job-idem');
        Cache::put("allocation:{$term->id}", [
            'job_id' => 'job-idem',
            'status' => 'solving',
        ], now()->addHour());

        $payload = [
            'job_id' => 'job-idem',
            'status' => 'optimal',
            'allocations' => [
                ['group_id' => $class->id, 'room_id' => $room->id],
            ],
            'unassigned_groups' => [],
        ];

        $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', $payload)->assertOk();
        $this->withWebhookToken()->postJson('/api/webhooks/allocation-result', $payload)->assertOk();

        // Should still be correct (no duplicates or corruption)
        $this->assertDatabaseHas('school_classes', [
            'id' => $class->id,
            'room_id' => $room->id,
        ]);
    }
}
