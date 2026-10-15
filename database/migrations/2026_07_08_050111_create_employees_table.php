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
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_id')->nullable()->constrained('roles')->onDelete('set null');
            $table->foreignId('company_id')->nullable()->constrained('companies')->restrictedOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictedOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->restrictedOnDelete();
            $table->foreignId('designation_id')->nullable()->constrained('designations')->restrictedOnDelete();
            $table->foreignId('team_id')->nullable()->constrained('teams')->restrictedOnDelete();

            $table->string('code')->unique()->nullable();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->string('name')->nullable();
            $table->string('email')->unique()->nullable();
            $table->string('country_code')->nullable();
            $table->string('number')->nullable();
            $table->string('image')->nullable();

            $table->foreignId('gender_id')->nullable()->constrained('genders')->restrictedOnDelete();
            $table->date('date_of_birth')->nullable();


            $table->foreignId('manager_id')->nullable()->constrained('employees')->onDelete('set null');

            $table->date('joining_at')->nullable();
            $table->date('probation_started_at')->nullable();
            $table->date('permanent_confirmed_at')->nullable();
            $table->date('resigned_at')->nullable();
            $table->string('resigned_reason')->nullable();

            $table->boolean('is_active')->default(true);
            $table->boolean('is_auth')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
