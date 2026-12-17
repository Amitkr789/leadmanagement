<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('demo_requests', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('email', 120);
            $t->string('phone', 20)->nullable();
            $t->string('company', 100)->nullable();
            $t->string('team_size', 30)->nullable();
            $t->string('modules', 600)->nullable();
            $t->text('message')->nullable();
            $t->string('status', 20)->default('new')->index();   // new | contacted | closed
            $t->string('ip', 45)->nullable();
            $t->timestamps();
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_requests');
    }
};