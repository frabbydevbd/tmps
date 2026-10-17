<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reusable task blueprints. A null company_id makes the template
     * available to every company.
     */
    public function up(): void
    {
        Schema::create('task_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('task_title');
            $table->text('task_description')->nullable();
            $table->text('acceptance_criteria')->nullable();
            $table->unsignedTinyInteger('priority')->default(2);
            $table->unsignedInteger('estimate_minutes')->nullable();
            $table->unsignedSmallInteger('due_in_days')->nullable();
            $table->json('tags')->nullable();
            $table->json('checklist')->nullable();
            $table->json('subtasks')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_templates');
    }
};
