<?php

namespace Database\Factories;

use App\Models\SchoolClass;
use App\Models\SchoolTerm;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

class SchoolClassFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = SchoolClass::class;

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
        $year = 2028 + (intdiv($sequence, 2) % 10);
        $semester = ($sequence % 2 === 0) ? '1' : '2';
        $discipline = chr(65 + ($sequence % 26))
            . chr(65 + (intdiv($sequence, 26) % 26))
            . chr(65 + (intdiv($sequence, 676) % 26));
        $classNumber = 10 + ($sequence % 90);

        return [
            'codtur' => $year . $semester . $classNumber,
            'tiptur' => ($sequence % 2 === 0) ? 'Graduação' : 'Pós Graduação',
            'nomdis' => $this->faker->sentence(3),
            'coddis' => $discipline . (100 + ($sequence % 900)),
            'estmtr' => 20 + ($sequence % 61),
            'externa' => false,
            'dtainitur' => ($semester === '1' ? '01/02/' : '01/08/') . $year,
            'dtafimtur' => ($semester === '1' ? '30/06/' : '30/11/') . $year,
            'school_term_id' => SchoolTerm::factory(),
            'room_id' => Room::factory(),
            'fusion_id' => null,
        ];
    }

    /**
     * Configure the model factory for undergraduate classes.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function undergraduate()
    {
        return $this->state(function (array $attributes) {
            return [
                'tiptur' => 'Graduação',
            ];
        });
    }

    /**
     * Configure the model factory for graduate classes.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function graduate()
    {
        return $this->state(function (array $attributes) {
            return [
                'tiptur' => 'Pós Graduação',
            ];
        });
    }

    /**
     * Configure the model factory for external classes.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function external()
    {
        return $this->state(function (array $attributes) {
            return [
                'externa' => true,
            ];
        });
    }

    /**
     * Configure the model factory for first semester.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function firstSemester()
    {
        return $this->state(function (array $attributes) {
            $year = substr($attributes['codtur'], 0, 4);
            $classNumber = substr($attributes['codtur'], -2);
            
            return [
                'codtur' => $year . '1' . $classNumber,
                'dtainitur' => '01/02/' . $year,
                'dtafimtur' => '30/06/' . $year,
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
            $year = substr($attributes['codtur'], 0, 4);
            $classNumber = substr($attributes['codtur'], -2);
            
            return [
                'codtur' => $year . '2' . $classNumber,
                'dtainitur' => '01/08/' . $year,
                'dtafimtur' => '30/11/' . $year,
            ];
        });
    }

    /**
     * Configure the model factory without room allocation.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function withoutRoom()
    {
        return $this->state(function (array $attributes) {
            return [
                'room_id' => null,
            ];
        });
    }

    /**
     * Configure the model factory with specific room.
     *
     * @param Room|int $room
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function withRoom($room)
    {
        return $this->state(function (array $attributes) use ($room) {
            return [
                'room_id' => $room instanceof Room ? $room->id : $room,
            ];
        });
    }

    /**
     * Configure the model factory with specific school term.
     *
     * @param SchoolTerm|int $schoolTerm
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function withSchoolTerm($schoolTerm)
    {
        return $this->state(function (array $attributes) use ($schoolTerm) {
            return [
                'school_term_id' => $schoolTerm instanceof SchoolTerm ? $schoolTerm->id : $schoolTerm,
            ];
        });
    }
}