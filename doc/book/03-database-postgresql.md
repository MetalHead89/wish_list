# Глава 3. База данных: PostgreSQL

---

Данные — это сердце любого веб-приложения. Пользователи, их вишлисты, подарки — всё это нужно где-то хранить. В этой главе мы разберём, что такое реляционная база данных, почему мы выбрали PostgreSQL, и спроектируем схему нашего приложения.

К концу главы у тебя будет:
- Понимание реляционных баз данных и SQL
- Готовый контейнер с PostgreSQL
- Спроектированная схема БД вишлиста
- Навык работы с базой данных через командную строку

---

## 3.1 Что такое реляционная база данных

### Аналогия: Excel на стероидах

Представь таблицу Excel. Строки — это данные, столбцы — это атрибуты. База данных устроена похоже: у неё есть **таблицы** (tables), в которых есть **строки** (rows/records) и **столбцы** (columns/fields).

Разница с Excel:
- В БД можно хранить **миллиарды** строк
- Данные в столбцах **строго типизированы** (число всегда останется числом, текст — текстом)
- Таблицы могут быть **связаны** друг с другом
- БД обеспечивает **целостность данных** — не даст сохранить подарок без привязки к вишлисту
- Несколько пользователей могут **одновременно** читать и писать данные без конфликтов

### Почему «реляционная»?

«Реляция» — это связь. Реляционные БД строятся на отношениях между таблицами. В нашем приложении:

```
users (пользователи)
  └── wishlists (вишлисты, принадлежат пользователю)
        └── items (желания, принадлежат вишлисту)
```

Один пользователь может иметь **много** вишлистов. Один вишлист может иметь **много** желаний. Это называется связь **один-ко-многим (One-to-Many)**.

### PostgreSQL vs MySQL vs SQLite

| | PostgreSQL | MySQL | SQLite |
|---|------------|-------|--------|
| **Тип** | Реляционная | Реляционная | Реляционная |
| **Транзакции** | Полная поддержка ACID | Зависит от движка | Да |
| **Размер** | Средний/крупный | Средний/крупный | Маленький |
| **Сложные запросы** | Отлично | Хорошо | Ограниченно |
| **JSON** | Отличная поддержка | Базовая | Ограниченная |
| **Строгость типов** | Строгая | Мягкая | Очень мягкая |
| **Лицензия** | PostgreSQL (свободная) | GPL | Публичное достояние |
| **Когда использовать** | Любой серьёзный проект | Легаси-проекты, WordPress | Мобильные приложения, тесты |

**Почему PostgreSQL:**
- Строгость — не позволит сохранить «привет» в числовое поле
- Лучшая поддержка стандарта SQL
- Расширяемость — можно добавлять свои типы данных
- Из коробки отличная работа с JSON (пригодится в будущем)
- Активная разработка и сообщество

---

## 3.2 Основы SQL

SQL (Structured Query Language) — язык запросов к реляционным базам данных. Практически идентичен в PostgreSQL, MySQL и SQLite.

### Типы данных, которые нам понадобятся

```sql
-- Целые числа
id BIGSERIAL              -- автоинкрементный ID (1, 2, 3...)
user_id BIGINT            -- ссылка на другую таблицу

-- Текст
title VARCHAR(255)        -- ограниченный текст (до 255 символов)
description TEXT          -- неограниченный текст

-- Числа
price DECIMAL(10, 2)      -- формат: всего 10 цифр, 2 после запятой (9999999.99)

-- Булевы значения
is_public BOOLEAN         -- true/false

-- Дата и время
created_at TIMESTAMP WITH TIME ZONE  -- момент времени с учётом таймзоны

-- UUID (уникальный идентификатор)
slug VARCHAR(255) UNIQUE  -- уникальная строка ('na-den-rozhdeniya-2025')
```

### CREATE TABLE

```sql
-- Создание таблицы пользователей
CREATE TABLE users (
    id BIGSERIAL PRIMARY KEY,         -- PRIMARY KEY = уникальный идентификатор строки
    name VARCHAR(255) NOT NULL,       -- NOT NULL = обязательное поле
    email VARCHAR(255) UNIQUE,        -- UNIQUE = нет дублей в этом столбце
    password VARCHAR(255),            -- NULL = не обязательное (для Telegram-входа)
    telegram_id BIGINT UNIQUE,
    avatar_url TEXT,
    created_at TIMESTAMP WITH TIME ZONE DEFAULT NOW()
);
```

