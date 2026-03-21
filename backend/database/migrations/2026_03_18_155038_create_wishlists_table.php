<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')              // BIGINT NOT NULL
                ->constrained()                       // FK → users.id
                ->cascadeOnDelete();                  // ON DELETE CASCADE
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->string('slug')->unique();
            $table->timestamps();

            // Индекс для быстрого поиска вишлистов пользователя
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlists');
    }
};
