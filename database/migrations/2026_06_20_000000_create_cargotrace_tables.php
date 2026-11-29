<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->string('role')->default('customer')->index());
        Schema::create('carriers', function (Blueprint $t) {
            $t->id(); $t->string('name')->unique(); $t->string('code', 10)->unique(); $t->timestamps();
        });
        Schema::create('locations', function (Blueprint $t) {
            $t->id(); $t->string('name')->unique(); $t->string('country', 2);
            $t->decimal('latitude', 10, 7); $t->decimal('longitude', 10, 7); $t->timestamps();
        });
        Schema::create('shipments', function (Blueprint $t) {
            $t->id(); $t->string('shipment_number')->unique();
            $t->foreignId('customer_id')->constrained('users');
            $t->foreignId('carrier_id')->constrained();
            $t->foreignId('origin_id')->constrained('locations');
            $t->foreignId('destination_id')->constrained('locations');
            $t->string('cargo_type'); $t->decimal('weight_kg', 10, 2); $t->decimal('volume_m3', 10, 2);
            $t->dateTime('expected_departure'); $t->dateTime('expected_arrival'); $t->dateTime('estimated_arrival');
            $t->string('status')->default('CREATED')->index();
            $t->timestamps();
            $t->index(['customer_id', 'status']);
        });
        Schema::create('shipment_items', function (Blueprint $t) {
            $t->id(); $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->string('description'); $t->unsignedInteger('quantity'); $t->decimal('weight_kg', 10, 2); $t->timestamps();
        });
        Schema::create('tracking_events', function (Blueprint $t) {
            $t->id(); $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->string('event_type')->index(); $t->dateTime('occurred_at');
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('latitude', 10, 7)->nullable(); $t->decimal('longitude', 10, 7)->nullable();
            $t->text('description')->nullable(); $t->foreignId('created_by')->constrained('users'); $t->timestamps();
            $t->index(['shipment_id', 'occurred_at']);
        });
        Schema::create('shipment_exceptions', function (Blueprint $t) {
            $t->id(); $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->string('type'); $t->string('severity'); $t->string('status')->default('OPEN')->index();
            $t->text('description')->nullable(); $t->dateTime('detected_at'); $t->dateTime('resolved_at')->nullable();
            $t->foreignId('reported_by')->constrained('users'); $t->timestamps();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('shipment_id')->nullable()->constrained()->nullOnDelete();
            $t->string('message'); $t->timestamp('read_at')->nullable(); $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id(); $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action'); $t->string('entity_type'); $t->unsignedBigInteger('entity_id');
            $t->text('details')->nullable(); $t->timestamps();
            $t->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'notifications', 'shipment_exceptions', 'tracking_events', 'shipment_items', 'shipments', 'locations', 'carriers'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
    }
};
