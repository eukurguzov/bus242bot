<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('round_number');
            $table->unsignedBigInteger('home_team_id');
            $table->unsignedBigInteger('away_team_id');
            $table->unsignedInteger('home_score')->nullable();
            $table->unsignedInteger('away_score')->nullable();
            $table->string('status')->default('scheduled');
            $table->timestamps();

            $table->index(['season_id', 'round_number']);
            // Its (season_id, home_team_id) prefix also backs the home composite foreign key.
            $table->unique(['season_id', 'home_team_id', 'away_team_id']);
            $table->index(['season_id', 'away_team_id']);

            $table->foreign(['season_id', 'home_team_id'])
                ->references(['season_id', 'id'])
                ->on('season_teams')
                ->cascadeOnDelete();
            $table->foreign(['season_id', 'away_team_id'])
                ->references(['season_id', 'id'])
                ->on('season_teams')
                ->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};
