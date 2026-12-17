<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// database/migrations/2026_12_13_000001_add_settings_to_company_consoles.php
// CompanyConsole already casts `settings` to an array; the column just never existed.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('company_consoles', 'settings')) {
            Schema::table('company_consoles', function (Blueprint $table) {
                $table->json('settings')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('company_consoles', 'settings')) {
            Schema::table('company_consoles', function (Blueprint $table) {
                $table->dropColumn('settings');
            });
        }
    }
};