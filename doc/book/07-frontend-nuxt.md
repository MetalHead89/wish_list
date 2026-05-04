# Глава 7. Frontend: Nuxt 4

---

Мы написали весь Backend и настроили инфраструктуру. Теперь — Frontend. Nuxt 4 — это фреймворк над Vue 3, который добавляет файловую маршрутизацию, серверный рендеринг, умный data-fetching и структуру проекта. В этой главе мы установим Nuxt и построим весь пользовательский интерфейс вишлиста.

---

## 7.1 Vue, Nuxt — в чём разница?

### Vue 3

Vue — это JavaScript-фреймворк для построения UI. Он работает в браузере: получает пустую HTML-страницу и «оживляет» её с помощью JavaScript.

```html
<!-- Браузер получает это: -->
<div id="app"></div>
<script src="app.js"></script>

<!-- После выполнения JS пользователь видит: -->
<div id="app">
  <h1>Мои вишлисты</h1>
  <!-- ... -->
</div>
```

Это называется **Client-Side Rendering (CSR)** — рендеринг на стороне клиента.

**Проблема:** пока JavaScript не загрузился и не выполнился — пользователь видит пустую страницу. Для поисковых роботов (Google, Yandex) страница тоже выглядит пустой — плохо для SEO.

### Server-Side Rendering: зачем он нам

**SSR (Server-Side Rendering)** — сервер генерирует HTML с данными и отдаёт готовую страницу. Браузер мгновенно отображает контент, даже если JavaScript ещё не загрузился.

```
CSR: запрос → пустой HTML → загрузка JS → JS запускается → загрузка данных → страница видна
SSR: запрос → сервер рендерит HTML → готовая страница видна → JS загружается → Vue "оживляет"
```

**Почему это критично для нашего вишлиста:**

Когда Дима отправляет маме ссылку `wishlist.app/lists/dima-dr-2026`, мама открывает её в браузере. Если бы мы использовали CSR — она видела бы пустую страницу 2-3 секунды пока грузится JS. Яндекс не смог бы проиндексировать содержимое вишлиста.

С SSR: мама мгновенно видит список желаний Димы — сервер уже подготовил HTML с реальными данными.

### Что добавляет Nuxt поверх Vue?

| Функция | Без Nuxt | С Nuxt |
|---------|----------|--------|
| SSR | Нужно настраивать с нуля | Из коробки |
| Маршрутизация | Настраивать vue-router | Автоматически по файлам в `pages/` |
| Data Fetching | Писать самостоятельно | `useFetch`, `useAsyncData` |
| SEO (meta теги) | Вручную | `useHead`, `useSeoMeta` |
| Авто-импорт | Импортировать всё руками | Компоненты и composables импортируются автоматически |
| TypeScript | Настраивать | Из коробки |

---

## 7.2 Установка Nuxt 4

```bash
# Создаём Nuxt 4 проект в папке frontend/
# Включаем строгую версию pnpm (например, 10.32.1) через corepack, 
# инициализируем проект и фиксируем версию пакета в package.json
docker run -it --rm -v $(pwd)/frontend:/app -w /app node:24.14.0-alpine3.22 \
    sh -c "corepack enable pnpm && corepack prepare pnpm@10.32.1 --activate && pnpm dlx nuxi@latest init . --packageManager pnpm --no-install --force && corepack use pnpm@10.32.1"

# Устанавливаем зависимости
docker compose run --rm frontend pnpm install

# Устанавливаем дополнительные пакеты
docker compose exec frontend pnpm add \
    @pinia/nuxt \
    pinia \
    @vueuse/nuxt \
    @nuxtjs/tailwindcss
```

> **💡 Контроль версий пакетного менеджера (Corepack)**
> Обрати внимание на команды `corepack prepare` и `corepack use`. Они решают проблему «на моей машине работает, а у другого разработчика — падает из-за другой версии npm/pnpm».
> Команда `corepack use pnpm@10.32.1` навсегда прописывает в `package.json` строку: `"packageManager": "pnpm@10.32.1"`.
> В будущем, если любой разработчик просто напишет `pnpm install` в этом проекте, Node.js сама автоматически скачает версию 10.32.1 и запустит установку через неё. Это гарантирует 100% воспроизводимость сборки на любом компьютере и CI/CD сервере.

