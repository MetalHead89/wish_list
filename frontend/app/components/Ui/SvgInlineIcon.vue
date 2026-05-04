<script lang="ts" setup>
import { computed } from 'vue'

interface IProps {
  name: string;
}

const props = defineProps<IProps>()

const icons = import.meta.glob('@/assets/icons/inline/*.svg', {
  import: 'default',
  eager: true,
  query: '?raw'
})

const icon = computed(() => {
  const path = `/assets/icons/inline/${props.name}.svg`
  return (icons[path] as string) || null
})
</script>

<template>
  <div
    v-if="icon"
    class="svg-inline-icon w-[24px] h-[24px]"
    v-html="icon"
  ></div>
</template>
