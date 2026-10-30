<script setup>
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'
import WorkCard from '../components/WorkCard.vue'

const route = useRoute()
const router = useRouter()
const works = ref([])
const meta = ref(null)

const load = useAction(async () => {
  const page = Number(route.query.page) || 1
  const response = await api.get(`/user/works?page=${page}`)
  works.value = response.data
  meta.value = response.meta
})

watch(() => route.query.page, () => load.run(), { immediate: true })
</script>

<template>
  <div class="page-header">
    <h1>My works</h1>
    <RouterLink to="/works/new" class="button">+ New work</RouterLink>
  </div>

  <FormStatus :state="load.state" />

  <div v-if="meta && !works.length" class="empty-state">
    <p>You haven't written anything yet.</p>
    <RouterLink to="/works/new" class="button">Start your first work</RouterLink>
  </div>

  <div class="work-list">
    <WorkCard v-for="work in works" :key="work.id" :work="work">
      <template #badges>
        <span v-if="!work.published_at" class="badge badge-draft">Draft</span>
      </template>
      <div class="work-card-actions">
        <RouterLink :to="`/works/${work.id}/edit`" class="button">Edit</RouterLink>
        <RouterLink :to="`/works/${work.id}/chapters/new`" class="button secondary">Add chapter</RouterLink>
        <span class="muted">as {{ work.pseudonym.name }}</span>
      </div>
    </WorkCard>
  </div>

  <nav v-if="meta && meta.last_page > 1" class="pagination" aria-label="Pages">
    <button type="button" class="secondary" :disabled="meta.current_page <= 1" @click="router.push({ query: { page: meta.current_page - 1 } })">← Previous</button>
    <span class="muted">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
    <button type="button" class="secondary" :disabled="meta.current_page >= meta.last_page" @click="router.push({ query: { page: meta.current_page + 1 } })">Next →</button>
  </nav>
</template>
