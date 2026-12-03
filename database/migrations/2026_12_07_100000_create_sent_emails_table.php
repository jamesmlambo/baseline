<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every email the system sends (invoices, quotations, booking emails, daily reports, staff alerts…),
 * for the admin "Emails" section. Addresses and contents are personal data, so they are encrypted.
 * Earlier invoice and quotation emails are brought in from their email history (without contents).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sent_emails', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 32);
            $table->string('mailable')->nullable();
            $table->text('subject')->nullable();
            $table->text('recipients');
            $table->text('cc')->nullable();
            $table->text('html_body')->nullable();
            $table->text('text_body')->nullable();
            $table->jsonb('attachments')->nullable();
            $table->nullableMorphs('related');
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('sent_at');
            $table->timestampsTz();

            $table->index(['kind', 'sent_at']);
            $table->index('sent_at');
        });

        $this->bringInDocumentEmails();
    }

    public function down(): void
    {
        Schema::dropIfExists('sent_emails');
    }

    /**
     * Invoice and quotation emails sent before this section existed: who, when, which document.
     */
    private function bringInDocumentEmails(): void
    {
        $kinds = ['App\\Models\\Invoice' => ['invoice', 'invoices', 'Invoice'], 'App\\Models\\Quotation' => ['quotation', 'quotations', 'Quotation']];

        foreach (DB::table('document_deliveries')->where('channel', 'email')->orderBy('id')->get() as $delivery) {
            if (! isset($kinds[$delivery->document_type])) {
                continue;
            }

            [$kind, $table, $label] = $kinds[$delivery->document_type];
            $number = DB::table($table)->where('id', $delivery->document_id)->value('number');

            DB::table('sent_emails')->insert([
                'kind' => $kind,
                'subject' => $number !== null ? "{$label} {$number}" : $label,
                'recipients' => $delivery->recipient,
                'related_type' => $delivery->document_type,
                'related_id' => $delivery->document_id,
                'sent_by' => $delivery->sent_by,
                'sent_at' => $delivery->sent_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
};
