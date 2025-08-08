<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\SeatingAllocator;

class AllocateSeats extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'allocate:seats 
        {--no-dept : disable department separation}
        {--no-subj : disable subject mixing}
        {--no-gender : disable gender balance}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Allocate students to seats obeying constraints';

    /**
     * Execute the console command.
     */
    public function handle(SeatingAllocator $allocator): int
    {
        $options = [
            'department_separation' => !$this->option('no-dept'),
            'subject_mix' => !$this->option('no-subj'),
            'gender_balance' => !$this->option('no-gender'),
            'gender_ratio_threshold' => 0.7,
        ];

        $this->info('Starting allocation with options: '.json_encode($options));
        $result = $allocator->allocate($options);

        // pretty print per-room summary
        foreach ($result as $roomName => $info) {
            if ($roomName === '_warnings') continue;
            $this->line("=== {$roomName} ===");
            $this->line("Gender ratio: " . ($info['gender_ratio'] ?? 'N/A'));
            $this->line("Subject mix: " . implode(', ', $info['subject_mix'] ?? []));
            if (!empty($info['warnings'])) {
                foreach ($info['warnings'] as $w) $this->warn("WARN: $w");
            }
            $this->line(json_encode($info['layout'], JSON_PRETTY_PRINT));
        }

        if (!empty($result['_warnings'])) {
            $this->warn("Global Warnings:");
            foreach ($result['_warnings'] as $k => $v) {
                $this->warn("$k: " . json_encode($v));
            }
        }

        $this->info('Allocation finished.');
        return 0;
    }
}