---

## 7.3 Структура Nuxt 4 проекта

```
frontend/
├── components/         # Vue компоненты (авто-импорт)
│   ├── ui/             # Переиспользуемые UI-компоненты
│   ├── auth/           # Компоненты авторизации
│   └── wishlist/       # Компоненты для вишлистов
├── pages/              # Страницы (маршрутизация по файлам)
│   ├── index.vue       # → /
│   ├── login.vue       # → /login
│   ├── dashboard.vue   # → /dashboard
│   └── lists/
│       └── [slug].vue  # → /lists/:slug (динамический маршрут)
├── stores/             # Pinia store (стейт-менеджмент)
├── composables/        # Переиспользуемая логика с состоянием
├── utils/              # Чистые функции без состояния
├── types/              # TypeScript типы
├── assets/
│   └── css/
│       └── main.scss   # Глобальные стили
├── public/             # Статика (robots.txt, favicon...)
├── server/             # Server-only код (middleware, API routes Nuxt)
├── nuxt.config.ts      # Конфигурация Nuxt
└── app.vue             # Корневой компонент
```

### nuxt.config.ts

```typescript
// frontend/nuxt.config.ts

export default defineNuxtConfig({
  // Режим совместимости (Nuxt 4)
  future: { compatibilityVersion: 4 },
  
  modules: [
    '@pinia/nuxt',
    '@vueuse/nuxt',
    '@nuxtjs/tailwindcss',
  ],

  // Переменные окружения
  runtimeConfig: {
    // Только серверные (не попадают в браузер)
    telegramBotToken: process.env.TELEGRAM_BOT_TOKEN,
    
    // Публичные (доступны в браузере)
    public: {
      apiBase: process.env.NUXT_API_URL || 'http://localhost/api',
      telegramBotUsername: process.env.TELEGRAM_BOT_USERNAME || '',
    }
  },

  // CSS
  css: ['~/assets/css/main.scss'],

  // TypeScript
  typescript: {
    strict: true,
  },
})
```

---

## 7.4 TypeScript в Nuxt

TypeScript — это JavaScript с типами. Он помогает поймать ошибки **до запуска** приложения, а не когда пользователь уже столкнулся с проблемой.

### Зачем типы нужны?

```typescript
// ❌ JavaScript: ошибка обнаружится только в браузере пользователя
function getWishlistTitle(wishlist) {
  return wishlist.titl; // опечатка в 'title' — вернёт undefined
}

// ✅ TypeScript: ошибка обнаружится сразу в редакторе
interface Wishlist {
  id: number;
  title: string;
  slug: string;
  is_public: boolean;
}

function getWishlistTitle(wishlist: Wishlist): string {
  return wishlist.titl; // ❌ TypeScript: Property 'titl' does not exist
}
```

### Типы для нашего API

```typescript
// frontend/types/api.ts

export interface User {
  id: number;
  name: string;
  email: string | null;
  telegram_id: number | null;
  avatar_url: string | null;
  created_at: string;
}

export interface Wishlist {
  id: number;
  user_id: number;
  title: string;
  description: string | null;
  is_public: boolean;
  slug: string;
  items_count?: number;  // добавляется при withCount
  items?: Item[];        // добавляется при with('items')
  user?: User;
  created_at: string;
  updated_at: string;
}

export interface Item {
  id: number;
  wishlist_id: number;
  title: string;
  link: string | null;
  price: number | null;
  image_url: string | null;
  is_reserved: boolean;
  reserved_by: string | null;
  created_at: string;
}

export interface AuthResponse {
  user: User;
  token: string;
}

export interface ApiError {
  message: string;
  errors?: Record<string, string[]>;
}
```

---

## 7.5 Pinia — стейт-менеджмент

