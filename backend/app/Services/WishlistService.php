<?php
namespace App\Services;

use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class WishlistService
{
    /**
     * Получить все вишлисты пользователя
     */
    public function getUserWishlists(User $user): Collection
    {
        return $user->wishlists() // идем по связи HasMany к вишлистам
            ->withCount('items')  // автоматически посчитает кол-во items в каждом вишлисте и вернет поле `items_count`
            ->orderByDesc('created_at') // сортируем от новых к старым
            ->get();
    }

    /**
     * Собственно, Создание вишлиста
     */
    public function create(User $user, array $data): Wishlist
    {
        return Wishlist::create([
            'user_id' => $user->id, // привязываем к определенному юзеру
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'is_public' => $data['is_public'] ?? false,
            // Вызываем наш приватный метод для создания красивой ссылки: "Moy vishlist" -> "moy-vishlist"
            'slug' => $this->generateUniqueSlug($data['title']),
        ]);
    }

    /**
     * Обновить вишлист
     */
    public function update(Wishlist $wishlist, array $data): Wishlist
    {
        // Интеллектуальное обновление: если мы поменяли Название, то нужно обновить и красивую ссылку (slug).
        // Иначе ссылка останется от старого названия.
        if (isset($data['title']) && $data['title'] !== $wishlist->title) {
            $data['slug'] = $this->generateUniqueSlug($data['title']);
        }

        $wishlist->update($data); // Сохраняем в БД

        return $wishlist->fresh(); // берем из БД свежую версию только что обновленной модели
    }

    /**
     * Удалить вишлист
     */
    public function delete(Wishlist $wishlist): void
    {
        $wishlist->delete(); // Благодаря 'cascadeOnDelete' в миграции, SQL сразу удалит и все Items внутри
    }

    /**
     * Получить публичный вишлист по slug (для гостей, которые перешли по ссылке)
     */
    public function getPublicBySlug(string $slug): Wishlist
    {
        // with(['user', 'items']) - это Eager Loading (жадная загрузка).
        // Мы просим Laravel достать вишлист И СРАЗУ ЖЕ прицепить к нему создателя вишлиста и весь список желаний.
        // Без этого Laravel бы делал лишние SQL-запросы в тот момент, когда фронтенд попросит список.
        return Wishlist::with(['user', 'items'])
            ->where('slug', $slug)                  // Ищем по ссылке
            ->where('is_public', true)              // Проверяем что он реально публичный, а не приватный
            ->firstOrFail();                        // Отдай первую найденную запись, либо моментально выкинь ошибку 404 (Не найдено)
    }

    /**
     * Генерация уникального slug из title
     * Зачем? Чтобы ссылки были красивыми: mysite.com/w/moj-den-rozhdeniya-2026
     */
    private function generateUniqueSlug(string $title): string
    {
        // Функция Str::slug превращает любой текст в URL-формат, переводя русские буквы в транслит.
        $base = Str::slug($title, '-', 'ru');
        $slug = $base;
        $counter = 1;

        // Пока вишлист с таким слагом уже существует в базе (например у 2-х людей вишлист "Новый год"),
        // мы добавляем к ссылке цифру, чтобы сгенерировать уникальную: novyj-god-1, novyj-god-2.
        while (Wishlist::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
