<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_layouts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('tenant_id')->nullable()->index();   // company / workspace (null on single-company installs)
            $t->unsignedBigInteger('owner_id')->index();                // admins.id who owns & can edit it
            $t->string('name', 80);
            $t->json('layout');                                         // [{"id":"trend","w":8}, ...] — order = order on screen
            $t->boolean('is_primary')->default(false);                  // every admin has exactly one; cannot be deleted
            $t->boolean('is_default')->default(false);                  // the one that opens first for its owner
            $t->boolean('is_shared')->default(false);                   // visible (read-only) to the rest of the workspace
            $t->timestamps();

            $t->index(['tenant_id', 'is_shared']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_layouts');
    }
};