# Глава 4. Backend: Laravel API

---

Laravel — это PHP-фреймворк, который делает разработку backend-приложений элегантной и продуктивной. В этой главе мы установим Laravel, разберём его архитектуру и реализуем весь API нашего вишлиста.

К концу главы у тебя будет:
- Установленный Laravel внутри Docker-контейнера
- Полностью функциональный REST API для вишлиста
- Миграции, создающие схему БД
- JWT-авторизация по Email/Пароль

---

## 4.1 Что такое фреймворк и зачем он нужен

### Разработка без фреймворка

Представь, что тебе нужно написать API без фреймворка. Ты начинаешь с чистого PHP файла:

```php
<?php
// Плохой пример: всё в одном файле, хаос
$method = $_SERVER['REQUEST_METHOD'];
$path = $_SERVER['REQUEST_URI'];

if ($path === '/api/wishlists' && $method === 'GET') {
    $pdo = new PDO('pgsql:host=db;dbname=wishlist', 'user', 'pass');
    $stmt = $pdo->query("SELECT * FROM wishlists");
    $wishlists = $stmt->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode($wishlists);
}

if ($path === '/api/wishlists' && $method === 'POST') {
    // ... ещё 50 строк
}
// ... и так для каждого эндпоинта
```

Проблемы очевидны: нет структуры, нет валидации, нет аутентификации, нет обработки ошибок, нет документации. Добавь всё это сам — и ты написал свой фреймворк, только плохой.

### Что даёт Laravel

Laravel — это набор готовых решений для типичных задач веб-разработки:

| Задача | Laravel уже умеет |
|--------|------------------|
| Маршрутизация | `Route::get('/api/wishlists', ...)` |
| Валидация | `$request->validate(['title' => 'required|max:255'])` |
| Работа с БД | `Wishlist::where('user_id', $userId)->get()` |
| Авторизация | Middleware, Gates, Policies |
| Миграции | `php artisan migrate` |
| Хеширование паролей | `Hash::make($password)` |
| Обработка ошибок | Централизованный Handler |
| Тестирование | PHPUnit из коробки |

Всё это — задокументировано, протестировано, поддерживается сообществом.

---

## 4.2 Установка Laravel

### Через Composer в Docker

Устанавливаем Laravel внутри нашего backend-контейнера. Сначала нам нужен временный контейнер с Composer:

```bash
# Создаём новый Laravel-проект в папку backend/
docker run --rm -v $(pwd)/backend:/app composer:latest \
    create-project laravel/laravel . --prefer-dist

# Или если backend/ уже создана и пустая:
docker run --rm -v $(pwd)/backend:/app -w /app composer:latest \
    create-project laravel/laravel . --prefer-dist
```

Это скачает и установит Laravel со всеми зависимостями. После этого можем запустить полный docker-compose:

```bash
docker compose up -d --build
```

### Проверяем что Laravel работает

```bash
docker compose exec backend php artisan --version
# Laravel Framework 11.x.x
```

```bash
docker compose exec backend php artisan inspire
# "Any fool can write code that a computer can understand. 
#  Good programmers write code that humans can understand."
```

---

## 4.3 Структура проекта Laravel

Откроем папку `backend/`. Вот что там важно:

```
backend/
├── app/
│   ├── Http/
│   │   ├── Controllers/    # Контроллеры (обработчики запросов)
│   │   ├── Middleware/     # Промежуточные обработчики запросов
│   │   └── Requests/       # Form Requests (валидация)
│   ├── Models/             # Модели Eloquent (User, Wishlist, Item)
│   ├── Services/           # Наши сервисные классы (бизнес-логика)
│   └── Exceptions/         # Обработчик исключений
├── config/                 # Конфигурационные файлы
├── database/
│   ├── migrations/         # Миграции схемы БД
│   └── seeders/            # Тестовые данные
├── routes/
│   └── api.php             # Маршруты API
├── storage/
│   └── logs/               # Логи Laravel
├── .env                    # Переменные окружения
└── artisan                 # CLI-инструмент Laravel
```

### Artisan — командный интерфейс Laravel

