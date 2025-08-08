<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Room extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'total_seats', 'rows', 'columns'];

    public function seatAllocations() {
        return $this->hasMany(SeatAllocation::class);
    }
}
