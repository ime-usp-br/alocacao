<?php

namespace Tests\Feature;

use App\Models\AllocationState;
use App\Models\ComparisonReport;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ComparisonReportControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'admin']);
    }

    private function actingAsAdmin(): self
    {
        Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Administrador');

        return $this->actingAs($user);
    }

    private function actingAsOperator(): self
    {
        Role::firstOrCreate(['name' => 'Operador', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Operador');

        return $this->actingAs($user);
    }

    /**
     * Cria um ComparisonReport concluído com métricas e alocações brutas
     * realistas para exercer o dashboard (cards, radar e scatter).
     */
    private function createCompletedReport(SchoolTerm $term): ComparisonReport
    {
        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base de Benchmarking',
            'allocations' => [],
            'solver_log_id' => null,
        ]);

        $roomLegacy = Room::factory()->create(['nome' => 'A' . rand(100, 999), 'assentos' => 150]);
        $roomSolver = Room::factory()->create(['nome' => 'A' . rand(100, 999), 'assentos' => 110]);

        $class = SchoolClass::factory()
            ->withSchoolTerm($term)
            ->withoutRoom()
            ->create(['estmtr' => 100, 'tiptur' => 'Graduação']);

        $legacyMetrics = [
            'allocation_rate' => 80.0,
            'comfort_zone_rate' => 40.0,
            'avg_waste_per_class' => 12.5,
            'avg_claustrophobia_per_class' => 5.0,
            'block_adherence_rate' => 90.0,
            'solve_time_seconds' => 30.0,
        ];

        $solverMetrics = [
            'allocation_rate' => 95.0,
            'comfort_zone_rate' => 85.0,
            'avg_waste_per_class' => 2.5,
            'avg_claustrophobia_per_class' => 1.0,
            'block_adherence_rate' => 98.0,
            'solve_time_seconds' => 10.0,
        ];

        return ComparisonReport::create([
            'school_term_id' => $term->id,
            'base_allocation_state_id' => $baseState->id,
            'status' => 'completed',
            'legacy_metrics' => $legacyMetrics,
            'solver_metrics' => $solverMetrics,
            'legacy_raw_allocations' => [$class->id => $roomLegacy->id],
            'solver_raw_allocations' => [$class->id => $roomSolver->id],
        ]);
    }

    /** @test */
    public function admin_can_list_comparison_reports()
    {
        $term = SchoolTerm::factory()->create();
        $report = $this->createCompletedReport($term);

        $response = $this->actingAsAdmin()->get('/comparison-reports');

        $response->assertOk();
        $response->assertViewHas('reports');
        $response->assertSee('Comparação de Algoritmos');
        $response->assertSee('<td>' . $report->id . '</td>', false);
    }

    /** @test */
    public function non_admin_is_forbidden_on_index()
    {
        $response = $this->actingAsOperator()->get('/comparison-reports');

        $response->assertForbidden();
    }

    /** @test */
    public function guest_is_forbidden_on_index()
    {
        $response = $this->get('/comparison-reports');

        $response->assertForbidden();
    }

    /** @test */
    public function show_renders_delta_cards_and_chart_canvases()
    {
        $term = SchoolTerm::factory()->create();
        $report = $this->createCompletedReport($term);

        $response = $this->actingAsAdmin()->get("/comparison-reports/{$report->id}");

        $response->assertOk();
        $response->assertViewHas(['report', 'scatterData', 'comfortZone', 'analytics']);

        // Delta cards: rótulos dos KPIs e valores formatados.
        $response->assertSee('Taxa de Alocação');
        $response->assertSee('Zona de Conforto');
        $response->assertSee('Desperdício Médio');
        $response->assertSee('Tempo de Resolução');

        // Estrutura dos gráficos Chart.js.
        $response->assertSee('radarChart', false);
        $response->assertSee('scatterChart', false);
        $response->assertSee('chart.js@4', false);

        // Novos elementos da expansão.
        $response->assertSee('Sumário Estatístico', false);
        $response->assertSee('summaryBarChart', false);
        $response->assertSee('occHistogramChart', false);
        $response->assertSee('Matriz de Contingência de Bloco', false);

        // Scatter: os pontos (demanda, capacidade) são serializados no JSON.
        // Demanda = 100 (estmtr); capacidade solver = 110; capacidade legado = 150.
        $response->assertSee('"x":100', false);
        $response->assertSee('"y":110', false);
        $response->assertSee('"y":150', false);
    }

    /** @test */
    public function show_for_processing_report_does_not_render_charts()
    {
        $term = SchoolTerm::factory()->create();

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
            'legacy_metrics' => [
                'allocation_rate' => 70.0,
                'comfort_zone_rate' => 30.0,
                'avg_waste_per_class' => 10.0,
                'avg_claustrophobia_per_class' => 3.0,
                'block_adherence_rate' => 80.0,
                'solve_time_seconds' => 25.0,
            ],
            'solver_metrics' => null,
        ]);

        $response = $this->actingAsAdmin()->get("/comparison-reports/{$report->id}");

        $response->assertOk();
        $response->assertSee('processando');
        $response->assertDontSee('radarChart', false);
        $response->assertDontSee('scatterChart', false);
        $response->assertDontSee('summaryBarChart', false);
        $response->assertDontSee('occHistogramChart', false);
        $response->assertDontSee('diffOccupancyChart', false);
    }

    /** @test */
    public function non_admin_is_forbidden_on_show()
    {
        $term = SchoolTerm::factory()->create();
        $report = $this->createCompletedReport($term);

        $response = $this->actingAsOperator()->get("/comparison-reports/{$report->id}");

        $response->assertForbidden();
    }

    /** @test */
    public function index_shows_cross_run_summary_when_multiple_completed_reports()
    {
        $term = SchoolTerm::factory()->create();
        $this->createCompletedReport($term);
        $this->createCompletedReport($term);

        $response = $this->actingAsAdmin()->get('/comparison-reports');

        $response->assertOk();
        $response->assertViewHas('summaryByTerm');
        $response->assertSee('Resumo por Semestre');
    }

    /** @test */
    public function show_scatter_partitions_manual_allocations_into_their_own_dataset()
    {
        $term = SchoolTerm::factory()->create();

        $manualRoom = Room::factory()->create(['nome' => 'A200', 'assentos' => 200]);
        $autoRoomLegacy = Room::factory()->create(['nome' => 'A' . rand(100, 999), 'assentos' => 150]);
        $autoRoomSolver = Room::factory()->create(['nome' => 'A' . rand(100, 999), 'assentos' => 110]);

        $manualClass = SchoolClass::factory()
            ->withSchoolTerm($term)
            ->withoutRoom()
            ->create(['estmtr' => 100, 'tiptur' => 'Graduação']);

        $autoClass = SchoolClass::factory()
            ->withSchoolTerm($term)
            ->withoutRoom()
            ->create(['estmtr' => 100, 'tiptur' => 'Graduação']);

        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base de Benchmarking',
            'allocations' => [
                $manualClass->id => $manualRoom->id,
                $autoClass->id => null,
            ],
            'solver_log_id' => null,
        ]);

        ComparisonReport::create([
            'school_term_id' => $term->id,
            'base_allocation_state_id' => $baseState->id,
            'status' => 'completed',
            'legacy_metrics' => [
                'allocation_rate' => 100.0, 'comfort_zone_rate' => 100.0,
                'avg_waste_per_class' => 0.0, 'avg_claustrophobia_per_class' => 0.0,
                'block_adherence_rate' => 100.0, 'solve_time_seconds' => 1.0,
            ],
            'solver_metrics' => [
                'allocation_rate' => 100.0, 'comfort_zone_rate' => 100.0,
                'avg_waste_per_class' => 0.0, 'avg_claustrophobia_per_class' => 0.0,
                'block_adherence_rate' => 100.0, 'solve_time_seconds' => 1.0,
            ],
            // Turma manual preservada em ambos os motores (mesma sala).
            'legacy_raw_allocations' => [$manualClass->id => $manualRoom->id, $autoClass->id => $autoRoomLegacy->id],
            'solver_raw_allocations' => [$manualClass->id => $manualRoom->id, $autoClass->id => $autoRoomSolver->id],
        ]);

        $report = ComparisonReport::latest('id')->first();

        $response = $this->actingAsAdmin()->get("/comparison-reports/{$report->id}");

        $response->assertOk();

        $scatter = $response->viewData('scatterData');

        // Dataset manual: um único ponto (demanda 100, capacidade 200).
        $this->assertCount(1, $scatter['manual']);
        $this->assertEquals(100.0, $scatter['manual'][0]['x']);
        $this->assertEquals(200.0, $scatter['manual'][0]['y']);

        // Datasets auto contêm apenas a turma automática (capacidades 150/110).
        $this->assertCount(1, $scatter['legacy']);
        $this->assertEquals(150.0, $scatter['legacy'][0]['y']);
        $this->assertCount(1, $scatter['solver']);
        $this->assertEquals(110.0, $scatter['solver'][0]['y']);
    }

    /** @test */
    public function show_opens_legacy_report_with_priority_weight_without_mutating_it()
    {
        $term = SchoolTerm::factory()->create();

        $baseState = AllocationState::create([
            'school_term_id' => $term->id,
            'name' => 'Base Legada',
            'allocations' => [],
            'solver_log_id' => null,
        ]);

        $legacySolverConfig = [
            'priority_weight' => 0.85,
            'strict_capacity' => false,
            'waste_penalty' => 3.5,
            'historical_estimation_method' => 'none',
        ];

        $report = ComparisonReport::create([
            'school_term_id' => $term->id,
            'base_allocation_state_id' => $baseState->id,
            'status' => 'completed',
            'solver_config' => $legacySolverConfig,
            'legacy_metrics' => [
                'allocation_rate' => 80.0,
                'comfort_zone_rate' => 40.0,
                'avg_waste_per_class' => 12.5,
                'avg_claustrophobia_per_class' => 5.0,
                'block_adherence_rate' => 90.0,
                'solve_time_seconds' => 30.0,
            ],
            'solver_metrics' => [
                'allocation_rate' => 95.0,
                'comfort_zone_rate' => 85.0,
                'avg_waste_per_class' => 2.5,
                'avg_claustrophobia_per_class' => 1.0,
                'block_adherence_rate' => 98.0,
                'solve_time_seconds' => 10.0,
            ],
            'legacy_raw_allocations' => [],
            'solver_raw_allocations' => [],
        ]);

        Http::fake();

        $response = $this->actingAsAdmin()->get("/comparison-reports/{$report->id}");

        $response->assertOk();
        $response->assertDontSee('Peso de prioridade');
        $response->assertDontSee('priority_weight');

        $solverConfig = $response->viewData('solverConfig');
        $this->assertIsArray($solverConfig);
        $this->assertArrayNotHasKey('priority_weight', $solverConfig);
        $this->assertFalse($solverConfig['strict_capacity']);
        $this->assertEquals(3.5, $solverConfig['waste_penalty']);
        $this->assertSame('none', $solverConfig['historical_estimation_method']);

        $fresh = $report->fresh();
        $this->assertSame($legacySolverConfig, $fresh->solver_config);
        $this->assertEquals(0.85, $fresh->solver_config['priority_weight']);

        Http::assertNothingSent();
    }
}
