<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Existing milestones take their current target date as the baseline;
     * earlier moves are not known, so slippage starts counting from here.
     */
    public function up(): void
    {
        DB::table('project_milestones')->whereNull('original_due_date')->whereNotNull('due_date')
            ->update(['original_due_date' => DB::raw('due_date')]);
    }

    /**
     * The baseline column is dropped by the schema migration; nothing to undo here.
     */
    public function down(): void {}
};
