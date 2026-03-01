# ───────────────────────────────────────────
# Базовый образ
# ───────────────────────────────────────────
FROM node:22-alpine AS base

WORKDIR /app

# Сначала только package.json — кешируется!
COPY package.json package-lock.json ./

# ───────────────────────────────────────────
# Стадия разработки
# ───────────────────────────────────────────
FROM base AS dev

RUN npm install

COPY . .

EXPOSE 3000
CMD ["npm", "run", "dev"]

# ───────────────────────────────────────────
# Стадия сборки (для продакшена)
# ───────────────────────────────────────────
FROM base AS builder

RUN npm ci --only=production

COPY . .

RUN npm run build

# ───────────────────────────────────────────
# Стадия продакшена (минимальный образ)
# ───────────────────────────────────────────
FROM node:22-alpine AS prod

WORKDIR /app

# Копируем только собранный вывод из builder
COPY --from=builder /app/.output /app/.output

EXPOSE 3000
CMD ["node", "/app/.output/server/index.mjs"]
