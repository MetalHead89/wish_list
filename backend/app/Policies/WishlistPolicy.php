<?php
namespace App\Policies;

use App\Models\User;
use App\Models\Wishlist;

class WishlistPolicy
{
    /**
     * Правило: Может ли кто-то обновить (редактировать) вишлист?
     * Ответ: Это разрешено только если ID пользователя, который отправил запрос,
     * строго совпадает с полем user_id (создателем) внутри самого вишлиста.
     */
    public function update(User $user, Wishlist $wishlist): bool
    {
        return $user->id === $wishlist->user_id;
    }

    /**
     * Правило: Можно ли удалить вишлист?
     * Аналогично — удалять чужое запрещено.
     */
    public function delete(User $user, Wishlist $wishlist): bool
    {
        return $user->id === $wishlist->user_id;
    }
}
