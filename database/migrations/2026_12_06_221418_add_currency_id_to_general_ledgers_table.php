<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * An entry is entered in one currency (empty means the company's base currency). The exchange rate is
     * the number of base currency units for one unit of that currency.
     */
    public function up(): void
    {
        Schema::table('general_ledgers', function (Blueprint $table) {
            $table->foreignId('currency_id')->nullable()->after('date')->constrained()->restrictOnDelete();
            $table->decimal('exchange_rate', 18, 8)->nullable()->after('currency_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('general_ledgers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('currency_id');
            $table->dropColumn('exchange_rate');
        });
    }
};
