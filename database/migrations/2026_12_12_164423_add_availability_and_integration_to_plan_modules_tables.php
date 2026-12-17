<?php

use App\Models\PlanModule;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every step is guarded, so it is safe to run again after a partial run.
        Schema::table('plan_modules', function (Blueprint $t) {
            if (! Schema::hasColumn('plan_modules', 'status')) {
                $t->string('status', 12)->default('live')->after('is_active')->index();   // live | beta | coming_soon
            }
            if (! Schema::hasColumn('plan_modules', 'is_integration')) {
                $t->boolean('is_integration')->default(false)->after('status');
            }
            if (! Schema::hasColumn('plan_modules', 'integration_category')) {
                $t->string('integration_category', 20)->nullable()->after('is_integration');
            }
            if (! Schema::hasColumn('plan_modules', 'integration_provider')) {
                $t->string('integration_provider', 30)->nullable()->after('integration_category');
            }
            if (! Schema::hasColumn('plan_modules', 'brand_bg')) {
                $t->string('brand_bg', 7)->nullable()->after('integration_provider');
            }
            if (! Schema::hasColumn('plan_modules', 'brand_fg')) {
                $t->string('brand_fg', 7)->nullable()->after('brand_bg');
            }
        });

        // Fill the integration details for starter-pack modules that already exist and were never configured by hand.
        foreach (PlanModule::STARTER_PACK as $key => $row) {
            $meta = $row[3] ?? null;
            if (! $meta) {
                continue;
            }

            $m = PlanModule::where('key', $key)->first();
            if (! $m || $m->is_integration || $m->integration_category) {
                continue;
            }

            $m->update(PlanModule::metaAttributes($meta));
        }
    }

    public function down(): void
    {
        Schema::table('plan_modules', function (Blueprint $t) {
            foreach (['status', 'is_integration', 'integration_category', 'integration_provider', 'brand_bg', 'brand_fg'] as $c) {
                if (Schema::hasColumn('plan_modules', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};