<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\SchoolTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DistributionHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'admin']);

        config([
            'alocacao.solver.url' => 'http://solver.test',
            'alocacao.solver.verify_ssl' => true,
            'alocacao.skuld.url' => 'http://skuld.test',
            'alocacao.skuld.verify_ssl' => true,
        ]);
    }

    private function actingAsOperator(): self
    {
        Role::firstOrCreate(['name' => 'Operador', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Operador');

        return $this->actingAs($user);
    }

    /** @test */
    public function guest_cannot_check_distribution_health()
    {
        $this->getJson('/rooms/distribution/health')->assertForbidden();
    }

    /** @test */
    public function user_without_role_cannot_check_distribution_health()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/rooms/distribution/health')
            ->assertForbidden();
    }

    /** @test */
    public function operator_can_check_solver_and_skuld_health()
    {
        Http::fake([
            'http://solver.test/health' => Http::response(['status' => 'ok'], 200),
            'http://skuld.test/health' => Http::response([
                'status' => 'ok',
                'message' => 'Skuld API está viva e respirando!',
            ], 200),
        ]);

        $response = $this->actingAsOperator()->getJson('/rooms/distribution/health');

        $response->assertOk()->assertExactJson([
            'solver' => [
                'status' => 'ok',
                'http_status' => 200,
            ],
            'skuld' => [
                'status' => 'ok',
                'http_status' => 200,
            ],
        ]);

        Http::assertSent(function ($request) {
            return $request->url() === 'http://solver.test/health'
                && $request->method() === 'GET'
                && $request->hasHeader('Accept', 'application/json');
        });

        Http::assertSent(function ($request) {
            return $request->url() === 'http://skuld.test/health'
                && $request->method() === 'GET'
                && $request->hasHeader('Accept', 'application/json')
                && ! $request->hasHeader('X-Skuld-Api-Key');
        });

        Http::assertSentCount(2);
    }

    /** @test */
    public function distribution_health_reports_error_when_service_is_not_ok()
    {
        Http::fake([
            'http://solver.test/health' => Http::response(['status' => 'error'], 200),
            'http://skuld.test/health' => Http::response('unavailable', 503),
        ]);

        $response = $this->actingAsOperator()->getJson('/rooms/distribution/health');

        $response->assertOk()->assertExactJson([
            'solver' => [
                'status' => 'error',
                'http_status' => 200,
            ],
            'skuld' => [
                'status' => 'error',
                'http_status' => 503,
            ],
        ]);
    }

    /** @test */
    public function distribution_health_reports_unreachable_service_without_blocking_the_other()
    {
        Http::fake(function ($request) {
            if ($request->url() === 'http://solver.test/health') {
                throw new ConnectionException('solver unreachable');
            }

            return Http::response(['status' => 'ok'], 200);
        });

        $response = $this->actingAsOperator()->getJson('/rooms/distribution/health');

        $response->assertOk()->assertExactJson([
            'solver' => [
                'status' => 'unreachable',
                'http_status' => null,
            ],
            'skuld' => [
                'status' => 'ok',
                'http_status' => 200,
            ],
        ]);
    }

    /** @test */
    public function distribution_health_reports_not_configured_without_making_requests()
    {
        config([
            'alocacao.solver.url' => '',
            'alocacao.skuld.url' => '',
        ]);
        Http::fake();

        $response = $this->actingAsOperator()->getJson('/rooms/distribution/health');

        $response->assertOk()->assertExactJson([
            'solver' => [
                'status' => 'not_configured',
                'http_status' => null,
            ],
            'skuld' => [
                'status' => 'not_configured',
                'http_status' => null,
            ],
        ]);

        Http::assertNothingSent();
    }

    /** @test */
    public function rooms_index_renders_health_indicators_and_checks_on_modal_open()
    {
        SchoolTerm::factory()->create();
        Room::factory()->create();

        $response = $this->actingAsOperator()->get('/rooms');

        $response->assertOk();
        $response->assertSee('id="distributionHealthStatus"', false);
        $response->assertSee('id="health-solver"', false);
        $response->assertSee('id="health-skuld"', false);
        $response->assertSee(route('rooms.distribution.health'), false);
        $response->assertSee('checkDistributionHealth();', false);
    }
}
