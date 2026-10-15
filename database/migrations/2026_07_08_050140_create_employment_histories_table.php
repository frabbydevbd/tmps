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
        Schema::create('employment_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->onDelete('cascade');

            $table->foreignId('company_id')->constrained('companies')->restrictedOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictedOnDelete();
            $table->foreignId('department_id')->constrained('departments')->restrictedOnDelete();
            $table->foreignId('designation_id')->constrained('designations')->restrictedOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictedOnDelete();


            $table->foreignId('manager_id')->nullable()->constrained('employees')->onDelete('set null');

            $table->integer('change_type')
                ->comment('1: hire, 2: promotion, 3: transfer, 4: demotion, 5: manager_change,
                6: status_change, 7: rehire, 8: termination, 9: resignation, 10: retirement,
                11: contract_end, 12: contract_extension, 13: contract_renewal, 14: contract_termination');

            $table->string('change_reason', 255)->nullable();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();

            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employment_histories');
    }
};
