<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_announcements', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('created_by');
            $table->string('title', 150);
            $table->text('message');
            $table->enum('severity', ['info', 'warning', 'danger', 'success'])->default('info');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_dismissible')->default(true);
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->onDelete('cascade');

            $table->index(['is_active', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_announcements');
    }
};