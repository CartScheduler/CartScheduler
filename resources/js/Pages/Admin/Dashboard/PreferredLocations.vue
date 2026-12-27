<script setup lang="ts">
import { computed } from "vue";

const { locations, currentLocationId } = defineProps<{
  locations: App.Data.IdAndNameData[];
  currentLocationId: number | undefined;
}>();

const MAX_SHOWN = 3;

/** The location being filled comes first, so that it is never hidden behind "+4 more". */
const sortedLocations = computed(() => [
  ...locations.filter(({ id }) => id === currentLocationId),
  ...locations.filter(({ id }) => id !== currentLocationId),
]);
const shown = computed(() => sortedLocations.value.slice(0, MAX_SHOWN));
const rest = computed(() => sortedLocations.value.slice(MAX_SHOWN));
</script>

<template>
  <div class="min-w-32 py-1 text-sm">
    <span v-if="!locations.length" class="italic">Any</span>

    <template v-else>
      <ul>
        <li v-for="location in shown" :key="location.id" :class="{ 'font-bold': location.id === currentLocationId }">
          {{ location.name }}
        </li>
      </ul>
      <details v-if="rest.length" class="group">
        <summary class="cursor-pointer py-1 underline">
          <span class="group-open:hidden">+{{ rest.length }} more</span>
          <span class="hidden group-open:inline">Show less</span>
        </summary>
        <ul>
          <li v-for="location in rest" :key="location.id">{{ location.name }}</li>
        </ul>
      </details>
    </template>
  </div>
</template>