`artisan` — это CLI (Command Line Interface) Laravel. Всё что можно сделать через него:

```bash
# Запустить все миграции
php artisan migrate

# Создать новый контроллер
php artisan make:controller WishlistController --api

# Создать модель + миграцию + сидер одной командой
php artisan make:model Wishlist -m -s

# Создать Form Request
php artisan make:request StoreWishlistRequest

# Показать все маршруты
php artisan route:list

# Очистить кеш конфигурации
php artisan config:clear

# Открыть REPL (интерактивный PHP-консоль)
php artisan tinker
```

Через `docker compose exec backend` перед `php artisan` — ты выполняешь это внутри контейнера.

---

## 4.4 Подход к архитектуре: тонкие контроллеры, толстые сервисы

Это один из важнейших принципов нашего проекта, и его стоит разобрать подробно.

### Антипаттерн: «жирный контроллер»

Вот как часто пишут новички (и некоторые опытные разработчики):

```php
<?php
// ❌ ПЛОХО: контроллер делает всё сам - валидацию, бизнес-логику, работу с БД
class WishlistController extends Controller
{
    public function store(Request $request)
    {
        // Валидация прямо тут
        if (empty($request->title)) {
            return response()->json(['error' => 'Title required'], 422);
        }
        
        // Генерация slug тут же
        $slug = Str::slug($request->title) . '-' . time();
        
        // Проверка уникальности
        while (Wishlist::where('slug', $slug)->exists()) {
            $slug = Str::slug($request->title) . '-' . rand(1000, 9999);
        }
        
        // Создание вишлиста
        $wishlist = new Wishlist();
        $wishlist->user_id = auth()->id();
        $wishlist->title = $request->title;
        $wishlist->description = $request->description;
        $wishlist->slug = $slug;
        $wishlist->save();
        
        // Отправка письма (а вдруг понадобится?)
        Mail::to(auth()->user())->send(new WishlistCreated($wishlist));
        
        return response()->json($wishlist, 201);
    }
}
```

Что плохого:
- Контроллер знает про slug, бизнес-логику, email — это не его дело
- Если нужно создать вишлист из другого места (команда Artisan, тест) — нужно дублировать код
- Тестировать трудно — нужно поднимать HTTP-запросы

### Правильный подход: разделение ответственности

```php
<?php
// ✅ ХОРОШО: контроллер только принимает запрос и возвращает ответ

// routes/api.php
Route::post('/wishlists', [WishlistController::class, 'store'])
    ->middleware('auth:api');

// app/Http/Requests/StoreWishlistRequest.php
class StoreWishlistRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_public' => ['boolean'],
        ];
    }
}

// app/Http/Controllers/WishlistController.php
class WishlistController extends Controller
{
    public function __construct(
        private readonly WishlistService $wishlistService  // внедрение зависимости
    ) {}

    public function store(StoreWishlistRequest $request): JsonResponse
    {
        // Контроллер: принял запрос (уже валидный), вызвал сервис, вернул ответ
        $wishlist = $this->wishlistService->create(
            user: $request->user(),
            data: $request->validated()  // только провалидированные данные
        );

        return response()->json($wishlist, 201);
    }
}

// app/Services/WishlistService.php
class WishlistService
{
    // Сервис: вся бизнес-логика здесь
    public function create(User $user, array $data): Wishlist
    {
        $slug = $this->generateUniqueSlug($data['title']);
        
        return Wishlist::create([
            'user_id' => $user->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'is_public' => $data['is_public'] ?? false,
            'slug' => $slug,
        ]);
    }

    private function generateUniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        $counter = 1;

        while (Wishlist::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
```

Что хорошего:
- Контроллер — 5 строк, легко читается
- Валидация инкапсулирована в отдельный класс
- Бизнес-логика в `WishlistService` — можно переиспользовать из Artisan команды, теста, другого контроллера
- Тестирование `WishlistService` не требует HTTP-запросов

---

## 4.5 Миграции — версионирование схемы БД

Вместо того чтобы писать SQL вручную, мы описываем структуру таблиц в PHP-классах. Это называется **миграции**.

