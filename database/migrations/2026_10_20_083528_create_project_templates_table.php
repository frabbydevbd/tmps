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
        Schema::create('project_templates', function (Blueprint $table) {
            $table->id();
            // Null means every company may use it.
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            // Milestones, deliverables and tasks with dates as day offsets from the start.
            $table->json('structure');
            $table->foreignId('source_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::table('projects', function (Blueprint $table) {
            // Where the project was copied from: a template or another project.
            $table->string('origin_type', 20)->nullable()->after('currency');
            $table->unsignedBigInteger('origin_id')->nullable()->after('origin_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn(['origin_type', 'origin_id']);
        });

        Schema::dropIfExists('project_templates');
    }
};