Pinia — официальный стейт-менеджер Vue 3 и Nuxt 4. Он заменил Vuex. Pinia проще, типобезопаснее и лучше работает с TypeScript.

### Зачем нужен стейт-менеджер?

Компоненты в Vue общаются через `props` (родитель → дочерний) и `emit` (дочерний → родитель). Но когда данные нужны в нескольких несвязанных компонентах — это становится громоздким.

Стейт-менеджер — это «глобальное хранилище» данных, к которому любой компонент может обратиться напрямую.

### Auth Store

```typescript
// frontend/stores/auth.ts

import type { User, AuthResponse } from '~/types/api';

export const useAuthStore = defineStore('auth', () => {
  // --- State ---
  const user = ref<User | null>(null);
  const token = ref<string | null>(null);
  
  // Персистентность: читаем из localStorage при инициализации
  if (import.meta.client) {
    token.value = localStorage.getItem('auth_token');
  }

  // --- Getters ---
  const isLoggedIn = computed(() => !!token.value);

  // --- Actions ---
  async function login(credentials: { email: string; password: string }) {
    const { $api } = useNuxtApp();
    
    const data = await $api<AuthResponse>('/auth/login', {
      method: 'POST',
      body: credentials,
    });

    setAuth(data);
  }

  async function loginWithTelegram(telegramData: object) {
    const { $api } = useNuxtApp();
    
    const data = await $api<AuthResponse>('/auth/telegram', {
      method: 'POST',
      body: telegramData,
    });

    setAuth(data);
  }

  async function fetchUser() {
    if (!token.value) return;
    
    const { $api } = useNuxtApp();
    user.value = await $api<User>('/user');
  }

  function logout() {
    user.value = null;
    token.value = null;
    localStorage.removeItem('auth_token');
  }

  function setAuth(data: AuthResponse) {
    user.value = data.user;
    token.value = data.token;
    localStorage.setItem('auth_token', data.token);
  }

  return { user, token, isLoggedIn, login, loginWithTelegram, fetchUser, logout };
});
```

### Wishlist Store

```typescript
// frontend/stores/wishlist.ts

import type { Wishlist, Item } from '~/types/api';

export const useWishlistStore = defineStore('wishlist', () => {
  const wishlists = ref<Wishlist[]>([]);
  const currentWishlist = ref<Wishlist | null>(null);
  const loading = ref(false);

  async function fetchMyWishlists() {
    const { $api } = useNuxtApp();
    loading.value = true;
    
    try {
      wishlists.value = await $api<Wishlist[]>('/wishlists');
    } finally {
      loading.value = false;
    }
  }

  async function createWishlist(data: Partial<Wishlist>) {
    const { $api } = useNuxtApp();
    
    const created = await $api<Wishlist>('/wishlists', {
      method: 'POST',
      body: data,
    });
    
    wishlists.value.unshift(created); // добавляем в начало списка
    return created;
  }

  async function deleteWishlist(id: number) {
    const { $api } = useNuxtApp();
    
    await $api(`/wishlists/${id}`, { method: 'DELETE' });
    wishlists.value = wishlists.value.filter(w => w.id !== id);
  }

  return { wishlists, currentWishlist, loading, fetchMyWishlists, createWishlist, deleteWishlist };
});
```

---

## 7.6 API Plugin: настройка HTTP-клиента

Нам нужен удобный способ делать запросы к нашему API с автоматическим добавлением JWT-токена. Создадим Nuxt-плагин:

```typescript
// frontend/plugins/api.ts

export default defineNuxtPlugin(() => {
  const config = useRuntimeConfig();
  const authStore = useAuthStore();

  const api = $fetch.create({
    // Базовый URL нашего API
    baseURL: config.public.apiBase,
    
    // Добавляем Authorization header перед каждым запросом
    onRequest({ options }) {
      if (authStore.token) {
        options.headers = {
          ...options.headers,
          Authorization: `Bearer ${authStore.token}`,
        };
      }
    },
    
    // Обработка ошибок
    onResponseError({ response }) {
      if (response.status === 401) {
        // Токен истёк — разлогиниваемся
        authStore.logout();
        navigateTo('/login');
      }
    },
  });

  // Предоставляем $api через useNuxtApp()
  return {
    provide: { api },
  };
});
```

