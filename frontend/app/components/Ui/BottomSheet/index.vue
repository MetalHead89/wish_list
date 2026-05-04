<script setup lang="ts">
import BottomSheet from '@douxcode/vue-spring-bottom-sheet'
import '@douxcode/vue-spring-bottom-sheet/dist/style.css'
import { cva } from 'class-variance-authority'

import { params } from '@/composables/useBottomSheet'

interface IBottomSheet {
  open: () => void;
  close: () => void;
  snapToPoint: (index: number) => void;
}

const emit = defineEmits(['snapped', 'dragging-up', 'dragging-down', 'opened'])

const model = defineModel<boolean>({ default: false })

const isOpen = computed({
  get: () => {
    if (params.component) {
      return params.isOpen
    }

    return model.value
  },

  set: value => {
    if (params.component) {
      params.isOpen = value
    } else {
      model.value = value
    }
  }
})

const bottomSheetRef = ref<IBottomSheet | null>(null)
const snapIndex = ref(0)

const handleSnapped = (index: number) => {
  snapIndex.value = index
  emit('snapped', index)
}

// const toggleSheetState = () => {
//   const nextSnapIndex =
//     snapIndex.value < (params.bottomSheetProps.snapPoints || []).length - 1 ? snapIndex.value + 1 : 0

//   bottomSheetRef.value?.snapToPoint(nextSnapIndex)
// }

defineExpose({
  snapIndex: snapIndex,
  snapToPoint: (index: number) => bottomSheetRef.value?.snapToPoint(index),
  open: () => bottomSheetRef.value?.open(),
  close: () => bottomSheetRef.value?.close()
})

const contentClass = computed(() => [cvaContent(), params.bottomSheetProps?.contentClass].filter(Boolean).join(' '))
const headerClass = computed(() => [params.bottomSheetProps?.headerClass].filter(Boolean).join(' '))
const footerClass = computed(() => [cvaFooter(), params.bottomSheetProps?.footerClass].filter(Boolean).join(' '))

const cvaFooter = cva(['bottom-sheet__footer'])
const cvaContent = cva(['bottom-sheet__content', 'relative z-[1200]', '!p-0', 'bg-white'])
</script>

<template>
  <ClientOnly>
    <BottomSheet
      ref="bottomSheetRef"
      v-model="isOpen"
      :snap-points="params.bottomSheetProps?.snapPoints"
      :content-class="contentClass"
      :header-class="headerClass"
      :footer-class="footerClass"
      :blocking="params.bottomSheetProps?.blocking"
      :can-swipe-close="params.bottomSheetProps?.canSwipeClose"
      :expand-on-content-drag="params.bottomSheetProps?.expandOnContentDrag"
      @snapped="handleSnapped"
      @dragging-up="$emit('dragging-up', $event)"
      @dragging-down="$emit('dragging-down', $event)"
      @opened="$emit('opened', $event)"
    >
      <template v-if="params.component">
        <component :is="params.component" v-bind="params.attrs" />
      </template>
      <slot v-else></slot>

      <template #footer>
        <slot name="footer"></slot>
      </template>
    </BottomSheet>
  </ClientOnly>
</template>
