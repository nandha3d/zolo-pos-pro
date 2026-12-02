<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (! Schema::hasTable('zolo_document_sequences')) {
            Schema::create('zolo_document_sequences', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('company_id')->index();
                $table->unsignedInteger('outlet_id')->default(0)->index();
                $table->string('doc_type', 48);
                $table->string('period_key', 32)->default('ALL');
                $table->unsignedBigInteger('last_number')->default(0);
                $table->timestamps();

                $table->unique(['company_id', 'outlet_id', 'doc_type', 'period_key'], 'zolo_doc_seq_scope_uq');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('zolo_document_sequences');
    }
};
