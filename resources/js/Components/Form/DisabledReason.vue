<script setup lang="ts">
/**
 * Says why the control inside it is disabled. A disabled control gets no pointer or keyboard
 * events, so the tooltip is on this wrapper, which can be focused while there is a reason.
 */
const { reason } = defineProps<{
  reason?: string | null | undefined;
}>();
</script>

<template>
  <div v-tooltip.top="reason ?? undefined"
       :tabindex="reason ? 0 : undefined"
       :role="reason ? 'group' : undefined"
       :aria-label="reason ?? undefined">
    <slot />
  </div>
</template>