### CRUD — четыре основные операции

```sql
-- CREATE (вставка)
INSERT INTO users (name, email, password)
VALUES ('Иван Иванов', 'ivan@example.com', 'hashed_password');

-- READ (чтение)
SELECT id, name, email FROM users WHERE email = 'ivan@example.com';
SELECT * FROM users ORDER BY created_at DESC LIMIT 10;

-- UPDATE (обновление)
UPDATE users SET name = 'Иван Петров' WHERE id = 1;

-- DELETE (удаление)
DELETE FROM users WHERE id = 1;
```

### JOIN — объединение таблиц

Это одна из мощнейших возможностей реляционных БД — можно объединять данные из нескольких таблиц одним запросом:

```sql
-- Получить все вишлисты с именем их владельца
SELECT 
    wishlists.id,
    wishlists.title,
    wishlists.is_public,
    users.name AS owner_name
FROM wishlists
JOIN users ON wishlists.user_id = users.id
WHERE wishlists.is_public = true;
```

### Транзакции

Транзакция — это группа операций, которая выполняется **атомарно**: либо всё, либо ничего. Пример: при бронировании подарка нужно:
1. Проверить, что подарок не забронирован
2. Обновить `is_reserved = true`
3. Записать кем забронировано

Если между шагами 2 и 3 произойдёт сбой — транзакция откатится, и подарок останется незанятым.

```sql
BEGIN;                    -- начать транзакцию
UPDATE items SET is_reserved = true, reserved_by_user_id = 42 WHERE id = 17;
INSERT INTO audit_log (action, item_id) VALUES ('reserved', 17);
COMMIT;                   -- зафиксировать изменения
-- или ROLLBACK;          -- откатить все изменения в транзакции
```

---

## 3.3 Проектирование схемы вишлиста

Проектирование БД — это искусство баланса. Нормализация (разбиение на много связанных таблиц) уменьшает дублирование данных, но усложняет запросы. Денормализация (хранение «плоских» данных) упрощает запросы, но создаёт дублирование.

Мы следуем KISS: **простая схема, без преждевременной оптимизации**.

### Схема для MVP

```
┌──────────────────────────────────────┐
│              users                   │
├──────────────────────────────────────┤
│ id              BIGSERIAL PK         │
│ name            VARCHAR(255) NOT NULL│
│ email           VARCHAR(255) UNIQUE  │
│ password        VARCHAR(255)         │
│ telegram_id     BIGINT UNIQUE        │
│ avatar_url      TEXT                 │
│ created_at      TIMESTAMPTZ          │
│ updated_at      TIMESTAMPTZ          │
└──────────────────┬───────────────────┘
                   │ 1
                   │ один пользователь — много вишлистов
                   │ ∞
┌──────────────────┴───────────────────┐
│             wishlists                │
├──────────────────────────────────────┤
│ id              BIGSERIAL PK         │
│ user_id         BIGINT FK → users.id │
│ title           VARCHAR(255) NOT NULL│
│ description     TEXT                 │
│ is_public       BOOLEAN DEFAULT false│
│ slug            VARCHAR(255) UNIQUE  │
│ created_at      TIMESTAMPTZ          │
│ updated_at      TIMESTAMPTZ          │
└──────────────────┬───────────────────┘
                   │ 1
                   │ один вишлист — много желаний
                   │ ∞
┌──────────────────┴───────────────────┐
│               items                  │
├──────────────────────────────────────┤
│ id              BIGSERIAL PK         │
│ wishlist_id     BIGINT FK → w.id     │
│ title           VARCHAR(255) NOT NULL│
│ link            TEXT                 │
│ price           DECIMAL(10,2)        │
│ image_url       TEXT                 │
│ is_reserved     BOOLEAN DEFAULT false│
│ reserved_by     VARCHAR(255)         │
│ created_at      TIMESTAMPTZ          │
│ updated_at      TIMESTAMPTZ          │
└──────────────────────────────────────┘
```

### Обсуждение дизайнерских решений

**Почему `email` и `telegram_id` оба NULLABLE?**

Пользователь может войти через Telegram (тогда email не нужен), или через Email/Пароль (тогда telegram_id не нужен). Оба поля необязательны, но хотя бы одно должно быть заполнено. Валидацию этого правила реализуем на уровне бизнес-логики в Laravel, а не на уровне БД.

