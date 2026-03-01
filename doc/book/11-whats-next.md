# Глава 11. Что дальше: Redis, CI/CD и масштабирование

---

К этому моменту у нас есть полноценный, задеплоенный в продакшн сервис вишлистов. Поздравляю — это не маленький результат! Но это только начало.

В этой главе мы не будем писать код — мы поговорим о том, что есть дальше, и когда каждый из инструментов действительно нужен.

---

## 11.1 Redis — кеширование и очереди

Redis — это хранилище данных в памяти. Невероятно быстрое (миллисекунды вместо десятков миллисекунд у PostgreSQL), но данные по умолчанию не переживают перезапуск.

Это делает Redis идеальным для **временных данных:**

### Кеширование

```php
// Публичный вишлист — одни и те же данные запрашиваются много раз
// Без кеша: каждый запрос → SELECT в PostgreSQL
// С кешем: первый запрос → PostgreSQL → кеш, остальные → только кеш

$wishlist = Cache::remember("wishlist:{$slug}", ttl: 3600, function () use ($slug) {
    return Wishlist::with(['user', 'items'])
        ->where('slug', $slug)
        ->where('is_public', true)
        ->firstOrFail();
});
```

**Когда нужно:** когда один и тот же тяжёлый запрос выполняется много раз, а данные меняются редко.

**Когда НЕ нужно:** пока нет измеримой проблемы с производительностью. Помни YAGNI.

### Rate Limiting

Redis часто используется для ограничения частоты запросов:

```php
// Ограничить API до 60 запросов в минуту с одного IP
Route::middleware('throttle:60,1')->group(function () {
    Route::post('/wishlists', ...);
});
```

Laravel из коробки поддерживает это через `throttle` middleware, и по умолчанию хранит счётчики в памяти. Для распределённой системы или точности — используют Redis.

### Очереди (Queues)

Очереди — это способ вынести тяжёлые операции за пределы HTTP-запроса.

```
БЕЗ очереди: HTTP запрос → отправить email (3 секунды) → ответ пользователю
С очередью:  HTTP запрос → поставить задачу в очередь (1мс) → ответ пользователю
                                      → воркер берёт задачу → отправить email
```

```php
// Вместо:
Mail::to($user)->send(new WelcomeMail($user)); // блокирует запрос

// Используем очередь:
Mail::to($user)->queue(new WelcomeMail($user)); // мгновенно
```

**Когда нужно:** отправка email, SMS, push-уведомлений; обработка изображений; экспорт в Excel; любые операции дольше 200мс.

---

## 11.2 CI/CD — автоматизация деплоя

Сейчас процесс деплоя ручной: SSH на сервер, `git pull`, `./deploy.sh`. Это работает, но:
- Можно забыть запустить миграции
- Нет проверки что тесты проходят перед деплоем
- Нет автоматического отката при ошибке

**CI/CD (Continuous Integration / Continuous Deployment)** — это автоматический конвейер: ты делаешь `git push` → автоматически запускаются тесты → при успехе — автоматический деплой.

### GitHub Actions

Простой workflow для нашего проекта:

```yaml
# .github/workflows/deploy.yml
name: Deploy

on:
  push:
    branches: [main]

jobs:
  test:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - name: Запускаем тесты Laravel
        run: |
          cd backend
          composer install
          php artisan test

  deploy:
    needs: test  # только если тесты прошли
    runs-on: ubuntu-latest
    steps:
      - name: Деплой на сервер
        uses: appleboy/ssh-action@v1
        with:
          host: ${{ secrets.SERVER_IP }}
          username: deploy
          key: ${{ secrets.SSH_PRIVATE_KEY }}
          script: |
            cd /home/deploy/wishlist-project
            ./deploy.sh
```

**Когда нужно:** когда деплоишь несколько раз в неделю и хочешь автоматических гарантий.

---

## 11.3 Тесты

Мы не писали тесты в этой книге — намеренно. Для изучения они добавили бы сложность. Но для серьёзного проекта тесты обязательны.

### Laravel: Feature Tests

```php
// tests/Feature/WishlistTest.php
class WishlistTest extends TestCase
{
    public function test_user_can_create_wishlist(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/wishlists', [
            'title' => 'На день рождения',
            'is_public' => true,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('title', 'На день рождения');
    }

    public function test_public_wishlist_is_accessible_without_auth(): void
    {
        $wishlist = Wishlist::factory()->create(['is_public' => true]);

        $this->getJson("/api/wishlists/{$wishlist->slug}")
            ->assertStatus(200);
    }
}
```

---

## 11.4 Горизонтальное масштабирование

Наш проект работает на одном сервере. Если нагрузка вырастет настолько, что один сервер перестанет справляться, — нужно горизонтальное масштабирование: несколько серверов за балансировщиком нагрузки.

Для этого понадобится:
- Общее хранилище файлов (S3 вместо локальной файловой системы)
- Внешний Redis для сессий/кеша (а не Redis внутри одного контейнера)
- Database replication (читать с реплики, писать в primary)
- Load Balancer (Nginx, AWS ALB, Cloudflare)

**Когда нужно:** когда один VPS перестаёт справляться с нагрузкой. Это хорошая проблема — значит, у тебя много пользователей. До этого момента — YAGNI.

---

## 11.5 Kubernetes — когда это реально нужно

Kubernetes — система оркестрации контейнеров. Docker Compose — для одного сервера. Kubernetes — для десятков серверов с автомасштабированием.

**Честный ответ:** Kubernetes нужен 1% компаний, которые имеют действительно большую нагрузку и команду DevOps для его поддержки. Для большинства проектов это оверинжиниринг.

Если докатишься до момента, когда Kubernetes реально нужен — у тебя будет бюджет нанять DevOps-инженера, который его настроит.

---

## 11.6 Что изучать дальше

После этой книги у тебя есть фундамент. Что дальше:

**Frontend:**
- Nuxt 4 Layers (модульность)
- Vue 3 performance: `v-memo`, `defineAsyncComponent`
- PWA (Progressive Web App)

**Backend:**
- Laravel Queues + Horizon (мониторинг очередей)
- Laravel Sanctum (альтернатива JWT для SPA)
- API versioning
- Full-text search (Laravel Scout + Meilisearch)

**DevOps:**
- Автоматическое тестирование (GitHub Actions)
- Мониторинг (Sentry для ошибок, Grafana для метрик)
- Бэкапы PostgreSQL

**Архитектура:**
- Event-driven архитектура
- CQRS (Command Query Responsibility Segregation)
- Когда микросервисы действительно нужны

---

## Заключение

Ты прошёл путь от чистого компьютера до полноценного fullstack-проекта в продакшне.

Что ты теперь умеешь:
- Настраивать окружение разработчика (Docker, Git, VS Code)
- Проектировать архитектуру клиент-серверного приложения
- Писать REST API на Laravel с правильным разделением ответственности
- Работать с реляционными базами данных (PostgreSQL, миграции, Eloquent)
- Реализовывать JWT-авторизацию и авторизацию через Telegram
- Настраивать Nginx как Reverse Proxy с SSL
- Строить SSR-приложения на Nuxt 4 с TypeScript и Pinia
- Деплоить на VPS и автоматизировать процесс
- Логировать и мониторить приложение

Это не просто теория — ты реализовал всё это на реальном проекте. Теперь у тебя есть рабочий сайт и понимание того, как он устроен изнутри.

**Следующий шаг** — продолжай строить. Добавь Redis. Напиши тесты. Настрой CI/CD. Каждая новая функция — возможность закрепить знания.

Удачи.

---

*← [Логирование и мониторинг](./10-logging.md)*
