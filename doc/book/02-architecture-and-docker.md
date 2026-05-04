# Глава 2. Архитектура проекта и Docker

---

В предыдущей главе мы установили инструменты. Теперь самое время понять, **как всё будет устроено** — прежде чем писать первую строчку кода.

Эта глава — про архитектуру. Мы разберём, как разные части нашего приложения связаны между собой, как Docker помогает их изолировать, и создадим skeleton проекта — скелет, на который в следующих главах будем «нарастить» код.

К концу этой главы у тебя будет:
- Структура папок монорепозитория
- `docker-compose.yml` для локальной разработки
- Все четыре контейнера запущены и «видят» друг друга
- `docker-compose.prod.yml` как база для деплоя

---

## 2.1 Архитектура: как части приложения взаимодействуют

### Запрос пользователя — что происходит?

Представим, что пользователь открывает страницу `https://wishlist.app/lists/на-день-рождения`. Что происходит?

```
Пользователь → Nginx → ?
```

**Nginx** — это входная дверь. Он смотрит на URL запроса и принимает решение:

```
URL начинается с /api/ ?
  ДА  → Перенаправить в Laravel (контейнер backend, порт 9000)
  НЕТ → Перенаправить в Nuxt (контейнер frontend, порт 3000)
```

**Nuxt** получает запрос на публичную страницу вишлиста. Чтобы отрендерить её на сервере (SSR), ему нужны данные. Он делает запрос к Laravel.

**Laravel** получает API-запрос, обращается к PostgreSQL за данными вишлиста, формирует JSON-ответ и отдаёт его в Nuxt.

**Nuxt** получает данные, рендерит HTML-страницу и отдаёт её пользователю.

**Браузер** пользователя получает готовую HTML-страницу с данными — не пустую оболочку, а уже заполненную. Далее Vue «оживляет» страницу и она начинает работать как SPA.

Схема взаимодействия:

```
                              Docker-сеть (wishlist-network)
                         ┌────────────────────────────────────────┐
                         │                                        │
Интернет ──→ [Nginx :80/443] ──→ [Nuxt :3000] ──────────────────┐ │
                         │           ↑                           │ │
                         │           │ HTTP запрос к API         │ │
                         │           ↓                           │ │
                         │  [Laravel :9000] ──→ [PostgreSQL :5432]│
                         │                                        │
                         └────────────────────────────────────────┘
```

Ключевой момент: **PostgreSQL не доступен из интернета**. Только Laravel может к нему обращаться. Nginx не знает о существовании PostgreSQL. Это изоляция — один из главных принципов безопасной архитектуры.

### Почему такая архитектура?

Альтернативы:

1. **«Сделать всё в Laravel»** — Laravel умеет рендерить HTML через шаблоны Blade. Но тогда теряем SSR для современного JS-фреймворка, переиспользуемые компоненты, богатый UX.

2. **«Убрать Nginx, обращаться напрямую к Nuxt/Laravel»** — Nginx даёт нам точку для SSL-терминации, rate limiting, кеширование статики, лёгкую смену backend без изменения клиентского кода.

3. **«Монолит (всё в одном процессе)»** — проще для старта, но сложнее масштабировать, обновлять и деплоить отдельные части.

Наша архитектура — классическая для такого рода проектов и хорошо документирована.

---

## 2.2 Docker в деталях

### Dockerfile — рецепт образа

Каждый контейнер создаётся из **образа (image)**. Образ описывается в файле `Dockerfile`. Это последовательность инструкций: с чего начинаем, что устанавливаем, что копируем, какую команду выполняем при запуске.

Рассмотрим пример `Dockerfile` для Laravel-контейнера:

