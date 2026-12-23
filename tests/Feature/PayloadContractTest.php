<?php

namespace Tests\Feature;

use App\Models\ClassSchedule;
use App\Models\Room;
use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\User;
use App\Services\RoomAllocationPayloadBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PayloadContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['alocacao.solver.url' => 'http://solver.test']);
        config(['alocacao.solver.api_token' => 'test-token']);
    }

    private function actingAsOperator(): self
    {
        Role::firstOrCreate(['name' => 'Operador', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('Operador');

        return $this->actingAs($user);
    }

    /** @test */
    public function distributes_route_sends_schema_1_1_0_payload_without_priority_weight_or_extra_keys()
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
            'http://solver.test/health' => Http::response(['status' => 'ok'], 200),
            'http://solver.test/api/v1/solve' => Http::response([
                'job_id' => 'contract-123',
            ], 202),
        ]);

        $response = $this->actingAsOperator()
            ->patch('/rooms/distributes', [
                'rooms_id' => [$room->id],
                'solver_config' => [
                    'priority_weight' => 0.9,
                    'campo_extra_desconhecido' => 'ignorado',
                    'waste_penalty' => 3.0,
                    'strict_capacity' => false,
                ],
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('alert-info');

        $captured = null;
        Http::assertSent(function ($request) use (&$captured) {
            if ($request->url() !== 'http://solver.test/api/v1/solve' || $request->method() !== 'POST') {
                return false;
            }

            $captured = $request->data();

            return true;
        });

        $this->assertNotNull($captured, 'Payload do solver nao foi enviado.');

        $this->assertSame('1.1.0', $captured['meta']['version']);
        $this->assertArrayHasKey('config', $captured);
        $this->assertArrayNotHasKey('priority_weight', $captured['config']);
        $this->assertArrayNotHasKey('campo_extra_desconhecido', $captured['config']);
        $this->assertEquals(3.0, $captured['config']['waste_penalty']);
        $this->assertFalse($captured['config']['strict_capacity']);
        $this->assertSame(
            [],
            array_values(array_diff(
                array_keys($captured['config']),
                RoomAllocationPayloadBuilder::schemaConfigKeys()
            ))
        );
    }

    /** @test */
    public function operational_files_do_not_reference_priority_weight()
    {
        $files = [
            'config/alocacao.php',
            'app/Http/Requests/DistributesRoomRequest.php',
            'resources/views/rooms/index.blade.php',
            'app/Services/RoomAllocationPayloadBuilder.php',
            '.env.example',
            'docker-compose.yml',
            'app/Http/Controllers/ComparisonReportController.php',
            'resources/views/comparisonreports/show.blade.php',
        ];

        $excludedFromImage = ['.env.example', 'docker-compose.yml'];

        foreach ($files as $file) {
            $path = base_path($file);

            if (! is_file($path) && in_array($file, $excludedFromImage, true)) {
                continue;
            }

            $this->assertFileExists($path, "Arquivo operacional ausente: {$file}");

            $contents = file_get_contents($path);

            $this->assertStringNotContainsString(
                'priority_weight',
                $contents,
                "Referencia operacional a priority_weight encontrada em {$file}"
            );
            $this->assertStringNotContainsString(
                'ROOM_ALLOCATION_PRIORITY_WEIGHT',
                $contents,
                "Referencia operacional a ROOM_ALLOCATION_PRIORITY_WEIGHT encontrada em {$file}"
            );
        }
    }
}
