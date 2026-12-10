<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Notification centre: NULL = unread, a timestamp = read. */
    public function up(): void
    {
        if (! Schema::hasColumn('lead_reminders', 'read_at')) {
            Schema::table('lead_reminders', function (Blueprint $table) {
                $table->timestamp('read_at')->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('lead_reminders', 'read_at')) {
            Schema::table('lead_reminders', function (Blueprint $table) {
                $table->dropColumn('read_at');
            });
        }
    }
};