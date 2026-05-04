import { useModal } from 'vue-final-modal'
import { useBottomSheet } from '@/composables/useBottomSheet'
import { FeaturesAuthModal, FeaturesAuthBottomSheet } from '#components'
import { useWindowSize } from '@vueuse/core'
import { watch, ref } from 'vue'

export function useAuthModal() {
  const { width } = useWindowSize()
  const isLogicalOpen = ref(false)

  const modal = useModal({
    component: FeaturesAuthModal,
    attrs: {
      onClosed() {
        if (width.value >= 768) {
          isLogicalOpen.value = false
        }
      }
    }
  })

  const bottomSheet = useBottomSheet({
    component: FeaturesAuthBottomSheet,
    onClosed() {
      if (width.value < 768) {
        isLogicalOpen.value = false
      }
    }
  })

  if (import.meta.client) {
    watch(width, (newWidth) => {
      if (!isLogicalOpen.value) return
      if (newWidth < 768) {
        modal.close()
        bottomSheet.open()
      } else {
        bottomSheet.close()
        modal.open()
      }
    })
  }

  return {
    open: () => {
      isLogicalOpen.value = true
      if (width.value < 768) {
        bottomSheet.open()
      } else {
        modal.open()
      }
    },
    close: () => {
      isLogicalOpen.value = false
      bottomSheet.close()
      modal.close()
    }
  }
}