```dockerfile
# FROM — базовый образ (уже готовый, скачиваем с Docker Hub)
# php:8.3-fpm — PHP 8.3 с FPM (FastCGI Process Manager)
FROM php:8.3-fpm

# RUN — выполнить команду при сборке образа
# Устанавливаем системные зависимости и PHP-расширения
RUN apt-get update && apt-get install -y \
    git \
    curl \
    zip \
    unzip \
    && docker-php-ext-install pdo pdo_pgsql

# Устанавливаем Composer (менеджер пакетов PHP)
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# WORKDIR — рабочая директория внутри контейнера
WORKDIR /var/www/backend

# COPY — копируем файлы из нашего компьютера в контейнер
COPY . .

# Устанавливаем зависимости Laravel
RUN composer install --no-dev --optimize-autoloader

# EXPOSE — документируем порт (не открываем, только документируем)
EXPOSE 9000

# CMD — команда, которая запускается при старте контейнера
CMD ["php-fpm"]
```

**Важно понять концепцию слоёв.** Каждая инструкция `RUN`, `COPY`, `ADD` создаёт новый слой образа. Docker кеширует слои — если что-то не изменилось, он берёт из кеша. Поэтому правило хорошего Dockerfile: **то, что меняется редко — ранние слои. То, что меняется часто — поздние слои.**

#### Частая ошибка — неправильный порядок инструкций:

```dockerfile
# ❌ ПЛОХО: копируем весь код ДО установки зависимостей
# Изменение любого .php файла аннулирует кеш установки зависимостей
COPY . .
RUN composer install
```

```dockerfile
# ✅ ХОРОШО: сначала копируем только файлы зависимостей
# Зависимости пересобираются только когда composer.json/composer.lock изменились
COPY composer.json composer.lock ./
RUN composer install
COPY . .  # Остальной код копируем после
```

### docker-compose.yml — дирижёр оркестра

Если `Dockerfile` — это партитура для одного инструмента, то `docker-compose.yml` — это дирижёр оркестра, который запускает всех музыкантов вместе.

```yaml
# docker-compose.yml (концептуальная схема)
services:
  nginx:     # веб-сервер
  frontend:  # Nuxt 4
  backend:   # Laravel
  db:        # PostgreSQL

networks:
  wishlist-network:  # все контейнеры в одной сети

volumes:
  postgres_data:     # данные БД живут вне контейнера
```

Команды для работы:

```bash
docker compose up -d          # Запустить все контейнеры в фоне
docker compose down           # Остановить и удалить контейнеры
docker compose logs -f        # Смотреть логи в реальном времени
docker compose logs backend   # Логи только одного сервиса
docker compose exec backend bash  # Открыть терминал внутри контейнера
docker compose ps             # Статус контейнеров
docker compose build          # Пересобрать образы
```

### Сети (Networks)

По умолчанию контейнеры изолированы — они не могут общаться друг с другом. Чтобы они могли, нужно поместить их в одну Docker-сеть.

Внутри одной сети контейнеры обращаются друг к другу **по имени сервиса**. Например, из контейнера `backend` можно обратиться к PostgreSQL так:

```
host: db       # имя сервиса в docker-compose.yml
port: 5432     # стандартный порт PostgreSQL
```

Это важно при настройке Laravel: в `.env` файле будет `DB_HOST=db`, а не `127.0.0.1`.

### Тома (Volumes)

Контейнер — **эфемерный**. Когда он останавливается и удаляется, все данные внутри него исчезают. Для базы данных это катастрофа — мы же не хотим терять все вишлисты при перезапуске!

Тома (volumes) — это папки, которые живут **вне контейнера**, но монтируются внутрь него. Данные в них сохраняются при остановке/удалении контейнера.

```yaml
services:
  db:
    image: postgres:16
    volumes:
      - postgres_data:/var/lib/postgresql/data  # том монтируется в эту папку

volumes:
  postgres_data:  # объявляем том
```

Также тома используются для **горячей перезагрузки** во время разработки:

```yaml
services:
  backend:
    volumes:
      - ./backend:/var/www/backend  # монтируем папку backend с компьютера внутрь контейнера
```

Это означает: изменения в твоих `.php` файлах **сразу** видны внутри контейнера — не нужно пересобирать образ.

---

## 2.3 Создаём проект

### Структура монорепозитория

