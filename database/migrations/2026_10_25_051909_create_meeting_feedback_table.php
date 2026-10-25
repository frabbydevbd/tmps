<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Optional feedback from participants after a meeting: one answer per
     * person, shown to others only as totals and unsigned comments.
     */
    public function up(): void
    {
        Schema::create('meeting_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->boolean('clear_outcomes')->nullable();
            $table->string('comment', 1000)->nullable();
            $table->timestamps();

            $table->unique(['meeting_id', 'employee_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('meeting_feedback');
    }
};