### Создаём миграции для вишлиста

```bash
# Создаём файлы миграций
docker compose exec backend php artisan make:migration create_users_table
docker compose exec backend php artisan make:migration create_wishlists_table
docker compose exec backend php artisan make:migration create_items_table
```

> **У Laravel уже есть миграция для users!** При установке Laravel создаёт базовую миграцию для пользователей. Нам нужно её модифицировать под наши нужды.

### Миграция для Users

```php
<?php
// database/migrations/xxxx_create_users_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Применить миграцию (создать таблицу)
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();                              // BIGSERIAL PRIMARY KEY
            $table->string('name');                    // VARCHAR(255) NOT NULL
            $table->string('email')->nullable()->unique();
            $table->string('password')->nullable();    // NULL для Telegram-юзеров
            $table->bigInteger('telegram_id')->nullable()->unique();
            $table->text('avatar_url')->nullable();
            $table->timestamps();                      // created_at + updated_at
        });
    }

    /**
     * Откатить миграцию (удалить таблицу)
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
```

### Миграция для Wishlists

```php
<?php
// database/migrations/xxxx_create_wishlists_table.php
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')              // BIGINT NOT NULL
                ->constrained()                       // FK → users.id
                ->cascadeOnDelete();                  // ON DELETE CASCADE
            $table->string('title');
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false);
            $table->string('slug')->unique();
            $table->timestamps();
            
            // Индекс для быстрого поиска вишлистов пользователя
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wishlists');
    }
};
```

### Миграция для Items

```php
<?php
// database/migrations/xxxx_create_items_table.php
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wishlist_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('title');
            $table->text('link')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->text('image_url')->nullable();
            $table->boolean('is_reserved')->default(false);
            $table->string('reserved_by')->nullable();
            $table->timestamps();
            
            $table->index('wishlist_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
```

### Запускаем миграции

```bash
docker compose exec backend php artisan migrate
```

Вывод:
```
INFO  Running migrations.  
  2024_01_01_000000_create_users_table ........................... 28ms DONE
  2024_01_01_000001_create_wishlists_table ........................ 22ms DONE
  2024_01_01_000002_create_items_table ........................... 19ms DONE
```

Теперь таблицы существуют в PostgreSQL! Проверим:

```bash
docker compose exec db psql -U wishlist_user -d wishlist -c "\dt"
```

---

## 4.6 Eloquent ORM — работа с БД через объекты

Eloquent — это ORM (Object-Relational Mapping) Laravel. Он позволяет работать с таблицами через PHP-классы, не писав SQL вручную.

### Модель Wishlist

```php
<?php
// app/Models/Wishlist.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wishlist extends Model
{
    /**
     * Поля, которые можно массово заполнять.
     * Защита от Mass Assignment уязвимости.
     */
    protected $fillable = [
        'user_id',
        'title',
        'description',
        'is_public',
        'slug',
    ];

    /**
     * Типы полей для автоматического приведения
     */
    protected $casts = [
        'is_public' => 'boolean',
    ];

    /**
     * Связь: вишлист принадлежит пользователю
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Связь: вишлист содержит много желаний
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
```

### Eloquent в действии

```php
// Получить все вишлисты пользователя
$wishlists = Wishlist::where('user_id', $userId)->get();

// Создать вишлист
$wishlist = Wishlist::create([
    'user_id' => 1,
    'title' => 'На день рождения',
    'slug' => 'den-rozhdeniya-2026',
]);

// Найти публичный вишлист по slug
$wishlist = Wishlist::where('slug', $slug)
    ->where('is_public', true)
    ->firstOrFail();  // 404 если не найден

// Загрузить вишлист вместе с желаниями (eager loading)
$wishlist = Wishlist::with('items')
    ->where('slug', $slug)
    ->firstOrFail();

// Обновить
$wishlist->update(['title' => 'Новое название']);

// Удалить
$wishlist->delete();
```

