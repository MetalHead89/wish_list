# Глава 6. Nginx как Reverse Proxy

---

Nginx — это первое, что видит входящий запрос к нашему сайту. Его роль проста: принять запрос, посмотреть на URL и передать нужному сервису. Но за этой простотой скрывается мощный инструмент, который умеет ещё и сжимать ответы, кешировать статику, терминировать SSL и защищать от некоторых видов атак.

---

## 6.1 Что такое Reverse Proxy

### Forward Proxy vs Reverse Proxy

**Forward Proxy** — посредник между клиентом и интернетом. Клиент говорит прокси «сходи за этим ресурсом вместо меня». Используется для обхода геоблокировок, анонимизации, корпоративного контроля трафика.

**Reverse Proxy** — посредник между интернетом и серверами. Интернет не знает, сколько серверов за прокси и как они устроены. Reverse Proxy сам решает, кому передать запрос.

```
Forward Proxy:     Клиент → [PROXY] → Интернет
Reverse Proxy:     Клиент → Интернет → [NGINX] → Серверы
```

В нашем случае Nginx — это Reverse Proxy, который скрывает за собой и Nuxt, и Laravel.

### Зачем нам Nginx, если Nuxt и Laravel сами умеют принимать соединения?

Хороший вопрос. Nuxt умеет слушать порт 3000, Laravel с php-fpm на 9000. Можно ли обойтись без Nginx?

Технически да. Но Nginx даёт:
1. **Единая точка входа** — один порт 80/443 для всего. Иначе клиент должен знать, на каком порту фронт, на каком бек.
2. **SSL-терминация** — Nginx принимает HTTPS, расшифровывает и передаёт сервисам по HTTP внутри Docker-сети. Сервисы не знают про SSL.
3. **Отдача статики** — Nginx в 10+ раз быстрее отдаёт статические файлы (картинки, CSS, JS) чем любой PHP или Node сервер.
4. **Буферизация** — медленный клиент не держит соединение к backend. Nginx сам буферизует ответ.
5. **Ограничения** — rate limiting, защита от DDoS, ограничение размера запросов.

### Nginx vs Apache

| | Nginx | Apache |
|---|-------|--------|
| Модель работы | Асинхронная, событийная | Один поток на запрос |
| Производительность | Очень высокая при большом числе соединений | Хорошая при малом числе |
| Конфигурация | Простой синтаксис | Гибкая, но объёмная |
| Память | Малое потребление | Выше |
| Популярность в Docker | Де-факто стандарт | Реже используется |

Для нашего проекта (да и в целом для большинства современных проектов) — Nginx.

---

## 6.2 Синтаксис конфигурации Nginx

Конфигурация Nginx состоит из блоков с директивами:

```nginx
# Глобальная секция (worker-процессы, логи)
worker_processes auto;

# HTTP блок — всё для HTTP/HTTPS
http {
    
    # Server блок — виртуальный хост (один на сайт)
    server {
        listen 80;
        server_name example.com;
        
        # Location блок — правило для URL-паттерна
        location /api/ {
            try_files $uri $uri/ /index.php?$query_string;
        }

        location ~ \.php$ {
            fastcgi_pass backend:9000;
            include fastcgi_params;
            fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        }
        
        location / {
            proxy_pass http://frontend:3000;
        }
    }
}
```

### Ключевые директивы

```nginx
# На каком порту слушать
listen 80;
listen 443 ssl;

# Имя хоста (для маршрутизации по виртуальным хостам)
server_name wishlist.app www.wishlist.app;

# Путь к файлам (для статики)
root /var/www/backend/public;

# Передать запрос upstream-серверу
proxy_pass http://frontend:3000;

# Перенаправление (редирект)
return 301 https://$host$request_uri;

# Заголовки для upstream
proxy_set_header Host $host;
proxy_set_header X-Real-IP $remote_addr;
proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
proxy_set_header X-Forwarded-Proto $scheme;
```

---

## 6.3 Конфигурация для разработки

