<?php

namespace Tests\Feature;

use App\Jobs\ProcessAlgorithmComparison;
use App\Models\AllocationState;
use App\Models\ClassSchedule;
use App\Models\ComparisonReport;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\SolverLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SkuldContractTest extends TestCase
{
    use RefreshDatabase;

    private const API_KEY = 'skuld-query-key-feature-test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'alocacao.solver.url' => 'http://solver.test',
            'alocacao.solver.api_token' => 'test-solver-token',
            'alocacao.skuld.url' => 'http://skuld.test',
            'alocacao.skuld.api_version' => 'v1',
            'alocacao.skuld.api_key_query' => self::API_KEY,
        ]);
    }

    private function actingAsOperator(): self
    {
        Role::firstOrCreate(['name' => 'Operador', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Operador');

        return $this->actingAs($user);
    }

    private function createTerm(): SchoolTerm
    {
        return SchoolTerm::factory()->create([
            'year' => 2040,
            'period' => '1° Semestre',
        ]);
    }

    private function createClass(SchoolTerm $term, string $coddis, string $codtur, int $estmtr): SchoolClass
    {
        $class = SchoolClass::factory()->undergraduate()->withoutRoom()->withSchoolTerm($term)->create([
            'coddis' => $coddis,
            'codtur' => $codtur,
            'nomdis' => 'Disciplina ' . $coddis,
            'tiptur' => 'Graduação',
            'estmtr' => $estmtr,
            'externa' => false,
            'fusion_id' => null,
        ]);

        $schedule = ClassSchedule::firstOrCreate([
            'diasmnocp' => 'seg',
            'horent' => '08:00',
            'horsai' => '10:00',
        ]);
        $class->classschedules()->attach($schedule);

        return $class;
    }

    private function fakeEndpoints(callable $skuldCallback, string $jobId): void
    {
        Http::fake(function ($request) use ($skuldCallback, $jobId) {
            $url = $request->url();

            if (strpos($url, 'http://skuld.test/') === 0) {
                return $skuldCallback($request);
            }

            if ($url === 'http://solver.test/health') {
                return Http::response(['status' => 'ok'], 200);
            }

            if ($url === 'http://solver.test/api/v1/solve') {
                return Http::response(['job_id' => $jobId], 202);
            }

            return Http::response('not found', 404);
        });
    }

    private function dispatchProduction(array $roomIds, array $solverConfig = []): void
    {
        $response = $this->actingAsOperator()->patch('/rooms/distributes', [
            'rooms_id' => $roomIds,
            'solver_config' => $solverConfig,
            'use_skuld_prediction' => 1,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('alert-info');
    }

    private function solverPayload(): array
    {
        $captured = null;

        Http::assertSent(function ($request) use (&$captured) {
            if ($request->url() !== 'http://solver.test/api/v1/solve') {
                return false;
            }

            $captured = $request->data();

            return true;
        });

        $this->assertNotNull($captured, 'Payload do solver nao foi enviado.');

        return $captured;
    }

    private function groupByKey(array $payload, string $key): array
    {
        foreach ($payload['groups'] as $group) {
            if (($group['coddis'] . '|' . $group['codtur']) === $key) {
                return $group;
            }
        }

        $this->fail("Grupo {$key} nao encontrado no payload do solver.");
    }

    private function assertFallbackLog(string $message, string $state, ?int $status, ?string $reasonContains): void
    {
        Log::shouldHaveReceived('warning')
            ->withArgs(function ($logMessage, $context) use ($message, $state, $status, $reasonContains) {
                if ($logMessage !== $message) {
                    return false;
                }

                if (($context['skuld_state'] ?? null) !== $state) {
                    return false;
                }

                if (($context['skuld_status'] ?? null) !== $status) {
                    return false;
                }

                if ($reasonContains === null) {
                    if (($context['skuld_reason'] ?? null) !== null) {
                        return false;
                    }
                } elseif (strpos((string) ($context['skuld_reason'] ?? ''), $reasonContains) === false) {
                    return false;
                }

                return strpos(json_encode($context), self::API_KEY) === false;
            })
            ->once();
    }

    /** @test */
    public function production_http_error_preserves_historical_method_and_estmtr()
    {
        Log::spy();

        $term = $this->createTerm();
        $room = Room::factory()->create();
        $class = $this->createClass($term, 'MAC0110', '2040101', 31);

        $this->fakeEndpoints(function () {
            return Http::response('upstream error', 500);
        }, 'prod-http-error');

        $this->dispatchProduction([$room->id], [
            'historical_estimation_method' => 'average_plus_stddev',
        ]);

        $payload = $this->solverPayload();
        $group = $this->groupByKey($payload, 'MAC0110|2040101');

        $this->assertSame('average_plus_stddev', $payload['config']['historical_estimation_method']);
        $this->assertSame(31, $group['demand']);
        $this->assertFalse($group['historical_adjustment_applied']);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'estmtr' => 31]);
        $this->assertSame('prod-http-error', Cache::get("allocation:{$term->id}")['job_id']);
        $this->assertNotNull(SolverLog::where('job_id', 'prod-http-error')->first());

        $this->assertFallbackLog('ProcessRoomDistribution: skuld fallback local', 'falha', 500, 'HTTP 500');
        Log::shouldHaveReceived('warning')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: predict returned error'
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->atLeast()->once();
    }

    /** @test */
    public function production_network_exception_preserves_historical_method_and_estmtr()
    {
        Log::spy();

        $term = $this->createTerm();
        $room = Room::factory()->create();
        $class = $this->createClass($term, 'MAC0110', '2040101', 37);

        $this->fakeEndpoints(function () {
            throw new ConnectionException('skuld unreachable');
        }, 'prod-network-error');

        $this->dispatchProduction([$room->id], [
            'historical_estimation_method' => 'average_plus_stddev',
        ]);

        $payload = $this->solverPayload();
        $group = $this->groupByKey($payload, 'MAC0110|2040101');

        $this->assertSame('average_plus_stddev', $payload['config']['historical_estimation_method']);
        $this->assertSame(37, $group['demand']);
        $this->assertFalse($group['historical_adjustment_applied']);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'estmtr' => 37]);
        $this->assertSame('prod-network-error', Cache::get("allocation:{$term->id}")['job_id']);

        $this->assertFallbackLog('ProcessRoomDistribution: skuld fallback local', 'falha', null, 'skuld unreachable');
        Log::shouldHaveReceived('warning')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: request failed'
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->atLeast()->once();
    }

    /** @test */
    public function production_empty_200_preserves_historical_method_and_estmtr()
    {
        Log::spy();

        $term = $this->createTerm();
        $room = Room::factory()->create();
        $class = $this->createClass($term, 'MAC0110', '2040101', 29);

        $this->fakeEndpoints(function () {
            return Http::response(['predicoes' => [], 'total_turmas' => 0], 200);
        }, 'prod-empty');

        $this->dispatchProduction([$room->id], [
            'historical_estimation_method' => 'average_plus_stddev',
        ]);

        $payload = $this->solverPayload();
        $group = $this->groupByKey($payload, 'MAC0110|2040101');

        $this->assertSame('average_plus_stddev', $payload['config']['historical_estimation_method']);
        $this->assertSame(29, $group['demand']);
        $this->assertFalse($group['historical_adjustment_applied']);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'estmtr' => 29]);
        $this->assertSame('prod-empty', Cache::get("allocation:{$term->id}")['job_id']);

        $this->assertFallbackLog('ProcessRoomDistribution: skuld fallback local', 'vazio', 200, null);
        Log::shouldHaveReceived('info')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: empty predictions'
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->atLeast()->once();
    }

    /** @test */
    public function production_200_with_predictions_uses_capacity_and_raw_estmtr_for_absent_class()
    {
        $term = $this->createTerm();
        $room = Room::factory()->create();
        $present = $this->createClass($term, 'MAC0110', '2040101', 30);
        $absent = $this->createClass($term, 'MAT0456', '2040102', 42);

        $this->fakeEndpoints(function () {
            return Http::response([
                'predicoes' => [
                    [
                        'coddis' => 'MAC0110',
                        'codtur' => '2040101',
                        'capacidade_sugerida' => 88,
                        'estmtr' => 5,
                    ],
                    [
                        'coddis' => 'mat0456',
                        'codtur' => '2040102',
                        'capacidade_sugerida' => 99,
                        'estmtr' => 5,
                    ],
                ],
                'total_turmas' => 2,
            ], 200);
        }, 'prod-predictions');

        $this->dispatchProduction([$room->id], [
            'historical_estimation_method' => 'average_plus_stddev',
        ]);

        $payload = $this->solverPayload();
        $presentGroup = $this->groupByKey($payload, 'MAC0110|2040101');
        $absentGroup = $this->groupByKey($payload, 'MAT0456|2040102');

        $this->assertSame('none', $payload['config']['historical_estimation_method']);
        $this->assertSame(88, $presentGroup['demand']);
        $this->assertSame(42, $absentGroup['demand']);
        $this->assertFalse($presentGroup['historical_adjustment_applied']);
        $this->assertFalse($absentGroup['historical_adjustment_applied']);
        $this->assertDatabaseHas('school_classes', ['id' => $present->id, 'estmtr' => 30]);
        $this->assertDatabaseHas('school_classes', ['id' => $absent->id, 'estmtr' => 42]);
        $this->assertSame('prod-predictions', Cache::get("allocation:{$term->id}")['job_id']);

        Http::assertSent(function ($request) {
            if (strpos($request->url(), 'http://skuld.test/api/v1/predict') !== 0) {
                return false;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['ano_sem'] ?? null) === '20401'
                && $request->hasHeader('X-Skuld-Api-Key', self::API_KEY)
                && $request->hasHeader('Accept', 'application/json');
        });
    }

    /** @test */
    public function comparison_200_with_predictions_uses_capacity_and_raw_estmtr_for_absent_class()
    {
        $term = $this->createTerm();
        $room = Room::factory()->create();
        $present = $this->createClass($term, 'MAC0110', '2040101', 30);
        $absent = $this->createClass($term, 'MAT0456', '2040102', 44);

        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base de Benchmarking',
            'allocations' => [
                $present->id => null,
                $absent->id => null,
            ],
            'solver_log_id' => null,
        ]);

        $this->fakeEndpoints(function () {
            return Http::response([
                'predicoes' => [
                    [
                        'coddis' => 'MAC0110',
                        'codtur' => '2040101',
                        'capacidade_sugerida' => 77,
                        'estmtr' => 5,
                    ],
                    [
                        'coddis' => 'mat0456',
                        'codtur' => '2040102',
                        'capacidade_sugerida' => 99,
                        'estmtr' => 5,
                    ],
                ],
                'total_turmas' => 2,
            ], 200);
        }, 'compare-predictions');

        $job = new ProcessAlgorithmComparison(
            $term->id,
            $baseState->id,
            [$room->id],
            ['historical_estimation_method' => 'average_plus_stddev'],
            true
        );
        $job->handle();

        $payload = $this->solverPayload();
        $presentGroup = $this->groupByKey($payload, 'MAC0110|2040101');
        $absentGroup = $this->groupByKey($payload, 'MAT0456|2040102');

        $this->assertSame('none', $payload['config']['historical_estimation_method']);
        $this->assertSame(77, $presentGroup['demand']);
        $this->assertSame(44, $absentGroup['demand']);
        $this->assertFalse($presentGroup['historical_adjustment_applied']);
        $this->assertFalse($absentGroup['historical_adjustment_applied']);
        $this->assertDatabaseHas('school_classes', ['id' => $present->id, 'estmtr' => 30, 'room_id' => null]);
        $this->assertDatabaseHas('school_classes', ['id' => $absent->id, 'estmtr' => 44, 'room_id' => null]);

        $report = ComparisonReport::first();
        $this->assertNotNull($report);
        $this->assertSame('processing', $report->status);
        $this->assertSame('none', $report->solver_config['historical_estimation_method']);
    }

    /** @test */
    public function comparison_http_error_preserves_historical_method_and_estmtr()
    {
        Log::spy();

        $term = $this->createTerm();
        $room = Room::factory()->create();
        $class = $this->createClass($term, 'MAC0110', '2040101', 33);

        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base de Benchmarking',
            'allocations' => [$class->id => null],
            'solver_log_id' => null,
        ]);

        $this->fakeEndpoints(function () {
            return Http::response('upstream error', 500);
        }, 'compare-http-error');

        $job = new ProcessAlgorithmComparison(
            $term->id,
            $baseState->id,
            [$room->id],
            ['historical_estimation_method' => 'average_plus_stddev'],
            true
        );
        $job->handle();

        $payload = $this->solverPayload();
        $group = $this->groupByKey($payload, 'MAC0110|2040101');

        $this->assertSame('average_plus_stddev', $payload['config']['historical_estimation_method']);
        $this->assertSame(33, $group['demand']);
        $this->assertFalse($group['historical_adjustment_applied']);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'estmtr' => 33, 'room_id' => null]);

        $report = ComparisonReport::first();
        $this->assertNotNull($report);
        $this->assertSame('processing', $report->status);
        $this->assertSame('average_plus_stddev', $report->solver_config['historical_estimation_method']);

        $this->assertFallbackLog('ProcessAlgorithmComparison: skuld fallback local', 'falha', 500, 'HTTP 500');
        Log::shouldHaveReceived('warning')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: predict returned error'
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->atLeast()->once();
    }

    /** @test */
    public function comparison_network_exception_preserves_historical_method_and_estmtr()
    {
        Log::spy();

        $term = $this->createTerm();
        $room = Room::factory()->create();
        $class = $this->createClass($term, 'MAC0110', '2040101', 35);

        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base de Benchmarking',
            'allocations' => [$class->id => null],
            'solver_log_id' => null,
        ]);

        $this->fakeEndpoints(function () {
            throw new ConnectionException('skuld offline');
        }, 'compare-network-error');

        $job = new ProcessAlgorithmComparison(
            $term->id,
            $baseState->id,
            [$room->id],
            ['historical_estimation_method' => 'average_plus_stddev'],
            true
        );
        $job->handle();

        $payload = $this->solverPayload();
        $group = $this->groupByKey($payload, 'MAC0110|2040101');

        $this->assertSame('average_plus_stddev', $payload['config']['historical_estimation_method']);
        $this->assertSame(35, $group['demand']);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'estmtr' => 35, 'room_id' => null]);

        $report = ComparisonReport::first();
        $this->assertNotNull($report);
        $this->assertSame('processing', $report->status);
        $this->assertSame('average_plus_stddev', $report->solver_config['historical_estimation_method']);

        $this->assertFallbackLog('ProcessAlgorithmComparison: skuld fallback local', 'falha', null, 'skuld offline');
        Log::shouldHaveReceived('warning')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: request failed'
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->atLeast()->once();
    }

    /** @test */
    public function comparison_empty_200_preserves_historical_method_and_estmtr()
    {
        Log::spy();

        $term = $this->createTerm();
        $room = Room::factory()->create();
        $class = $this->createClass($term, 'MAC0110', '2040101', 36);

        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base de Benchmarking',
            'allocations' => [$class->id => null],
            'solver_log_id' => null,
        ]);

        $this->fakeEndpoints(function () {
            return Http::response(['predicoes' => []], 200);
        }, 'compare-empty');

        $job = new ProcessAlgorithmComparison(
            $term->id,
            $baseState->id,
            [$room->id],
            ['historical_estimation_method' => 'average_plus_stddev'],
            true
        );
        $job->handle();

        $payload = $this->solverPayload();
        $group = $this->groupByKey($payload, 'MAC0110|2040101');

        $this->assertSame('average_plus_stddev', $payload['config']['historical_estimation_method']);
        $this->assertSame(36, $group['demand']);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id, 'estmtr' => 36, 'room_id' => null]);

        $report = ComparisonReport::first();
        $this->assertNotNull($report);
        $this->assertSame('processing', $report->status);
        $this->assertSame('average_plus_stddev', $report->solver_config['historical_estimation_method']);

        $this->assertFallbackLog('ProcessAlgorithmComparison: skuld fallback local', 'vazio', 200, null);
        Log::shouldHaveReceived('info')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: empty predictions'
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->atLeast()->once();
    }
}
