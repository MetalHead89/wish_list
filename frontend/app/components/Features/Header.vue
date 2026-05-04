<script setup lang="ts">
import { useAuthModal } from '@/composables/useAuthModal'

const { open: openAuthModal } = useAuthModal()
</script>

<template>
  <header class="header">
    <BlocksContainer>
      <div class="header__content flex items-center justify-between">
        <div class="header__logo">
          <img src="/images/logo.svg" alt="Логотип" />
        </div>

        <div class="header__actions">
          <UiButton @click="openAuthModal()">
            Войти
          </UiButton>
        </div>
      </div>
    </BlocksContainer>
  </header>
</template>
