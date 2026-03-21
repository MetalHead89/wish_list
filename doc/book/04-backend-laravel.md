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
        $wishlist->user_id = \Illuminate\Support\Facades\Auth::id();
        $wishlist->title = $request->title;
        $wishlist->description = $request->description;
        $wishlist->slug = $slug;
        $wishlist->save();
        
        // Отправка письма (а вдруг понадобится?)
        Mail::to(\Illuminate\Support\Facades\Auth::user())->send(new WishlistCreated($wishlist));
        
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

Eloquent — это ORM (Object-Relational Mapping) встроенная в Laravel. Она позволяет работать с таблицами через обычные PHP-классы, не писав ни строчки SQL вручную. Каждая таблица БД имеет соответствующую "Модель".

> В наших моделях открывается тег `<?php`, но нет закрывающего `?>`. Это стандартный подход в PHP (согласно PSR-12): файл, содержащий только классы, не должен закрываться, чтобы случайно не вывести пустые символы в браузер (что ломает отправку заголовков).

Давай создадим 3 модели, которые описывают нашу базу данных, и разберем на их примере основные концепции.

### Модель User (Пользователь)

Модель User часто идет "из коробки" в Laravel, мы лишь дополним её нужными нам связями. Отредактируй файл:

```php
<?php
// app/Models/User.php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class User extends Authenticatable implements JWTSubject
{
    /**
     * $fillable — "белый список" полей для массового заполнения (Mass Assignment).
     * Если мы передаем функции User::create() массив со 100 параметрами (например из формы),
     * Laravel сохранит в БД только эти три поля. Это защищает базу от злоумышленников,
     * которые могут подменить запрос и попытаться передать поле 'is_admin' => true.
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * $hidden — поля, которые мы НЕ хотим отдавать наружу.
     * Когда Laravel превратит модель User в JSON (например, для ответа API),
     * он автоматически скроет пароль из ответа.
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Связь HasMany ("Имеет много").
     * Это значит: "Один Пользователь имеет много Вишлистов".
     * Благодаря этому мы сможем написать $user->wishlists и 
     * Laravel сам за кулисами достанет все вишлисты пользователя из таблицы wishlists.
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    /**
     * Получить идентификатор, который будет храниться в JWT
     */
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    /**
     * Дополнительные данные, которые будут вшиты в JWT
     */
    public function getJWTCustomClaims()
    {
        return [];
    }
}
```

### Модель Wishlist (Список желаний)

```php
<?php
// app/Models/Wishlist.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wishlist extends Model
{
    // Разрешаем массовое заполнение только для этих полей
    protected $fillable = [
        'user_id',
        'title',
        'description',
        'is_public',
        'slug',
    ];

    /**
     * $casts — автоматическое приведение типов.
     * В БД логические значения часто хранятся как числа (0 или 1).
     * $casts говорит Laravel: "Каждый раз, когда я читаю is_public в коде,
     * отдавай мне строго PHP-тип boolean (true/false), а не строку или число".
     * А при сохранении в базу Laravel сам превратит true->1, false->0.
     */
    protected $casts = [
        'is_public' => 'boolean',
    ];

    /**
     * Связь BelongsTo ("Принадлежит").
     * Говорит Eloquent, что данный вишлист принадлежит одному Пользователю (по полю user_id).
     * Работает так: $owner = $wishlist->user; и у нас в $owner будет лежать готовая модель User.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Связь HasMany ("Имеет много").
     * В одном вишлисте может быть много желаний (Item).
     * Работает так: foreach($wishlist->items as $item) {}
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
```

### Модель Item (Желание)

Создай модель `Item` командой: `php artisan make:model Item`

```php
<?php
// app/Models/Item.php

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
```

### Eloquent в действии (Шпаргалка)

Следующий код — это не содержимое какого-то конкретного файла, а **примеры того, как мы будем использовать наши новые модели** внутри Контроллеров или Сервисов. Обрати внимание, насколько методы похожи на обычные английские предложения:

