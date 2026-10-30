<script setup>
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../../api'
import { useAction } from '../../useAction'
import FormStatus from '../../components/FormStatus.vue'

const route = useRoute()
const router = useRouter()
const entries = ref([])
const meta = ref(null)

const LABELS = {
  'work.hidden': 'hid work',
  'work.restored': 'restored work',
  'work.locked': 'locked as evidence',
  'work.unlocked': 'released the evidence lock on',
  'account.suspended': 'suspended the account of',
  'account.unsuspended': 'lifted the suspension of',
  'account.role_changed': 'changed the role of',
  'tag.renamed': 'renamed tag',
  'tag.official_changed': 'changed official status of tag',
  'tag.merged': 'merged tag',
  'appeal.granted': 'granted',
  'appeal.upheld': 'upheld the decision on',
  'report.resolved': 'resolved',
  'report.dismissed': 'dismissed',
}

const load = useAction(async () => {
  const params = new URLSearchParams(Object.entries(route.query).filter(([, value]) => value))
  const response = await api.get(`/moderation/log?${params}`)
  entries.value = response.data
  meta.value = response.meta
})
watch(() => route.query, () => load.run(), { immediate: true })

const actorName = (actor) => (actor ? actor.email ?? `${actor.role} #${actor.id}` : 'A deleted account')
const describe = (details) => Object.entries(details ?? {}).filter(([key, value]) => value !== null && key !== 'into_id').map(([key, value]) => `${key}: ${value}`).join(', ')
</script>

<template>
  <p v-if="route.query.subject_type" class="active-filters">
    Showing history of {{ route.query.subject_type }} #{{ route.query.subject_id }}
    <RouterLink to="/moderation/log" class="clear-filters">Show everything</RouterLink>
  </p>
  <FormStatus :state="load.state" />
  <p v-if="meta && !entries.length" class="empty-state">Nothing logged yet.</p>

  <ol class="mod-log">
    <li v-for="entry in entries" :key="entry.id">
      <time class="muted">{{ new Date(entry.created_at).toLocaleString() }}</time>
      <span>
        <strong>{{ actorName(entry.actor) }}</strong>
        {{ LABELS[entry.action] ?? entry.action }}
        <em>{{ entry.subject_label }}</em>
        <span v-if="entry.reason" class="muted"> — {{ entry.reason }}</span>
        <span v-if="describe(entry.details)" class="muted"> ({{ describe(entry.details) }})</span>
      </span>
    </li>
  </ol>

  <nav v-if="meta && meta.last_page > 1" class="pagination">
    <button type="button" class="secondary" :disabled="meta.current_page <= 1" @click="router.push({ query: { ...route.query, page: meta.current_page - 1 } })">← Newer</button>
    <span class="muted">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
    <button type="button" class="secondary" :disabled="meta.current_page >= meta.last_page" @click="router.push({ query: { ...route.query, page: meta.current_page + 1 } })">Older →</button>
  </nav>
</template>