Монорепозиторий — один Git-репозиторий, содержащий несколько проектов (frontend, backend, инфраструктуру). Альтернатива — отдельные репозитории для каждого компонента. Для нашего масштаба монорепо проще: один `git clone` поднимает всё.

Создадим структуру:

```bash
mkdir -p wishlist-project/{docker/{nginx,php},frontend,backend,doc}
cd wishlist-project
```

Должна получиться структура:

```
wishlist-project/
├── docker/
│   ├── nginx/
│   │   └── nginx.conf        # конфигурация Nginx
│   └── php/
│       ├── Dockerfile        # образ для Laravel
│       └── php.ini           # настройки PHP
├── frontend/                 # здесь будет Nuxt 4
├── backend/                  # здесь будет Laravel
├── doc/
│   └── book/                 # эта книга
├── .env                      # переменные окружения (в .gitignore!)
├── .env.example              # шаблон переменных (в репозитории)
├── .gitignore
├── docker-compose.yml        # для разработки
├── docker-compose.prod.yml   # для продакшена
└── README.md
```

Инициализируем Git-репозиторий:

```bash
git init
git branch -M main
```

### .gitignore

Создадим `.gitignore` — он важен настолько, что делаем его **первым файлом** в проекте:

```gitignore
# Переменные окружения (НИКОГДА не комитим .env с секретами)
.env

# Зависимости — они пересоздаются командой install
node_modules/
vendor/

# Кеши и временные файлы
.cache/
.nuxt/
.output/
dist/

# Docker тома (если монтируются локально)
postgres_data/

# Логи
*.log
storage/logs/

# IDE
.idea/
.vscode/
*.swp

# macOS
.DS_Store
```

### .env.example и .env

Создадим `.env.example` — шаблон конфигурации, который **попадает в репозиторий**:

```ini
# ============================================================
# Настройки базы данных
# ============================================================
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=wishlist
DB_USERNAME=wishlist_user
DB_PASSWORD=

# ============================================================
# Настройки Laravel
# ============================================================
APP_NAME=Wishlist
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost

# ============================================================
# JWT
# ============================================================
JWT_SECRET=

# ============================================================
# Telegram Bot
# ============================================================
TELEGRAM_BOT_TOKEN=

# ============================================================
# Nuxt
# ============================================================
NUXT_API_URL=http://nginx/api
```

Скопируем и заполним реальными значениями:

```bash
cp .env.example .env
```

> **Правило безопасности:** `.env` с реальными паролями и ключами **никогда** не должен попадать в репозиторий. `.env.example` — это просто шаблон без реальных значений. Это конвенция, которую используют все профессиональные проекты.

### docker-compose.yml для разработки

Теперь напишем главный файл оркестрации. В режиме разработки нам важны:
- Горячая перезагрузка (код меняется → изменения видны без перезапуска)
- Доступ к портам с хост-машины (для отладки)
- Детальные логи