```php
// Получить все вишлисты пользователя напрямую через `where`
$wishlists = Wishlist::where('user_id', $userId)->get();

// Получить все вишлисты пользователя через объект пользователя (магия связи HasMany)
// Это сделает абсолютно то же самое, что строчка выше
$user = User::find($userId);
$wishlists = $user->wishlists;

// Создать вишлист (Laravel пропустит только разрешенные поля из $fillable)
$wishlist = Wishlist::create([
    'user_id' => 1,
    'title' => 'На день рождения',
    'slug' => 'den-rozhdeniya-2026',
]);

// Найти публичный вишлист по slug
// firstOrFail означает: "найди первым или выкинь 404 ошибку, если нет в базе"
$wishlist = Wishlist::where('slug', $slug)
    ->where('is_public', true)
    ->firstOrFail();

// Обновить данные (Mass Assignment)
$wishlist->update(['title' => 'Новое название']);

// Удалить
$wishlist->delete(); // Благодаря каскадному удалению в миграции, все `Item` внутри этого вишлиста тоже удалятся из базы

// Загрузить вишлист вместе с желаниями (Eager Loading - Жадная загрузка)
$wishlist = Wishlist::with('items')
    ->where('slug', $slug)
    ->firstOrFail();
```

> **Что такое Eager Loading (Жадная Загрузка `with`)?** 
> Когда ты просишь базу: "Дай мне список из 10 вишлистов", а потом для каждого вишлиста в цикле вызываешь `$wishlist->items` — у тебя произойдет 1 SQL-запрос на вишлисты + еще 10 запросов на желания для каждого по отдельности. Это называется **проблема N+1 запросов**. Метод `with('items')` просит Laravel подгрузить всё связанное заранее всего за 2 запроса, сильно экономя время базы данных.

---

## 4.7 Маршрутизация API

В Laravel 11 по умолчанию API маршруты (и файл `routes/api.php`) отключены, так как предполагается, что веб-приложение может обойтись без них.
Чтобы они заработали, необходимо зарегистрировать файл `routes/api.php` в конфигурационном файле `bootstrap/app.php` (он находится в корне Laravel-проекта).

```php
// bootstrap/app.php
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php', // Добавь эту строку!
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // ...
```

После этого все API-маршруты можно описывать в `routes/api.php`. Они автоматически получают префикс `/api/`:

```php
<?php
// routes/api.php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\ItemController;
use Illuminate\Support\Facades\Auth;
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
    Route::get('/user', fn () => response()->json(Auth::user()));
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

### Установка пакета

```bash
docker compose exec backend composer require php-open-source-saver/jwt-auth
```

### Публикация конфигурации (vendor:publish)

```bash
docker compose exec backend php artisan vendor:publish \
    --provider="PHPOpenSourceSaver\JWTAuth\Providers\LaravelServiceProvider"
```

> **Что значит «публикация конфигурации» и зачем она нужна?**
> Когда мы устанавливаем сторонний пакет (библиотеку) через `composer`, все его исходные коды скачиваются в системную папку `vendor/`. Файлы внутри `vendor/` трогать разработчику запрещено: при любом обновлении пакета (например, багфиксе) они затрутся свежей версией.
> 
> У библиотеки `jwt-auth` есть файл настроек (время жизни токена, алгоритмы шифрования и т.д.), который по умолчанию тоже спрятан внутри `vendor/`. Команда `vendor:publish` (publish = опубликовать/извлечь) берет этот скрытый файл и **копирует его** в нашу папку проекта `config/` под новым именем `jwt.php`. 

### Настройка Guard (config/auth.php)

В Laravel по умолчанию включена авторизация через сессии и куки (`web` guard). Поскольку мы пишем API, нам нужно переключить систему на **JWT**.
Открой файл `config/auth.php` и внеси следующие изменения:

1. Измени драйвер по умолчанию с `web` на `api`:
```php
    'defaults' => [
        'guard' => env('AUTH_GUARD', 'api'), // <-- меняем 'web' на 'api'
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],
```

2. В массиве `guards` добавь настройку для `api`, указав логику драйвера `jwt`:
```php
    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        'api' => [
            'driver' => 'jwt', // <-- добавляем новый guard
            'provider' => 'users',
        ],
    ],
