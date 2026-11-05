<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One run of "Import mail from another mailbox (IMAP)" (owner request 2026-11-05: the Hostinger mailboxes). The password is kept
 * encrypted only while the run lasts and is emptied when it ends. Company-owned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_imports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mailbox_id')->constrained('email_mailboxes')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('host', 190);
            $table->unsignedSmallInteger('port')->default(993);
            $table->string('username', 190);
            $table->text('password')->nullable();
            // queued | running | done | failed
            $table->string('status', 10)->default('queued');
            // The folders to read and where the run stopped: [{name, direction}], position and last message id of the folder.
            $table->json('plan')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('imported')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'mailbox_id', 'status'], 'email_imports_mailbox_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_imports');
    }
};
