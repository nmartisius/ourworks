<script setup>
import { ref } from 'vue'
import { api } from '../api'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'

const rules = ref(null)
const load = useAction(async () => (rules.value = (await api.get('/content-rules')).data))
load.run()
</script>

<template>
  <article class="rules-page">
    <h1>Content rules</h1>
    <FormStatus :state="load.state" />
    <template v-if="rules">
      <div class="prose" v-html="rules.html" />
      <p class="muted">Version of {{ rules.version }}</p>
    </template>
  </article>
</template>
