<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A recurrence series. Its source task is the first occurrence and the
     * blueprint for later ones. Occurrence dates are calendar dates in the
     * series timezone; (recurrence_id, occurrence_date) is unique on tasks so
     * an occurrence can never be generated twice.
     */
    public function up(): void
    {
        Schema::create('task_recurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_task_id')->constrained('tasks')->restrictOnDelete();
            $table->string('frequency', 10);
            $table->unsignedSmallInteger('interval')->default(1);
            $table->json('weekdays')->nullable();
            $table->unsignedTinyInteger('month_day')->nullable();
            $table->string('timezone', 64);
            $table->date('start_date');
            $table->string('end_type', 10)->default('never');
            $table->date('end_date')->nullable();
            $table->unsignedSmallInteger('max_occurrences')->nullable();
            $table->string('generate_when', 12)->default('schedule');
            $table->unsignedTinyInteger('lead_days')->default(0);
            $table->unsignedSmallInteger('due_offset_days')->default(0);
            $table->date('last_occurrence_date')->nullable();
            $table->date('next_occurrence_date')->nullable();
            $table->unsignedSmallInteger('occurrences_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamp('stopped_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique('source_task_id');
            // Named explicitly: the generated name exceeds MySQL's 64-character limit.
            $table->index(['is_active', 'generate_when', 'next_occurrence_date'], 'task_recurrences_due_lookup_index');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('recurrence_id')->nullable()->after('origin_id')->constrained('task_recurrences')->nullOnDelete();
            $table->date('occurrence_date')->nullable()->after('recurrence_id');

            $table->unique(['recurrence_id', 'occurrence_date']);
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropUnique(['recurrence_id', 'occurrence_date']);
            $table->dropConstrainedForeignId('recurrence_id');
            $table->dropColumn('occurrence_date');
        });

        Schema::dropIfExists('task_recurrences');
    }
};
