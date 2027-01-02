<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Labels on chat customers (owner request 2026-12-31): the company's own labels, the labels staff put on a customer in
 * the ERP, and a read-only mirror of the WhatsApp Business labels of each QR-linked number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_labels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('color', 16)->default('blue');
            // Made by the phone sync; such a label is hidden once nothing on any phone or in the ERP uses it.
            $table->boolean('from_phone')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'name'], 'chat_labels_company_name_unique');
        });

        // A label staff put on a customer. The customer is the number's last 10 digits, or the chat's own id when
        // there is no number (Messenger, a WhatsApp hidden ID), so it shows in every chat of that customer.
        Schema::create('chat_label_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chat_label_id')->constrained('chat_labels')->cascadeOnDelete();
            $table->string('contact_key', 191);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['chat_label_id', 'contact_key'], 'chat_label_contacts_label_contact_unique');
            $table->index(['company_id', 'contact_key'], 'chat_label_contacts_company_contact_index');
        });

        Schema::create('whatsapp_phone_labels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained('conversation_channels')->cascadeOnDelete();
            $table->string('wa_label_id', 32);
            $table->string('name', 100)->default('');
            $table->unsignedSmallInteger('color')->nullable();
            $table->boolean('deleted_on_phone')->default(false);
            $table->foreignId('chat_label_id')->nullable()->constrained('chat_labels')->nullOnDelete();
            $table->timestamps();

            $table->unique(['channel_id', 'wa_label_id'], 'wa_phone_labels_channel_label_unique');
        });

        // Kept by the phone's own label id, so a chat labelled before the label's name arrives is not lost.
        Schema::create('whatsapp_phone_label_chats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('channel_id')->constrained('conversation_channels')->cascadeOnDelete();
            $table->string('wa_label_id', 32);
            $table->string('chat_jid', 100);
            $table->string('contact_key', 191);
            $table->timestamps();

            $table->unique(['channel_id', 'wa_label_id', 'chat_jid'], 'wa_label_chats_channel_label_chat_unique');
            $table->index(['company_id', 'contact_key'], 'wa_label_chats_company_contact_index');
            $table->index(['company_id', 'chat_jid'], 'wa_label_chats_company_jid_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_phone_label_chats');
        Schema::dropIfExists('whatsapp_phone_labels');
        Schema::dropIfExists('chat_label_contacts');
        Schema::dropIfExists('chat_labels');
    }
};