**Почему `slug` в wishlists?**

Slug — это человекопонятный URL. Вместо `wishlist.app/lists/47` будет `wishlist.app/lists/ivan-den-rozhdeniya-2026`. Это лучше смотрится в браузере и при шаринге. Slug генерируется автоматически из title при создании вишлиста.

**Почему `reserved_by` — строка, а не FK на users?**

Для бронирования мы требуем авторизацию (гость должен войти через Telegram). Но мы не хотим усложнять MVP: не нужна таблица бронирований, полная история изменений и т.д. Строка с именем или идентификатором бронирующего — достаточно для MVP. Если нужно будет больше — это эволюция схемы.

**Почему нет таблицы для сессий?**

Мы используем JWT — stateless авторизацию. Сервер не хранит информацию о сессиях. Токен проверяется по подписи, а не по записи в БД. Никакой таблицы `sessions` не нужно.

### Индексы

Индекс — это дополнительная структура данных, которая ускоряет поиск. Аналогия: предметный указатель в конце книги — вместо того чтобы читать всё, ты сразу открываешь нужную страницу.

Без индекса поиск по большой таблице займёт время пропорционально количеству строк (O(n)). С индексом — практически константное время (O(log n)).

**Создаём индексы там, где будем часто искать:**

```sql
-- По этим столбцам мы будем искать часто:
CREATE INDEX idx_wishlists_user_id ON wishlists(user_id);  -- "Мои вишлисты"
CREATE INDEX idx_wishlists_slug ON wishlists(slug);        -- Публичная страница по slug
CREATE INDEX idx_items_wishlist_id ON items(wishlist_id);  -- "Желания этого вишлиста"
CREATE INDEX idx_users_email ON users(email);              -- Вход по email
```

> **Правило:** не добавляй индексы «на всякий случай». Каждый индекс замедляет INSERT/UPDATE (нужно обновить и сам индекс). Добавляй индексы только туда, где есть реальная нагрузка или очевидные запросы.

---

## 3.4 Работа с PostgreSQL напрямую

В этой главе попрактикуемся с PostgreSQL через командную строку — это полезный навык для диагностики и отладки.

### psql — консольный клиент

Запускаем контейнер с БД (если не запущен):

```bash
docker compose up db -d
```

Подключаемся:

```bash
docker compose exec db psql -U wishlist_user -d wishlist
```