```

### Генерация ключа

```bash
docker compose exec backend php artisan jwt:secret
```

Эта команда сгенерирует уникальную длинную строку (соль) и автоматически поставит её в файл `backend/.env` как переменную `JWT_SECRET=...`.

> **⚠️ ВАЖНО: Ключи шифрования и Docker**
> Docker Compose запускается из корневой папки, поэтому он берет переменные окружения только из **корневого файла `.env`**. Если переменные там пустые, база будет работать, но шифрование упадет!
> 
> Открой файл `backend/.env`, найди там сгенерированные значения для **`APP_KEY`** (сгенерирован при установке Laravel) и **`JWT_SECRET`** (сгенерирован только что). Скопируй их в свой корневой файл `.env`. 
> 
> После этого обязательно примени изменения к контейнеру:
> ```bash
> docker compose up -d backend
> docker compose exec backend php artisan config:clear
> ```
> Иначе при регистрации/логине ты получишь ошибку 500 "Key cannot be empty" или ошибку о том, что JWT не может подписать токен пустой строкой.
Этим уникальным паролем сервер будет криптографически "подписывать" все выдаваемые токены. Если хакер попытается изменить `user_id` с 5 на 1 прямо внутри своего выданного токена, чтобы "стать админом", подпись не совпадет с `JWT_SECRET`, и сервер отклонит такой токен как поддельный.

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

### Архитектура Access и Refresh токенов

Стандартный JWT-токен живёт недолго (обычно 60 минут), чтобы минимизировать ущерб при его краже. Время его жизни настраивается в параметре `ttl` (Time To Live) в конфигурационном файле `config/jwt.php`. Но заставлять пользователя логиниться каждый час — плохой UX.
Для решения этой проблемы мы используем механизм **двух токенов**:

1. **`access_token` (JWT)**: Короткоживущий токен. Отправляется клиентом в каждом запросе в заголовке `Authorization: Bearer <token>`.
2. **`refresh_token`**: Долгоживущий токен (например, на 30 дней). Это просто длинная случайная криптостойкая строка, которая хранится в нашей базе данных в таблице `refresh_tokens`.

Когда `access_token` "протухает" (истекает `ttl`), клиент ловит от сервера ошибку `401 Unauthorized`. 
Получив ошибку, клиент (незаметно для пользователя) берет свой сохраненный `refresh_token` и отправляет его на специальный эндпоинт `POST /api/auth/refresh`. Сервер проверяет этот токен в базе данных валидным, удаляет его (он одноразовый) и выдает клиенту **новую** пару (новый access и новый refresh).

Именно поэтому наши методы авторизации возвращают сразу два токена:
```json
{
    "access_token": "eyJ...",
    "refresh_token": "SflKxwRJSMe...",
    "expires_in": 3600
}
```
Такой подход (Refresh Token Rotation) считается наиболее безопасным (золотым стандартом) в современных REST API.

---

### Form Requests (Валидация Авторизации)

Прежде чем пустить запрос в контроллер, мы создаем два класса для проверки полей на логин и регистрацию.

```bash
docker compose exec backend php artisan make:request Auth/RegisterRequest
docker compose exec backend php artisan make:request Auth/LoginRequest
```

```php
<?php
// app/Http/Requests/Auth/RegisterRequest.php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; 
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // email должен быть валидным email-ом и уникальным в таблице users
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            // confirmed требует, чтобы фронтенд прислал поле password_confirmation
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}
```

```php
<?php
// app/Http/Requests/Auth/LoginRequest.php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }
}
```

### AuthController

```php
> **Разделение ролей: Контроллеры и Сервисы**
> **Контроллеры** (`AuthController`) — это «двери» нашего приложения. Их главная задача: принять HTTP-запрос (шлюз), проверить права, отдать данные Сервису, забрать результат и красиво упаковать его в JSON. Контроллер **не должен сам** писать длинную логику или делать запросы в БД.
> **Сервисы** (`AuthService`) — это «мозги». Здесь лежит вся бизнес-логика. Сервис ничего не знает про HTTP-запросы или формат JSON. Ему дают массив данных, он делает сложную работу в базе данных (создает пользователя, генерирует токен) и возвращает результат в контроллер. Благодаря этому, мы можем вызвать этот Сервис даже из консольной команды, не привязываясь к HTTP.

