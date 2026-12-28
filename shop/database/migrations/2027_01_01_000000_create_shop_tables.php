<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->string('sku', 40)->primary();
            $table->string('name');
            $table->decimal('price', 12, 2);
            $table->text('facts');
            $table->text('stored_text');
            $table->text('generated_text')->nullable();
        });

        // BR01: a copy of what the ERP says. Only the refresh writes here.
        Schema::create('erp_stock', function (Blueprint $table): void {
            $table->string('sku', 40)->primary();
            $table->foreign('sku')->references('sku')->on('products');
            $table->integer('quantity');
            $table->timestampTz('synced_at');
        });

        Schema::create('order_numbers', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->integer('last_number');
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->string('number', 35)->primary();
            $table->uuid('customer_id')->index();
            $table->string('status', 20)->index();
            $table->decimal('items_total', 12, 2);
            $table->decimal('shipping_total', 12, 2);
            $table->timestampTz('reserved_until');
            $table->timestampTz('paid_at')->nullable()->index();
            $table->string('erp_sales_order', 10)->nullable();
            // Personal data stays in this table and never goes to the ERP or to an AI provider.
            $table->string('customer_name');
            $table->string('customer_email');
            $table->text('shipping_address');
            $table->timestampsTz();
        });

        Schema::create('order_lines', function (Blueprint $table): void {
            $table->string('order_number', 35);
            $table->foreign('order_number')->references('number')->on('orders');
            $table->string('sku', 40);
            $table->foreign('sku')->references('sku')->on('products');
            $table->string('name');
            $table->integer('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->primary(['order_number', 'sku']);
        });

        // BR05: the primary key makes a repeated event a no-op.
        Schema::create('payment_events', function (Blueprint $table): void {
            $table->string('provider_event_id', 100)->primary();
            $table->string('order_number', 35)->index();
            $table->foreign('order_number')->references('number')->on('orders');
            $table->decimal('amount', 12, 2);
            $table->timestampTz('received_at');
        });

        // BR06: the primary key makes a second export impossible to queue.
        Schema::create('erp_outbox', function (Blueprint $table): void {
            $table->string('order_number', 35)->primary();
            $table->foreign('order_number')->references('number')->on('orders');
            $table->string('status', 20);
            $table->integer('attempts');
            $table->text('last_error')->nullable();
            $table->timestampTz('next_attempt_at');
            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('erp_health', function (Blueprint $table): void {
            $table->integer('id')->primary();
            $table->timestampTz('last_success_at')->nullable();
            $table->timestampTz('unavailable_since')->nullable();
            $table->text('last_error')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['erp_health', 'erp_outbox', 'payment_events', 'order_lines', 'orders', 'order_numbers', 'erp_stock', 'products'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
