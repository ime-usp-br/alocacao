<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Course;
use App\Models\CourseInformation;

class CourseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        foreach (CourseInformation::$codtur_by_course as $sufixoCodtur => $course) {
            Course::updateOrCreate(
                ['sufixo_codtur' => (string) $sufixoCodtur],
                [
                    'nomcur' => $course['nomcur'],
                    'perhab' => $course['perhab'],
                    'codcur' => $course['codcur'],
                    'grupo' => $course['grupo'] ?? null,
                ]
            );
        }
    }
}
