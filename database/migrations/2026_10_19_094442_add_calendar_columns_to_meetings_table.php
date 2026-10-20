<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Google Calendar event that puts a meeting in its people's calendars.
     * Meetings with a Google Meet call use the call's own event instead, so
     * these columns stay empty for them.
     */
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->string('calendar_event_id')->nullable()->after('conference_synced_at');
            $table->text('calendar_event_url')->nullable()->after('calendar_event_id');
            $table->string('calendar_status', 20)->nullable()->after('calendar_event_url');
            $table->string('calendar_error', 500)->nullable()->after('calendar_status');
            $table->timestamp('calendar_synced_at')->nullable()->after('calendar_error');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropColumn([
                'calendar_event_id',
                'calendar_event_url',
                'calendar_status',
                'calendar_error',
                'calendar_synced_at',
            ]);
        });
    }
};
