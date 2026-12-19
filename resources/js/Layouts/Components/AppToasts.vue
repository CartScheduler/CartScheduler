<template>
  <!-- Every layout needs these: without them, messages from useToast() are never shown. -->
  <div>
    <PToast class="z-[9999]" position="top-center" group="default" :auto-z-index="false" />
    <PToast class="z-[9999]" position="center" group="center" :auto-z-index="false" />
    <PToast class="z-[9999]" position="bottom-center" group="bottom" :auto-z-index="false" />
  </div>
</template>
