<?php

namespace Tests\Unit;

use App\Models\SchoolTerm;
use App\Services\SkuldPredictionResult;
use App\Services\SkuldPredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SkuldPredictionServiceTest extends TestCase
{
    use RefreshDatabase;

    private const API_KEY = 'skuld-query-key-unit-test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'alocacao.skuld.url' => 'http://skuld.test',
            'alocacao.skuld.api_version' => 'v1',
            'alocacao.skuld.api_key_query' => self::API_KEY,
        ]);
    }

    private function createTerm(int $year = 2026, string $period = '1° Semestre'): SchoolTerm
    {
        return SchoolTerm::factory()->create([
            'year' => $year,
            'period' => $period,
        ]);
    }

    /** @test */
    public function it_sends_contract_request_and_maps_only_capacidade_sugerida_by_exact_key()
    {
        $term = $this->createTerm(2026, '1° Semestre');

        Http::fake([
            'http://skuld.test/api/v1/predict*' => Http::response([
                'predicoes' => [
                    [
                        'coddis' => 'MAC0110',
                        'codtur' => '2026101',
                        'capacidade_sugerida' => '73',
                        'estmtr' => 999,
                    ],
                    [
                        'coddis' => 'mac0110',
                        'codtur' => ' 2026101 ',
                        'capacidade_sugerida' => 18,
                        'estmtr' => 500,
                    ],
                ],
                'total_turmas' => 2,
            ], 200),
        ]);

        $result = (new SkuldPredictionService())->predictResult($term);

        $this->assertInstanceOf(SkuldPredictionResult::class, $result);
        $this->assertTrue($result->isOk());
        $this->assertSame(SkuldPredictionResult::STATE_OK, $result->state());
        $this->assertSame(200, $result->status());
        $this->assertNull($result->reason());
        $this->assertSame([
            'MAC0110|2026101' => 73,
            'mac0110| 2026101 ' => 18,
        ], $result->predictions());
        $this->assertSame(73, $result->predictions()['MAC0110|2026101']);
        $this->assertSame(18, $result->predictions()['mac0110| 2026101 ']);
        $this->assertIsInt($result->predictions()['MAC0110|2026101']);
        $this->assertSame([
            'MAC0110|2026101' => 999,
            'mac0110| 2026101 ' => 500,
        ], $result->baseline());

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return strpos($request->url(), 'http://skuld.test/api/v1/predict') === 0
                && ($query['ano_sem'] ?? null) === '20261'
                && $request->hasHeader('Accept', 'application/json')
                && $request->hasHeader('X-Skuld-Api-Key', self::API_KEY);
        });
    }

    /** @test */
    public function predict_returns_capacidade_sugerida_map_without_estmtr_as_demand()
    {
        $term = $this->createTerm(2026, '1° Semestre');

        Http::fake([
            'http://skuld.test/api/v1/predict*' => Http::response([
                'predicoes' => [
                    [
                        'coddis' => 'MAC0110',
                        'codtur' => '2026101',
                        'capacidade_sugerida' => 88,
                        'estmtr' => 12,
                    ],
                ],
            ], 200),
        ]);

        $predictions = (new SkuldPredictionService())->predict($term);

        $this->assertSame(['MAC0110|2026101' => 88], $predictions);
        $this->assertNotContains(12, $predictions);
        $this->assertIsInt($predictions['MAC0110|2026101']);
    }

    /** @test */
    public function it_returns_vazio_for_empty_200_response()
    {
        $term = $this->createTerm(2026, '2° Semestre');

        Http::fake([
            'http://skuld.test/api/v1/predict*' => Http::response([
                'predicoes' => [],
                'total_turmas' => 0,
            ], 200),
        ]);

        $result = (new SkuldPredictionService())->predictResult($term);

        $this->assertTrue($result->isEmpty());
        $this->assertSame(SkuldPredictionResult::STATE_EMPTY, $result->state());
        $this->assertFalse($result->isFailure());
        $this->assertFalse($result->isOk());
        $this->assertSame(200, $result->status());
        $this->assertNull($result->reason());
        $this->assertSame([], $result->predictions());
        $this->assertSame([], $result->baseline());

        Http::assertSent(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['ano_sem'] ?? null) === '20262';
        });
    }

    /** @test */
    public function it_returns_falha_with_http_status_without_logging_api_key()
    {
        $term = $this->createTerm(2026, '1° Semestre');

        Log::spy();

        Http::fake([
            'http://skuld.test/api/v1/predict*' => Http::response('upstream error', 503),
        ]);

        $result = (new SkuldPredictionService())->predictResult($term);

        $this->assertTrue($result->isFailure());
        $this->assertSame(SkuldPredictionResult::STATE_FAILURE, $result->state());
        $this->assertSame(503, $result->status());
        $this->assertSame('HTTP 503', $result->reason());
        $this->assertSame([], $result->predictions());

        Log::shouldHaveReceived('warning')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: predict returned error'
                    && ($context['status'] ?? null) === 503
                    && ($context['ano_sem'] ?? null) === '20261'
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->once();
    }

    /** @test */
    public function it_returns_falha_with_reason_on_network_exception_without_logging_api_key()
    {
        $term = $this->createTerm(2026, '1° Semestre');

        Log::spy();

        Http::fake(function () {
            throw new ConnectionException('Could not resolve host: skuld.test');
        });

        $result = (new SkuldPredictionService())->predictResult($term);

        $this->assertTrue($result->isFailure());
        $this->assertSame(SkuldPredictionResult::STATE_FAILURE, $result->state());
        $this->assertNull($result->status());
        $this->assertStringContainsString('request_failed', (string) $result->reason());
        $this->assertStringContainsString('Could not resolve host', (string) $result->reason());
        $this->assertSame([], $result->predictions());

        Log::shouldHaveReceived('warning')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: request failed'
                    && strpos((string) ($context['error'] ?? ''), 'Could not resolve host') !== false
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->once();
    }

    /** @test */
    public function it_rejects_invalid_ano_sem_before_any_http_call()
    {
        $invalidPeriodTerm = $this->createTerm(2026, '3° Semestre');
        $invalidLengthTerm = $this->createTerm(204, '1° Semestre');

        Log::spy();
        Http::fake();

        $service = new SkuldPredictionService();

        $periodResult = $service->predictResult($invalidPeriodTerm);
        $yearResult = $service->predictResult($invalidLengthTerm);

        $this->assertTrue($periodResult->isFailure());
        $this->assertSame(SkuldPredictionResult::STATE_FAILURE, $periodResult->state());
        $this->assertNull($periodResult->status());
        $this->assertStringContainsString('ano_sem', (string) $periodResult->reason());

        $this->assertTrue($yearResult->isFailure());
        $this->assertNull($yearResult->status());
        $this->assertStringContainsString('ano_sem', (string) $yearResult->reason());

        Http::assertNothingSent();

        Log::shouldHaveReceived('warning')
            ->withArgs(function ($message, $context) {
                return $message === 'SkuldPredictionService: invalid ano_sem'
                    && strpos(json_encode($context), self::API_KEY) === false;
            })
            ->twice();
    }
}
