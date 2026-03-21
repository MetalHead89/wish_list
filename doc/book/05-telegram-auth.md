# Глава 5. Авторизация через Telegram

---

Telegram стал стандартным способом авторизации в русскоязычных веб-сервисах. Один клик — и пользователь авторизован. Никаких форм, никакого подтверждения email. В этой главе разберём как это работает и реализуем Telegram Login Widget в нашем вишлисте.

---

## 5.1 Два способа интеграции с Telegram

Существует два принципиально разных подхода:

### 1. Telegram Login Widget

Это JavaScript-виджет, который Telegram предоставляет для обычных сайтов. Ты добавляешь скрипт на страницу, появляется кнопка «Войти через Telegram» — при клике открывается окно авторизации в браузере или десктопном приложении.

**Как работает:**
1. Пользователь нажимает кнопку «Войти через Telegram» на нашем сайте
2. Открывается всплывающее окно Telegram
3. Telegram просит подтвердить: «Разрешить сайту wishlist.app использовать ваш аккаунт?»
4. После подтверждения Telegram возвращает данные: `id`, `first_name`, `username`, `photo_url`, `auth_date`, `hash`
5. Мы отправляем эти данные на наш Backend для верификации и выдачи JWT

### 2. Telegram Mini App (Web App)

Это более продвинутый способ — внутри Telegram бота ты открываешь полноценное веб-приложение. Mini App получает данные пользователя напрямую от Telegram через JavaScript SDK.

**Разница:**
- **Widget** — пользователь заходит на сайт через браузер, авторизуется через Telegram
- **Mini App** — пользователь открывает приложение прямо внутри Telegram

Для нашего вишлиста мы реализуем **Widget** — более универсальный подход, работающий для всех пользователей независимо от того, открыли ли они сайт из браузера или из Telegram.

---

## 5.2 Создаём Telegram Bot

Чтобы использовать любой из способов, нужен Telegram Bot — именно к нему привязывается авторизация.

### Через @BotFather

1. Открой Telegram, найди бот `@BotFather`
2. Напиши `/newbot`
3. Задай имя бота: `Wishlist App`
4. Задай username: `wishlist_app_bot` (должен заканчиваться на `bot`)
5. Получишь **Bot Token**: что-то вроде `7123456789:AAF-xxxxxxxxxxxxxxxxxxxxxxxxxxx`

Сохрани токен в `.env`:
```ini
TELEGRAM_BOT_TOKEN=7123456789:AAF-xxxxxxxxxxxxxxxxxxxxxxxxxxx
```

### Указываем домен для виджета

Telegram Widget работает только с заданным доменом. Укажи домен у BotFather:
```
Напиши BotFather: /setdomain
Выбери своего бота
Введи домен: localhost (для разработки)
```

> **Важно:** Для разработки на localhost нужно указать именно `localhost` (без порта). В продакшне указываешь свой настоящий домен.

---

## 5.3 Frontend: добавляем Telegram Widget

В Nuxt 4 добавим компонент с кнопкой Telegram:

```vue
<!-- frontend/components/auth/TelegramLoginButton.vue -->
<template>
  <div ref="telegramContainer" />
</template>

<script setup lang="ts">
const telegramContainer = ref<HTMLElement | null>(null)
const config = useRuntimeConfig()

onMounted(() => {
  if (!telegramContainer.value) return

  // Создаём script-тег с Telegram Widget
  const script = document.createElement('script')
  script.src = 'https://telegram.org/js/telegram-widget.js?22'
  script.setAttribute('data-telegram-login', config.public.telegramBotUsername)
  script.setAttribute('data-size', 'large')
  script.setAttribute('data-radius', '8')
  script.setAttribute('data-onauth', 'onTelegramAuth(user)')
  script.setAttribute('data-request-access', 'write')
  script.async = true

  telegramContainer.value.appendChild(script)

  // Глобальная функция-коллбэк, которую вызовет виджет
  window.onTelegramAuth = async (user: TelegramUser) => {
    await handleTelegramAuth(user)
  }
})

onBeforeUnmount(() => {
  // Чистим за собой
  delete window.onTelegramAuth
})

async function handleTelegramAuth(telegramUser: TelegramUser) {
  const authStore = useAuthStore()

  try {
    await authStore.loginWithTelegram(telegramUser)
    // Перенаправляем в личный кабинет
    navigateTo('/dashboard')
  } catch (error) {
    console.error('Ошибка авторизации через Telegram:', error)
  }
}

// Тип данных, которые возвращает Telegram
interface TelegramUser {
  id: number
  first_name: string
  last_name?: string
  username?: string
  photo_url?: string
  auth_date: number
  hash: string
}

// Расширяем тип Window, чтобы TypeScript не ругался
declare global {
  interface Window {
    onTelegramAuth: (user: TelegramUser) => void
  }
}
</script>
```

---

## 5.4 Backend: верификация данных от Telegram

Это критически важный шаг — нельзя доверять данным, которые пришли от клиента, без проверки. Telegram подписывает данные HMAC-SHA256 хешем, используя токен бота как ключ. Мы проверяем подпись — если она верна, данные точно пришли от Telegram.

### Алгоритм верификации

