<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Course;

class CourseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Course::updateOrCreate(
            ['sufixo_codtur' => '43'],
            ['nomcur' => 'Matemática - Bacharelado', 'perhab' => 'integral', 'codcur' => '45031', 'grupo' => null]
        );
        Course::updateOrCreate(
            ['sufixo_codtur' => '45'],
            ['nomcur' => 'Bacharelado em Ciência da Computação', 'perhab' => 'integral', 'codcur' => '45052', 'grupo' => null]
        );
        Course::updateOrCreate(
            ['sufixo_codtur' => '46'],
            ['nomcur' => 'Estatística - Bacharelado', 'perhab' => 'integral', 'codcur' => '45062', 'grupo' => null]
        );
        Course::updateOrCreate(
            ['sufixo_codtur' => '44'],
            ['nomcur' => 'Matemática Aplicada - Bacharelado', 'perhab' => 'integral', 'codcur' => '45042', 'grupo' => null]
        );
        Course::updateOrCreate(
            ['sufixo_codtur' => '54'],
            ['nomcur' => 'Bacharelado em Matemática Aplicada e Computacional', 'perhab' => 'noturno', 'codcur' => '45070', 'grupo' => null]
        );
        Course::updateOrCreate(
            ['sufixo_codtur' => '42'],
            ['nomcur' => 'Matemática - Licenciatura', 'perhab' => 'matutino', 'codcur' => '45024', 'grupo' => null]
        );
        Course::updateOrCreate(
            ['sufixo_codtur' => '47'],
            ['nomcur' => 'Matemática - Licenciatura', 'perhab' => 'noturno', 'codcur' => '45024', 'grupo' => 'A']
        );
        Course::updateOrCreate(
            ['sufixo_codtur' => '48'],
            ['nomcur' => 'Matemática - Licenciatura', 'perhab' => 'noturno', 'codcur' => '45024', 'grupo' => 'B']
        );
    }
}
