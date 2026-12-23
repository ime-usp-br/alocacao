<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Room;

class RoomSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Room::updateOrCreate(['nome' => 'A132'], ['assentos' => 45]);
        Room::updateOrCreate(['nome' => 'A241'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'A242'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'A243'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'A249'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'A252'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'A259'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'A266'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'A267'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'A268'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'B01'], ['assentos' => 70]);
        Room::updateOrCreate(['nome' => 'B02'], ['assentos' => 70]);
        Room::updateOrCreate(['nome' => 'B03'], ['assentos' => 80]);
        Room::updateOrCreate(['nome' => 'B04'], ['assentos' => 50]);
        Room::updateOrCreate(['nome' => 'B05'], ['assentos' => 150]);
        Room::updateOrCreate(['nome' => 'B06'], ['assentos' => 70]);
        Room::updateOrCreate(['nome' => 'B07'], ['assentos' => 20]);
        Room::updateOrCreate(['nome' => 'B09'], ['assentos' => 100]);
        Room::updateOrCreate(['nome' => 'B10'], ['assentos' => 90]);
        Room::updateOrCreate(['nome' => 'B16'], ['assentos' => 100]);
        Room::updateOrCreate(['nome' => 'B101'], ['assentos' => 100]);
        Room::updateOrCreate(['nome' => 'B138'], ['assentos' => 30]);
        Room::updateOrCreate(['nome' => 'B139'], ['assentos' => 60]);
        Room::updateOrCreate(['nome' => 'B142'], ['assentos' => 60]);
        Room::updateOrCreate(['nome' => 'B143'], ['assentos' => 60]);
        Room::updateOrCreate(['nome' => 'B144'], ['assentos' => 80]);
    }
}
