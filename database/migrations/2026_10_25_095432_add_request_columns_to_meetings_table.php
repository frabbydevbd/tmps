<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Meetings can start as requests: no calendar event or video call until
     * they are confirmed. "auto" confirms when the only other person accepts;
     * "organizer" waits for the organizer to decide once people have answered.
     */
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->string('confirmation', 12)->nullable()->after('status');
            $table->timestamp('requested_at')->nullable()->after('confirmation');
            $table->timestamp('confirmed_at')->nullable()->after('requested_at');
            $table->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            $table->timestamp('request_answered_at')->nullable()->after('confirmed_by');
            $table->timestamp('request_reminded_at')->nullable()->after('request_answered_at');

            $table->index(['status', 'starts_at']);
        });

        Schema::table('meeting_series', function (Blueprint $table) {
            // New occurrences of a series still waiting for confirmation are requests too.
            $table->boolean('is_request')->default(false)->after('ended_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('meeting_series', function (Blueprint $table) {
            $table->dropColumn('is_request');
        });
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropIndex(['status', 'starts_at']);
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn(['confirmation', 'requested_at', 'confirmed_at', 'request_answered_at', 'request_reminded_at']);
        });
    }
};
