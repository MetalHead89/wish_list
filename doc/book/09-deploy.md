# Глава 9. Деплой на VPS

---

Приложение работает локально. Теперь нужно вынести его в интернет так, чтобы оно было доступно всем. В этой главе мы арендуем виртуальный сервер, настроим его и задеплоим вишлист.

---

## 9.1 Что такое VPS и где его арендовать

**VPS (Virtual Private Server)** — виртуальный выделенный сервер. Это кусок физического сервера в датацентре, выделенный тебе в аренду. На нём чистая операционная система (мы выбираем Ubuntu), и делаешь с ней что хочешь.

### Провайдеры

| Провайдер | Особенности |
|-----------|-------------|
| **DigitalOcean** | Самый дружелюбный интерфейс для начинающих, отличная документация, Droplets от ~$6/мес |
| **Linode (Akamai)** | Хорошее соотношение цена/производительность |
| **Hetzner** | Европейский провайдер, отличный вариант по цене, дата-центры в Германии/Финляндии |
| **Timeweb Cloud** | Российский, хорошо подходит для ЦА в РФ |
| **reg.ru** | Российский, популярный |

**Рекомендация для старта:** Hetzner или DigitalOcean.

### Минимальная конфигурация для нашего проекта

- CPU: 1-2 ядра
- RAM: 2 GB (4 GB лучше)
- Диск: 20-40 GB SSD
- ОС: Ubuntu 22.04 LTS

---

## 9.2 Первичная настройка сервера

Получив сервер, ты подключаешься по SSH с root-паролем из письма. Первый вход — настройка безопасности.

```bash
# Подключаемся
ssh root@YOUR_SERVER_IP
```

### Создаём обычного пользователя

Работать постоянно под root — плохая практика. Создадим отдельного пользователя:

```bash
adduser deploy
usermod -aG sudo deploy      # даём sudo-права
```

### Настройка SSH-ключей

```bash
# На локальном компьютере — копируем публичный ключ на сервер
ssh-copy-id deploy@YOUR_SERVER_IP

# Теперь можем входить без пароля:
ssh deploy@YOUR_SERVER_IP
```

### Запрещаем root-вход и вход по паролю

```bash
sudo nano /etc/ssh/sshd_config
```

Меняем:
```
PermitRootLogin no
PasswordAuthentication no
```

```bash
sudo systemctl restart sshd
```

> **Осторожно!** Не закрывай текущую SSH-сессию, пока не проверишь что можешь войти с ключом в новую. Если закроешь раньше — рискуешь заблокировать себя.

### Firewall

```bash
sudo ufw allow OpenSSH    # SSH
sudo ufw allow 80         # HTTP
sudo ufw allow 443        # HTTPS
sudo ufw enable

sudo ufw status
```

### Обновление системы

```bash
sudo apt update && sudo apt upgrade -y
```

---

## 9.3 Установка Docker и Git

```bash
# Установка Git
sudo apt install -y git

# Установка Docker (официальный скрипт)
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker deploy    # добавляем пользователя в группу docker

# Перелогиниться чтобы группа применилась
exit && ssh deploy@YOUR_SERVER_IP

# Проверяем
docker --version
docker compose version
```

---

## 9.4 Клонируем репозиторий

```bash
# На сервере
git clone git@github.com:твой-username/wishlist-project.git
cd wishlist-project
```

> Если репозиторий приватный — нужно добавить Deploy Key (отдельный SSH-ключ только для чтения репозитория) на GitHub: Settings → Deploy keys.

---

## 9.5 Переменные окружения

На сервере не будет `.env` из Git (он в `.gitignore`). Создаём вручную:

```bash
cp .env.example .env
nano .env
```

Заполняем:
```ini
DB_DATABASE=wishlist_prod
DB_USERNAME=wishlist_user
DB_PASSWORD=very_secure_production_password_here

APP_KEY=         # Сгенерируем позже
APP_ENV=production
APP_DEBUG=false
APP_URL=https://wishlist.app

JWT_SECRET=      # Сгенерируем позже

TELEGRAM_BOT_TOKEN=ваш_токен_бота
TELEGRAM_BOT_USERNAME=wishlist_app_bot

NUXT_API_URL=https://wishlist.app/api
```

