<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('device_model', 40)->nullable()->after('device_uid');
        });

        Schema::table('vehicle_telemetry', function (Blueprint $table) {
            $table->smallInteger('altitude')->nullable()->after('heading');
            $table->unsignedTinyInteger('satellites')->nullable()->after('altitude');
            $table->boolean('movement')->nullable()->after('ignition');
            $table->decimal('external_voltage', 6, 3)->nullable()->after('battery_level');
            $table->decimal('backup_battery_voltage', 6, 3)->nullable()->after('external_voltage');
            $table->unsignedTinyInteger('gsm_signal')->nullable()->after('backup_battery_voltage');
            $table->unsignedBigInteger('odometer')->nullable()->after('gsm_signal');
            $table->unsignedSmallInteger('event_io_id')->nullable()->after('odometer');
            $table->json('io')->nullable()->after('event_io_id');
            $table->string('source', 20)->default('api')->after('io');
        });

        Schema::create('vehicle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('severity', 20)->default('warning');
            $table->string('title');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('speed', 8, 2)->nullable();
            $table->bigInteger('value')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['vehicle_id', 'type', 'occurred_at']);
            $table->index(['organization_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_events');
        Schema::table('vehicle_telemetry', function (Blueprint $table) {
            $table->dropColumn(['altitude', 'satellites', 'movement', 'external_voltage', 'backup_battery_voltage', 'gsm_signal', 'odometer', 'event_io_id', 'io', 'source']);
        });
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn('device_model');
        });
    }
};
