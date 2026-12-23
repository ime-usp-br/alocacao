<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseInformation;
use App\Models\Room;
use Database\Factories\RoomFactory;
use Database\Seeders\CourseSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoomSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private const CANONICAL_ROOM_SEATS = [
        'A132' => 45,
        'B05' => 150,
        'B07' => 20,
        'B144' => 80,
    ];

    /** @test */
    public function course_seeder_is_idempotent_and_updates_divergent_values_to_canonical()
    {
        Course::create([
            'sufixo_codtur' => '43',
            'nomcur' => 'Curso divergente',
            'perhab' => 'diurno',
            'codcur' => '00000',
            'grupo' => 'X',
        ]);

        $seeder = new CourseSeeder();
        $seeder->run();
        $seeder->run();

        $this->assertSame(8, Course::count());

        foreach (CourseInformation::$codtur_by_course as $sufixoCodtur => $canonical) {
            $course = Course::where('sufixo_codtur', (string) $sufixoCodtur)->firstOrFail();

            $this->assertSame($canonical['nomcur'], $course->nomcur);
            $this->assertSame($canonical['perhab'], $course->perhab);
            $this->assertSame($canonical['codcur'], $course->codcur);
            $this->assertSame($canonical['grupo'] ?? null, $course->grupo);
        }

        $this->assertSame('integral', Course::where('sufixo_codtur', '43')->value('perhab'));
    }

    /** @test */
    public function room_seeder_is_idempotent_and_updates_divergent_values_to_canonical()
    {
        Room::create(['nome' => 'A132', 'assentos' => 999]);

        $seeder = new RoomSeeder();
        $seeder->run();
        $seeder->run();

        $this->assertSame(26, Room::count());

        foreach (self::CANONICAL_ROOM_SEATS as $nome => $assentos) {
            $this->assertSame($assentos, (int) Room::where('nome', $nome)->value('assentos'));
        }

        $this->assertSame(26, Room::all()->pluck('nome')->unique()->count());
    }

    /** @test */
    public function database_seeder_can_be_rerun_with_stable_counts()
    {
        $seeder = new DatabaseSeeder();
        $seeder->run();
        $seeder->run();

        $this->assertSame(8, Course::count());
        $this->assertSame(26, Room::count());
    }

    /** @test */
    public function room_factory_definition_is_deterministic_and_monotonic()
    {
        $factory = new RoomFactory();

        $first = $factory->definition();
        $second = $factory->definition();

        $this->assertMatchesRegularExpression('/^Sala (\d+)$/', $first['nome']);
        $this->assertMatchesRegularExpression('/^Sala (\d+)$/', $second['nome']);

        preg_match('/^Sala (\d+)$/', $first['nome'], $firstMatch);
        preg_match('/^Sala (\d+)$/', $second['nome'], $secondMatch);

        $this->assertSame(1, (int) $secondMatch[1] - (int) $firstMatch[1]);

        foreach ([$first, $second] as $attributes) {
            $this->assertIsInt($attributes['assentos']);
            $this->assertGreaterThanOrEqual(20, $attributes['assentos']);
            $this->assertLessThanOrEqual(100, $attributes['assentos']);
        }
    }

    /** @test */
    public function room_factory_states_generate_unique_names_with_expected_prefixes()
    {
        $names = [];

        for ($i = 0; $i < 4; $i++) {
            $room = Room::factory()->create();
            $this->assertMatchesRegularExpression('/^Sala \d+$/', $room->nome);
            $names[] = $room->nome;
        }

        for ($i = 0; $i < 4; $i++) {
            $room = Room::factory()->blockA()->create(['assentos' => 100]);
            $this->assertMatchesRegularExpression('/^A\d+$/', $room->nome);
            $this->assertSame(100, $room->assentos);
            $names[] = $room->nome;
        }

        for ($i = 0; $i < 4; $i++) {
            $room = Room::factory()->blockB()->create();
            $this->assertMatchesRegularExpression('/^B\d+$/', $room->nome);
            $names[] = $room->nome;
        }

        for ($i = 0; $i < 3; $i++) {
            $room = Room::factory()->auditorium()->create();
            $this->assertStringStartsWith('Auditório ', $room->nome);
            $this->assertGreaterThanOrEqual(100, $room->assentos);
            $this->assertLessThanOrEqual(300, $room->assentos);
            $names[] = $room->nome;
        }

        $this->assertCount(15, $names);
        $this->assertSame(count($names), count(array_unique($names)));
        $this->assertSame(15, Room::count());
        $this->assertSame(15, Room::all()->pluck('nome')->unique()->count());
    }
}
