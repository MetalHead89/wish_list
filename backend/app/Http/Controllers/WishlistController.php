<?php
namespace App\Http\Controllers;

use App\Http\Requests\StoreWishlistRequest;
use App\Http\Requests\UpdateWishlistRequest;
use App\Models\Wishlist;
use App\Services\WishlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class WishlistController extends Controller
{
    // Внедряем сервис, который будет делать всю тяжелую работу
    public function __construct(
        private readonly WishlistService $wishlistService
    ) {}

    // Метод GET /api/wishlists — показать список
    public function index(Request $request): JsonResponse
    {
        $wishlists = $this->wishlistService->getUserWishlists($request->user());

        return response()->json($wishlists);
    }

    // Метод POST /api/wishlists — создать новый
    // Напоминаю: сюда запрос попадает ТОЛЬКО если он прошел строгую валидацию StoreWishlistRequest
    public function store(StoreWishlistRequest $request): JsonResponse
    {
        $wishlist = $this->wishlistService->create(
            user: $request->user(),
            data: $request->validated() // берем только проверенные данные
        );

        return response()->json($wishlist, 201); // отдаем клиенту JSON только что созданного вишлиста
    }

    // Метод GET /api/wishlists/{slug} (публичная ссылка для гостей сайта)
    public function showBySlug(string $slug): JsonResponse
    {
        $wishlist = $this->wishlistService->getPublicBySlug($slug);

        return response()->json($wishlist);
    }

    // Метод PUT/PATCH /api/wishlists/{wishlist} — обновить настройки вишлиста (название/описание)
    public function update(UpdateWishlistRequest $request, Wishlist $wishlist): JsonResponse
    {
        // Важный момент безопасности: Проверяем, что пользователь реально владеет ИМЕННО ЭТИМ вишлистом.
        // Иначе хакер Вася мог бы передать ID чужого вишлиста и переименовать его.
        // В Laravel 11 для этого используется фасад Gate::authorize(). Эта авторизация работает через "Policy", о котором пишу ниже.
        Gate::authorize('update', $wishlist);

        // Отдаем команду Сервису на обновление
        $wishlist = $this->wishlistService->update($wishlist, $request->validated());

        return response()->json($wishlist);
    }

    // Метод DELETE /api/wishlists/{wishlist} — удалить
    public function destroy(Request $request, Wishlist $wishlist): JsonResponse
    {
        // Если ты не владелец вишлиста, система дальше не пустит (выдаст ошибку 403 Forbidden)
        Gate::authorize('delete', $wishlist);

        // Владелец? Удаляем.
        $this->wishlistService->delete($wishlist);

        return response()->json(null, 204); // 204 значит "Все окей, ресурс удален, отдавать нечего"
    }
}
