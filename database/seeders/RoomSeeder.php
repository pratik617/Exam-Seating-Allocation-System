<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Room;

class RoomSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rooms = [
            ['name' => 'Room A', 'total_seats' => 30, 'rows' => 5, 'columns' => 6],
            ['name' => 'Room B', 'total_seats' => 25, 'rows' => 5, 'columns' => 5],
            ['name' => 'Room C', 'total_seats' => 20, 'rows' => 4, 'columns' => 5],
            ['name' => 'Room D', 'total_seats' => 25, 'rows' => 5, 'columns' => 5],
        ];

        foreach ($rooms as $r) {
            Room::updateOrCreate(['name' => $r['name']], $r);
        }
    }
}
