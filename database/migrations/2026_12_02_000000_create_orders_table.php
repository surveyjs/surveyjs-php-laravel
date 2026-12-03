<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Work with Records: the orders a Dynamic Matrix reads and writes through its data source. Real columns,
// one row per record, unlike the JSON documents of the other tables.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();                                  // the source's keyField
            $table->text('customer')->nullable();
            $table->text('country')->nullable();
            $table->text('product')->nullable();
            $table->integer('quantity')->nullable();
            $table->double('amount')->nullable();
            $table->text('ordered_on')->nullable();        // YYYY-MM-DD, so date comparisons are text comparisons
            $table->text('status')->nullable();
            $table->boolean('priority')->default(false);   // 0 or 1
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
