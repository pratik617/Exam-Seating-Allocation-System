<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Student extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'roll_number', 'gender', 'department', 'subject_code', 'special_needs'];

    protected $casts = [
        'special_needs' => 'boolean',
    ];

    public function seatAllocation() {
        return $this->hasOne(SeatAllocation::class);
    }
}
