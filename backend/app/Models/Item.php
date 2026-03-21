<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Item extends Model
{
    protected $fillable = [
        'wishlist_id',
        'title',
        'link',
        'price',
        'image_url',
        'is_reserved',
        'reserved_by',
    ];

    protected $casts = [
        'is_reserved' => 'boolean',     // приводим к строгим true/false
        'price' => 'decimal:2',         // приводим цену к числу с двумя знаками после запятой
    ];

    /**
     * Данное желание принадлежит конкретному вишлисту (по полю wishlist_id)
     */
    public function wishlist(): BelongsTo
    {
        return $this->belongsTo(Wishlist::class);
    }
}