```yaml
# docker-compose.yml
services:

  # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  # Nginx — входная точка
  # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  nginx:
    image: nginx:1.25-alpine  # официальный образ, alpine = минимальный размер
    ports:
      - "80:80"               # хост:контейнер
    volumes:
      - ./docker/nginx/nginx.conf:/etc/nginx/conf.d/default.conf:ro  # конфиг nginx
      - ./backend/public:/var/www/backend/public:ro                  # статика Laravel
    depends_on:
      - frontend
      - backend
    networks:
      - wishlist-network

  # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  # Nuxt 4 — Frontend
  # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  frontend:
    build:
      context: ./frontend
      dockerfile: Dockerfile
      target: dev             # многоэтапная сборка: используем стадию dev
    volumes:
      - ./frontend:/app       # монтируем код для hot-reload
      - /app/node_modules     # исключаем node_modules (берём из образа)
    environment:
      - NUXT_API_URL=${NUXT_API_URL}
    networks:
      - wishlist-network
    command: npm run dev

  # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  # Laravel — Backend API
  # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  backend:
    build:
      context: .
      dockerfile: ./docker/php/Dockerfile
      target: dev
    volumes:
      - ./backend:/var/www/backend   # монтируем код
    environment:
      - DB_CONNECTION=${DB_CONNECTION}
      - DB_HOST=${DB_HOST}
      - DB_PORT=${DB_PORT}
      - DB_DATABASE=${DB_DATABASE}
      - DB_USERNAME=${DB_USERNAME}
      - DB_PASSWORD=${DB_PASSWORD}
      - APP_KEY=${APP_KEY}
      - APP_ENV=${APP_ENV}
      - APP_DEBUG=${APP_DEBUG}
      - JWT_SECRET=${JWT_SECRET}
    depends_on:
      db:
        condition: service_healthy  # ждём пока PostgreSQL готов принимать соединения
    networks:
      - wishlist-network

  # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  # PostgreSQL — База данных
  # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
  db:
    image: postgres:16-alpine
    environment:
      POSTGRES_DB: ${DB_DATABASE}
      POSTGRES_USER: ${DB_USERNAME}
      POSTGRES_PASSWORD: ${DB_PASSWORD}
    volumes:
      - postgres_data:/var/lib/postgresql/data  # данные сохраняются между перезапусками
    ports:
      - "5432:5432"           # открываем для локального подключения (например, через TablePlus)
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U ${DB_USERNAME} -d ${DB_DATABASE}"]
      interval: 5s
      timeout: 5s
      retries: 5
    networks:
      - wishlist-network

# ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
# Тома
# ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
volumes:
  postgres_data:

# ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
# Сети
# ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
networks:
  wishlist-network:
    driver: bridge
```

> **Что такое `healthcheck`?** Это проверка, готов ли сервис принимать запросы. Проблема в том, что PostgreSQL может быть «запущен» как процесс, но ещё не готов принимать соединения — базы инициализируются. `healthcheck` — это регулярный тест «ты работаешь?». Условие `condition: service_healthy` означает: «не запускай backend, пока db не прошёл healthcheck».

### Dockerfile для PHP/Laravel

```dockerfile
# docker/php/Dockerfile

# ───────────────────────────────────────────
# Базовый образ (общий для dev и prod)
# ───────────────────────────────────────────
FROM php:8.3-fpm-alpine AS base

# Устанавливаем системные зависимости
RUN apk add --no-cache \
    git \
    curl \
    zip \
    unzip \
    postgresql-dev

# Устанавливаем PHP-расширения
RUN docker-php-ext-install \
    pdo \
    pdo_pgsql \
    opcache

# Устанавливаем Composer
COPY --from=composer:2.7 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/backend

# ───────────────────────────────────────────
# Стадия разработки
# ───────────────────────────────────────────
FROM base AS dev

# В dev устанавливаем все зависимости включая dev-пакеты
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-scripts --no-autoloader

COPY backend/ .
RUN composer dump-autoload --optimize

EXPOSE 9000
CMD ["php-fpm"]

# ───────────────────────────────────────────
# Стадия продакшена
# ───────────────────────────────────────────
FROM base AS prod

# В prod — только production зависимости, оптимизированный автолоадер
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --optimize-autoloader

COPY backend/ .
RUN composer dump-autoload --no-dev --optimize \
    && php artisan config:cache \
    && php artisan route:cache \
    && php artisan view:cache

EXPOSE 9000
CMD ["php-fpm"]
```

> **Что такое многоэтапная сборка?** В одном Dockerfile можно описать несколько стадий (`FROM ... AS name`). Для разработки нужны dev-зависимости и инструменты отладки. Для продакшена — только то, что нужно для работы приложения. Итоговый образ для prod будет меньше и безопаснее. Это best practice для любого Dockerfile.

### Dockerfile для Nuxt

