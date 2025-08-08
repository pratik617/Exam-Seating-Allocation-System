<?php

use Illuminate\Support\Facades\Route;

use Illuminate\Http\Request;
use App\Services\SeatingAllocator;
use App\Models\Room;
use App\Models\SeatAllocation;
use Illuminate\Support\Facades\Response;

Route::get('/seating-preview', function(Request $req, SeatingAllocator $allocator){
    $options = [
        'department_separation' => $req->boolean('dept_sep', true),
        'subject_mix' => $req->boolean('subject_mix', true),
        'gender_balance' => $req->boolean('gender_balance', true),
        'gender_ratio_threshold' => $req->float('gender_ratio_threshold', 0.7),
    ];
    $result = $allocator->allocate($options);
    return response()->json($result);
});

Route::get('/seating-export/{roomName}', function($roomName) {
    $room = Room::where('name', $roomName)->firstOrFail();
    $allocations = SeatAllocation::where('room_id', $room->id)->with('student')->get();

    $filename = "seating_{$room->name}_" . now()->format('YmdHis') . ".csv";
    $headers = [
        'Content-Type' => 'text/csv',
        'Content-Disposition' => "attachment; filename={$filename}",
    ];

    $callback = function() use ($allocations) {
        $file = fopen('php://output','w');
        fputcsv($file, ['Row','Column','Roll Number','Name','Department','Subject','Gender']);
        foreach ($allocations as $a) {
            fputcsv($file, [
                $a->row_number,
                $a->column_number,
                $a->student->roll_number,
                $a->student->name,
                $a->student->department,
                $a->student->subject_code,
                $a->student->gender
            ]);
        }
        fclose($file);
    };

    return Response::stream($callback, 200, $headers);
});