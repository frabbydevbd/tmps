<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Overdue action items escalated to their owner and managers. One row per
     * level and due date, so each level is sent once and starts over when the
     * item is deferred to a new date.
     */
    public function up(): void
    {
        Schema::create('meeting_action_escalations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_item_id')->constrained('meeting_action_items')->cascadeOnDelete();
            $table->unsignedTinyInteger('level');
            $table->date('due_date');
            $table->unsignedSmallInteger('days_overdue');
            $table->json('recipient_ids')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['action_item_id', 'level', 'due_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('meeting_action_escalations');
    }
};
