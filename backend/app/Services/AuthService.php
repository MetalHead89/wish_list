<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Carbon\Carbon;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class AuthService
{
    public function register(array $data): array
    {
        // 1. Создаем пользователя в БД через модель User.
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // 2. Генерируем секретный JWT-токен специально для этого свежесозданного пользователя.
        $token = JWTAuth::fromUser($user);

        // 3. Возвращаем пару токенов.
        return $this->generateTokenPair($user, $token);
    }

    public function login(array $credentials): ?array
    {
        // Сверяем креды и получаем JWT токен
        $token = Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ]);

        if (!$token) {
            return null;
        }

        /** @var \App\Models\User $user */
        $user = Auth::user();
        
        return $this->generateTokenPair($user, $token);
    }

    /**
     * Вспомогательный метод для удобной генерации пары токенов (Access + Refresh)
     */
    public function generateTokenPair(User $user, string $accessToken): array
    {
        // Генерируем обычную длинную случайную строку
        $refreshTokenString = Str::random(60);

        // Сохраняем её в БД
        $user->refreshTokens()->create([
            'token' => $refreshTokenString,
            'expires_at' => Carbon::now()->addDays(30),
        ]);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshTokenString,
            'expires_in' => Auth::factory()->getTTL() * 60 // в секундах
        ];
    }

    public function refresh(string $refreshToken): ?array
    {
        // Найти токен в БД
        $tokenRecord = \App\Models\RefreshToken::where('token', $refreshToken)->first();

        if (!$tokenRecord || $tokenRecord->expires_at->isPast()) {
            return null; // Токен не найден или просрочен
        }

        // Удаляем старый рефреш токен (одноразовый)
        $user = $tokenRecord->user;
        $tokenRecord->delete();

        // Создаем новый Access Token для пользователя
        $newAccessToken = JWTAuth::fromUser($user);

        // Возвращаем новую пару токенов
        return $this->generateTokenPair($user, $newAccessToken);
    }
}
