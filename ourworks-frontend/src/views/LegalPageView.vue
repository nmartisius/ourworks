<script setup>
import { ref, watch } from 'vue'
import { api } from '../api'
import { formatDate } from '../format'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'

// Terms, privacy policy or legal notice, as served by the API.
const props = defineProps({
  page: { type: String, required: true },
})

const content = ref(null)
const load = useAction(async () => {
  content.value = (await api.get(`/legal/${props.page}`)).data
  document.title = `${content.value.title} — OurWorks`
})
watch(() => props.page, () => load.run(), { immediate: true })
</script>

<template>
  <article class="rules-page">
    <FormStatus :state="load.state" />
    <template v-if="content">
      <h1>{{ content.title }}</h1>
      <div class="prose" v-html="content.html" />
      <p class="muted">Last updated {{ formatDate(content.version) }}</p>
    </template>
  </article>
</template>
