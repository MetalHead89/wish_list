<script setup lang="ts">
import { ModalsContainer } from 'vue-final-modal'
</script>

<template>
  <div class="layout layout_default min-h-screen flex flex-col">
    <div class="layout__header fixed top-0 left-0 right-0 z-[100] pr-[var(--modal-padding-right,0px)]">
      <FeaturesHeader />
    </div>
    <div class="layout__main-content grow">
      <slot></slot>
    </div>
    <FeaturesFooter />
    <ModalsContainer />
    <UiBottomSheet />
  </div>
</template>
