<?php
namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\Wishlist;
use App\Services\ItemService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ItemController extends Controller
{
    public function __construct(
        private readonly ItemService $itemService
    ) {}

    // Обрати внимание: мы получаем и $wishlist, и данные запроса (валидацию пропускаем для краткости)
    public function store(Request $request, Wishlist $wishlist): JsonResponse
    {
        // Чтобы добавить подарок, пользователь должен владеть этим вишлистом
        Gate::authorize('update', $wishlist);

        // Простая валидация прямо тут (в реальном проекте выносим в StoreItemRequest)
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'link' => 'nullable|url',
            'price' => 'nullable|numeric',
            'image_url' => 'nullable|url',
        ]);

        $item = $this->itemService->create($wishlist, $validated);

        return response()->json($item, 201);
    }

    // Бронирование (отдельный Route: /api/items/{item}/reserve)
    public function reserve(Request $request, Item $item): JsonResponse
    {
        $validated = $request->validate([
            'reserved_by' => 'required|string|max:50'
        ]);

        $item = $this->itemService->reserve($item, $validated['reserved_by']);

        return response()->json(['message' => 'Успешно забронировано', 'item' => $item]);
    }
}
