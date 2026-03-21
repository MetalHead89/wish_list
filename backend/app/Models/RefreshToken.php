<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefreshToken extends Model
{
    protected $fillable = [
        'user_id',
        'token',
        'expires_at',
    ];

    /**
     * Даты (чтобы expires_at работало как объект Carbon)
     */
    protected $casts = [
        'expires_at' => 'datetime',
    ];

    /**
     * Токен принадлежит Пользователю
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
