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
        // What has to be done before the meeting, by whom.
        Schema::create('meeting_preparation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->string('title', 500);
            $table->foreignId('owner_id')->nullable()->constrained('employees')->nullOnDelete();
            // Optional items do not hold back readiness.
            $table->boolean('is_required')->default(true);
            $table->boolean('is_done')->default(false);
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['meeting_id', 'position']);
        });

        // Every saved agenda, so changes can be compared and an older one restored.
        Schema::create('meeting_agenda_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->json('items');
            $table->unsignedSmallInteger('total_minutes')->default(0);
            $table->json('summary')->nullable();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['meeting_id', 'version']);
        });

        Schema::table('meetings', function (Blueprint $table) {
            $table->unsignedInteger('agenda_version')->default(0)->after('notes');
        });

        Schema::table('meeting_action_items', function (Blueprint $table) {
            // The unresolved item of an earlier occurrence this one continues.
            $table->foreignId('carried_from_id')->nullable()->after('converted_at')->constrained('meeting_action_items')->nullOnDelete();
            $table->unique(['meeting_id', 'carried_from_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('meeting_action_items', function (Blueprint $table) {
            $table->dropUnique(['meeting_id', 'carried_from_id']);
            $table->dropConstrainedForeignId('carried_from_id');
        });

        Schema::table('meetings', function (Blueprint $table) {
            $table->dropColumn('agenda_version');
        });

        Schema::dropIfExists('meeting_agenda_versions');
        Schema::dropIfExists('meeting_preparation_items');
    }
};
