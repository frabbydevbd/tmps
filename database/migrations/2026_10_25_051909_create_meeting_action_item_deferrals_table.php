<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each time an action item's due date was pushed back, with the reason, so
     * a deferral leaves a trace instead of silently changing the date.
     */
    public function up(): void
    {
        Schema::create('meeting_action_item_deferrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_item_id')->constrained('meeting_action_items')->cascadeOnDelete();
            $table->date('from_date')->nullable();
            $table->date('to_date');
            $table->string('reason', 500);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index('action_item_id');
        });

        Schema::table('meeting_action_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('deferral_count')->default(0)->after('carried_from_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('meeting_action_items', function (Blueprint $table) {
            $table->dropColumn('deferral_count');
        });
        Schema::dropIfExists('meeting_action_item_deferrals');
    }
};
