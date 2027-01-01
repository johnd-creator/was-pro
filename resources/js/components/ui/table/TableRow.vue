<script setup lang="ts">
import type { HTMLAttributes } from 'vue'
import { cn } from '@/lib/utils'

const props = defineProps<{
  class?: HTMLAttributes['class']
}>()
</script>

<template>
  <tr
    :class="cn(
      'border-b focus-within:bg-muted/60 hover:bg-muted/50 data-[state=selected]:bg-muted',
      props.class
    )"
  >
    <slot />
  </tr>
</template>