---

## 7.7 useFetch и useAsyncData

Nuxt предоставляет два композабла для SSR-совместимого получения данных:

### useFetch

```vue
<script setup lang="ts">
// На сервере при SSR: выполняется на сервере, HTML приходит с данными
// На клиенте при навигации: выполняется в браузере
const { data: wishlist, error, pending } = await useFetch<Wishlist>(
  `/api/wishlists/${route.params.slug}`,
  {
    // Кешируется по ключу — не выполняется повторно при гидратации
    key: `wishlist-${route.params.slug}`,
  }
);
</script>
```

### Разница useFetch vs useAsyncData

```typescript
// useFetch — просто обёртка для HTTP-запросов
const { data } = await useFetch('/api/wishlists');

// useAsyncData — для любого асинхронного кода
const { data } = await useAsyncData('wishlists', () => {
  // здесь можно вызвать любую async функцию
  return wishlistStore.fetchMyWishlists();
});
```

### Что такое SSR-гидратация?

Это магия Nuxt/Vue: сервер рендерит HTML + serializes данные в JSON → браузер получает готовый HTML → Vue «оживляет» его, не запрашивая данные повторно (они уже есть в сериализованном виде).

---

## 7.8 Компонентный подход

Один из ключевых принципов нашего проекта: делать компоненты «глупыми» (Dumb/Presentational) и «умными» (Smart/Container).

### «Глупый» компонент — только отображение

```vue
<!-- components/wishlist/WishlistCard.vue -->
<template>
  <div class="card">
    <h3>{{ wishlist.title }}</h3>
    <p v-if="wishlist.description">{{ wishlist.description }}</p>
    <div class="meta">
      <span>{{ wishlist.items_count }} желаний</span>
      <span v-if="wishlist.is_public" class="badge badge-public">Публичный</span>
    </div>
    <div class="actions">
      <button @click="$emit('edit', wishlist)">Редактировать</button>
      <button @click="$emit('delete', wishlist.id)">Удалить</button>
    </div>
  </div>
</template>

<script setup lang="ts">
import type { Wishlist } from '~/types/api';

// Компонент только получает данные и испускает события
// Он ничего не знает про API, store, маршрутизацию
defineProps<{
  wishlist: Wishlist;
}>();

defineEmits<{
  edit: [wishlist: Wishlist];
  delete: [id: number];
}>();
</script>
```

### «Умный» компонент (страница) — логика

```vue
<!-- pages/dashboard.vue -->
<template>
  <div>
    <WishlistCard 
      v-for="wishlist in store.wishlists"
      :key="wishlist.id"
      :wishlist="wishlist"
      @edit="handleEdit"
      @delete="handleDelete"
    />
  </div>
</template>

<script setup lang="ts">
// Страница знает про store, API, маршрутизацию
const store = useWishlistStore();

// Защита маршрута: только для авторизованных
definePageMeta({ middleware: 'auth' });

// Загружаем данные на сервере (SSR) ИЛИ на клиенте
await useAsyncData('my-wishlists', () => store.fetchMyWishlists());

async function handleDelete(id: number) {
  if (confirm('Удалить вишлист?')) {
    await store.deleteWishlist(id);
  }
}
</script>
```

---

## 7.9 Страницы приложения

### Главная страница (/)

```vue
<!-- pages/index.vue -->
<template>
  <main>
    <section class="hero">
      <h1>Создай вишлист и поделись с близкими</h1>
      <p>Больше никаких одинаковых подарков. Дай друзьям знать, что ты хочешь.</p>
      <NuxtLink to="/login" class="btn-primary">Начать бесплатно</NuxtLink>
    </section>
  </main>
</template>

<script setup lang="ts">
useSeoMeta({
  title: 'Wishlist — создай список желаний',
  description: 'Создай вишлист и поделись с друзьями. Никаких одинаковых подарков.',
  ogTitle: 'Wishlist — список желаний',
  ogDescription: 'Создай вишлист и поделись с друзьями.',
})
</script>
```

