<script setup lang="ts">
import { VueFinalModal } from 'vue-final-modal'
import UiButton from '@/components/Ui/Button.vue'

defineProps<{
  title?: string;
  contentClass?: string;
}>()

const modelValue = defineModel<boolean>()
</script>

<template>
  <VueFinalModal
    v-model="modelValue"
    class="modal flex justify-center items-center"
    :content-class="['modal__content p-[35px] bg-white rounded-[10px] flex flex-col gap-[18px] relative', contentClass]"
    overlay-transition="vfm-fade"
    content-transition="vfm-slide-down"
  >
    <div class="modal__title text-[16px] font-semibold">
      {{ title }}
    </div>

    <div class="modal__body">
      <slot></slot>
    </div>

    <UiButton
      variant="unstyled"
      class="modal__close absolute top-[15px] right-[18px] cursor-pointer"
      @click="() => {
        modelValue = false
      }"
    >
      <UiSvgInlineIcon name="close" />
    </UiButton>
  </VueFinalModal>
</template>
