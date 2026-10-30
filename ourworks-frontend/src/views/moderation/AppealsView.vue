<script setup>
import { reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../../api'
import { formatDate } from '../../format'
import { useAction } from '../../useAction'
import FormStatus from '../../components/FormStatus.vue'

const route = useRoute()
const router = useRouter()
const appeals = ref([])
const meta = ref(null)
const notes = reactive({})

const status = () => route.query.status ?? 'open'

const load = useAction(async () => {
  const response = await api.get(`/moderation/appeals?status=${status()}&page=${route.query.page ?? 1}`)
  appeals.value = response.data
  meta.value = response.meta
})
watch(() => route.query, () => load.run(), { immediate: true })

const decide = useAction(async (appeal, decision) => {
  const verb = decision === 'granted' ? 'Grant this appeal and reverse the decision' : 'Uphold the decision'
  if (!confirm(`${verb}? Your reason is emailed to the person who appealed.`)) return
  await api.put(`/moderation/appeals/${appeal.id}`, { decision, note: notes[appeal.id] })
  appeals.value = appeals.value.filter((item) => item.id !== appeal.id)
})
</script>

<template>
  <div class="segmented">
    <button v-for="option in ['open', 'granted', 'upheld']" :key="option" type="button" :class="{ active: status() === option }" @click="router.push({ query: { status: option } })">
      {{ option[0].toUpperCase() + option.slice(1) }}
    </button>
  </div>

  <FormStatus :state="load.state" />
  <FormStatus :state="decide.state" />
  <p v-if="meta && !appeals.length" class="empty-state">No {{ status() }} appeals.</p>

  <article v-for="appeal in appeals" :key="appeal.id" class="mod-card">
    <header class="mod-card-header">
      <span class="badge badge-warning">{{ appeal.subject_type === 'work' ? 'Hidden work' : 'Suspension' }}</span>
      <span class="muted">#{{ appeal.id }} · {{ formatDate(appeal.created_at) }}</span>
    </header>

    <p v-if="appeal.subject_type === 'work'">
      <template v-if="appeal.work">
        <RouterLink :to="`/works/${appeal.work.id}`">{{ appeal.work.title }}</RouterLink>
        by <RouterLink :to="{ path: '/moderation/pseudonyms', query: { id: appeal.work.pseudonym.id } }">{{ appeal.work.pseudonym.name }}</RouterLink>
      </template>
      <span v-else class="muted">The work has since been deleted.</span>
    </p>
    <p v-else>
      Account suspended through
      <RouterLink v-if="appeal.pseudonym" :to="{ path: '/moderation/pseudonyms', query: { id: appeal.pseudonym.id } }">{{ appeal.pseudonym.name }}</RouterLink>
      <span v-else class="muted">a since-deleted pseudonym</span>
    </p>

    <p><strong>Original reason</strong> ({{ formatDate(appeal.decision_at) }}): {{ appeal.original_reason }}</p>
    <p><strong>Appeal:</strong></p>
    <blockquote class="report-details">{{ appeal.message }}</blockquote>

    <template v-if="appeal.status === 'open'">
      <p v-if="!appeal.can_decide" class="alert alert-draft">You made this decision, so another moderator must review the appeal.</p>
      <div v-else class="inline-actions">
        <input v-model="notes[appeal.id]" type="text" maxlength="2000" placeholder="Reason for your decision (sent to them)" required />
        <button type="button" :disabled="decide.state.busy || !notes[appeal.id]?.trim()" @click="decide.run(appeal, 'granted')">Grant</button>
        <button type="button" class="secondary" :disabled="decide.state.busy || !notes[appeal.id]?.trim()" @click="decide.run(appeal, 'upheld')">Uphold</button>
      </div>
    </template>
    <p v-else class="muted">{{ appeal.status }} {{ formatDate(appeal.decided_at) }} — {{ appeal.decision_note }}</p>
  </article>

  <nav v-if="meta && meta.last_page > 1" class="pagination">
    <button type="button" class="secondary" :disabled="meta.current_page <= 1" @click="router.push({ query: { ...route.query, page: meta.current_page - 1 } })">← Previous</button>
    <span class="muted">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
    <button type="button" class="secondary" :disabled="meta.current_page >= meta.last_page" @click="router.push({ query: { ...route.query, page: meta.current_page + 1 } })">Next →</button>
  </nav>
</template>
