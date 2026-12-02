<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tbl_purchase', function (Blueprint $table): void {
            $table->char('operation_key', 64)->nullable()->unique('zolo_purchase_operation_unique');
            $table->char('operation_payload_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tbl_purchase', function (Blueprint $table): void {
            $table->dropUnique('zolo_purchase_operation_unique');
            $table->dropColumn(['operation_key', 'operation_payload_hash']);
        });
    }
};
