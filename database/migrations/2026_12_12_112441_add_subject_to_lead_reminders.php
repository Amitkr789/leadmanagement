<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notes & follow-ups were tied to a lead only (lead_id).
 * Now every row can belong to ANY record: lead, contact, company or deal (subject_type + subject_id).
 * lead_id stays (nullable) so old code / the alarm popup / the Reminders page keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_reminders', function (Blueprint $t) {
            $t->string('subject_type', 30)->nullable()->after('lead_id');
            $t->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
            $t->index(['subject_type', 'subject_id'], 'lead_reminders_subject_idx');
        });

        Schema::table('lead_reminders', function (Blueprint $t) {
            $t->unsignedBigInteger('lead_id')->nullable()->change();
        });

        // every existing row belongs to its lead
        DB::table('lead_reminders')
            ->whereNotNull('lead_id')
            ->whereNull('subject_type')
            ->update(['subject_type' => 'lead', 'subject_id' => DB::raw('lead_id')]);
    }

    public function down(): void
    {
        DB::table('lead_reminders')->whereNull('lead_id')->delete();   // rows that only exist on contacts / deals / companies

        Schema::table('lead_reminders', function (Blueprint $t) {
            $t->dropIndex('lead_reminders_subject_idx');
            $t->dropColumn(['subject_type', 'subject_id']);
        });
    }
};