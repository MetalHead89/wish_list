<?php
namespace App\Services;

use App\Models\Item;
use App\Models\Wishlist;

class ItemService
{
    /**
     * Создать новое желание в вишлисте
     */
    public function create(Wishlist $wishlist, array $data): Item
    {
        // Вместо Item::create() мы можем использовать связь $wishlist->items()->create(),
        // чтобы Laravel сам подставил нужный wishlist_id в базу.
        return $wishlist->items()->create([
            'title' => $data['title'],
            'link' => $data['link'] ?? null,
            'price' => $data['price'] ?? null,
            'image_url' => $data['image_url'] ?? null,
        ]);
    }

    /**
     * Забронировать желание (подарок)
     */
    public function reserve(Item $item, string $reservedByName): Item
    {
        // Бронебойная логика: нельзя забронировать то, что уже занято
        if ($item->is_reserved) {
            abort(400, 'Это желание уже забронировано кем-то другим');
        }

        $item->update([
            'is_reserved' => true,
            'reserved_by' => $reservedByName,
        ]);

        return $item;
    }

    /**
     * Снять бронь
     */
    public function unreserve(Item $item, string $unreservedByName): Item
    {
        // Допускаем отмену только если совпадает имя, чтобы кто попало не снимал бронь
        if ($item->reserved_by !== $unreservedByName) {
            abort(403, 'Вы можете отменить только свою бронь');
        }

        $item->update([
            'is_reserved' => false,
            'reserved_by' => null,
        ]);

        return $item;
    }

    // ... методы update и delete пишутся аналогично WishlistService
}
