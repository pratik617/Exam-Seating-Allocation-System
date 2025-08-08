<?php

namespace App\Services;

use App\Models\{Student, Room, SeatAllocation};
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class SeatingAllocator
{
    protected array $warnings = [];

    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        //
    }

    public function allocate(array $options = []): array
    {
        $options = array_merge([
            'department_separation' => true,
            'subject_mix' => true,
            'gender_balance' => true,
            'gender_ratio_threshold' => 0.7,
        ], $options);

        // clear previous allocations
        SeatAllocation::truncate();
        $this->warnings = [];

        $students = Student::all()->shuffle(); // randomized input order
        $rooms = Room::orderBy('id')->get();

        $studentPool = $students->keyBy('id'); // keyed collection for removals
        $result = [];

        foreach ($rooms as $room) {
            // build empty layout (rows x cols) with nulls
            $rows = $room->rows;
            $cols = $room->columns;
            $layout = array_fill(0, $rows, array_fill(0, $cols, null));
            // seat status: 'free', 'blocked' (for special needs adjacency), 'occupied'
            $status = array_fill(0, $rows, array_fill(0, $cols, 'free'));

            $roomStudents = collect(); // assigned Student models
            $roomWarnings = [];

            // 1) Place special needs students into edge/corner seats first
            $specials = $studentPool->where('special_needs', true)->values();
            foreach ($specials as $sn) {
                $pos = $this->findEdgeSeatForSpecial($status);
                if (!$pos) {
                    $roomWarnings[] = "No available edge seat for special_needs student {$sn->roll_number} in {$room->name}.";
                    continue;
                }
                [$r, $c] = $pos;
                $layout[$r][$c] = $sn->id;
                $status[$r][$c] = 'occupied';
                // block adjacent seats (leave at least one empty adjacent)
                foreach ($this->adjacentDeltas() as [$dr,$dc]) {
                    $nr = $r + $dr; $nc = $c + $dc;
                    if ($this->inBounds($nr,$nc,$rows,$cols) && $status[$nr][$nc] === 'free') {
                        $status[$nr][$nc] = 'blocked';
                    }
                }
                $roomStudents->push($sn);
                $studentPool->forget($sn->id);
            }

            // 2) Fill remaining seats scanning row-major order
            for ($r = 0; $r < $rows; $r++) {
                for ($c = 0; $c < $cols; $c++) {
                    if ($status[$r][$c] !== 'free') {
                        continue;
                    }

                    // Build candidate list from studentPool
                    $candidates = $studentPool->values(); // collection of Student

                    // Score candidates and select best according to active constraints
                    $selected = $this->selectBestCandidate(
                        $candidates,
                        $layout,
                        $status,
                        $r,
                        $c,
                        $roomStudents,
                        $options,
                        $roomWarnings,
                        $rows,
                        $cols
                    );

                    if ($selected) {
                        $layout[$r][$c] = $selected->id;
                        $status[$r][$c] = 'occupied';
                        $roomStudents->push($selected);
                        $studentPool->forget($selected->id);
                    } else {
                        // No candidate found (may happen if student pool empty)
                        // remain null (empty seat)
                    }
                }
            }

            // Save allocations into DB
            foreach ($layout as $r => $row) {
                foreach ($row as $c => $studentId) {
                    if ($studentId !== null) {
                        SeatAllocation::create([
                            'student_id' => $studentId,
                            'room_id' => $room->id,
                            'row_number' => $r + 1,
                            'column_number' => $c + 1,
                        ]);
                    }
                }
            }

            // Build output layout with roll_numbers (or null)
            $outputLayout = [];
            foreach ($layout as $r => $row) {
                $outRow = [];
                foreach ($row as $c => $sid) {
                    if ($sid === null) $outRow[] = null;
                    else {
                        $st = Student::find($sid);
                        $outRow[] = $st ? $st->roll_number : null;
                    }
                }
                $outputLayout[] = $outRow;
            }

            // compute gender ratio & subject mix
            $genderRatio = $this->calcGenderRatio($roomStudents);
            $subjectMix = $roomStudents->pluck('subject_code')->unique()->values()->all();

            $result[$room->name] = [
                'layout' => $outputLayout,
                'gender_ratio' => $genderRatio,
                'subject_mix' => $subjectMix,
                'warnings' => $roomWarnings,
            ];

            // collect warnings globally
            if (!empty($roomWarnings)) {
                $this->warnings[$room->name] = $roomWarnings;
            }
        }

        // If leftover students remain (no more seats)
        if ($studentPool->count() > 0) {
            $leftRolls = $studentPool->pluck('roll_number')->all();
            $this->warnings['unseated_students'] = [
                'count' => $studentPool->count(),
                'rolls' => $leftRolls,
            ];
            Log::warning('SeatingAllocator: some students could not be seated: '.implode(',', $leftRolls));
        }

        // attach top-level warnings to result
        $result['_warnings'] = $this->warnings;

        return $result;
    }

    /**
     * Select the best candidate for a seat using scoring & progressive constraint relaxation.
     */
    protected function selectBestCandidate(
        Collection $candidates,
        array $layout,
        array $status,
        int $r,
        int $c,
        Collection $roomStudents,
        array &$options,
        array &$roomWarnings,
        int $rows,
        int $cols
    ) : ?\App\Models\Student
    {
        if ($candidates->isEmpty()) return null;

        // We'll try three levels:
        // 1 - strict: department_separation && subject_mix enforced
        // 2 - relax subject_mix
        // 3 - relax department separation (but keep gender check as soft)
        $levels = [
            ['dept' => $options['department_separation'], 'subj' => $options['subject_mix']],
            ['dept' => $options['department_separation'], 'subj' => false],
            ['dept' => false, 'subj' => false],
        ];

        foreach ($levels as $levelIndex => $level) {
            $scored = [];

            foreach ($candidates as $cand) {
                // compute adjacency neighbors' department and subject
                $neighbors = $this->fetchNeighborsFromLayout($layout, $r, $c, $rows, $cols);

                $adjacentDepartments = [];
                $adjacentSubjects = [];
                foreach ($neighbors as [$nr,$nc]) {
                    $sid = $layout[$nr][$nc] ?? null;
                    if ($sid) {
                        $s = Student::find($sid);
                        if ($s) {
                            $adjacentDepartments[] = $s->department;
                            $adjacentSubjects[] = $s->subject_code;
                        }
                    }
                }

                // department violation?
                $deptViolation = false;
                if ($level['dept']) {
                    foreach ($adjacentDepartments as $ad) {
                        if ($ad === $cand->department) $deptViolation = true;
                    }
                }

                // subject violation?
                $subjViolation = false;
                if ($level['subj']) {
                    foreach ($adjacentSubjects as $as) {
                        if ($as === $cand->subject_code) $subjViolation = true;
                    }
                }

                if ($deptViolation || $subjViolation) {
                    // skip candidate at this strictness level
                    continue;
                }

                // Gender balance heuristic (soft constraint):
                // Calculate what gender ratio would become if we place this candidate
                $males = $roomStudents->where('gender','M')->count();
                $females = $roomStudents->where('gender','F')->count();
                if ($cand->gender === 'M') $males++;
                else $females++;
                $total = max(1, $males + $females);
                $ratio = max($males, $females) / $total;

                // If gender_balance enabled and ratio > threshold, penalize heavily
                $genderPenalty = 0;
                if ($options['gender_balance'] && $ratio > $options['gender_ratio_threshold']) {
                    $genderPenalty = 1000 * ($ratio - $options['gender_ratio_threshold']); // big penalty
                }

                // Scoring for mixing preference:
                // +100 if none of adjacent departments equal candidate
                // +50 if none of adjacent subjects equal candidate
                $score = 0;
                if (empty($adjacentDepartments) || !in_array($cand->department, $adjacentDepartments, true)) {
                    $score += 100;
                }
                if (empty($adjacentSubjects) || !in_array($cand->subject_code, $adjacentSubjects, true)) {
                    $score += 50;
                }

                // smaller tie-breakers: prefer candidate that increases subject diversity in room
                $roomSubjectCount = $roomStudents->where('subject_code', $cand->subject_code)->count();
                $score -= $roomSubjectCount * 2; // penalize over-represented subjects slightly

                // prefer filling seat (no negative huge score)
                $finalScore = $score - $genderPenalty;

                $scored[] = ['student' => $cand, 'score' => $finalScore, 'deptViolation' => $deptViolation, 'subjViolation' => $subjViolation];
            }

            if (!empty($scored)) {
                // pick max score; tie-break by random shuffle for fairness
                usort($scored, function($a,$b){
                    if ($a['score'] === $b['score']) return rand(-1,1);
                    return $b['score'] <=> $a['score'];
                });

                return $scored[0]['student'];
            } else {
                // no candidates passed this level: add a warning only if level relaxed constraints
                if ($levelIndex === 0) {
                    $roomWarnings[] = "Strict constraints prevented any candidate at seat (row ".($r+1).", col ".($c+1)."). Relaxing subject mixing next.";
                } elseif ($levelIndex === 1) {
                    $roomWarnings[] = "Subject mixing relaxed at seat (row ".($r+1).", col ".($c+1).").";
                } else {
                    $roomWarnings[] = "All soft constraints relaxed at seat (row ".($r+1).", col ".($c+1).").";
                }
            }
        }

        // nothing selectable
        return null;
    }

    protected function findEdgeSeatForSpecial(array &$status): ?array
    {
        $rows = count($status);
        $cols = count($status[0] ?? []);

        // Prefer corners first, then edges
        $candidates = [
            [0,0], [0,$cols-1], [$rows-1,0], [$rows-1,$cols-1],
        ];

        // then top/bottom rows and left/right columns
        for ($c = 0; $c < $cols; $c++) $candidates[] = [0,$c];
        for ($c = 0; $c < $cols; $c++) $candidates[] = [$rows-1,$c];
        for ($r = 0; $r < $rows; $r++) $candidates[] = [$r,0];
        for ($r = 0; $r < $rows; $r++) $candidates[] = [$r,$cols-1];

        foreach ($candidates as [$r,$c]) {
            if ($this->inBounds($r,$c,$rows,$cols) && $status[$r][$c] === 'free') {
                return [$r,$c];
            }
        }
        return null;
    }

    protected function adjacentDeltas(): array
    {
        return [[-1,0],[1,0],[0,-1],[0,1]];
    }

    protected function inBounds(int $r, int $c, int $rows, int $cols): bool
    {
        return $r >= 0 && $r < $rows && $c >= 0 && $c < $cols;
    }

    protected function fetchNeighborsFromLayout(array $layout, int $r, int $c, int $rows, int $cols): array
    {
        $neighbors = [];
        foreach ($this->adjacentDeltas() as [$dr,$dc]) {
            $nr = $r + $dr; $nc = $c + $dc;
            if ($this->inBounds($nr,$nc,$rows,$cols)) $neighbors[] = [$nr, $nc];
        }
        return $neighbors;
    }

    protected function calcGenderRatio(Collection $students): string
    {
        $m = $students->where('gender','M')->count();
        $f = $students->where('gender','F')->count();
        $t = max(1, $m + $f);
        $mPerc = round($m / $t * 100);
        $fPerc = 100 - $mPerc;
        return "{$mPerc}% M / {$fPerc}% F";
    }
}
