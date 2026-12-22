<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add reminder tracking flags to existing user_todos table
        Schema::table('user_todos', function (Blueprint $table) {
            $table->boolean('reminded_3d')->default(false)->after('due_date');
            $table->boolean('reminded_2d')->default(false)->after('reminded_3d');
            $table->boolean('reminded_1d')->default(false)->after('reminded_2d');
        });

        // Per-user Discord account links
        Schema::create('user_discord_connections', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->unique();
            $table->string('discord_id', 32)->index();
            $table->string('discord_username', 100);
            $table->string('discord_avatar', 255)->nullable();
            $table->timestamps();

            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');
        });

        // Extension Discord Bot & OAuth2 settings
        Schema::create('todolist_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('todolist_settings');
        Schema::dropIfExists('user_discord_connections');

        Schema::table('user_todos', function (Blueprint $table) {
            $table->dropColumn(['reminded_3d', 'reminded_2d', 'reminded_1d']);
        });
    }
};