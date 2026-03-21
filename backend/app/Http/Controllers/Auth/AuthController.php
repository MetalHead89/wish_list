<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    // Внедряем (подключаем) наш класс AuthService, чтобы контроллер мог вызывать его методы.
    public function __construct(
        private readonly AuthService $authService
    ) {}

    // Обрабатывает запрос на /api/auth/register
    // RegisterRequest (Form Request) уже внутри себя заочно проверил пароль и email на валидность.
    // Если валидация не прошла, этот метод даже не запустится — Laravel автоматически вернет клиенту ошибку 422.
    public function register(RegisterRequest $request): JsonResponse
    {
        // 1. Берем очищенные и 100% безопасные данные ($request->validated()) и отдаем Сервису на растерзание.
        $result = $this->authService->register($request->validated());

        // 2. Сервис сделал свое дело. Мы возвращаем результат клиенту (фронтенду) в виде JSON.
        // 201 — это HTTP-статус "Создано успешно" (Created).
        return response()->json(array_merge(['user' => $result['user'] ?? Auth::user()], $result), 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        // Пытаемся залогинить пользователя через Сервис
        $result = $this->authService->login($request->validated());

        // Если сервис вернул null (неверный пароль или email не найден), возвращаем ошибку 401 Unauthorized
        if (!$result) {
            return response()->json([
                'message' => 'Неверный email или пароль',
            ], 401);
        }

        // Если всё окей, отдаем токен и данные пользователя
        return response()->json(array_merge(['user' => Auth::user()], $result));
    }

    public function refresh(\Illuminate\Http\Request $request): JsonResponse
    {
        $refreshToken = $request->input('refresh_token');

        if (!$refreshToken) {
            return response()->json(['message' => 'Не передан refresh_token'], 400);
        }

        $result = $this->authService->refresh($refreshToken);

        if (!$result) {
            return response()->json(['message' => 'Неверный или просроченный refresh_token'], 401);
        }

        return response()->json($result);
    }

    public function logout(): JsonResponse
    {
        Auth::logout(); // Сообщаем JWT, что текущий токен больше не действителен

        return response()->json(['message' => 'Выполнен выход']);
    }
}
