<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shopee_returns')) {
            return;
        }

        Schema::create('shopee_returns', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cabang_id')->nullable();
            $table->unsignedBigInteger('marketplace_id')->nullable();
            $table->unsignedBigInteger('project_mp_id')->nullable();
            $table->string('shop_id', 50)->nullable();
            $table->string('return_sn', 100);
            $table->string('order_sn', 100)->nullable();
            $table->string('nota', 100)->nullable();
            $table->string('status', 30)->nullable();
            $table->string('return_solution', 30)->nullable();
            $table->string('reason', 255)->nullable();
            $table->text('text_reason')->nullable();
            $table->string('buyer_username', 100)->nullable();
            $table->decimal('refund_amount', 15, 2)->nullable();
            $table->string('currency', 10)->nullable();
            $table->string('tracking_number', 100)->nullable();
            $table->string('logistics_status', 100)->nullable();
            $table->string('return_refund_request_type', 100)->nullable();
            $table->string('validation_type', 100)->nullable();
            $table->json('items')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamp('due_date')->nullable();
            $table->timestamp('shopee_create_time')->nullable();
            $table->timestamp('shopee_update_time')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamp('detail_synced_at')->nullable();
            $table->timestamp('stock_restored_at')->nullable();
            $table->string('stock_restore_note', 500)->nullable();
            $table->timestamps();

            $table->unique('return_sn');
            $table->index(['order_sn']);
            $table->index(['status']);
            $table->index(['cabang_id', 'status']);
            $table->index(['shopee_create_time']);

            $table->foreign('cabang_id')->references('id')->on('cabangs')->onUpdate('cascade')->onDelete('set null');
            $table->foreign('marketplace_id')->references('id')->on('marketplaces')->onUpdate('cascade')->onDelete('set null');
            $table->foreign('project_mp_id')->references('id')->on('project_mps')->onUpdate('cascade')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shopee_returns');
    }
};
