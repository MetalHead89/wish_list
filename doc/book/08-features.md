# Глава 8. Реализация функций вишлиста

---

В предыдущих главах мы построили всю инфраструктуру: Backend API, Frontend, авторизацию. Теперь соберём всё вместе и реализуем конкретные пользовательские сценарии — от регистрации до бронирования подарка.

---

## 8.1 Сценарий: Регистрация и вход

### Страница авторизации

```vue
<!-- pages/login.vue -->
<template>
  <div class="auth-page">
    <div class="auth-card">
      <h1>Войти в Wishlist</h1>

      <!-- Форма Email/Пароль -->
      <form @submit.prevent="handleLogin">
        <div class="field">
          <label>Email</label>
          <input v-model="form.email" type="email" required />
        </div>
        <div class="field">
          <label>Пароль</label>
          <input v-model="form.password" type="password" required />
        </div>
        
        <div v-if="error" class="error">{{ error }}</div>
        
        <button type="submit" :disabled="loading">
          {{ loading ? 'Вход...' : 'Войти' }}
        </button>
      </form>

      <div class="divider">или</div>

      <!-- Telegram Widget -->
      <TelegramLoginButton />

      <NuxtLink to="/register">Нет аккаунта? Зарегистрироваться</NuxtLink>
    </div>
  </div>
</template>

<script setup lang="ts">
definePageMeta({ middleware: 'guest' }) // редирект если уже залогинен

const authStore = useAuthStore()
const route = useRoute()

const form = reactive({ email: '', password: '' })
const loading = ref(false)
const error = ref('')

async function handleLogin() {
  loading.value = true
  error.value = ''
  
  try {
    await authStore.login(form)
    
    // Вернуть на страницу откуда пришли (или на dashboard)
    const redirect = route.query.redirect as string || '/dashboard'
    navigateTo(redirect)
  } catch (e: any) {
    error.value = e.data?.message || 'Ошибка входа'
  } finally {
    loading.value = false
  }
}
</script>
```

### Guest Middleware

```typescript
// middleware/guest.ts
// Авторизованных пользователей перенаправляем из /login на /dashboard
export default defineNuxtRouteMiddleware(() => {
  const authStore = useAuthStore()
  if (authStore.isLoggedIn) {
    return navigateTo('/dashboard')
  }
})
```

---

## 8.2 Сценарий: Личный кабинет

```vue
<!-- pages/dashboard.vue -->
<template>
  <div class="dashboard">
    <header class="page-header">
      <h1>Мои вишлисты</h1>
      <button @click="showCreateModal = true" class="btn-primary">
        + Создать вишлист
      </button>
    </header>

    <!-- Загрузка -->
    <div v-if="store.loading" class="loading">
      <WishlistCardSkeleton v-for="i in 3" :key="i" />
    </div>

    <!-- Список вишлистов -->
    <div v-else-if="store.wishlists.length" class="wishlists-grid">
      <WishlistCard
        v-for="wishlist in store.wishlists"
        :key="wishlist.id"
        :wishlist="wishlist"
        @edit="handleEdit"
        @delete="handleDelete"
        @share="handleShare"
      />
    </div>

    <!-- Пустое состояние -->
    <div v-else class="empty-state">
      <p>Пока нет ни одного вишлиста.</p>
      <button @click="showCreateModal = true">Создать первый</button>
    </div>

    <!-- Модалка создания/редактирования -->
    <WishlistFormModal
      v-if="showCreateModal"
      :wishlist="editingWishlist"
      @close="closeModal"
      @saved="onWishlistSaved"
    />
  </div>
</template>

<script setup lang="ts">
import type { Wishlist } from '~/types/api'

definePageMeta({ middleware: 'auth' })

const store = useWishlistStore()

// Загружаем вишлисты при открытии страницы
await useAsyncData('my-wishlists', () => store.fetchMyWishlists())

const showCreateModal = ref(false)
const editingWishlist = ref<Wishlist | null>(null)

function handleEdit(wishlist: Wishlist) {
  editingWishlist.value = wishlist
  showCreateModal.value = true
}

async function handleDelete(id: number) {
  if (!confirm('Удалить вишлист? Это действие нельзя отменить.')) return
  await store.deleteWishlist(id)
}

function handleShare(wishlist: Wishlist) {
  const url = `${window.location.origin}/lists/${wishlist.slug}`
  navigator.clipboard.writeText(url)
  // Показать уведомление "Ссылка скопирована"
}

function closeModal() {
  showCreateModal.value = false
  editingWishlist.value = null
}

function onWishlistSaved() {
  closeModal()
  store.fetchMyWishlists() // обновляем список
}
</script>
```

