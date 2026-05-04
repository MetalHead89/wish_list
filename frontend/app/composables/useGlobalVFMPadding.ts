import { useMutationObserver } from '@vueuse/core'

export function useGlobalVFMPadding() {
  if (import.meta.server) {
    return
  }

  const updatePadding = () => {
    document.documentElement.style.setProperty('--modal-padding-right', document.body.style.paddingRight || '0px')
  }

  useMutationObserver(document.body, updatePadding, {
    attributes: true,
    attributeFilter: ['style']
  })
}
