<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            // Personal data, like the rest of the address: never sent to the ERP or to an AI provider.
            $table->string('shipping_street', 120)->nullable();
            $table->string('shipping_house_number', 10)->nullable();
            $table->string('shipping_box', 10)->nullable();
            $table->string('shipping_postcode', 10)->nullable();
            $table->string('shipping_city', 80)->nullable();
            $table->char('shipping_country', 2)->nullable();
            // Free text of the first orders. Splitting it would be guessing, so it stays as the customer wrote it.
            $table->text('shipping_address')->nullable()->change();
        });
    }
};
