<?php

namespace Database\Factories;

use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

class RoomFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Room::class;

    /**
     * @var int
     */
    private static $sequence = 0;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        $sequence = ++self::$sequence;
        $patterns = [
            'A' . (2000 + $sequence),
            'B' . (2000 + $sequence),
            'Auditório ' . $sequence,
            'Sala ' . (2000 + $sequence),
        ];

        return [
            'nome' => $patterns[$sequence % count($patterns)],
            'assentos' => $this->faker->numberBetween(20, 100),
        ];
    }

    /**
     * Configure the model factory for block A rooms.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function blockA()
    {
        return $this->state(function (array $attributes) {
            return [
                'nome' => 'A' . (2000 + ++self::$sequence),
            ];
        });
    }

    /**
     * Configure the model factory for block B rooms.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function blockB()
    {
        return $this->state(function (array $attributes) {
            return [
                'nome' => 'B' . (2000 + ++self::$sequence),
            ];
        });
    }

    /**
     * Configure the model factory for auditoriums.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function auditorium()
    {
        return $this->state(function (array $attributes) {
            $names = [
                'Auditório Jacy Monteiro',
                'Auditório Antonio Gilioli',
                'Auditório Imre Simon',
                'Auditório do CCSL',
                'Auditório do InovaUSP'
            ];

            $sequence = ++self::$sequence;
            $name = $names[$sequence % count($names)];
            if ($sequence > count($names)) {
                $name .= ' ' . $sequence;
            }

            return [
                'nome' => $name,
                'assentos' => $this->faker->numberBetween(100, 300),
            ];
        });
    }

    /**
     * Configure the model factory for small rooms.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function small()
    {
        return $this->state(function (array $attributes) {
            return [
                'assentos' => $this->faker->numberBetween(10, 30),
            ];
        });
    }

    /**
     * Configure the model factory for large rooms.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function large()
    {
        return $this->state(function (array $attributes) {
            return [
                'assentos' => $this->faker->numberBetween(50, 150),
            ];
        });
    }
}