```php
<?php
// app/Http/Controllers/Auth/AuthController.php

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
        return response()->json([
            'user' => $result['user'],
            'token' => $result['token'],
        ], 201);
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
        return response()->json([
            'user' => $result['user'],
            'token' => $result['token'],
        ]);
    }

    public function logout(): JsonResponse
    {
        Auth::logout(); // Сообщаем JWT, что текущий токен больше не действителен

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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;

class AuthService
{
    public function register(array $data): array
    {
        // 1. Создаем пользователя в БД через модель User.
        // ОЧЕНЬ ВАЖНО: Пароли никогда нельзя хранить в открытом виде.
        // Hash::make() шифрует пароль криптографическим алгоритмом (Bcrypt),
        // так что даже если базу украдут, пароли останутся в безопасности.
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // 2. Генерируем секретный JWT-токен специально для этого свежесозданного пользователя.
        $token = JWTAuth::fromUser($user);

        // 3. Возвращаем обычный массив обратно Контроллеру.
        return ['user' => $user, 'token' => $token];
    }

    public function login(array $credentials): ?array
    {
        // Метод Auth::attempt() делает магию:
        // Он берет переданный email, ищет его в нашей таблице `users`.
        // Затем он берет переданный пароль, сам хэширует его и сверяет с хэшем из базы.
        // Если всё совпало, он сразу генерирует и возвращает JWT-токен.
        $token = Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
        ]);

        // Если пароли не совпали, вернётся false. Мы передаем контроллеру null как сигнал об ошибке.
        if (!$token) {
            return null;
        }

        // Если всё отлично, возвращаем найденного в БД пользователя (Auth::user()) и его новый токен.
        return ['user' => Auth::user(), 'token' => $token];
    }
}
```

---

## 4.9 WishlistController и WishlistService

Реализуем полный CRUD для вишлистов.

### Form Requests (валидация)

```php
> **Что такое Form Requests? Зачем они нужны?**
> Обычно разработчики пишут валидацию (проверку длины строки, обязательности поля) прямо внутри Контроллера. Но это раздувает код.
> В Laravel мы выносим правила проверки в отдельные классы `FormRequest` (например `StoreWishlistRequest`).
> Перед тем как запрос попадет в Контроллер, он пройдёт через этот класс. Если правила не выполнены (например забыли передать title) — запрос автоматически отклоняется и Laravel возвращает клиенту красивую JSON ошибку с пояснениями. Контроллер даже не узнает об этом плохом запросе.

```php
<?php
// app/Http/Requests/StoreWishlistRequest.php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Проверка прав (кто может выполнять запрос). В нашем случае это решает middleware auth, поэтому ставим true
    }

    /**
     * Правила валидации
     */
    public function rules(): array
    {
        return [
            // Поле 'title' обязательно, это должна быть строка, максимум 255 символов (чтобы влезло в БД)
            'title' => ['required', 'string', 'max:255'],
            
            // Описание можно не передавать (nullable). Но если передали - это должна быть строка до 2000 символов
            'description' => ['nullable', 'string', 'max:2000'],
            
            // is_public обязано быть логическим типом (true/false, или 1/0)
            'is_public' => ['boolean'],
        ];
    }

    /**
     * Пользовательские сообщения об ошибках (перевод на русский)
     */
    public function messages(): array
    {
        return [
            'title.required' => 'Название вишлиста обязательно',
            'title.max' => 'Название не должно превышать 255 символов',
        ];
    }
}
```

```php
<?php
// app/Http/Requests/UpdateWishlistRequest.php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Права теперь проверяются через Gate/Policy в самом контроллере
    }

    public function rules(): array
    {
        return [
            // В Update-запросе поля могут быть не обязательными (иногда меняют только title, иногда description)
            // Поэтому используем sometimes (проверять только если поле передано)
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_public' => ['boolean'],
        ];
    }
}
```

### WishlistService (полная версия)

Здесь мы пишем ту самую бизнес-логику вишлистов.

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
```

### WishlistController (полная версия)