---

## 9.6 Получение SSL-сертификата

SSL-сертификат нужен для HTTPS. Мы используем **Let's Encrypt** — бесплатный, автоматически обновляется.

**Прежде чем запрашивать сертификат:**
1. Домен должен быть куплен и настроен (A-запись → IP сервера)
2. DNS должен обновиться (обычно 15-60 минут)

Запускаем только Nginx (для прохождения проверки):

```bash
# Временно запускаем nginx с базовой конфигурацией
docker compose -f docker-compose.prod.yml up -d nginx

# Запрашиваем сертификат
docker run --rm \
  -v $(pwd)/certbot_conf:/etc/letsencrypt \
  -v $(pwd)/certbot_www:/var/www/certbot \
  certbot/certbot certonly \
    --webroot \
    --webroot-path=/var/www/certbot \
    -d wishlist.app \
    -d www.wishlist.app \
    --email твой@email.com \
    --agree-tos \
    --no-eff-email
```

Сертификат выдан! Обновляем nginx.prod.conf чтобы включить SSL и перезапускаем.

---

## 9.7 Первый деплой

```bash
# Генерируем Laravel APP_KEY
docker compose -f docker-compose.prod.yml run --rm backend php artisan key:generate

# Генерируем JWT_SECRET
docker compose -f docker-compose.prod.yml run --rm backend php artisan jwt:secret

# Запускаем всё
docker compose -f docker-compose.prod.yml up -d --build

# Запускаем миграции
docker compose -f docker-compose.prod.yml exec backend php artisan migrate --force

# Смотрим статус
docker compose -f docker-compose.prod.yml ps
```

Открываем `https://wishlist.app` в браузере — сайт в интернете!

---

## 9.8 Процесс последующего деплоя

После изменений в коде:

```bash
# На сервере
cd wishlist-project

# Получаем новый код
git pull origin main

# Пересобираем и перезапускаем
docker compose -f docker-compose.prod.yml up -d --build

# Если были миграции
docker compose -f docker-compose.prod.yml exec backend php artisan migrate --force
```

Или создадим скрипт `deploy.sh`:

```bash
#!/bin/bash
set -e  # остановить при любой ошибке

echo "🚀 Начинаем деплой..."

git pull origin main

echo "🔨 Пересборка образов..."
docker compose -f docker-compose.prod.yml build

echo "⬆️ Запускаем сервисы..."
docker compose -f docker-compose.prod.yml up -d

echo "🗄️ Миграции..."
docker compose -f docker-compose.prod.yml exec -T backend php artisan migrate --force

echo "✅ Деплой завершён!"
```

```bash
chmod +x deploy.sh
./deploy.sh
```

---

## 9.9 Troubleshooting

Что делать если что-то пошло не так:

```bash
# Смотрим логи всех сервисов
docker compose -f docker-compose.prod.yml logs

# Логи конкретного сервиса
docker compose -f docker-compose.prod.yml logs backend

# Статус контейнеров
docker compose -f docker-compose.prod.yml ps

# Войти внутрь контейнера
docker compose -f docker-compose.prod.yml exec backend bash

# Если ничего не работает — пересоздать контейнеры
docker compose -f docker-compose.prod.yml down
docker compose -f docker-compose.prod.yml up -d --build
```

| Симптом | Вероятная причина |
|---------|------------------|
| Сайт не открывается | DNS не обновился, firewall закрывает порт |
| `502 Bad Gateway` | frontend или backend контейнер упал |
| `500 Internal Server Error` | Смотри логи backend (`laravel.log`) |
| SSL не работает | Сертификат не получен или путь неверный |

---

## Итог главы

Что мы сделали:
- Арендовали VPS, настроили пользователя, SSH-ключи и firewall
- Установили Docker и Git
- Получили SSL-сертификат через Let's Encrypt
- Задеплоили приложение одной командой
- Автоматизировали последующие деплои скриптом

---

*Следующая глава: [Логирование и мониторинг →](./10-logging.md)*
