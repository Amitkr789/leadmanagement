<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Modules are fully owner-managed. No built-in modules are created.
        // Guarded, so it is safe to run again after an earlier version stopped halfway.
        if (! Schema::hasColumn('plan_modules', 'description')) {
            Schema::table('plan_modules', function (Blueprint $t) {
                $t->string('description', 120)->nullable()->after('label');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('plan_modules', 'description')) {
            Schema::table('plan_modules', function (Blueprint $t) {
                $t->dropColumn('description');
            });
        }
    }
};