> **Что такое Eager Loading?** Когда ты запрашиваешь список вишлистов, а потом для каждого отдельным запросом получаешь желания — это называется «проблема N+1 запросов»: 1 запрос на список + N запросов на желания каждого. `with('items')` решает это: Eloquent загружает всё нужное за 2 запроса, независимо от количества вишлистов.

---

## 4.7 Маршрутизация API

Все API-маршруты описываются в `routes/api.php`. Маршруты автоматически получают префикс `/api/`:

```php
<?php
// routes/api.php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\ItemController;
use Illuminate\Support\Facades\Route;

// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
// Публичные маршруты (без авторизации)
// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Route::post('/auth/register', [AuthController::class, 'register']);
Route::post('/auth/login', [AuthController::class, 'login']);
Route::post('/auth/telegram', [AuthController::class, 'telegram']);

// Публичная страница вишлиста
Route::get('/wishlists/{slug}', [WishlistController::class, 'showBySlug']);

// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
// Защищённые маршруты (только для авторизованных)
// ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Route::middleware('auth:api')->group(function () {
    
    // Профиль
    Route::get('/user', fn () => response()->json(auth()->user()));
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    // Вишлисты
    Route::apiResource('wishlists', WishlistController::class)
        ->except(['show']); // show заменён на showBySlug

    // Желания (вложенный ресурс)
    Route::apiResource('wishlists.items', ItemController::class);

    // Бронирование (отдельный endpoint)
    Route::post('/items/{item}/reserve', [ItemController::class, 'reserve']);
    Route::post('/items/{item}/unreserve', [ItemController::class, 'unreserve']);
});
```

> **Что такое `apiResource`?** Это макрос Laravel, который регистрирует сразу 5 маршрутов для CRUD-операций:
> ```
> GET    /wishlists           → index  (список)
> POST   /wishlists           → store  (создать)
> GET    /wishlists/{id}      → show   (получить один)
> PUT    /wishlists/{id}      → update (обновить)
> DELETE /wishlists/{id}      → destroy(удалить)
> ```

Посмотреть все маршруты:
```bash
docker compose exec backend php artisan route:list
```

---

## 4.8 JWT-авторизация

Мы используем библиотеку `php-open-source-saver/jwt-auth` — активно поддерживаемый fork популярного `tymondesigns/jwt-auth`.

### Установка

```bash
docker compose exec backend composer require php-open-source-saver/jwt-auth

# Публикуем конфигурацию
docker compose exec backend php artisan vendor:publish \
    --provider="PHPOpenSourceSaver\JWTAuth\Providers\LaravelServiceProvider"

# Генерируем секретный ключ для подписи JWT
docker compose exec backend php artisan jwt:secret
```

Последняя команда добавит `JWT_SECRET=...` в `.env`.

### Как работает JWT

```
Клиент                    Сервер
   │                        │
   │  POST /api/auth/login  │
   │  { email, password }   │
   │ ─────────────────────► │
   │                        │  Проверяет email/password
   │                        │  Создаёт JWT (подписывает секретом)
   │  200 OK                │
   │  { token: "eyJ..." }   │
   │ ◄───────────────────── │
   │                        │
   │  GET /api/wishlists     │
   │  Authorization: Bearer  │
   │     eyJ...              │
   │ ─────────────────────► │
   │                        │  Проверяет подпись JWT
   │                        │  Декодирует user_id из payload
   │                        │  Выполняет запрос
   │  200 OK { wishlists }  │
   │ ◄───────────────────── │
```

JWT состоит из трёх частей, разделённых точкой: `header.payload.signature`

```
eyJhbGciOiJIUzI1NiJ9.    ← header (алгоритм)
eyJzdWIiOiIxMjMifQ.       ← payload (данные: user_id, срок действия)
SflKxwRJSMeKKF2QT4fwpA   ← signature (подпись)
```

Сервер не хранит токены — он просто проверяет что подпись корректна (значит, токен выдан нашим сервером и не изменён).

### AuthController