### Публичная страница вишлиста

```vue
<!-- pages/lists/[slug].vue -->
<template>
  <div>
    <div v-if="pending">Загрузка...</div>
    
    <div v-else-if="wishlist">
      <div class="header">
        <img :src="wishlist.user?.avatar_url" class="avatar" />
        <div>
          <h1>{{ wishlist.title }}</h1>
          <p>Список желаний: {{ wishlist.user?.name }}</p>
        </div>
      </div>

      <div class="items-grid">
        <WishlistItem 
          v-for="item in wishlist.items"
          :key="item.id"
          :item="item"
          @reserve="handleReserve"
        />
      </div>
    </div>

    <div v-else>Вишлист не найден или не является публичным</div>
  </div>
</template>

<script setup lang="ts">
import type { Wishlist } from '~/types/api';

const route = useRoute();
const slug = route.params.slug as string;

// SSR: рендерится на сервере — поисковики видят контент
const { data: wishlist, pending, error } = await useFetch<Wishlist>(
  `/api/wishlists/${slug}`,
  { key: `public-wishlist-${slug}` }
);

// Если вишлист не найден — показываем 404
if (error.value) {
  throw createError({ statusCode: 404, message: 'Вишлист не найден' });
}

// SEO: динамические мета-теги
useSeoMeta({
  title: () => wishlist.value ? `${wishlist.value.title} — Wishlist` : 'Wishlist',
  description: () => wishlist.value?.description || 'Список желаний',
  ogTitle: () => wishlist.value?.title,
});

async function handleReserve(itemId: number) {
  const authStore = useAuthStore();
  if (!authStore.isLoggedIn) {
    navigateTo('/login?redirect=' + route.fullPath);
    return;
  }
  // логика бронирования...
}
</script>
```

### Auth Middleware

```typescript
// middleware/auth.ts
export default defineNuxtRouteMiddleware(() => {
  const authStore = useAuthStore();
  
  if (!authStore.isLoggedIn) {
    return navigateTo('/login');
  }
});
```

---

## 7.10 Tailwind CSS + SCSS

### Tailwind для утилит

```vue
<template>
  <!-- Tailwind classes: быстро для layout и spacing -->
  <div class="flex items-center gap-4 p-6 rounded-xl shadow-md bg-white">
    <img :src="avatar" class="w-12 h-12 rounded-full object-cover" />
    <div class="flex-1 min-w-0">
      <h3 class="text-lg font-semibold text-gray-900 truncate">{{ name }}</h3>
      <p class="text-sm text-gray-500">{{ subtitle }}</p>
    </div>
  </div>
</template>
```

### SCSS для сложных стилей

```scss
// assets/css/main.scss

// Переменные
:root {
  --color-primary: #6366f1;
  --color-primary-dark: #4f46e5;
  --color-surface: #ffffff;
  --color-background: #f8fafc;
  --radius-card: 16px;
  --shadow-card: 0 4px 24px rgba(0, 0, 0, 0.08);
}

// Компонент карточки — там где Tailwind становится громоздким
.card {
  background: var(--color-surface);
  border-radius: var(--radius-card);
  box-shadow: var(--shadow-card);
  padding: 24px;
  transition: transform 0.2s ease, box-shadow 0.2s ease;

  &:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
  }

  &__title {
    font-size: 1.25rem;
    font-weight: 600;
    color: #1e293b;
    margin-bottom: 8px;
  }
}
```

---

## Итог главы

Что мы сделали:
- Установили Nuxt 4 и разобрали зачем нужен SSR для публичных страниц
- Настроили TypeScript типы для всего API
- Создали Pinia stores для auth и вишлистов
- Написали API-плагин с автоматическим JWT-заголовком
- Разобрали разницу «умных» и «глупых» компонентов
- Реализовали ключевые страницы с SSR и SEO

---

*Следующая глава: [Реализация функций вишлиста →](./08-features.md)*