Ты попадёшь в интерактивный консольный клиент PostgreSQL. Главные мета-команды (начинаются с `\`):

```
\l           -- список всех баз данных
\c название  -- переключиться на базу данных
\dt          -- список таблиц
\d имя       -- структура таблицы
\du          -- список пользователей
\q           -- выход
```

### Практика: создаём таблицы

```sql
-- Создаём таблицу пользователей
CREATE TABLE users (
    id BIGSERIAL PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) UNIQUE,
    password VARCHAR(255),
    telegram_id BIGINT UNIQUE,
    avatar_url TEXT,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- Создаём таблицу вишлистов
CREATE TABLE wishlists (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    is_public BOOLEAN NOT NULL DEFAULT false,
    slug VARCHAR(255) UNIQUE NOT NULL,
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- Создаём таблицу желаний
CREATE TABLE items (
    id BIGSERIAL PRIMARY KEY,
    wishlist_id BIGINT NOT NULL REFERENCES wishlists(id) ON DELETE CASCADE,
    title VARCHAR(255) NOT NULL,
    link TEXT,
    price DECIMAL(10,2),
    image_url TEXT,
    is_reserved BOOLEAN NOT NULL DEFAULT false,
    reserved_by VARCHAR(255),
    created_at TIMESTAMPTZ DEFAULT NOW(),
    updated_at TIMESTAMPTZ DEFAULT NOW()
);

-- Создаём индексы
CREATE INDEX idx_wishlists_user_id ON wishlists(user_id);
CREATE INDEX idx_wishlists_slug ON wishlists(slug);
CREATE INDEX idx_items_wishlist_id ON items(wishlist_id);
```

> **`ON DELETE CASCADE`** — что это? Когда мы удаляем пользователя — его вишлисты тоже удаляются автоматически. Когда удаляем вишлист — его желания удаляются тоже. Без CASCADE удаление родительской записи при наличии дочерних вызвало бы ошибку. CASCADE — это каскадное удаление.

### Тестовые данные

```sql
-- Добавим тестового пользователя
INSERT INTO users (name, email, password) 
VALUES ('Иван Иванов', 'ivan@example.com', 'fake_hash_here');

-- Добавим вишлист
INSERT INTO wishlists (user_id, title, description, is_public, slug)
VALUES (1, 'На день рождения 2026', 'Мои желания на ДР', true, 'ivan-dr-2026');

-- Добавим несколько желаний
INSERT INTO items (wishlist_id, title, link, price)
VALUES 
    (1, 'MacBook Pro 14"', 'https://apple.com/macbook-pro', 199000.00),
    (1, 'Книга «Чистый код»', 'https://ozon.ru', 1500.00),
    (1, 'Подписка Netflix', null, 699.00);
```

### Проверяем JOIN

```sql
-- Запрос: все желания публичного вишлиста с именем владельца
SELECT 
    u.name AS owner,
    w.title AS wishlist,
    i.title AS item,
    i.price,
    i.is_reserved
FROM items i
JOIN wishlists w ON i.wishlist_id = w.id
JOIN users u ON w.user_id = u.id
WHERE w.slug = 'ivan-dr-2026'
ORDER BY i.created_at;
```

Результат:
```
    owner     |       wishlist        |          item          |   price   | is_reserved
--------------+-----------------------+------------------------+-----------+-------------
 Иван Иванов | На день рождения 2026 | MacBook Pro 14"        | 199000.00 | f
 Иван Иванов | На день рождения 2026 | Книга «Чистый код»     |   1500.00 | f
 Иван Иванов | На день рождения 2026 | Подписка Netflix        |    699.00 | f
```

---

## 3.5 GUI-клиенты для PostgreSQL

Работать с базой через терминал — важный навык. Но для ежедневной работы удобен графический интерфейс:

### TablePlus (рекомендую для macOS)

[TablePlus](https://tableplus.com) — красивый, быстрый GUI для работы с БД. Бесплатная версия ограничена 2 вкладками, но для начала этого достаточно.

Параметры подключения:
- Host: `localhost`
- Port: `5432`
- Database: `wishlist`
- User: `wishlist_user`
- Password: из твоего `.env`

### DBeaver (бесплатный)

[DBeaver](https://dbeaver.io) — мощный бесплатный клиент. Поддерживает любые БД. Чуть тяжелее TablePlus, но полностью бесплатен.

### pgAdmin (официальный)

[pgAdmin](https://pgadmin.org) — официальный веб-интерфейс для PostgreSQL. Можно запустить даже как Docker-контейнер:

```yaml
# Добавить в docker-compose.yml для удобства разработки
pgadmin:
  image: dpage/pgadmin4
  environment:
    PGADMIN_DEFAULT_EMAIL: admin@wishlist.local
    PGADMIN_DEFAULT_PASSWORD: admin
  ports:
    - "8080:80"
  networks:
    - wishlist-network
```

---

## 3.6 Важная ремарка: мы не будем писать SQL вручную

Всё что мы делали выше — это фундамент для понимания. На практике в нашем проекте SQL **почти никогда не пишется вручную**. Весь SQL генерирует **Eloquent ORM** (Object Relational Mapping) — слой Laravel, который позволяет работать с БД через объекты PHP.

А **create table** мы делаем через **Migrations** — специальные PHP-классы, описывающие историю изменений схемы БД. Это позволяет:
- Воспроизводить схему БД на любом окружении одной командой `php artisan migrate`
- Хранить историю изменений схемы в Git
- Откатывать изменения при необходимости

О миграциях и Eloquent подробно — в следующей главе про Laravel.

---

## Итог главы

Что мы изучили:

| Концепция | Зачем нам это |
|-----------|---------------|
| Реляционная БД | Хранит структурированные связанные данные нашего вишлиста |
| SQL (CRUD + JOIN) | Понимание как данные читаются и изменяются |
| PostgreSQL | Наша СУБД — строгая, мощная, с хорошей поддержкой в Laravel |
| Схема данных | Три таблицы: users, wishlists, items |
| Индексы | Ускорение частых запросов |
| ON DELETE CASCADE | Автоматическое удаление связанных данных |
| Транзакции | Атомарность операций |

На практике схему БД мы будем создавать через Laravel Migrations — это тема следующей главы.

---

*Следующая глава: [Backend: Laravel API →](./04-backend-laravel.md)*
