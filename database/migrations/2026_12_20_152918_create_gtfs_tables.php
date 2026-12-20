<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->string('service_id')->primary();
            $table->boolean('monday');
            $table->boolean('tuesday');
            $table->boolean('wednesday');
            $table->boolean('thursday');
            $table->boolean('friday');
            $table->boolean('saturday');
            $table->boolean('sunday');
            $table->date('start_date');
            $table->date('end_date');
        });

        Schema::create('service_exceptions', function (Blueprint $table) {
            $table->string('service_id');
            $table->date('date');
            $table->unsignedTinyInteger('exception_type');

            $table->primary(['service_id', 'date']);
            $table->index('date');
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->string('trip_id')->primary();
            $table->string('service_id')->index();
            $table->string('trip_headsign')->nullable();
            $table->unsignedTinyInteger('direction_id')->nullable();
        });

        Schema::create('stops', function (Blueprint $table) {
            $table->string('stop_id')->primary();
            $table->string('name');
            $table->decimal('stop_lat', 9, 6)->nullable();
            $table->decimal('stop_lon', 9, 6)->nullable();
        });

        Schema::create('stop_times', function (Blueprint $table) {
            $table->string('trip_id');
            $table->string('stop_id');
            $table->string('arrival_time', 8)->nullable();
            $table->string('departure_time', 8)->nullable();
            $table->unsignedSmallInteger('stop_sequence');

            $table->primary(['trip_id', 'stop_sequence']);
            $table->index(['stop_id', 'departure_time']);

            $table->foreign('trip_id')->references('trip_id')->on('trips')->cascadeOnDelete();
            $table->foreign('stop_id')->references('stop_id')->on('stops')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stop_times');
        Schema::dropIfExists('stops');
        Schema::dropIfExists('trips');
        Schema::dropIfExists('service_exceptions');
        Schema::dropIfExists('services');
    }
};
