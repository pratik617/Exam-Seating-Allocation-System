<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Student;
use Illuminate\Support\Str;

class StudentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $departments = ['CS', 'ME', 'EE'];
        $subjects = ['CS101', 'ME202', 'EE305'];

        $total = 100;
        $special_count = 5;
        $female_count = 40;
        $male_count = $total - $female_count;

        $students = [];

        $i = 1;
        // create male students
        for ($m = 0; $m < $male_count; $m++, $i++) {
            $students[] = [
                'name' => "Student $i",
                'roll_number' => 'R' . str_pad($i, 4, '0', STR_PAD_LEFT),
                'gender' => 'M',
                'department' => $departments[array_rand($departments)],
                'subject_code' => $subjects[array_rand($subjects)],
                'special_needs' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // create female students
        for ($f = 0; $f < $female_count; $f++, $i++) {
            $students[] = [
                'name' => "Student $i",
                'roll_number' => 'R' . str_pad($i, 4, '0', STR_PAD_LEFT),
                'gender' => 'F',
                'department' => $departments[array_rand($departments)],
                'subject_code' => $subjects[array_rand($subjects)],
                'special_needs' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // Shuffle and mark first 5 as special needs
        shuffle($students);
        for ($j = 0; $j < $special_count; $j++) {
            $students[$j]['special_needs'] = true;
        }

        // Insert
        foreach (array_chunk($students, 50) as $chunk) {
            Student::insert($chunk);
        }
    }
}
