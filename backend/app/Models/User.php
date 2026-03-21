<?php
namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasMany;

use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    /**
     * $fillable — "белый список" полей для массового заполнения (Mass Assignment).
     * Если мы передаем функции User::create() массив со 100 параметрами (например из формы),
     * Laravel сохранит в БД только эти три поля. Это защищает базу от злоумышленников,
     * которые могут подменить запрос и попытаться передать поле 'is_admin' => true.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * $hidden — поля, которые мы НЕ хотим отдавать наружу.
     * Когда Laravel превратит модель User в JSON (например, для ответа API),
     * он автоматически скроет пароль из ответа.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Связь HasMany ("Имеет много").
     * Это значит: "Один Пользователь имеет много Вишлистов".
     * Благодаря этому мы сможем написать $user->wishlists и
     * Laravel сам за кулисами достанет все вишлисты пользователя из таблицы wishlists.
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * Связь HasMany
     * Один Пользователь имеет много Refresh-токенов
     */
    public function refreshTokens(): HasMany
    {
        return $this->hasMany(RefreshToken::class);
    }

    /**
     * Получить идентификатор, который будет храниться в JWT
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Дополнительные данные, которые будут вшиты в JWT
     */
    public function getJWTCustomClaims()
    {
        return [];
    }
}