Как видишь, контроллер получился "худым" (тонкий контроллер). Он только перекидывает данные из HTTP в Сервис.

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
```

---

## 4.9.1 Желания (Items): Контроллер и Сервис

Аналогично вишлистам, желания тоже имеют свой контроллер и сервис. Но в этом случае, контроллер желаний часто работает как **вложенный ресурс** (Nested Resource), потому что желание всегда принадлежит какому-то вишлисту. Вдобавок, тут добавляется логика "Бронирования" подарка другими пользователями.

### ItemService

```php
<?php
// app/Services/ItemService.php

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
```

### ItemController

Заметь, что мы передаем в URL сразу два параметра: `api/wishlists/{wishlist}/items`. Laravel достаточно умен, чтобы понять, какой именно вишлист мы имеем в виду, благодаря Route Model Binding.

```php
<?php
// app/Http/Controllers/ItemController.php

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
```

---

## 4.10 Политики авторизации (Policies)

> **Что такое Политики безопасности (Policies) и зачем они нужны?**
> Представь, что Алиса и Боб зарегистрировались. У Алисы вишлист с `id=5`. Боб может отправить POST-запрос `api/wishlists/5` и удалить вишлист Алисы!
> Политики (Policy) — это централизированные правила защиты: «кому разрешено делать что-то над конкретной сущностью в БД».
> Вместо того, чтобы в каждом методе контроллера писать `if ($wishlist->user_id !== $user->id) return error;`, мы описываем эти правила один раз в Policy.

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
```

Laravel автоматически находит Policy, так как его имя совпадает по паттерну с моделью (`Wishlist` -> `WishlistPolicy`). В Контроллере мы просто вызываем `$this->authorize('update', $wishlist)` и вся магия работает.

---

## 4.11 Обработка ошибок и форматирование ответов

> **Для чего нужна настройка исключений?**
> Когда происходит ошибка в приложении (база данных недоступна, нет записи, не пройдена политика безопасности), 
> по умолчанию Laravel выдаст красивую HTML-страницу с огромным отчетом об ошибках.
> Но для React или Vue фронтенда HTML-страница абсолютно бесполезна! API обязано общаться ТОЛЬКО на языке JSON. 
> В Laravel 11 мы можем элегантно настроить перехват ошибок для API-маршрутов прямо в `bootstrap/app.php`.

Открой `bootstrap/app.php` и добавь метод `render` внутрь `withExceptions`:

```php
<?php
// bootstrap/app.php
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    // ...
    ->withMiddleware(function (Middleware $middleware) {
        // Отключаем автоматический редирект неавторизованных пользователей на маршрут 'login'
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Указываем Laravel: "Обрабатывай исключения особым образом для API-запросов"
        $exceptions->render(function (\Throwable $e, \Illuminate\Http\Request $request) {
            
            // Если запрос пришел на адрес API (домен.ком/api/конкретно), отдаём JSON
            if ($request->is('api/*')) {
            
                // match() — это классная фишка PHP 8 (современный switch-case).
                // Тут мы перебираем ТИПЫ возникших ошибок и подсовываем нужный HTTP статус-код.
                return match(true) {
                    
                    // Ошибка валидации (которую мы настроили в Form Requests). Статус 422 - Unprocessable Entity.
                    $e instanceof \Illuminate\Validation\ValidationException => response()->json([
                        'message' => 'Ошибка валидации полей',
                        'errors' => $e->errors(), // Отдаст массив вида: ['title' => ['Название слишком длинное']]
                    ], 422),
                    
                    // Заблокировала Policy-политика (нет прав доступа). Статус 403 - Forbidden
                    $e instanceof \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException => response()->json([
                        'message' => 'У вас нет прав редактировать этот ресурс',
                    ], 403),

                    // Токен JWT протух или не передан. Статус 401 - Unauthorized
                    $e instanceof \Illuminate\Auth\AuthenticationException => response()->json([
                        'message' => 'Необходима авторизация, передайте валидный токен',
                    ], 401),
                    
                    // В контроллере вызвали ->firstOrFail(), но в базе такого ID не оказалось. 404 - Not Found
                    $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException,
                    $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException => response()->json([
                        'message' => 'Запрашиваемый ресурс не найден',
                    ], 404),
                    
                    // Если упало что-то системное (БД упала, синтаксическая ошибка). Статус 500 - Server Error
                    default => response()->json([
                        'message' => 'Внутренняя ошибка сервера: ' . $e->getMessage(),
                    ], 500),
                };
            }
        });
    })->create();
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