```php
<?php
// app/Http/Controllers/Auth/AuthController.php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register($request->validated());

        return response()->json([
            'user' => $result['user'],
            'token' => $result['token'],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login($request->validated());

        if (!$result) {
            return response()->json([
                'message' => 'Неверный email или пароль',
            ], 401);
        }

        return response()->json([
            'user' => $result['user'],
            'token' => $result['token'],
        ]);
    }

    public function logout(): JsonResponse
    {
        auth()->logout();

        return response()->json(['message' => 'Выполнен выход']);
    }
}
```

### AuthService

```php
<?php
// app/Services/AuthService.php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class AuthService
{
    public function register(array $data): array
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        $token = JWTAuth::fromUser($user);

        return ['user' => $user, 'token' => $token];
    }

    public function login(array $credentials): ?array
    {
        $token = auth()->attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ]);

        if (!$token) {
            return null;
        }

        return ['user' => auth()->user(), 'token' => $token];
    }
}
```

---

## 4.9 WishlistController и WishlistService

Реализуем полный CRUD для вишлистов.

### Form Requests (валидация)

```php
<?php
// app/Http/Requests/StoreWishlistRequest.php
class StoreWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // авторизация проверяется middleware
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Название вишлиста обязательно',
            'title.max' => 'Название не должно превышать 255 символов',
        ];
    }
}
```

### WishlistService (полная версия)

```php
<?php
// app/Services/WishlistService.php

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
        return $user->wishlists()
            ->withCount('items')  // добавит поле items_count
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * Создать вишлист
     */
    public function create(User $user, array $data): Wishlist
    {
        return Wishlist::create([
            'user_id' => $user->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'is_public' => $data['is_public'] ?? false,
            'slug' => $this->generateUniqueSlug($data['title']),
        ]);
    }

    /**
     * Обновить вишлист
     */
    public function update(Wishlist $wishlist, array $data): Wishlist
    {
        // Регенерируем slug если изменился title
        if (isset($data['title']) && $data['title'] !== $wishlist->title) {
            $data['slug'] = $this->generateUniqueSlug($data['title']);
        }

        $wishlist->update($data);

        return $wishlist->fresh(); // возвращаем свежие данные из БД
    }

    /**
     * Удалить вишлист
     */
    public function delete(Wishlist $wishlist): void
    {
        $wishlist->delete(); // CASCADE удалит и все items
    }

    /**
     * Получить публичный вишлист по slug (для гостей)
     */
    public function getPublicBySlug(string $slug): Wishlist
    {
        return Wishlist::with(['user', 'items'])
            ->where('slug', $slug)
            ->where('is_public', true)
            ->firstOrFail(); // 404 если не найден или не публичный
    }

    /**
     * Генерация уникального slug из title
     */
    private function generateUniqueSlug(string $title): string
    {
        $base = Str::slug($title, '-', 'ru'); // поддержка русских символов
        $slug = $base;
        $counter = 1;

        while (Wishlist::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
```

### WishlistController (полная версия)

```php
<?php
// app/Http/Controllers/WishlistController.php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWishlistRequest;
use App\Http\Requests\UpdateWishlistRequest;
use App\Models\Wishlist;
use App\Services\WishlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function __construct(
        private readonly WishlistService $wishlistService
    ) {}

    // GET /api/wishlists
    public function index(Request $request): JsonResponse
    {
        $wishlists = $this->wishlistService->getUserWishlists($request->user());

        return response()->json($wishlists);
    }

    // POST /api/wishlists
    public function store(StoreWishlistRequest $request): JsonResponse
    {
        $wishlist = $this->wishlistService->create(
            user: $request->user(),
            data: $request->validated()
        );

        return response()->json($wishlist, 201);
    }

    // GET /api/wishlists/{slug} (публичная, без авторизации)
    public function showBySlug(string $slug): JsonResponse
    {
        $wishlist = $this->wishlistService->getPublicBySlug($slug);

        return response()->json($wishlist);
    }

    // PUT /api/wishlists/{wishlist}
    public function update(UpdateWishlistRequest $request, Wishlist $wishlist): JsonResponse
    {
        // Проверяем что пользователь владеет этим вишлистом
        $this->authorize('update', $wishlist);

        $wishlist = $this->wishlistService->update($wishlist, $request->validated());

        return response()->json($wishlist);
    }

    // DELETE /api/wishlists/{wishlist}
    public function destroy(Request $request, Wishlist $wishlist): JsonResponse
    {
        $this->authorize('delete', $wishlist);

        $this->wishlistService->delete($wishlist);

        return response()->json(null, 204);
    }
}
```

