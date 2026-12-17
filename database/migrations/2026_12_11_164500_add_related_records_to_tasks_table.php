<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            // A task can hang off a deal, a lead or a contact. Whatever it is raised from, its company is
            // stored too, so "all tasks of this company" works. Every column is optional (standalone tasks stay valid).
            foreach (['deal_id' => 'deals', 'lead_id' => 'leads', 'contact_id' => 'contacts', 'company_id' => 'companies'] as $col => $table) {
                if (Schema::hasTable($table)) {
                    $t->foreignId($col)->nullable()->constrained($table)->nullOnDelete();
                } else {
                    $t->unsignedBigInteger($col)->nullable()->index();   // e.g. the Deals module is not installed yet
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            foreach (['deal_id', 'lead_id', 'contact_id', 'company_id'] as $col) {
                if (Schema::hasColumn('tasks', $col)) {
                    try { $t->dropForeign([$col]); } catch (\Throwable $e) { /* no FK on this column */ }
                    $t->dropColumn($col);
                }
            }
        });
    }
};