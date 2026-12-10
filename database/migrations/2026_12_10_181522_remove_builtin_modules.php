<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cleans up an earlier version that copied the old built-in modules (Bilty, Fleet, ...) into plan_modules.
 * Safe to run on a fresh database: it does nothing when the is_system column does not exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('plan_modules', 'is_system')) {
            return;
        }

        $keys = DB::table('plan_modules')->where('is_system', true)->pluck('key')->all();
        DB::table('plan_modules')->where('is_system', true)->delete();

        // Plans must not keep pointing at modules that no longer exist.
        if ($keys) {
            foreach (DB::table('plans')->get(['id', 'features']) as $plan) {
                $features = json_decode($plan->features ?? '[]', true) ?: [];
                $kept = array_values(array_diff($features, $keys));

                if (count($kept) !== count($features)) {
                    DB::table('plans')->where('id', $plan->id)->update(['features' => json_encode($kept)]);
                }
            }
        }

        Schema::table('plan_modules', function (Blueprint $t) {
            $t->dropColumn('is_system');
        });
    }

    public function down(): void
    {
        // Nothing to restore: built-in modules no longer exist.
    }
};