---

## 4.10 Политики авторизации (Policies)

Мы используем `$this->authorize('update', $wishlist)` — это Laravel Policy. Policy — это класс, который определяет, может ли пользователь выполнить действие над моделью.

```bash
docker compose exec backend php artisan make:policy WishlistPolicy --model=Wishlist
```

```php
<?php
// app/Policies/WishlistPolicy.php

namespace App\Policies;

use App\Models\User;
use App\Models\Wishlist;

class WishlistPolicy
{
    /**
     * Можно ли обновить вишлист?
     * Только владелец может редактировать свой вишлист.
     */
    public function update(User $user, Wishlist $wishlist): bool
    {
        return $user->id === $wishlist->user_id;
    }

    /**
     * Можно ли удалить?
     */
    public function delete(User $user, Wishlist $wishlist): bool
    {
        return $user->id === $wishlist->user_id;
    }
}
```

Laravel автоматически находит Policy для модели по имени. `WishlistPolicy` применяется к `Wishlist`.

---

## 4.11 Обработка ошибок и форматирование ответов

Для JSON API важно возвращать консистентные ответы. Настроим централизованную обработку ошибок:

```php
<?php
// app/Exceptions/Handler.php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class Handler extends ExceptionHandler
{
    public function register(): void
    {
        // Обрабатываем все исключения и возвращаем JSON (для API)
        $this->renderable(function (\Throwable $e, $request) {
            if ($request->is('api/*')) {
                return $this->handleApiException($e);
            }
        });
    }

    private function handleApiException(\Throwable $e): \Illuminate\Http\JsonResponse
    {
        return match(true) {
            $e instanceof ValidationException => response()->json([
                'message' => 'Ошибка валидации',
                'errors' => $e->errors(),
            ], 422),
            
            $e instanceof AuthenticationException => response()->json([
                'message' => 'Необходима авторизация',
            ], 401),
            
            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => response()->json([
                'message' => 'Ресурс не найден',
            ], 404),
            
            default => response()->json([
                'message' => 'Внутренняя ошибка сервера',
            ], 500),
        };
    }
}
```

---

## 4.12 Тестирование API

Прежде чем переходить к Frontend, убедимся что API работает. Используем встроенный в VS Code REST Client (файл `.http`):

```http
### Регистрация
POST http://localhost/api/auth/register
Content-Type: application/json

{
  "name": "Иван Иванов",
  "email": "ivan@example.com",
  "password": "password123",
  "password_confirmation": "password123"
}

### Вход
POST http://localhost/api/auth/login
Content-Type: application/json

{
  "email": "ivan@example.com",
  "password": "password123"
}

### Создать вишлист (вставь token из ответа login)
POST http://localhost/api/wishlists
Content-Type: application/json
Authorization: Bearer {{token}}

{
  "title": "На день рождения 2026",
  "description": "Мои желания",
  "is_public": true
}

### Получить мои вишлисты
GET http://localhost/api/wishlists
Authorization: Bearer {{token}}

### Публичный вишлист (без авторизации)
GET http://localhost/api/wishlists/na-den-rozhdeniya-2026
```

Сохрани это в файл `api-test.http` и открой в VS Code — появится кнопка «Send Request» над каждым запросом.

---

## Итог главы

Что мы сделали:
- Установили Laravel в Docker-контейнере
- Разобрали архитектуру: тонкие контроллеры, толстые сервисы
- Создали миграции — схема БД воспроизводима одной командой
- Познакомились с Eloquent ORM — работа с БД без SQL
- Настроили маршрутизацию API
- Реализовали JWT-авторизацию
- Написали полный CRUD для вишлистов с разделением ответственности
- Настроили централизованную обработку ошибок

---

*Следующая глава: [Авторизация через Telegram →](./05-telegram-auth.md)*
