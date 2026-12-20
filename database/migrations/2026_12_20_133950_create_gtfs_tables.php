<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stops', function (Blueprint $table) {
            $table->id();
            $table->string('stop_id')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->string('trip_id')->unique();
            $table->string('route_id');
            $table->string('service_id');
            $table->timestamps();
        });

        Schema::create('stop_times', function (Blueprint $table) {
            $table->id();
            $table->string('trip_id');
            $table->string('stop_id');
            $table->string('departure_time');
            $table->timestamps();

            $table->index(['stop_id', 'departure_time']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stop_times');
        Schema::dropIfExists('trips');
        Schema::dropIfExists('stops');
    }
};
