<?php

namespace Tests\Feature;

use App\Jobs\ProcessImportSchoolClasses;
use App\Jobs\ProcessReservation;
use App\Models\Room;
use App\Models\SchoolTerm;
use App\Models\SolverJobState;
use App\Models\User;
use App\Services\JobExecutionGuard;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ImportReservationJobStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['salas.use_api' => false]);
    }

    private function actingAsOperator(): self
    {
        Role::firstOrCreate(['name' => 'Operador', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Operador');

        return $this->actingAs($user);
    }

    private function actingAsAdmin(): self
    {
        Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Administrador');

        return $this->actingAs($user);
    }

    private function makeRoom(): Room
    {
        return Room::factory()->create();
    }

    /** @test */
    public function import_controller_reserves_durable_state_before_dispatch()
    {
        Queue::fake();
        $term = SchoolTerm::factory()->create();

        $this->actingAsOperator()->get('/schoolclasses/import')->assertRedirect('/schoolclasses');

        $state = SolverJobState::query()->sole();

        $this->assertSame('import', $state->job_type);
        $this->assertSame($term->id, $state->school_term_id);
        $this->assertNull($state->job_id);
        $this->assertNotContains($state->status, SolverJobState::TERMINAL_STATUSES);
        $this->assertStringStartsWith('import-school-classes:' . $term->id . ':', $state->idempotency_key);

        Queue::assertPushed(ProcessImportSchoolClasses::class, function ($job) use ($state) {
            return $job->idempotencyKey === $state->idempotency_key
                && $job->idempotencyKey() === $state->idempotency_key
                && $job->queue === 'long'
                && $job->timeout === 780;
        });
    }

    /** @test */
    public function reservation_controller_reserves_durable_state_before_dispatch()
    {
        Queue::fake();
        $term = SchoolTerm::factory()->create();
        $room = $this->makeRoom();

        $url = '/rooms/reservation?' . http_build_query(['rooms_id' => [$room->id]]);

        $this->actingAsAdmin()->get($url)->assertRedirect();

        $state = SolverJobState::query()->sole();

        $this->assertSame('reservation', $state->job_type);
        $this->assertSame($term->id, $state->school_term_id);
        $this->assertNull($state->job_id);
        $this->assertNotContains($state->status, SolverJobState::TERMINAL_STATUSES);
        $this->assertStringStartsWith('reservation:' . $term->id . ':', $state->idempotency_key);

        Queue::assertPushed(ProcessReservation::class, function ($job) use ($state, $room) {
            return $job->idempotencyKey === $state->idempotency_key
                && $job->idempotencyKey() === $state->idempotency_key
                && array_map('intval', $job->rooms) === [$room->id]
                && $job->queue === 'long'
                && $job->timeout === 780;
        });
    }

    /** @test */
    public function active_execution_blocks_duplicate_dispatch_for_same_type_and_semester()
    {
        Queue::fake();
        $term = SchoolTerm::factory()->create();
        $room = $this->makeRoom();

        $importUrl = '/schoolclasses/import';
        $reservationUrl = '/rooms/reservation?' . http_build_query(['rooms_id' => [$room->id]]);

        $this->actingAsOperator()->get($importUrl)->assertRedirect('/schoolclasses');
        $this->actingAsOperator()->get($importUrl)->assertRedirect('/schoolclasses')->assertSessionHas('alert-warning');

        Queue::assertPushed(ProcessImportSchoolClasses::class, 1);
        $this->assertSame(1, SolverJobState::where('job_type', 'import')->count());

        $this->actingAsAdmin()->get($reservationUrl)->assertRedirect();
        $this->actingAsAdmin()->get($reservationUrl)->assertRedirect()->assertSessionHas('alert-warning');

        Queue::assertPushed(ProcessReservation::class, 1);
        $this->assertSame(1, SolverJobState::where('job_type', 'reservation')->count());

        $this->expectException(RuntimeException::class);
        JobExecutionGuard::reserve(
            'import',
            $term->id,
            'import-school-classes:' . $term->id . ':other-uuid',
            null,
            'Duplicata concorrente'
        );
    }

    /** @test */
    public function new_execution_is_allowed_after_terminal_state_with_a_new_dispatch_uuid()
    {
        Queue::fake();
        $term = SchoolTerm::factory()->create();
        $room = $this->makeRoom();

        $importUrl = '/schoolclasses/import';
        $reservationUrl = '/rooms/reservation?' . http_build_query(['rooms_id' => [$room->id]]);

        $this->actingAsOperator()->get($importUrl)->assertRedirect('/schoolclasses');
        $firstImport = SolverJobState::where('job_type', 'import')->firstOrFail();
        $firstImport->update(['status' => 'completed', 'progress' => 100, 'finished_at' => now()]);

        $this->actingAsOperator()->get($importUrl)->assertRedirect('/schoolclasses');

        $this->assertSame(2, SolverJobState::where('job_type', 'import')->count());
        $secondImport = SolverJobState::where('job_type', 'import')->orderByDesc('id')->firstOrFail();
        $this->assertNotSame($firstImport->idempotency_key, $secondImport->idempotency_key);
        Queue::assertPushed(ProcessImportSchoolClasses::class, 2);

        $this->actingAsAdmin()->get($reservationUrl)->assertRedirect();
        $firstReservation = SolverJobState::where('job_type', 'reservation')->firstOrFail();
        $firstReservation->update(['status' => 'cancelled', 'finished_at' => now()]);

        $this->actingAsAdmin()->get($reservationUrl)->assertRedirect();

        $this->assertSame(2, SolverJobState::where('job_type', 'reservation')->count());
        $secondReservation = SolverJobState::where('job_type', 'reservation')->orderByDesc('id')->firstOrFail();
        $this->assertNotSame($firstReservation->idempotency_key, $secondReservation->idempotency_key);
        Queue::assertPushed(ProcessReservation::class, 2);
    }

    /** @test */
    public function orphan_state_older_than_1120_seconds_is_reconciled_to_timeout_and_frees_block()
    {
        Queue::fake();
        $term = SchoolTerm::factory()->create();
        $room = $this->makeRoom();

        $orphanImport = SolverJobState::create([
            'job_id' => null,
            'idempotency_key' => 'import-school-classes:' . $term->id . ':orphan',
            'job_type' => 'import',
            'school_term_id' => $term->id,
            'status' => 'processing',
            'progress' => 40,
            'started_at' => now()->subSeconds(JobExecutionGuard::ORPHAN_TIMEOUT_SECONDS + 1),
        ]);

        $this->actingAsOperator()->get('/schoolclasses/import')->assertRedirect('/schoolclasses');

        $orphanImport->refresh();
        $this->assertSame('timeout', $orphanImport->status);
        $this->assertNotNull($orphanImport->finished_at);
        $this->assertSame(1, SolverJobState::where('job_type', 'import')->nonTerminal()->count());
        Queue::assertPushed(ProcessImportSchoolClasses::class, 1);

        $orphanReservation = SolverJobState::create([
            'job_id' => null,
            'idempotency_key' => 'reservation:' . $term->id . ':orphan',
            'job_type' => 'reservation',
            'school_term_id' => $term->id,
            'status' => 'processing',
            'progress' => 10,
            'started_at' => now()->subSeconds(JobExecutionGuard::ORPHAN_TIMEOUT_SECONDS + 1),
        ]);

        $url = '/rooms/reservation?' . http_build_query(['rooms_id' => [$room->id]]);
        $this->actingAsAdmin()->get($url)->assertRedirect();

        $orphanReservation->refresh();
        $this->assertSame('timeout', $orphanReservation->status);
        $this->assertNotNull($orphanReservation->finished_at);
        $this->assertSame(1, SolverJobState::where('job_type', 'reservation')->nonTerminal()->count());
        Queue::assertPushed(ProcessReservation::class, 1);
    }

    /** @test */
    public function import_job_reuses_reserved_state_records_progress_and_completes()
    {
        $term = SchoolTerm::factory()->create();
        $key = 'import-school-classes:' . $term->id . ':dispatch-import';

        $state = JobExecutionGuard::reserve('import', $term->id, $key, null, 'Reserva inicial');

        $updates = [];
        DB::listen(function ($query) use (&$updates, $state) {
            if (stripos(ltrim($query->sql), 'update') === 0 && str_contains($query->sql, 'solver_job_states')) {
                $updates[] = SolverJobState::find($state->id)->toArray();
            }
        });

        $job = new class($key, $term->id) extends ProcessImportSchoolClasses {
            protected function loadSchoolClasses(SchoolTerm $schoolterm): array
            {
                return [];
            }
        };

        $job->handle();

        $state->refresh();
        $this->assertSame(1, SolverJobState::where('job_type', 'import')->count());
        $this->assertSame('completed', $state->status);
        $this->assertSame(100, $state->progress);
        $this->assertNotNull($state->finished_at);
        $this->assertNotNull($state->message);

        $sawProgressWithoutCompletion = collect($updates)->contains(function ($snapshot) {
            return $snapshot['status'] === 'processing'
                && $snapshot['finished_at'] === null
                && $snapshot['progress'] > 0
                && $snapshot['progress'] < 100;
        });
        $this->assertTrue($sawProgressWithoutCompletion, 'Progresso deve ser registrado sem marcar conclusao.');

        $job->handle();
        $this->assertSame(1, SolverJobState::where('job_type', 'import')->count());
        $this->assertSame('completed', $state->fresh()->status);
    }

    /** @test */
    public function reservation_job_reuses_reserved_state_records_progress_and_completes()
    {
        $term = SchoolTerm::factory()->create();
        $room = $this->makeRoom();
        $key = 'reservation:' . $term->id . ':dispatch-reservation';

        $state = JobExecutionGuard::reserve('reservation', $term->id, $key, null, 'Reserva inicial');

        $updates = [];
        DB::listen(function ($query) use (&$updates, $state) {
            if (stripos(ltrim($query->sql), 'update') === 0 && str_contains($query->sql, 'solver_job_states')) {
                $updates[] = SolverJobState::find($state->id)->toArray();
            }
        });

        $job = new ProcessReservation([$room->id], $key, $term->id);
        $job->handle();

        $state->refresh();
        $this->assertSame(1, SolverJobState::where('job_type', 'reservation')->count());
        $this->assertSame('completed', $state->status);
        $this->assertSame(100, $state->progress);
        $this->assertNotNull($state->finished_at);
        $this->assertNotNull($state->message);

        $sawProgressWithoutCompletion = collect($updates)->contains(function ($snapshot) {
            return $snapshot['finished_at'] === null
                && $snapshot['status'] === 'processing'
                && $snapshot['progress'] < 100;
        });
        $this->assertTrue($sawProgressWithoutCompletion, 'Progresso deve ser registrado sem marcar conclusao.');

        $job->handle();
        $this->assertSame(1, SolverJobState::where('job_type', 'reservation')->count());
        $this->assertSame('completed', $state->fresh()->status);
    }

    /** @test */
    public function failed_marks_error_and_finished_at_for_both_jobs()
    {
        $term = SchoolTerm::factory()->create();

        $importKey = 'import-school-classes:' . $term->id . ':fail-import';
        $importState = JobExecutionGuard::reserve('import', $term->id, $importKey, null, 'Reserva');
        $importJob = new ProcessImportSchoolClasses($importKey, $term->id);
        $importJob->failed(new RuntimeException('falha de importacao'));

        $importState->refresh();
        $this->assertSame('error', $importState->status);
        $this->assertNotNull($importState->finished_at);
        $this->assertStringContainsString('falha de importacao', $importState->message);

        $reservationKey = 'reservation:' . $term->id . ':fail-reservation';
        $reservationState = JobExecutionGuard::reserve('reservation', $term->id, $reservationKey, null, 'Reserva');
        $reservationJob = new ProcessReservation([], $reservationKey, $term->id);
        $reservationJob->failed(new RuntimeException('falha de reserva'));

        $reservationState->refresh();
        $this->assertSame('error', $reservationState->status);
        $this->assertNotNull($reservationState->finished_at);
        $this->assertStringContainsString('falha de reserva', $reservationState->message);
    }

    /** @test */
    public function jobs_route_to_long_queue_with_timeout_and_without_unique_cache_dependency()
    {
        $importJob = new ProcessImportSchoolClasses('import-key', 1);
        $reservationJob = new ProcessReservation([], 'reservation-key', 1);

        $this->assertInstanceOf(ProcessImportSchoolClasses::class, $importJob);
        $this->assertInstanceOf(ProcessReservation::class, $reservationJob);

        $this->assertNotInstanceOf(ShouldBeUnique::class, $importJob);
        $this->assertNotInstanceOf(ShouldBeUnique::class, $reservationJob);
        $this->assertFalse(method_exists($importJob, 'uniqueFor'));
        $this->assertFalse(method_exists($reservationJob, 'uniqueFor'));

        $this->assertSame('long', $importJob->queue);
        $this->assertSame('long', $reservationJob->queue);
        $this->assertSame(780, $importJob->timeout);
        $this->assertSame(780, $reservationJob->timeout);
        $this->assertLessThan(900, $importJob->timeout);
        $this->assertLessThan(900, $reservationJob->timeout);
    }
}
