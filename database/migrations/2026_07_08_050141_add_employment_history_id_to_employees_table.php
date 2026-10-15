<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('employment_history_id')->nullable()
                ->after('code')->constrained('employment_histories')->nullOnDelete();
            $table->foreignId('previous_employment_history_id')->nullable()
                ->after('code')->constrained('employment_histories')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employment_history_id');
            $table->dropConstrainedForeignId('previous_employment_history_id');
        });
    }
};