---

## 8.3 Сценарий: Создание и редактирование вишлиста

```vue
<!-- components/wishlist/WishlistFormModal.vue -->
<template>
  <div class="modal-overlay" @click.self="$emit('close')">
    <div class="modal">
      <h2>{{ isEditing ? 'Редактировать вишлист' : 'Новый вишлист' }}</h2>
      
      <form @submit.prevent="handleSubmit">
        <div class="field">
          <label>Название *</label>
          <input 
            v-model="form.title" 
            placeholder="На день рождения 2026"
            required 
            maxlength="255"
          />
        </div>
        
        <div class="field">
          <label>Описание</label>
          <textarea 
            v-model="form.description"
            placeholder="Расскажи что-нибудь о своём списке..."
            rows="3"
          />
        </div>
        
        <div class="field-toggle">
          <label>
            <input type="checkbox" v-model="form.is_public" />
            Сделать публичным (доступен по ссылке)
          </label>
        </div>
        
        <div v-if="errors" class="errors">
          <p v-for="(msgs, field) in errors" :key="field">
            {{ msgs[0] }}
          </p>
        </div>
        
        <div class="modal-actions">
          <button type="button" @click="$emit('close')">Отмена</button>
          <button type="submit" :disabled="loading">
            {{ loading ? 'Сохранение...' : 'Сохранить' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

<script setup lang="ts">
import type { Wishlist } from '~/types/api'

const props = defineProps<{
  wishlist?: Wishlist | null;
}>()

const emit = defineEmits<{
  close: [];
  saved: [wishlist: Wishlist];
}>()

const store = useWishlistStore()
const isEditing = computed(() => !!props.wishlist)

const form = reactive({
  title: props.wishlist?.title ?? '',
  description: props.wishlist?.description ?? '',
  is_public: props.wishlist?.is_public ?? false,
})

const loading = ref(false)
const errors = ref<Record<string, string[]> | null>(null)

async function handleSubmit() {
  loading.value = true
  errors.value = null
  
  try {
    let saved: Wishlist
    
    if (isEditing.value && props.wishlist) {
      saved = await store.updateWishlist(props.wishlist.id, form)
    } else {
      saved = await store.createWishlist(form)
    }
    
    emit('saved', saved)
  } catch (e: any) {
    if (e.status === 422) {
      errors.value = e.data?.errors
    }
  } finally {
    loading.value = false
  }
}
</script>
```

---

## 8.4 Сценарий: Добавление желаний

### Backend: ItemController

```php
<?php
// app/Http/Controllers/ItemController.php

class ItemController extends Controller
{
    public function __construct(
        private readonly ItemService $itemService
    ) {}

    // GET /api/wishlists/{wishlist}/items
    public function index(Wishlist $wishlist): JsonResponse
    {
        $this->authorize('view', $wishlist);
        return response()->json($wishlist->items()->orderBy('created_at')->get());
    }

    // POST /api/wishlists/{wishlist}/items
    public function store(StoreItemRequest $request, Wishlist $wishlist): JsonResponse
    {
        $this->authorize('update', $wishlist);
        $item = $this->itemService->create($wishlist, $request->validated());
        return response()->json($item, 201);
    }

    // PUT /api/wishlists/{wishlist}/items/{item}
    public function update(UpdateItemRequest $request, Wishlist $wishlist, Item $item): JsonResponse
    {
        $this->authorize('update', $wishlist);
        $item = $this->itemService->update($item, $request->validated());
        return response()->json($item);
    }

    // DELETE /api/wishlists/{wishlist}/items/{item}
    public function destroy(Wishlist $wishlist, Item $item): JsonResponse
    {
        $this->authorize('update', $wishlist);
        $item->delete();
        return response()->json(null, 204);
    }

    // POST /api/items/{item}/reserve
    public function reserve(Item $item): JsonResponse
    {
        $result = $this->itemService->reserve($item, auth()->user());
        
        if (!$result['success']) {
            return response()->json(['message' => $result['message']], 409);
        }
        
        return response()->json($item->fresh());
    }
}
```

