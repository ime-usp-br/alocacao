<?php

namespace App\Services;

use App\Models\SchoolTerm;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente do microsserviço preditivo Skuld (https://skuld.dos.ime.usp.br).
 *
 * Consulta o endpoint síncrono /api/v1/predict e devolve um resultado tipado
 * com o mapa [coddis|codtur => capacidade_sugerida] que o fluxo de alocação
 * usa para dimensionar a demanda predita, usando estmtr apenas como baseline
 * de diagnóstico, sem escrever no banco local.
 */
class SkuldPredictionService
{
    /**
     * Busca as predições do Skuld para o semestre alvo.
     *
     * @param SchoolTerm $schoolTerm Semestre letivo alvo.
     * @return array<string, int> Mapa "coddis|codtur" => capacidade_sugerida.
     */
    public function predict(SchoolTerm $schoolTerm): array
    {
        return $this->predictResult($schoolTerm)->predictions();
    }

    /**
     * Busca as predições do Skuld preservando estado, status HTTP e motivo.
     *
     * @param SchoolTerm $schoolTerm Semestre letivo alvo.
     */
    public function predictResult(SchoolTerm $schoolTerm): SkuldPredictionResult
    {
        $baseUrl = rtrim((string) config('alocacao.skuld.url'), '/');
        $apiVersion = (string) config('alocacao.skuld.api_version', 'v1');
        $apiKey = (string) config('alocacao.skuld.api_key_query', '');
        $timeout = (int) config('alocacao.skuld.timeout', 30);
        $verifySsl = (bool) config('alocacao.skuld.verify_ssl', true);

        // Skuld usa o formato YYYYX (ex.: 20262 para 2026/2º semestre).
        $anoSem = sprintf('%d%d', $schoolTerm->year, $schoolTerm->period);

        if (! preg_match('/^\d{4}[12]$/', $anoSem)) {
            Log::warning('SkuldPredictionService: invalid ano_sem', [
                'ano_sem' => $anoSem,
            ]);

            return SkuldPredictionResult::failure('ano_sem inválido: esperado YYYYX com X em {1,2}');
        }

        try {
            $http = Http::withHeaders([
                'Accept' => 'application/json',
                'X-Skuld-Api-Key' => $apiKey,
            ])->timeout($timeout);

            if (! $verifySsl) {
                $http = $http->withoutVerifying();
            }

            $response = $http->get("{$baseUrl}/api/{$apiVersion}/predict", [
                'ano_sem' => $anoSem,
            ]);
        } catch (\Throwable $e) {
            Log::warning('SkuldPredictionService: request failed', [
                'ano_sem' => $anoSem,
                'error' => $e->getMessage(),
            ]);

            return SkuldPredictionResult::failure('request_failed: ' . $e->getMessage());
        }

        if (! $response->successful()) {
            Log::warning('SkuldPredictionService: predict returned error', [
                'ano_sem' => $anoSem,
                'status' => $response->status(),
            ]);

            return SkuldPredictionResult::failure('HTTP ' . $response->status(), $response->status());
        }

        $predicoes = $response->json('predicoes', []);

        if (! is_array($predicoes) || empty($predicoes)) {
            Log::info('SkuldPredictionService: empty predictions', [
                'ano_sem' => $anoSem,
                'status' => $response->status(),
            ]);

            return SkuldPredictionResult::empty($response->status());
        }

        $map = [];
        $baseline = [];

        foreach ($predicoes as $pred) {
            if (! is_array($pred)) {
                continue;
            }

            $coddis = $pred['coddis'] ?? null;
            $codtur = $pred['codtur'] ?? null;
            $capacidadeSugerida = $pred['capacidade_sugerida'] ?? null;

            if ($coddis === null || $codtur === null || $capacidadeSugerida === null) {
                continue;
            }

            $key = "{$coddis}|{$codtur}";
            $map[$key] = (int) $capacidadeSugerida;

            if (array_key_exists('estmtr', $pred) && $pred['estmtr'] !== null) {
                $baseline[$key] = (int) $pred['estmtr'];
            }
        }

        if (empty($map)) {
            Log::info('SkuldPredictionService: no valid predictions', [
                'ano_sem' => $anoSem,
                'status' => $response->status(),
            ]);

            return SkuldPredictionResult::empty($response->status(), $baseline);
        }

        Log::info('SkuldPredictionService: predictions loaded', [
            'ano_sem' => $anoSem,
            'total_turmas' => $response->json('total_turmas', count($map)),
            'mapped' => count($map),
        ]);

        return SkuldPredictionResult::ok($map, $response->status(), $baseline);
    }
}
