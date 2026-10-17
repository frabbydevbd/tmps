<?php

namespace App\Console\Commands;

use App\Services\Task\TaskRecurrenceService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('tasks:generate-recurring')]
#[Description('Create the due occurrences of recurring task series (safe to run repeatedly)')]
class GenerateRecurringTasksCommand extends Command
{
    public function handle(TaskRecurrenceService $recurrences): int
    {
        $created = $recurrences->generateDue();
        $this->info("Created {$created} recurring task occurrence(s).");

        return self::SUCCESS;
    }
}