### ItemService: бронирование

```php
<?php
// app/Services/ItemService.php

class ItemService
{
    public function create(Wishlist $wishlist, array $data): Item
    {
        return $wishlist->items()->create($data);
    }

    public function update(Item $item, array $data): Item
    {
        $item->update($data);
        return $item->fresh();
    }

    /**
     * Бронирование подарка.
     * 
     * Используем транзакцию: проверяем и обновляем атомарно,
     * чтобы два пользователя не забронировали одновременно.
     */
    public function reserve(Item $item, User $user): array
    {
        return DB::transaction(function () use ($item, $user) {
            // Перечитываем с блокировкой (FOR UPDATE)
            $item = Item::lockForUpdate()->find($item->id);

            if ($item->is_reserved) {
                return ['success' => false, 'message' => 'Подарок уже забронирован'];
            }

            $item->update([
                'is_reserved' => true,
                'reserved_by' => $user->name,
            ]);

            return ['success' => true];
        });
    }
}
```

> **Почему `lockForUpdate`?** Без блокировки возможна race condition: два пользователя одновременно читают `is_reserved = false`, оба думают что можно бронировать, оба обновляют. В результате двойное бронирование. `lockForUpdate` блокирует строку до конца транзакции — второй запрос ждёт, пока первый не завершится.

---

## 8.5 Сценарий: Публичная страница вишлиста

Это самая важная страница с точки зрения UX и SSR. Когда гость открывает ссылку:

```vue
<!-- pages/lists/[slug].vue — финальная версия -->
<template>
  <div class="public-wishlist">
    <!-- Шапка с владельцем -->
    <header class="wishlist-header">
      <img :src="wishlist.user?.avatar_url || '/default-avatar.png'" class="owner-avatar" />
      <div class="owner-info">
        <h1>{{ wishlist.title }}</h1>
        <p>{{ wishlist.user?.name }}</p>
        <p v-if="wishlist.description" class="description">{{ wishlist.description }}</p>
      </div>
    </header>

    <!-- Список желаний -->
    <section class="items-section">
      <h2>Список желаний</h2>
      
      <div class="items-grid">
        <WishlistPublicItem 
          v-for="item in wishlist.items"
          :key="item.id"
          :item="item"
          @reserve="handleReserve"
        />
      </div>
      
      <p v-if="!wishlist.items?.length" class="empty">
        Список пока пустой
      </p>
    </section>
  </div>
</template>

<script setup lang="ts">
import type { Wishlist } from '~/types/api'

const route = useRoute()
const slug = route.params.slug as string

// SSR: данные загружаются на сервере
const { data: wishlist } = await useFetch<Wishlist>(`/api/wishlists/${slug}`, {
  key: `public-${slug}`,
  onResponseError({ response }) {
    if (response.status === 404) {
      throw createError({ statusCode: 404, message: 'Вишлист не найден' })
    }
  }
})

// SEO — важно для шаринга через мессенджеры
useSeoMeta({
  title: () => `${wishlist.value?.title} | Wishlist`,
  description: () => wishlist.value?.description || `Список желаний: ${wishlist.value?.user?.name}`,
  ogImage: () => wishlist.value?.user?.avatar_url,
  ogType: 'website',
})

const authStore = useAuthStore()

async function handleReserve(itemId: number) {
  // Если гость — предлагаем войти
  if (!authStore.isLoggedIn) {
    navigateTo(`/login?redirect=${route.fullPath}`)
    return
  }
  
  const { $api } = useNuxtApp()
  
  try {
    await $api(`/items/${itemId}/reserve`, { method: 'POST' })
    
    // Обновляем данные на странице
    const item = wishlist.value?.items?.find(i => i.id === itemId)
    if (item) {
      item.is_reserved = true
      item.reserved_by = authStore.user?.name || ''
    }
  } catch (e: any) {
    alert(e.data?.message || 'Не удалось забронировать')
  }
}
</script>
```

---

## Итог главы

К этому моменту у нас есть полностью функциональное приложение:
- Регистрация и вход (Email + Telegram)
- Личный кабинет с вишлистами
- Создание/редактирование/удаление вишлистов
- Добавление желаний  
- Публичная SSR-страница с SEO
- Атомарное бронирование с защитой от race condition

---

*Следующая глава: [Деплой на VPS →](./09-deploy.md)*
