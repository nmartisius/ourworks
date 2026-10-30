<script setup>
defineProps({ state: { type: Object, required: true } })
</script>

<template>
  <div v-if="state.error" class="alert alert-error" role="alert">
    {{ state.error }}
    <ul v-if="Object.keys(state.errors).length">
      <li v-for="(messages, field) in state.errors" :key="field">
        <code>{{ field }}</code>: {{ messages.join(' ') }}
      </li>
    </ul>
  </div>
  <div v-else-if="state.success" class="alert alert-success" role="status">{{ state.success }}</div>
</template>