```dockerfile
# frontend/Dockerfile

# ───────────────────────────────────────────
# Базовый образ
# ───────────────────────────────────────────
FROM node:24.14.0-alpine3.22 AS base

WORKDIR /app

# Сначала только package.json и lock-файл — кешируется!
COPY package.json pnpm-lock.yaml* ./

# ───────────────────────────────────────────
# Стадия разработки
# ───────────────────────────────────────────
FROM base AS dev

# Включаем pnpm
RUN corepack enable pnpm

RUN pnpm install

COPY . .

EXPOSE 3000
CMD ["pnpm", "run", "dev"]

# ───────────────────────────────────────────
# Стадия сборки (для продакшена)
# ───────────────────────────────────────────
FROM base AS builder

RUN corepack enable pnpm
RUN pnpm install --frozen-lockfile

COPY . .

RUN pnpm run build

# ───────────────────────────────────────────
# Стадия продакшена (минимальный образ)
# ───────────────────────────────────────────
FROM node:24.14.0-alpine3.22 AS prod

WORKDIR /app

# Копируем только собранный вывод из builder
COPY --from=builder /app/.output /app/.output

EXPOSE 3000
CMD ["node", "/app/.output/server/index.mjs"]
```

### docker-compose.prod.yml

Для продакшена конфигурация отличается:
- Нет проброса портов для отладки (PostgreSQL не должен быть доступен из интернета)
- Нет монтирования исходного кода (образы должны быть самодостаточны)
- Используется `target: prod` в сборке образов
- Добавляются `restart: unless-stopped` — контейнеры перезапускаются после сбоя

```yaml
# docker-compose.prod.yml
services:

  nginx:
    image: nginx:1.25-alpine
    ports:
      - "80:80"
      - "443:443"            # добавляем HTTPS
    volumes:
      - ./docker/nginx/nginx.prod.conf:/etc/nginx/conf.d/default.conf:ro
      - ./backend/public:/var/www/backend/public:ro
      - certbot_www:/var/www/certbot:ro      # для проверки Certbot
      - certbot_conf:/etc/letsencrypt:ro     # SSL-сертификаты
    depends_on:
      - frontend
      - backend
    restart: unless-stopped
    networks:
      - wishlist-network

  frontend:
    build:
      context: ./frontend
      dockerfile: Dockerfile
      target: prod             # собираем prod-стадию
    environment:
      - NUXT_API_URL=${NUXT_API_URL}
    restart: unless-stopped
    networks:
      - wishlist-network

  backend:
    build:
      context: .
      dockerfile: ./docker/php/Dockerfile
      target: prod
    environment:
      - DB_CONNECTION=${DB_CONNECTION}
      - DB_HOST=${DB_HOST}
      - DB_PORT=${DB_PORT}
      - DB_DATABASE=${DB_DATABASE}
      - DB_USERNAME=${DB_USERNAME}
      - DB_PASSWORD=${DB_PASSWORD}
      - APP_KEY=${APP_KEY}
      - APP_ENV=production
      - APP_DEBUG=false
      - JWT_SECRET=${JWT_SECRET}
    depends_on:
      db:
        condition: service_healthy
    restart: unless-stopped
    networks:
      - wishlist-network

  db:
    image: postgres:16-alpine
    environment:
      POSTGRES_DB: ${DB_DATABASE}
      POSTGRES_USER: ${DB_USERNAME}
      POSTGRES_PASSWORD: ${DB_PASSWORD}
    volumes:
      - postgres_data:/var/lib/postgresql/data
    # Нет ports! PostgreSQL НЕ доступен снаружи Docker-сети
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U ${DB_USERNAME} -d ${DB_DATABASE}"]
      interval: 5s
      timeout: 5s
      retries: 5
    restart: unless-stopped
    networks:
      - wishlist-network

  # Certbot для получения SSL-сертификатов
  certbot:
    image: certbot/certbot
    volumes:
      - certbot_www:/var/www/certbot
      - certbot_conf:/etc/letsencrypt
    entrypoint: "/bin/sh -c 'trap exit TERM; while :; do certbot renew; sleep 12h & wait $${!}; done;'"

volumes:
  postgres_data:
  certbot_www:
  certbot_conf:

networks:
  wishlist-network:
    driver: bridge
```

