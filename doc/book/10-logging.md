# Глава 10. Логирование и мониторинг

---

Приложение в продакшне обязательно будет падать. Не потому что ты плохо написал код — просто так устроен мир: неожиданные нагрузки, сторонние сервисы которые не отвечают, баги которые не воспроизвелись на dev. Логирование — это твои глаза на сервере.

---

## 10.1 Зачем логировать

Без логов при ошибке ты видишь только «что-то пошло не так». С логами — «в 03:42 пользователь ivan@example.com вызвал POST /api/wishlists, получил исключение: SQLSTATE[23000]: Duplicate entry для slug "den-rozhdeniya"».

Уровни логирования (от менее к более критичному):

| Уровень | Когда использовать |
|---------|-------------------|
| `debug` | Отладочные данные для разработки |
| `info` | Нормальные события (пользователь авторизовался) |
| `warning` | Что-то необычное, но не сломанное |
| `error` | Ошибка, которая помешала выполнить операцию |
| `critical` | Серьёзная ошибка, требующая немедленного внимания |

---

## 10.2 Логирование в Laravel

Laravel использует библиотеку Monolog под капотом и предоставляет удобный фасад `Log`.

### Где хранятся логи

По умолчанию Laravel пишет логи в `storage/logs/`. Канал `daily` создаёт файл на каждый день:

```
storage/logs/
├── laravel-2026-02-28.log
├── laravel-2026-03-01.log
└── laravel-2026-03-02.log
```

Конфигурация в `config/logging.php`:

```php
'channels' => [
    'daily' => [
        'driver' => 'daily',
        'path' => storage_path('logs/laravel.log'),
        'level' => env('LOG_LEVEL', 'debug'),
        'days' => 14,  // хранить логи 14 дней
    ],
],
```

### Использование в коде

```php
use Illuminate\Support\Facades\Log;

// Информационное сообщение
Log::info('Пользователь авторизовался', [
    'user_id' => $user->id,
    'method' => 'telegram',
]);

// Предупреждение
Log::warning('Попытка забронировать уже забронированный подарок', [
    'item_id' => $item->id,
    'user_id' => $user->id,
]);

// Ошибка
Log::error('Ошибка отправки уведомления', [
    'exception' => $e->getMessage(),
    'trace' => $e->getTraceAsString(),
]);
```

Стандартный формат записи в файле:
```
[2026-02-28 15:30:45] production.INFO: Пользователь авторизовался {"user_id":1,"method":"telegram"}
```

---

## 10.3 Уведомления об ошибках в Telegram

Когда случается HTTP 500 на продакшне — ты хочешь узнать об этом **сразу**, а не когда пользователь напишет жалобу. Настроим отправку критических ошибок в Telegram.

### Создаём Telegram Channel канал

1. Создай канал в Telegram (приватный, только для себя)
2. Добавь своего бота в канал как администратора
3. Узнай Chat ID канала: напиши что-то в канал, потом сделай GET `https://api.telegram.org/bot<TOKEN>/getUpdates`

### Кастомный канал логирования

```php
<?php
// app/Logging/TelegramLogger.php

namespace App\Logging;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Illuminate\Support\Facades\Http;

class TelegramHandler extends AbstractProcessingHandler
{
    public function __construct(
        private readonly string $botToken,
        private readonly string $chatId,
        Level $level = Level::Error  // только Error и выше
    ) {
        parent::__construct($level);
    }

    protected function write(LogRecord $record): void
    {
        $message = sprintf(
            "🚨 *%s* на %s\n\n```%s```",
            $record->level->name,
            config('app.url'),
            mb_substr($record->message, 0, 3000) // Telegram лимит
        );

        Http::post("https://api.telegram.org/bot{$this->botToken}/sendMessage", [
            'chat_id' => $this->chatId,
            'text' => $message,
            'parse_mode' => 'Markdown',
        ]);
    }
}
```

```php
// app/Logging/TelegramLoggerFactory.php
class TelegramLoggerFactory
{
    public function __invoke(array $config): \Monolog\Logger
    {
        $handler = new TelegramHandler(
            botToken: config('services.telegram.bot_token'),
            chatId: config('services.telegram.log_chat_id'),
        );

        return new \Monolog\Logger('telegram', [$handler]);
    }
}
```

Регистрируем в `config/logging.php`:

```php
'channels' => [
    // ...
    'telegram' => [
        'driver' => 'custom',
        'via' => \App\Logging\TelegramLoggerFactory::class,
    ],
    
    'stack' => [
        'driver' => 'stack',
        'channels' => ['daily', 'telegram'],  // пишем и в файл и в Telegram
    ],
],
```

Добавляем в `.env`:
```ini
LOG_CHANNEL=stack
TELEGRAM_LOG_CHAT_ID=-1001234567890
```

---

## 10.4 Просмотр логов Docker

```bash
# Все сервисы
docker compose -f docker-compose.prod.yml logs

# Только последние 100 строк
docker compose -f docker-compose.prod.yml logs --tail=100

# Следить в реальном времени
docker compose -f docker-compose.prod.yml logs -f

# Конкретный сервис
docker compose -f docker-compose.prod.yml logs -f nginx
docker compose -f docker-compose.prod.yml logs -f backend
docker compose -f docker-compose.prod.yml logs -f db
```

### Логи Laravel внутри контейнера

```bash
docker compose -f docker-compose.prod.yml exec backend \
    tail -f storage/logs/laravel-$(date +%Y-%m-%d).log
```

### Nginx Access Log — анализ трафика

Access лог Nginx выглядит так:
```
192.168.1.1 - - [28/Feb/2026:15:30:45 +0000] "GET /api/wishlists HTTP/1.1" 200 1234 "https://wishlist.app" "Mozilla/5.0..."
```

Полезные команды анализа:
```bash
# Топ-10 самых частых URL
docker compose exec nginx \
    awk '{print $7}' /var/log/nginx/access.log | sort | uniq -c | sort -rn | head -10

# Все 500 ошибки
docker compose exec nginx \
    grep ' 500 ' /var/log/nginx/access.log
```

---

## 10.5 Ротация логов

Логи растут бесконечно. Нужна ротация:

Laravel: уже настроена через `'days' => 14` в конфигурации daily-канала.

Nginx: на сервере настроен logrotate. Проверяем:
```bash
cat /etc/logrotate.d/nginx
```

Docker volume с логами может расти. Ограничение через docker-compose.yml:
```yaml
services:
  backend:
    logging:
      driver: "json-file"
      options:
        max-size: "50m"     # максимум 50 MB на файл
        max-file: "5"       # хранить 5 файлов
```

---

## Итог главы

Что настроили:
- Laravel Daily-логи в `storage/logs/` с ротацией 14 дней
- Telegram-уведомления о критических ошибках через кастомный Monolog-канал
- Просмотр логов всех сервисов через docker compose logs
- Ограничение размера Docker-логов

С этим набором инструментов ты узнаешь о проблемах на продакшне раньше пользователей.

---

*Следующая глава: [Что дальше →](./11-whats-next.md)*
