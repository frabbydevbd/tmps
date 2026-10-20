<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A video call created on Zoom or Google Meet for the meeting. The
     * provider column is what the meeting asks for; the external columns
     * describe the call that currently exists, so a change of provider can
     * remove the old one. The join link stays in online_url.
     */
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->string('conference_provider', 20)->nullable()->after('online_url');
            $table->string('conference_external_provider', 20)->nullable()->after('conference_provider');
            $table->string('conference_external_id')->nullable()->after('conference_external_provider');
            $table->text('conference_host_url')->nullable()->after('conference_external_id');
            $table->text('conference_passcode')->nullable()->after('conference_host_url');
            $table->string('conference_status', 20)->nullable()->after('conference_passcode');
            $table->string('conference_error', 500)->nullable()->after('conference_status');
            $table->timestamp('conference_synced_at')->nullable()->after('conference_error');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropColumn([
                'conference_provider',
                'conference_external_provider',
                'conference_external_id',
                'conference_host_url',
                'conference_passcode',
                'conference_status',
                'conference_error',
                'conference_synced_at',
            ]);
        });
    }
};
