<?php

namespace Database\Factories;

use App\Models\SchoolTerm;
use Illuminate\Database\Eloquent\Factories\Factory;

class SchoolTermFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = SchoolTerm::class;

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
        $sequence = self::$sequence++;
        $year = 2028 + (intdiv($sequence, 2) % 10);
        $period = ($sequence % 2 === 0) ? '1° Semestre' : '2° Semestre';

        return [
            'year' => $year,
            'period' => $period,
            'dtamaxres' => ($period === '1° Semestre' ? '30/06/' : '30/11/') . $year,
        ];
    }

    /**
     * Configure the model factory for first semester.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function firstSemester()
    {
        return $this->state(function (array $attributes) {
            return [
                'period' => '1° Semestre',
                'dtamaxres' => '30/06/' . $attributes['year'],
            ];
        });
    }

    /**
     * Configure the model factory for second semester.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function secondSemester()
    {
        return $this->state(function (array $attributes) {
            return [
                'period' => '2° Semestre',
                'dtamaxres' => '30/11/' . $attributes['year'],
            ];
        });
    }

    /**
     * Configure the model factory for current year.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function currentYear()
    {
        return $this->state(function (array $attributes) {
            return [
                'year' => now()->year,
            ];
        });
    }
}