<?php

namespace Tests\Unit;

use App\Jobs\ProcessRoomDistribution;
use App\Services\JobExecutionGuard;
use App\Models\ClassSchedule;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\SolverJobState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProcessRoomDistributionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['alocacao.solver.url' => 'http://solver.test']);
        config(['alocacao.solver.api_token' => 'test-token']);
    }

    /** @test */
    public function it_dispatches_payload_to_solver_and_caches_job_id()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();
        $class = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => null,
            'externa' => false,
        ]);
        $schedule = ClassSchedule::factory()->seg()->morning()->create();
        $class->classschedules()->attach($schedule);

        Http::fake([
            'http://solver.test/api/v1/solve' => Http::response([
                'job_id' => 'abc-123',
            ], 202),
        ]);

        $job = new ProcessRoomDistribution($term->id, [$room->id]);
        $job->handle();

        Http::assertSent(function ($request) use ($term, $room) {
            $data = $request->data();
            $this->assertArrayHasKey('meta', $data);
            $this->assertArrayHasKey('webhook_url', $data['meta']);
            $this->assertArrayHasKey('progress_webhook_url', $data['meta']);
            $this->assertEquals([$room->id], array_column($data['rooms'], 'id'));
            return true;
        });

        $cached = Cache::get("allocation:{$term->id}");
        $this->assertNotNull($cached);
        $this->assertEquals('abc-123', $cached['job_id']);
        $this->assertEquals('solving', $cached['status']);
        $this->assertEquals(0, $cached['progress']);
    }

    /** @test */
    public function it_throws_exception_when_solver_returns_error()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        Http::fake([
            'http://solver.test/api/v1/solve' => Http::response('Internal Server Error', 500),
        ]);

        $job = new ProcessRoomDistribution($term->id, [$room->id]);

        try {
            $job->handle();
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('500', $e->getMessage());
        }

        $state = SolverJobState::where('idempotency_key', $job->idempotencyKey())->first();
        $this->assertNotNull($state);
        $this->assertEquals('error', $state->status);
        $this->assertNotNull($state->finished_at);
    }

    /** @test */
    public function it_throws_exception_when_solver_response_lacks_job_id()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        Http::fake([
            'http://solver.test/api/v1/solve' => Http::response(['status' => 'ok'], 200),
        ]);

        $job = new ProcessRoomDistribution($term->id, [$room->id]);

        try {
            $job->handle();
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('job_id', $e->getMessage());
        }

        $state = SolverJobState::where('idempotency_key', $job->idempotencyKey())->first();
        $this->assertNotNull($state);
        $this->assertEquals('error', $state->status);
        $this->assertNotNull($state->finished_at);
    }

    /** @test */
    public function it_has_correct_unique_id()
    {
        $job = new ProcessRoomDistribution(42, [1, 2]);
        $this->assertEquals('room-distribution-42', $job->uniqueId());
    }

    /** @test */
    public function it_ignores_external_classes_in_payload()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        $external = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'externa' => true,
            'room_id' => null,
        ]);

        $normal = SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'externa' => false,
            'room_id' => null,
        ]);
        $schedule = ClassSchedule::factory()->seg()->morning()->create();
        $normal->classschedules()->attach($schedule);

        Http::fake([
            'http://solver.test/api/v1/solve' => Http::response(['job_id' => 'xyz'], 202),
        ]);

        $job = new ProcessRoomDistribution($term->id, [$room->id]);
        $job->handle();

        Http::assertSent(function ($request) use ($external, $normal) {
            $groupIds = array_column($request->data()['groups'], 'id');
            $this->assertNotContains($external->id, $groupIds);
            $this->assertContains($normal->id, $groupIds);
            return true;
        });
    }

    /** @test */
    public function it_registers_state_before_post_and_persists_job_id_after_acceptance()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        $job = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'dispatch-uuid-pre-post');

        Http::fake([
            'http://solver.test/api/v1/solve' => function ($request) use ($job, $term) {
                $state = SolverJobState::findByIdempotencyKey('distribution:' . $term->id . ':dispatch-uuid-pre-post');
                $this->assertNotNull($state);
                $this->assertNull($state->job_id);
                $this->assertSame('pending', $state->status);

                return Http::response(['job_id' => 'job-pre-post'], 202);
            },
        ]);

        $job->handle();

        $state = SolverJobState::findByIdempotencyKey('distribution:' . $term->id . ':dispatch-uuid-pre-post');
        $this->assertEquals('solving', $state->status);
        $this->assertEquals('job-pre-post', $state->job_id);
        $this->assertNotNull($state->started_at);
        $this->assertNull($state->finished_at);
    }

    /** @test */
    public function retry_with_same_dispatch_key_reuses_state_without_new_post()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        $calls = 0;
        Http::fake([
            'http://solver.test/api/v1/solve' => function () use (&$calls) {
                $calls++;

                return Http::response(['job_id' => 'job-retry'], 202);
            },
        ]);

        $job = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'same-uuid');
        $job->handle();
        $job->handle();

        $this->assertSame(1, $calls);
        $this->assertSame(1, SolverJobState::count());
        $this->assertEquals('job-retry', SolverJobState::first()->job_id);
    }

    /** @test */
    public function new_execution_after_terminal_state_uses_new_key_and_posts_again()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        $calls = 0;
        Http::fake([
            'http://solver.test/api/v1/solve' => function () use (&$calls) {
                $calls++;

                return Http::response(['job_id' => 'job-' . $calls], 202);
            },
        ]);

        $first = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'uuid-first');
        $first->handle();

        $firstState = SolverJobState::findByIdempotencyKey('distribution:' . $term->id . ':uuid-first');
        $firstState->update(['status' => 'completed', 'progress' => 100, 'finished_at' => now()]);

        $second = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'uuid-second');
        $second->handle();

        $this->assertSame(2, $calls);
        $this->assertSame(2, SolverJobState::count());
        $this->assertEquals('completed', $firstState->fresh()->status);
        $secondState = SolverJobState::findByIdempotencyKey('distribution:' . $term->id . ':uuid-second');
        $this->assertEquals('solving', $secondState->status);
        $this->assertEquals('job-2', $secondState->job_id);
    }

    /** @test */
    public function active_execution_blocks_concurrent_distribution_without_posting()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        $calls = 0;
        Http::fake([
            'http://solver.test/api/v1/solve' => function () use (&$calls) {
                $calls++;

                return Http::response(['job_id' => 'job-' . $calls], 202);
            },
        ]);

        $first = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'uuid-active');
        $first->handle();

        $second = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'uuid-blocked');

        try {
            $second->handle();
            $this->fail('Expected active execution to block concurrent dispatch.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('active', $e->getMessage());
        }

        $this->assertSame(1, $calls);
        $this->assertNull(SolverJobState::findByIdempotencyKey('distribution:' . $term->id . ':uuid-blocked'));
    }

    /** @test */
    public function orphan_state_is_reconciled_before_new_execution()
    {
        $term = SchoolTerm::factory()->create();
        $room = Room::factory()->create();

        $orphan = SolverJobState::create([
            'job_id' => 'orphan-job',
            'idempotency_key' => 'distribution:' . $term->id . ':orphan',
            'job_type' => 'distribution',
            'school_term_id' => $term->id,
            'status' => 'solving',
            'started_at' => now()->subSeconds(1121),
        ]);

        Http::fake([
            'http://solver.test/api/v1/solve' => Http::response(['job_id' => 'fresh-job'], 202),
        ]);

        $job = new ProcessRoomDistribution($term->id, [$room->id], [], false, false, 'fresh-uuid');
        $job->handle();

        $orphan->refresh();
        $this->assertEquals('timeout', $orphan->status);
        $this->assertNotNull($orphan->finished_at);
        $fresh = SolverJobState::findByIdempotencyKey('distribution:' . $term->id . ':fresh-uuid');
        $this->assertEquals('fresh-job', $fresh->job_id);
    }

    /** @test */
    public function failed_callback_marks_state_error_with_finished_at()
    {
        $term = SchoolTerm::factory()->create();
        $job = new ProcessRoomDistribution($term->id, [1], [], false, false, 'failed-uuid');

        JobExecutionGuard::reserve('distribution', $term->id, $job->idempotencyKey());
        $job->failed(new \RuntimeException('worker died'));

        $state = SolverJobState::findByIdempotencyKey($job->idempotencyKey());
        $this->assertEquals('error', $state->status);
        $this->assertNotNull($state->finished_at);
    }
}