---

## 2.4 Конфигурация Nginx (базовая)

Создадим базовую конфигурацию Nginx для разработки. Детально разберём Nginx в Главе 6, сейчас нам нужна минимальная рабочая конфигурация:

```nginx
# docker/nginx/nginx.conf

server {
    listen 80;
    server_name localhost;

    # Базовая папка для статики Laravel
    root /var/www/backend/public;

    # Маршрутизация: API-запросы → Laravel
    location /api/ {
        # Laravel использует php-fpm, не HTTP
        # Поэтому используем fastcgi, а не proxy_pass
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass backend:9000;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # Все остальные запросы → Nuxt
    location / {
        proxy_pass http://frontend:3000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        
        # Для WebSocket (hot-reload в dev)
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
    }
}
```

---

## 2.5 Проверяем что всё работает

Пока у нас нет кода приложения, но мы можем проверить что Docker-инфраструктура работает корректно.

Для начала убедимся, что PostgreSQL запускается. Заполни `.env` реальными значениями (придумай пароль):

```bash
# В .env:
DB_DATABASE=wishlist
DB_USERNAME=wishlist_user
DB_PASSWORD=super_secret_password_123
```

Запустим только базу данных:

```bash
docker compose up db -d
```

Посмотрим логи:
```bash
docker compose logs db
# Должны увидеть: database system is ready to accept connections
```

Проверим соединение:
```bash
docker compose exec db psql -U wishlist_user -d wishlist
# Должен открыться PostgreSQL REPL
# \q для выхода
```

Если есть TablePlus, DBeaver или другой GUI для БД — можно подключиться с параметрами:
- Host: `localhost`
- Port: `5432`
- Database: `wishlist`
- User/Password: из `.env`

---

## 2.6 Полезные команды для работы с Docker

Собери эту шпаргалку — она пригодится постоянно:

```bash
# ━━━━ Запуск и остановка ━━━━
docker compose up -d              # Запустить все сервисы в фоне
docker compose up frontend -d     # Запустить конкретный сервис
docker compose down               # Остановить и удалить контейнеры
docker compose down -v            # + удалить тома (⚠️ сотрёт данные БД!)
docker compose restart backend    # Перезапустить сервис

# ━━━━ Логи ━━━━
docker compose logs               # Все логи
docker compose logs -f            # Следить в реальном времени (Ctrl+C для выхода)
docker compose logs backend       # Логи конкретного сервиса

# ━━━━ Выполнение команд внутри контейнера ━━━━
docker compose exec backend bash           # Открыть bash в backend
docker compose exec backend php artisan migrate  # Выполнить команду без входа

# ━━━━ Сборка ━━━━
docker compose build              # Пересобрать все образы
docker compose build backend      # Пересобрать конкретный
docker compose up -d --build      # Пересобрать и запустить

# ━━━━ Статус ━━━━
docker compose ps                 # Статус контейнеров
docker stats                      # Потребление ресурсов в реальном времени

# ━━━━ Очистка (осторожно!) ━━━━
docker system prune               # Удалить неиспользуемые контейнеры/образы/сети
docker system prune -a            # + удалить все неиспользуемые образы
```

---

## Итог главы

Что мы сделали:

- Разобрали архитектуру приложения: Nginx → Nuxt/Laravel → PostgreSQL
- Поняли ключевые концепции Docker: образы, контейнеры, сети, тома, многоэтапная сборка
- Создали структуру монорепозитория
- Написали `docker-compose.yml` для разработки и `docker-compose.prod.yml` для продакшена
- Написали `Dockerfile` для Laravel и Nuxt с многоэтапной сборкой
- Проверили что PostgreSQL запускается

Чего ещё нет: кода приложения (Laravel и Nuxt пока не инициализированы). Мы сделаем это в следующих главах по очереди — сначала спроектируем и настроим базу данных, потом напишем Backend, потом Frontend.

---

*Следующая глава: [База данных: PostgreSQL →](./03-database-postgresql.md)*
