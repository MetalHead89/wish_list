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
