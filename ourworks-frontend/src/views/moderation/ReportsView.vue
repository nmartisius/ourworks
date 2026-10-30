<script setup>
import { reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../../api'
import { formatDate } from '../../format'
import { useAction } from '../../useAction'
import FormStatus from '../../components/FormStatus.vue'

const route = useRoute()
const router = useRouter()
const reports = ref([])
const meta = ref(null)
const notes = reactive({})
const hideReasons = reactive({})
const lockReasons = reactive({})

const status = () => route.query.status ?? 'open'

const load = useAction(async () => {
  const response = await api.get(`/moderation/reports?status=${status()}&page=${route.query.page ?? 1}`)
  reports.value = response.data
  meta.value = response.meta
})
watch(() => route.query, () => load.run(), { immediate: true })

const act = useAction(async (fn) => fn())

// The work a report is about, directly or through one of its chapters.
const workOf = (report) => (report.subject_type === 'work' ? report.subject : report.subject?.work)

function close(report, newStatus) {
  return act.run(async () => {
    await api.put(`/moderation/reports/${report.id}`, { status: newStatus, note: notes[report.id] || null })
    reports.value = reports.value.filter((item) => item.id !== report.id)
  })
}

function lockWork(report) {
  const work = workOf(report)
  if (!confirm('Lock this work as evidence? It will be hidden and frozen, and its author\'s account details preserved. Only an admin can release it.')) return
  return act.run(async () => {
    await api.post(`/moderation/works/${work.id}/lock`, { reason: lockReasons[report.id], report_id: report.id })
    work.hidden_at = new Date().toISOString()
    work.locked_at = new Date().toISOString()
    notes[report.id] ||= 'Locked as evidence.'
  })
}

function hideWork(report) {
  const work = workOf(report)
  return act.run(async () => {
    await api.post(`/moderation/works/${work.id}/hide`, { reason: hideReasons[report.id] })
    work.hidden_at = new Date().toISOString()
    notes[report.id] ||= `Work hidden: ${hideReasons[report.id]}`
  })
}
</script>

<template>
  <div class="segmented">
    <button v-for="option in ['open', 'resolved', 'dismissed']" :key="option" type="button" :class="{ active: status() === option }" @click="router.push({ query: { status: option } })">
      {{ option[0].toUpperCase() + option.slice(1) }}
    </button>
  </div>

  <FormStatus :state="load.state" />
  <FormStatus :state="act.state" />

  <p v-if="meta && !reports.length" class="empty-state">No {{ status() }} reports.</p>

  <article v-for="report in reports" :key="report.id" class="mod-card">
    <header class="mod-card-header">
      <span class="badge badge-warning">{{ report.reason_label }}</span>
      <span class="muted">#{{ report.id }} · {{ formatDate(report.created_at) }}</span>
    </header>

    <p v-if="!report.subject" class="muted">The reported {{ report.subject_type }} has since been deleted.</p>
    <p v-else-if="report.subject_type === 'pseudonym'">
      Pseudonym <RouterLink :to="{ path: '/moderation/pseudonyms', query: { id: report.subject.id } }">{{ report.subject.name }}</RouterLink>
    </p>
    <p v-else>
      <template v-if="report.subject_type === 'chapter'">
        Chapter <RouterLink :to="`/works/${report.subject.work.id}/chapters/${report.subject.id}`">{{ report.subject.title || `#${report.subject.position}` }}</RouterLink> of
      </template>
      <RouterLink :to="`/works/${workOf(report).id}`">{{ workOf(report).title }}</RouterLink>
      by <RouterLink :to="{ path: '/moderation/pseudonyms', query: { id: workOf(report).pseudonym.id } }">{{ workOf(report).pseudonym.name }}</RouterLink>
      <span v-if="workOf(report).locked_at" class="badge badge-warning">Locked as evidence</span>
      <span v-else-if="workOf(report).hidden_at" class="badge badge-draft">Hidden</span>
    </p>

    <blockquote v-if="report.details" class="report-details">{{ report.details }}</blockquote>

    <template v-if="report.status === 'open'">
      <form v-if="workOf(report) && !workOf(report).hidden_at" class="inline" @submit.prevent="hideWork(report)">
        <input v-model="hideReasons[report.id]" type="text" maxlength="1000" placeholder="Reason for hiding, shown to the author" required />
        <button type="submit" class="danger" :disabled="act.state.busy">Hide work</button>
      </form>
      <details v-if="workOf(report) && !workOf(report).locked_at" class="lock-details">
        <summary>Suspected illegal content? Lock as evidence</summary>
        <form class="inline" @submit.prevent="lockWork(report)">
          <input v-model="lockReasons[report.id]" type="text" maxlength="2000" placeholder="What's suspected (staff only)" required />
          <button type="submit" class="danger" :disabled="act.state.busy">Lock as evidence</button>
        </form>
      </details>
      <div class="inline-actions">
        <input v-model="notes[report.id]" type="text" maxlength="1000" placeholder="Note (optional, for other moderators)" />
        <button type="button" :disabled="act.state.busy" @click="close(report, 'resolved')">Resolve</button>
        <button type="button" class="secondary" :disabled="act.state.busy" @click="close(report, 'dismissed')">Dismiss</button>
      </div>
    </template>
    <p v-else class="muted">{{ report.status }} {{ formatDate(report.resolved_at) }}<template v-if="report.resolution_note"> — {{ report.resolution_note }}</template></p>
  </article>

  <nav v-if="meta && meta.last_page > 1" class="pagination">
    <button type="button" class="secondary" :disabled="meta.current_page <= 1" @click="router.push({ query: { ...route.query, page: meta.current_page - 1 } })">← Previous</button>
    <span class="muted">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
    <button type="button" class="secondary" :disabled="meta.current_page >= meta.last_page" @click="router.push({ query: { ...route.query, page: meta.current_page + 1 } })">Next →</button>
  </nav>
</template>
