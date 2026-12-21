<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\SolverJobState;
use App\Services\JobExecutionGuard;
use App\Services\SchoolClassAllocationWriter;
use App\Services\SolverResultService;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SolverJobStatePersistenceTest extends TestCase
{
    use RefreshDatabase;

    private static $termYear = 2000;

    private static $roomSequence = 0;

    private function makeTerm(): SchoolTerm
    {
        self::$termYear++;
        $year = self::$termYear;

        return SchoolTerm::factory()->create([
            'year' => $year,
            'period' => '1° Semestre',
            'dtamaxres' => '30/06/' . $year,
        ]);
    }

    private function makeRoom(): Room
    {
        self::$roomSequence++;

        return Room::factory()->create([
            'nome' => 'Sala Teste ' . self::$roomSequence,
            'assentos' => 50,
        ]);
    }

    private function makeSchoolClass(SchoolTerm $term, ?Room $room, string $suffix): SchoolClass
    {
        return SchoolClass::factory()->create([
            'school_term_id' => $term->id,
            'room_id' => $room ? $room->id : null,
            'codtur' => '20262' . $suffix,
            'coddis' => 'MAC0' . $suffix,
            'externa' => false,
        ]);
    }

    private function assertReserveBlocked(callable $callback): void
    {
        try {
            $callback();
            $this->fail('Expected active concurrent execution to be blocked.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('active', $exception->getMessage());
        }
    }

    /** @test */
    public function migration_is_reversible_and_defines_expected_columns()
    {
        $this->assertTrue(Schema::hasTable('solver_job_states'));

        $columns = Schema::getColumnListing('solver_job_states');
        foreach ([
            'id',
            'job_id',
            'idempotency_key',
            'job_type',
            'school_term_id',
            'status',
            'progress',
            'message',
            'started_at',
            'finished_at',
            'created_at',
            'updated_at',
        ] as $column) {
            $this->assertContains($column, $columns);
        }

        require_once database_path('migrations/2026_12_21_000000_create_solver_job_states_table.php');
        $migration = new \CreateSolverJobStatesTable();

        $migration->down();
        $this->assertFalse(Schema::hasTable('solver_job_states'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('solver_job_states'));
    }

    /** @test */
    public function job_id_accepts_multiple_nulls_and_is_unique_when_filled()
    {
        $term = $this->makeTerm();

        $first = SolverJobState::create([
            'job_id' => null,
            'idempotency_key' => 'distribution:' . $term->id . ':uuid-a',
            'job_type' => 'distribution',
            'school_term_id' => $term->id,
        ]);
        $second = SolverJobState::create([
            'job_id' => null,
            'idempotency_key' => 'distribution:' . $term->id . ':uuid-b',
            'job_type' => 'distribution',
            'school_term_id' => $term->id,
        ]);

        $this->assertNotSame($first->id, $second->id);
        $first->refresh();
        $this->assertSame(0, $first->progress);
        $this->assertNotContains($first->status, SolverJobState::TERMINAL_STATUSES);

        SolverJobState::create([
            'job_id' => 'solver-job-1',
            'idempotency_key' => 'distribution:' . $term->id . ':uuid-c',
            'job_type' => 'distribution',
            'school_term_id' => $term->id,
        ]);

        try {
            SolverJobState::create([
                'job_id' => 'solver-job-1',
                'idempotency_key' => 'distribution:' . $term->id . ':uuid-d',
                'job_type' => 'distribution',
                'school_term_id' => $term->id,
            ]);
            $this->fail('Expected duplicate job_id to violate the unique constraint.');
        } catch (QueryException $exception) {
            $this->assertSame(3, SolverJobState::count());
        }
    }

    /** @test */
    public function model_casts_scopes_and_lookup_by_job_id_and_idempotency_key()
    {
        $term = $this->makeTerm();
        $startedAt = now()->subMinutes(5);

        $active = SolverJobState::create([
            'job_id' => 'job-active-1',
            'idempotency_key' => 'comparison-report:10',
            'job_type' => 'comparison',
            'school_term_id' => $term->id,
            'status' => 'solving',
            'progress' => '42',
            'started_at' => $startedAt,
        ]);

        $terminal = SolverJobState::create([
            'job_id' => 'job-terminal-1',
            'idempotency_key' => 'comparison-report:11',
            'job_type' => 'comparison',
            'school_term_id' => $term->id,
            'status' => 'partial',
            'progress' => 100,
            'started_at' => $startedAt,
            'finished_at' => now(),
        ]);

        $this->assertEquals($active->id, SolverJobState::findByJobId('job-active-1')->id);
        $this->assertEquals($active->id, SolverJobState::findByIdempotencyKey('comparison-report:10')->id);
        $this->assertNull(SolverJobState::findByJobId('missing-job'));

        $active->refresh();
        $this->assertSame(42, $active->progress);
        $this->assertInstanceOf(Carbon::class, $active->started_at);
        $this->assertNull($active->finished_at);
        $this->assertFalse($active->isTerminal());

        $terminal->refresh();
        $this->assertSame(100, $terminal->progress);
        $this->assertInstanceOf(Carbon::class, $terminal->finished_at);
        $this->assertTrue($terminal->isTerminal());

        $nonTerminalIds = SolverJobState::query()->nonTerminal()->pluck('id')->all();
        $this->assertContains($active->id, $nonTerminalIds);
        $this->assertNotContains($terminal->id, $nonTerminalIds);

        $activeIds = SolverJobState::query()->active()->pluck('id')->all();
        $this->assertSame($nonTerminalIds, $activeIds);

        $found = SolverJobState::findByJobId('job-active-1');
        $found->update(['progress' => 75, 'message' => 'Otimizando']);
        $this->assertSame(75, SolverJobState::findByJobId('job-active-1')->progress);
        $this->assertSame('Otimizando', SolverJobState::findByJobId('job-active-1')->message);
    }

    /** @test */
    public function guard_reserve_reuses_existing_key_and_locks_school_term_in_short_transaction()
    {
        $term = $this->makeTerm();
        $baselineLevel = DB::transactionLevel();
        $queries = [];

        DB::listen(function ($query) use (&$queries) {
            $queries[] = [
                'sql' => $query->sql,
                'level' => DB::transactionLevel(),
            ];
        });

        Http::fake();

        $state = JobExecutionGuard::reserve(
            'distribution',
            $term->id,
            'distribution:' . $term->id . ':dispatch-uuid-1',
            null,
            'Reserva inicial'
        );

        $this->assertSame($baselineLevel, DB::transactionLevel());
        $this->assertSame('pending', $state->status);
        $this->assertNull($state->job_id);
        $this->assertSame(0, $state->progress);
        $this->assertNotNull($state->started_at);
        $this->assertSame('Reserva inicial', $state->message);

        $schoolTermQuery = collect($queries)->first(
            fn ($query) => stripos($query['sql'], 'select') === 0
                && str_contains($query['sql'], 'school_terms')
        );
        $this->assertNotNull($schoolTermQuery);
        $this->assertGreaterThan($baselineLevel, $schoolTermQuery['level']);

        $repeated = JobExecutionGuard::reserve(
            'distribution',
            $term->id,
            'distribution:' . $term->id . ':dispatch-uuid-1',
            null,
            'Reserva repetida'
        );

        $this->assertEquals($state->id, $repeated->id);
        $this->assertSame(1, SolverJobState::where('idempotency_key', 'distribution:' . $term->id . ':dispatch-uuid-1')->count());
        $this->assertSame(1, SolverJobState::count());
        $this->assertSame('Reserva inicial', $repeated->message);
        Http::assertNothingSent();
    }

    /** @test */
    public function guard_blocks_active_concurrent_executions_by_scope()
    {
        $term = $this->makeTerm();
        $otherTerm = $this->makeTerm();

        JobExecutionGuard::reserve(
            'distribution',
            $term->id,
            'distribution:' . $term->id . ':active-1'
        );

        $this->assertReserveBlocked(fn () => JobExecutionGuard::reserve(
            'distribution',
            $term->id,
            'distribution:' . $term->id . ':active-2'
        ));

        $this->assertReserveBlocked(fn () => JobExecutionGuard::reserve(
            'comparison',
            $term->id,
            'comparison-report:1'
        ));

        $importState = JobExecutionGuard::reserve(
            'import',
            $term->id,
            'import-school-classes:' . $term->id . ':active-1'
        );
        $this->assertSame('import', $importState->job_type);

        $this->assertReserveBlocked(fn () => JobExecutionGuard::reserve(
            'import',
            $term->id,
            'import-school-classes:' . $term->id . ':active-2'
        ));

        $reservationState = JobExecutionGuard::reserve(
            'reservation',
            $term->id,
            'reservation:' . $term->id . ':active-1'
        );
        $this->assertSame('reservation', $reservationState->job_type);

        $this->assertReserveBlocked(fn () => JobExecutionGuard::reserve(
            'reservation',
            $term->id,
            'reservation:' . $term->id . ':active-2'
        ));

        $otherTermState = JobExecutionGuard::reserve(
            'distribution',
            $otherTerm->id,
            'distribution:' . $otherTerm->id . ':active-1'
        );
        $this->assertSame($otherTerm->id, $otherTermState->school_term_id);

        $comparisonTerm = $this->makeTerm();
        JobExecutionGuard::reserve('comparison', $comparisonTerm->id, 'comparison-report:2');

        $this->assertReserveBlocked(fn () => JobExecutionGuard::reserve(
            'distribution',
            $comparisonTerm->id,
            'distribution:' . $comparisonTerm->id . ':blocked-by-comparison'
        ));
    }

    /** @test */
    public function guard_reconciles_orphan_state_older_than_1120_seconds_to_timeout()
    {
        $term = $this->makeTerm();

        $orphan = SolverJobState::create([
            'job_id' => 'orphan-job',
            'idempotency_key' => 'distribution:' . $term->id . ':orphan',
            'job_type' => 'distribution',
            'school_term_id' => $term->id,
            'status' => 'solving',
            'started_at' => now()->subSeconds(1121),
        ]);

        $newState = JobExecutionGuard::reserve(
            'distribution',
            $term->id,
            'distribution:' . $term->id . ':fresh'
        );

        $orphan->refresh();
        $this->assertSame('timeout', $orphan->status);
        $this->assertNotNull($orphan->finished_at);
        $this->assertTrue($orphan->isTerminal());
        $this->assertNotSame($orphan->id, $newState->id);
        $this->assertSame('pending', $newState->status);

        $createdAtTerm = $this->makeTerm();
        DB::table('solver_job_states')->insert([
            'job_id' => null,
            'idempotency_key' => 'reservation:' . $createdAtTerm->id . ':orphan-created',
            'job_type' => 'reservation',
            'school_term_id' => $createdAtTerm->id,
            'status' => 'pending',
            'progress' => 0,
            'message' => null,
            'started_at' => null,
            'finished_at' => null,
            'created_at' => now()->subSeconds(1121),
            'updated_at' => now()->subSeconds(1121),
        ]);

        JobExecutionGuard::reserve(
            'reservation',
            $createdAtTerm->id,
            'reservation:' . $createdAtTerm->id . ':fresh'
        );

        $reconciled = SolverJobState::findByIdempotencyKey('reservation:' . $createdAtTerm->id . ':orphan-created');
        $this->assertSame('timeout', $reconciled->status);
        $this->assertNotNull($reconciled->finished_at);

        $recentTerm = $this->makeTerm();
        $recent = SolverJobState::create([
            'job_id' => null,
            'idempotency_key' => 'distribution:' . $recentTerm->id . ':recent',
            'job_type' => 'distribution',
            'school_term_id' => $recentTerm->id,
            'status' => 'solving',
            'started_at' => now()->subSeconds(1119),
        ]);

        $this->assertReserveBlocked(fn () => JobExecutionGuard::reserve(
            'distribution',
            $recentTerm->id,
            'distribution:' . $recentTerm->id . ':blocked'
        ));
        $this->assertSame('solving', $recent->fresh()->status);
    }

    /** @test */
    public function guard_allows_new_execution_after_terminal_state_and_keeps_history()
    {
        $term = $this->makeTerm();

        $first = JobExecutionGuard::reserve(
            'distribution',
            $term->id,
            'distribution:' . $term->id . ':first'
        );

        $first->update([
            'status' => 'completed',
            'progress' => 100,
            'job_id' => 'solver-job-finished',
            'finished_at' => now(),
        ]);

        $second = JobExecutionGuard::reserve(
            'distribution',
            $term->id,
            'distribution:' . $term->id . ':second'
        );

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, SolverJobState::count());
        $this->assertSame('completed', $first->fresh()->status);
        $this->assertSame('solver-job-finished', $first->fresh()->job_id);
        $this->assertSame('pending', $second->status);
    }

    /** @test */
    public function writer_applies_assignments_preserves_manual_allocations_and_returns_counters()
    {
        $term = $this->makeTerm();
        $roomA = $this->makeRoom();
        $roomB = $this->makeRoom();
        $manualRoom = $this->makeRoom();

        $classA = $this->makeSchoolClass($term, null, '01');
        $classB = $this->makeSchoolClass($term, null, '02');
        $classManual = $this->makeSchoolClass($term, $manualRoom, '03');
        $classUnassigned = $this->makeSchoolClass($term, null, '04');

        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            if (stripos($query->sql, 'update') === 0) {
                $statements[] = $query->sql;
            }
        });

        $assignments = [
            ['group_id' => $classA->id, 'room_id' => $roomA->id],
            ['group_id' => $classB->id, 'room_id' => $roomB->id],
        ];
        $unassignedGroups = [$classManual->id, $classUnassigned->id];

        $counters = SchoolClassAllocationWriter::apply($assignments, $unassignedGroups);

        $this->assertSame(['auto' => 2, 'manual' => 1, 'unassigned' => 1], $counters);
        $this->assertSame($roomA->id, (int) $classA->fresh()->room_id);
        $this->assertSame($roomB->id, (int) $classB->fresh()->room_id);
        $this->assertSame($manualRoom->id, (int) $classManual->fresh()->room_id);
        $this->assertNull($classUnassigned->fresh()->room_id);
        $this->assertNotEmpty($statements);
        foreach ($statements as $sql) {
            $this->assertStringContainsString('school_classes', $sql);
        }

        $roomCountBefore = Room::count();
        $repeatedCounters = SchoolClassAllocationWriter::apply($assignments, $unassignedGroups);

        $this->assertSame($counters, $repeatedCounters);
        $this->assertSame($roomA->id, (int) $classA->fresh()->room_id);
        $this->assertSame($roomB->id, (int) $classB->fresh()->room_id);
        $this->assertSame($manualRoom->id, (int) $classManual->fresh()->room_id);
        $this->assertNull($classUnassigned->fresh()->room_id);
        $this->assertSame($roomCountBefore, Room::count());
    }

    /** @test */
    public function writer_rolls_back_all_writes_on_database_error()
    {
        $term = $this->makeTerm();
        $room = $this->makeRoom();
        $classA = $this->makeSchoolClass($term, null, '11');
        $classB = $this->makeSchoolClass($term, null, '12');

        $baselineLevel = DB::transactionLevel();

        try {
            SchoolClassAllocationWriter::apply([
                ['group_id' => $classA->id, 'room_id' => $room->id],
                ['group_id' => $classB->id, 'room_id' => 999999],
            ]);
            $this->fail('Expected database error when assigning a non-existent room.');
        } catch (QueryException $exception) {
            $this->assertSame($baselineLevel, DB::transactionLevel());
        }

        $this->assertNull($classA->fresh()->room_id);
        $this->assertNull($classB->fresh()->room_id);
    }

    /** @test */
    public function writer_nests_via_savepoint_inside_external_transaction()
    {
        $term = $this->makeTerm();
        $room = $this->makeRoom();
        $sentinelRoom = $this->makeRoom();
        $classA = $this->makeSchoolClass($term, null, '21');
        $classB = $this->makeSchoolClass($term, null, '22');
        $sentinel = $this->makeSchoolClass($term, null, '23');

        DB::transaction(function () use ($classA, $classB, $sentinel, $room, $sentinelRoom) {
            $sentinel->update(['room_id' => $sentinelRoom->id]);

            try {
                SchoolClassAllocationWriter::apply([
                    ['group_id' => $classA->id, 'room_id' => $room->id],
                    ['group_id' => $classB->id, 'room_id' => 999999],
                ]);
                $this->fail('Expected savepoint rollback on database error.');
            } catch (QueryException $exception) {
                $this->assertNull($classA->fresh()->room_id);
            }

            $this->assertSame($sentinelRoom->id, (int) $sentinel->fresh()->room_id);
        });

        $this->assertNull($classA->fresh()->room_id);
        $this->assertNull($classB->fresh()->room_id);
        $this->assertSame($sentinelRoom->id, (int) $sentinel->fresh()->room_id);
    }

    /** @test */
    public function solver_state_semantics_follow_uniform_contract()
    {
        $term = $this->makeTerm();
        $context = [
            'school_term_id' => $term->id,
            'active_job_id' => 'job-dir',
            'active_status' => 'solving',
            'apply' => false,
        ];

        foreach (['optimal', 'feasible'] as $status) {
            $result = SolverResultService::applyResult([
                'job_id' => 'job-dir',
                'status' => $status,
                'allocations' => [],
                'unassigned_groups' => [],
            ], $context);
            $this->assertSame('completed', $result['outcome']);
            $this->assertFalse($result['partial']);
        }

        $partial = SolverResultService::applyResult([
            'job_id' => 'job-dir',
            'status' => 'stopped',
            'allocations' => [],
            'unassigned_groups' => [],
        ], $context);
        $this->assertSame('partial', $partial['outcome']);
        $this->assertTrue($partial['partial']);

        foreach (['infeasible', 'error'] as $status) {
            $failed = SolverResultService::applyResult([
                'job_id' => 'job-dir',
                'status' => $status,
                'allocations' => [],
                'unassigned_groups' => [],
            ], $context);
            $this->assertSame('failed', $failed['outcome']);
            $this->assertSame($status, $failed['reason']);
        }

        $errorPayload = SolverResultService::applyResult([
            'job_id' => 'job-dir',
            'status' => 'optimal',
            'error' => 'SolveErrorResponse',
            'allocations' => [],
        ], $context);
        $this->assertSame('failed', $errorPayload['outcome']);
        $this->assertSame('solve_error_response', $errorPayload['reason']);

        $this->assertContains('completed', SolverJobState::TERMINAL_STATUSES);
        $this->assertContains('partial', SolverJobState::TERMINAL_STATUSES);
        $this->assertContains('error', SolverJobState::TERMINAL_STATUSES);
        $this->assertNotContains('pending', SolverJobState::TERMINAL_STATUSES);
        $this->assertNotContains('solving', SolverJobState::TERMINAL_STATUSES);
    }
}
