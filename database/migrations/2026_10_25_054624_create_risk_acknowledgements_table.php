<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What people did about a detected risk: acknowledged, dismissed (until a
     * date or for good) or reopened. Rows are only added, so the history stays.
     * The key holds the rule, the subject and the situation it saw, so a risk
     * whose situation changes comes back as a new one.
     */
    public function up(): void
    {
        Schema::create('risk_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->string('risk_key', 191);
            $table->string('rule', 40);
            $table->string('subject_type', 20);
            $table->unsignedBigInteger('subject_id');
            $table->string('action', 12);
            $table->string('note', 500)->nullable();
            $table->date('until')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index('risk_key');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('risk_acknowledgements');
    }
};
