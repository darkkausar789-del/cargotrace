<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $t) {
            $t->decimal('cargo_value', 15, 2)->nullable()->after('volume_m3');   // amount in the original currency
            $t->string('currency', 3)->nullable()->after('cargo_value');          // ISO 4217 code
            $t->decimal('base_value', 15, 2)->nullable()->after('currency');     // converted once, at creation
            $t->string('base_currency', 3)->nullable()->after('base_value');
            $t->decimal('exchange_rate', 18, 8)->nullable()->after('base_currency'); // rate used for that conversion
            $t->dateTime('rate_at')->nullable()->after('exchange_rate');
        });
    }

    public function down(): void
    {
        Schema::table('shipments', fn (Blueprint $t) => $t->dropColumn(['cargo_value', 'currency', 'base_value', 'base_currency', 'exchange_rate', 'rate_at']));
    }
};
