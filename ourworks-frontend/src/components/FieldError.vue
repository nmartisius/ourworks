<script setup>
import { computed } from 'vue'

// Shows the validation messages for one field, or for every key under a prefix (e.g. "tags" covers "tags.3.name").
const props = defineProps({
  errors: { type: Object, default: () => ({}) },
  name: { type: String, required: true },
})

const messages = computed(() =>
  Object.entries(props.errors)
    .filter(([key]) => key === props.name || key.startsWith(`${props.name}.`))
    .flatMap(([, list]) => list),
)
</script>

<template>
  <p v-for="message in messages" :key="message" class="field-error">{{ message }}</p>
</template>
