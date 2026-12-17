<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Optional but recommended: stamps every task with its company.
 * Task::scopeInTenant() works without this column (it goes through the assignee's company), and switches
 * to tasks.tenant_id by itself as soon as the column exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tasks', 'tenant_id')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->nullable()->after('id')->index();
            });
        }

        // existing tasks belong to the company of the admin they are assigned to
        DB::table('tasks')->whereNull('tenant_id')->update([
            'tenant_id' => DB::raw('(select admins.tenant_id from admins where admins.id = tasks.assigned_to)'),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('tasks', 'tenant_id')) {
            Schema::table('tasks', function (Blueprint $table) {
                $table->dropIndex(['tenant_id']);
                $table->dropColumn('tenant_id');
            });
        }
    }
};