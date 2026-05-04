import { reactive, markRaw, watch } from 'vue'

export const params = reactive({
  component: null as any,
  attrs: {} as Record<string, any>,
  bottomSheetProps: {} as Record<string, any>,
  isOpen: false,
  onClosed: null as (() => void) | null
})

export function useBottomSheet(options: {
  component: any;
  attrs?: Record<string, any>;
  bottomSheetProps?: Record<string, any>;
  onClosed?: () => void;
}) {
  return {
    open() {
      params.component = markRaw(options.component)
      params.attrs = options.attrs || {}
      params.bottomSheetProps = options.bottomSheetProps || {}
      params.onClosed = options.onClosed || null
      params.isOpen = true
    },

    close() {
      if (params.component === options.component) {
        params.isOpen = false
      }
    }
  }
}

if (import.meta.client) {
  watch(() => params.isOpen, (newVal, oldVal) => {
    if (oldVal === true && newVal === false && params.onClosed) {
      params.onClosed()
    }
  })
}

