<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The first target date a milestone was given, and how often it moved since,
     * so delay can be measured against the plan and not only the latest date.
     */
    public function up(): void
    {
        Schema::table('project_milestones', function (Blueprint $table) {
            $table->date('original_due_date')->nullable()->after('due_date');
            $table->unsignedSmallInteger('reschedule_count')->default(0)->after('original_due_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('project_milestones', function (Blueprint $table) {
            $table->dropColumn(['original_due_date', 'reschedule_count']);
        });
    }
};