```nginx
# docker/nginx/nginx.conf

# Кеширование и оптимизация
gzip on;
gzip_types text/plain text/css application/json application/javascript;

server {
    listen 80;
    server_name localhost;

    # Максимальный размер тела запроса (для загрузки файлов)
    client_max_body_size 20M;

    # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    # API-запросы → Laravel
    # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    location /api/ {
        # Laravel использует php-fpm, не HTTP
        # Поэтому используем fastcgi, а не proxy_pass
        root /var/www/backend/public;
        
        try_files $uri /index.php?$query_string;

        location ~ \.php$ {
            fastcgi_pass backend:9000;
            fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
            include fastcgi_params;
        }
    }

    # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    # Статика Laravel (из /public)
    # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    location /storage/ {
        root /var/www/backend/public;
        access_log off;
        expires 30d;
        add_header Cache-Control "public, immutable";
    }

    # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    # Все остальное → Nuxt 4
    # ━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
    location / {
        proxy_pass http://frontend:3000;
        
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        
        # Поддержка WebSocket для Nuxt HMR (hot module replacement)
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        
        # Таймауты (для медленного первого SSR-рендера)
        proxy_connect_timeout 60s;
        proxy_read_timeout 60s;
    }
}
```

> **Почему fastcgi, а не proxy_pass для Laravel?**
> PHP-FPM работает по протоколу FastCGI, а не HTTP. Это специализированный протокол для взаимодействия веб-сервера с PHP. Nginx умеет с ним напрямую через `fastcgi_pass`. Если бы мы использовали Laravel Octane (высокопроизводительный HTTP-сервер для Laravel), то могли бы использовать `proxy_pass`.

---

## 6.4 Конфигурация для продакшена (с SSL)

```nginx
# docker/nginx/nginx.prod.conf

# Редирект с HTTP на HTTPS
server {
    listen 80;
    server_name wishlist.app www.wishlist.app;
    
    # Для Certbot (проверка прав на домен)
    location /.well-known/acme-challenge/ {
        root /var/www/certbot;
    }
    
    # Всё остальное → HTTPS
    location / {
        return 301 https://$host$request_uri;
    }
}

# HTTPS сервер
server {
    listen 443 ssl;
    server_name wishlist.app www.wishlist.app;

    # SSL-сертификаты от Let's Encrypt
    ssl_certificate /etc/letsencrypt/live/wishlist.app/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/wishlist.app/privkey.pem;
    
    # Современные настройки SSL
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 10m;

    # Заголовки безопасности
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-XSS-Protection "1; mode=block" always;
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;

    client_max_body_size 20M;
    
    gzip on;
    gzip_types text/plain text/css application/json application/javascript;

    # API → Laravel
    location /api/ {
        root /var/www/backend/public;
        try_files $uri /index.php?$query_string;
        
        location ~ \.php$ {
            fastcgi_pass backend:9000;
            fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
            include fastcgi_params;
            fastcgi_param HTTPS on;
        }
    }

    # Статические файлы Nuxt (кешируются)
    location /_nuxt/ {
        proxy_pass http://frontend:3000;
        expires 1y;
        add_header Cache-Control "public, immutable";
    }

    # Остальное → Nuxt
    location / {
        proxy_pass http://frontend:3000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
    }
}
```

---

## 6.5 Отладка Nginx

Полезные команды при работе с Nginx:

```bash
# Проверить конфигурацию на ошибки
docker compose exec nginx nginx -t

# Перезагрузить конфигурацию без перезапуска
docker compose exec nginx nginx -s reload

# Смотреть логи в реальном времени
docker compose logs -f nginx

# Access log — каждый запрос
docker compose exec nginx tail -f /var/log/nginx/access.log

# Error log — ошибки
docker compose exec nginx tail -f /var/log/nginx/error.log
```

Типичные ошибки и их причины:

| Ошибка | Вероятная причина |
|--------|------------------|
| `502 Bad Gateway` | Nginx не может достучаться до backend/frontend (контейнер не запущен?) |
| `504 Gateway Timeout` | backend/frontend отвечает слишком долго |
| `413 Request Entity Too Large` | `client_max_body_size` слишком маленький |
| `404 Not Found` | Неправильный `root` или `try_files` |

---

## Итог главы

Что мы настроили:
- Конфигурацию Nginx для разработки с маршрутизацией API → Laravel и всего остального → Nuxt
- Конфигурацию для продакшена с SSL, заголовками безопасности и кешированием статики
- Понимание разницы fastcgi (PHP-FPM) vs proxy_pass

---

*Следующая глава: [Frontend: Nuxt 4 →](./07-frontend-nuxt.md)*
