<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('integrations')) {
            Schema::create('integrations', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->nullable()->index();
                $t->unsignedBigInteger('admin_id')->index();          // who connected it
                $t->string('kind', 20)->default('email');             // email now; calendar / messaging later
                $t->string('provider', 30);                           // gmail, yahoo, outlook, microsoft365, zoho, custom
                $t->string('email');                                  // mailbox address
                $t->string('display_name')->nullable();               // sender name shown to recipients
                $t->string('status', 20)->default('connected');       // connected | error
                $t->text('last_error')->nullable();
                $t->boolean('is_default')->default(false);            // default for its owner
                $t->boolean('is_shared')->default(false);             // usable by the rest of the workspace
                $t->text('credentials');                              // encrypted JSON {username, password}
                $t->json('settings')->nullable();                     // {host, port, encryption, signature}
                $t->unsignedInteger('sent_count')->default(0);
                $t->timestamp('last_used_at')->nullable();
                $t->timestamp('last_tested_at')->nullable();
                $t->timestamps();

                $t->index(['tenant_id', 'admin_id']);
            });
        }

        if (! Schema::hasTable('integration_emails')) {
            Schema::create('integration_emails', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('tenant_id')->nullable()->index();
                $t->unsignedBigInteger('integration_id')->index();
                $t->unsignedBigInteger('admin_id')->nullable()->index();
                // optional CRM context — set by the page that opened the composer
                $t->unsignedBigInteger('lead_id')->nullable()->index();
                $t->unsignedBigInteger('contact_id')->nullable()->index();
                $t->unsignedBigInteger('company_id')->nullable()->index();
                $t->unsignedBigInteger('deal_id')->nullable()->index();
                $t->string('from_email');
                $t->json('to');
                $t->json('cc')->nullable();
                $t->json('bcc')->nullable();
                $t->string('subject', 500)->nullable();
                $t->longText('body_html')->nullable();
                $t->json('attachments')->nullable();                  // [{name, size}] — files themselves are not stored
                $t->string('status', 20)->default('sent');            // sent | failed
                $t->text('error')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_emails');
        Schema::dropIfExists('integrations');
    }
};