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
     * Deterministic sequence shared by every state so names never collide.
     *
     * @var int
     */
    private static $sequence = 0;

    private static function nextSequence(): int
    {
        return ++self::$sequence;
    }

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        $sequence = self::nextSequence();

        return [
            'nome' => 'Sala ' . (2000 + $sequence),
            'assentos' => 20 + ($sequence % 81),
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
                'nome' => 'A' . (2000 + self::nextSequence()),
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
                'nome' => 'B' . (2000 + self::nextSequence()),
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
            $sequence = self::nextSequence();

            return [
                'nome' => 'Auditório ' . (2000 + $sequence),
                'assentos' => 100 + ($sequence % 201),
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
                'assentos' => 10 + (self::$sequence % 21),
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
                'assentos' => 50 + (self::$sequence % 101),
            ];
        });
    }
}
