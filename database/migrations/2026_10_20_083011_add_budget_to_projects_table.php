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
        Schema::table('projects', function (Blueprint $table) {
            $table->decimal('budget_amount', 15, 2)->nullable()->after('actual_end_date');
            $table->char('currency', 3)->nullable()->after('budget_amount');
        });

        // Spending recorded against a project; a running total, not accounting.
        Schema::create('project_cost_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('category', 30);
            $table->string('description');
            $table->decimal('amount', 15, 2);
            $table->date('incurred_on');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'incurred_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_cost_entries');

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['budget_amount', 'currency']);
        });
    }
};
