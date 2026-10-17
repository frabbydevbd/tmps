<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The organization units a task belongs to. Each assignee and supporting
     * member contributes a snapshot of their company/branch/department/team
     * taken when they were assigned; a task without people keeps its
     * creator's unit (or the chosen company). Visibility and supervision use
     * these rows, so a task can span several companies, branches,
     * departments and teams.
     */
    public function up(): void
    {
        Schema::create('task_org_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->string('source', 12);
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->timestamps();

            $table->index(['task_id', 'source']);
            $table->index(['company_id', 'branch_id']);
            $table->index('department_id');
            $table->index('team_id');
        });

        // Existing tasks keep exactly the organization they were filed under.
        DB::table('tasks')->orderBy('id')->select('id', 'company_id', 'branch_id', 'department_id', 'team_id')
            ->chunkById(500, function ($tasks) {
                DB::table('task_org_units')->insert($tasks->map(fn ($task) => [
                    'task_id' => $task->id,
                    'source' => 'manual',
                    'company_id' => $task->company_id,
                    'branch_id' => $task->branch_id,
                    'department_id' => $task->department_id,
                    'team_id' => $task->team_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_org_units');
    }
};
