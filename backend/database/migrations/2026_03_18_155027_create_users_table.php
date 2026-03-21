<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Применить миграцию (создать таблицу)
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();                              // BIGSERIAL PRIMARY KEY
            $table->string('name');                    // VARCHAR(255) NOT NULL
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();    // NULL для Telegram-юзеров
            $table->bigInteger('telegram_id')->nullable()->unique();
            $table->text('avatar_url')->nullable();
            $table->timestamps();                      // created_at + updated_at
        });
    }

    /**
     * Откатить миграцию (удалить таблицу)
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
