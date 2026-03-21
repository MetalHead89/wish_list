<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wishlist extends Model
{
    // Разрешаем массовое заполнение только для этих полей
    protected $fillable = [
        'user_id',
        'title',
        'description',
        'is_public',
        'slug',
    ];

    /**
     * $casts — автоматическое приведение типов.
     * В БД логические значения часто хранятся как числа (0 или 1).
     * $casts говорит Laravel: "Каждый раз, когда я читаю is_public в коде,
     * отдавай мне строго PHP-тип boolean (true/false), а не строку или число".
     * А при сохранении в базу Laravel сам превратит true->1, false->0.
     */
    protected $casts = [
        'is_public' => 'boolean',
    ];

    /**
     * Связь BelongsTo ("Принадлежит").
     * Говорит Eloquent, что данный вишлист принадлежит одному Пользователю (по полю user_id).
     * Работает так: $owner = $wishlist->user; и у нас в $owner будет лежать готовая модель User.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Связь HasMany ("Имеет много").
     * В одном вишлисте может быть много желаний (Item).
     * Работает так: foreach($wishlist->items as $item) {}
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