```php
<?php
// app/Services/TelegramAuthService.php

namespace App\Services;

class TelegramAuthService
{
    /**
     * Проверяет данные от Telegram Login Widget.
     * 
     * Алгоритм (официальный, из документации Telegram):
     * 1. Убрать поле hash из данных
     * 2. Отсортировать оставшиеся поля по ключу
     * 3. Собрать строку вида "key=value\nkey=value..."
     * 4. Создать секретный ключ: SHA256 от Bot Token
     * 5. Вычислить HMAC-SHA256 от строки данных с секретным ключом
     * 6. Сравнить с hash из данных
     */
    public function verify(array $data): bool
    {
        $hash = $data['hash'] ?? null;
        
        if (!$hash) {
            return false;
        }

        // Проверяем свежесть данных (защита от replay-атак)
        // Данные не должны быть старше 24 часов
        if (time() - $data['auth_date'] > 86400) {
            return false;
        }

        // Удаляем hash из массива
        unset($data['hash']);

        // Сортируем по ключу и собираем строку
        ksort($data);
        $dataCheckString = implode("\n", array_map(
            fn($key, $value) => "{$key}={$value}",
            array_keys($data),
            array_values($data)
        ));

        // Секретный ключ: SHA256 от Bot Token (не сам токен!)
        $botToken = config('services.telegram.bot_token');
        $secretKey = hash('sha256', $botToken, true); // true = бинарный формат

        // Считаем HMAC-SHA256
        $computedHash = hash_hmac('sha256', $dataCheckString, $secretKey);

        // Сравниваем (hash_equals защищает от timing-атак)
        return hash_equals($computedHash, $hash);
    }
}
```

> **Что такое timing-атака?** Обычное сравнение строк `===` в PHP прерывается при первом несовпадении символа. Злоумышленник может измерять время ответа и угадывать правильный hash по символу. `hash_equals()` всегда сравнивает строки полностью — время не зависит от того, с какого символа они расходятся.

### AuthController — добавляем Telegram endpoint

```php
<?php
// В AuthController.php добавляем метод:

public function telegram(TelegramAuthRequest $request): JsonResponse
{
    $telegramData = $request->validated();

    // Верифицируем подпись
    if (!$this->telegramAuthService->verify($telegramData)) {
        return response()->json([
            'message' => 'Невалидные данные от Telegram',
        ], 422);
    }

    // Находим или создаём пользователя
    $result = $this->authService->loginOrRegisterViaTelegram($telegramData);

    return response()->json([
        'user' => $result['user'],
        'token' => $result['token'],
    ]);
}
```

### AuthService — loginOrRegisterViaTelegram

```php
<?php
// Добавляем метод в AuthService.php

public function loginOrRegisterViaTelegram(array $telegramData): array
{
    // firstOrCreate: находит существующего или создаёт нового пользователя
    $user = User::firstOrCreate(
        ['telegram_id' => $telegramData['id']], // условие поиска
        [                                         // данные при создании
            'name' => trim(
                ($telegramData['first_name'] ?? '') . ' ' . ($telegramData['last_name'] ?? '')
            ),
            'avatar_url' => $telegramData['photo_url'] ?? null,
        ]
    );

    // Обновляем аватар если он изменился
    if (isset($telegramData['photo_url']) && $user->avatar_url !== $telegramData['photo_url']) {
        $user->update(['avatar_url' => $telegramData['photo_url']]);
    }

    $token = JWTAuth::fromUser($user);

    return $this->generateTokenPair($user, $token);
}
```

---

## 5.5 Конфигурация

Добавим отдельный конфиг для Telegram:

```php
<?php
// config/services.php — добавить блок:
'telegram' => [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'bot_username' => env('TELEGRAM_BOT_USERNAME'),
],
```

```ini
# .env
TELEGRAM_BOT_TOKEN=7123456789:AAF-xxxxxxxxxxxxxxxxxxxxxxxxxxx
TELEGRAM_BOT_USERNAME=wishlist_app_bot
```

```typescript
// nuxt.config.ts
export default defineNuxtConfig({
  runtimeConfig: {
    public: {
      telegramBotUsername: process.env.TELEGRAM_BOT_USERNAME,
    }
  }
})
```

---

## 5.6 Mini App — когда это нужно

Если в будущем захочешь создать бота с командой `/start`, которая открывает твой вишлист прямо в Telegram — это Telegram Mini App. Настройка:

1. В @BotFather: `/newapp` → даёшь URL твоего сайта
2. На фронте добавляешь Telegram SDK (WebApp object)
3. Пользователь появляется из `window.Telegram.WebApp.initDataUnsafe.user`
4. Backend верифицирует `initData` аналогичным способом через HMAC

Для MVP мы ограничимся Widget — этого достаточно.

---

## Итог главы

Что мы сделали:
- Создали Telegram Bot через @BotFather
- Реализовали Telegram Login Widget во Nuxt-компоненте
- Написали `TelegramAuthService` с верификацией подписи по официальному алгоритму
- Добавили endpoint `POST /api/auth/telegram` в Backend
- Разобрали разницу между Widget и Mini App

---

*Следующая глава: [Nginx как Reverse Proxy →](./06-nginx.md)*
