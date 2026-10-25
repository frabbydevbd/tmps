<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('task_saved_views', function (Blueprint $table) {
            $table->json('columns')->nullable()->after('filters');
            $table->string('audience', 20)->nullable()->after('columns');
            $table->unsignedBigInteger('audience_id')->nullable()->after('audience');

            $table->index(['audience', 'audience_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('task_saved_views', function (Blueprint $table) {
            $table->dropIndex(['audience', 'audience_id']);
            $table->dropColumn(['columns', 'audience', 'audience_id']);
        });
    }
};
