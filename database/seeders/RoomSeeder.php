<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Room;

class RoomSeeder extends Seeder
{
    /**
     * Canonical rooms contract keyed by the natural unique name.
     *
     * @var array<string, int>
     */
    private $rooms = [
        'A132' => 45,
        'A241' => 30,
        'A242' => 30,
        'A243' => 30,
        'A249' => 30,
        'A252' => 30,
        'A259' => 30,
        'A266' => 30,
        'A267' => 30,
        'A268' => 30,
        'B01' => 70,
        'B02' => 70,
        'B03' => 80,
        'B04' => 50,
        'B05' => 150,
        'B06' => 70,
        'B07' => 20,
        'B09' => 100,
        'B10' => 90,
        'B16' => 100,
        'B101' => 100,
        'B138' => 30,
        'B139' => 60,
        'B142' => 60,
        'B143' => 60,
        'B144' => 80,
    ];

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        foreach ($this->rooms as $nome => $assentos) {
            Room::updateOrCreate(
                ['nome' => $nome],
                ['assentos' => $assentos]
            );
        }
    }
}
