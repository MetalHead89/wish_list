<script lang="ts" setup>
import { cva } from 'class-variance-authority'

type TVariant = 'primary' | 'unstyled'

interface IProps {
  variant?: TVariant;
  disabled?: boolean;
  loading?: boolean;
  type?: 'button' | 'submit' | 'reset';
}

withDefaults(defineProps<IProps>(), {
  variant: 'primary',
  disabled: false,
  loading: false,
  type: 'button'
})

const cvaRoot = cva(
  'button cursor-pointer disabled:cursor-default',
  {
    variants: {
      variant: {
        primary: [
          'relative',
          'button_primary',
          'text-white font-medium',
          'min-h-[40px]',
          'py-[5px] px-[23px]',
          'bg-primary',
          'rounded-[12px]',
          'transition-colors'
        ],
        unstyled: 'border-none background-none padding-0'
      }
    }
  }
)

const cvaContent = cva(
  ['button__content flex items-center justify-center'],
  {
    variants: {
      variant: {
        primary: 'button__content_primary text-[14px]',
        unstyled: 'button__content_unstyled'
      },

      loading: {
        true: 'opacity-0'
      }
    }
  }
)
</script>

<template>
  <button
    v-wave
    :type="type"
    :disabled="disabled || loading"
    :class="cvaRoot({ variant })"
  >
    <div
      v-if="loading"
      class="absolute left-1/2 top-1/2 translate-y-[-50%] translate-x-[-50%]"
    >
      <div class="w-4 h-4 border-2 border-current border-t-transparent rounded-full animate-spin"></div>
    </div>

    <div :class="cvaContent({ variant, loading })">
      <slot></slot>
    </div>
  </button>
</template>
