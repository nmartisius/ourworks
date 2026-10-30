<script setup>
import { reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../../api'
import { formatDate } from '../../format'
import { useAction } from '../../useAction'
import FormStatus from '../../components/FormStatus.vue'

// Accounts are acted on through a pseudonym, so moderators never see emails
// or which pseudonyms share an account.
const route = useRoute()
const router = useRouter()
const query = ref('')
const results = ref([])
const selected = ref(null)
const form = reactive({ reason: '', days: '7' })

const DURATIONS = { 1: '1 day', 7: '1 week', 30: '30 days', 365: '1 year', '': 'Until lifted' }

const search = useAction(async () => {
  results.value = (await api.get(`/moderation/pseudonyms?q=${encodeURIComponent(query.value)}`)).data
})

const open = useAction(async (id) => {
  selected.value = (await api.get(`/moderation/pseudonyms/${id}`)).data
})
watch(() => route.query.id, (id) => (id ? open.run(id) : (selected.value = null)), { immediate: true })

const suspend = useAction(async () => {
  const until = form.days ? new Date(Date.now() + Number(form.days) * 86400000).toISOString() : null
  selected.value = (await api.post(`/moderation/pseudonyms/${selected.value.id}/suspension`, { reason: form.reason, until })).data
  form.reason = ''
})

const lift = useAction(async () => {
  if (!confirm('Lift this suspension?')) return
  selected.value = (await api.delete(`/moderation/pseudonyms/${selected.value.id}/suspension`)).data
})
</script>

<template>
  <form class="inline" @submit.prevent="search.run()">
    <input v-model="query" type="text" placeholder="Pseudonym name starts with…" maxlength="30" required />
    <button type="submit" :disabled="search.state.busy">Search</button>
  </form>
  <FormStatus :state="search.state" />
  <ul v-if="results.length" class="plain-list">
    <li v-for="pseudonym in results" :key="pseudonym.id">
      <RouterLink :to="{ query: { id: pseudonym.id } }">{{ pseudonym.name }}</RouterLink>
      <span v-if="pseudonym.suspension" class="badge badge-warning">Suspended</span>
    </li>
  </ul>

  <FormStatus :state="open.state" />
  <article v-if="selected" class="mod-card">
    <header class="mod-card-header">
      <h2>{{ selected.name }}</h2>
      <span class="muted">since {{ formatDate(selected.created_at) }}</span>
    </header>
    <p>
      <RouterLink :to="{ path: '/works', query: { pseudonym: selected.id } }">Their works</RouterLink> ·
      <RouterLink :to="{ path: '/moderation/log', query: { subject_type: 'pseudonym', subject_id: selected.id } }">History</RouterLink>
    </p>

    <template v-if="selected.suspension">
      <p class="alert alert-draft">
        Suspended {{ selected.suspension.until ? `until ${formatDate(selected.suspension.until)}` : 'until lifted' }}:
        {{ selected.suspension.reason }}
      </p>
      <button type="button" :disabled="lift.state.busy" @click="lift.run()">Lift suspension</button>
      <FormStatus :state="lift.state" />
    </template>

    <form v-else @submit.prevent="suspend.run()">
      <h3>Suspend this account</h3>
      <p class="muted">They can still sign in, read and delete their things, but can't post or edit. They're emailed the reason.</p>
      <label>
        Reason
        <input v-model="form.reason" type="text" maxlength="1000" required />
      </label>
      <label>
        For
        <select v-model="form.days">
          <option v-for="(text, days) in DURATIONS" :key="days" :value="days">{{ text }}</option>
        </select>
      </label>
      <button type="submit" class="danger" :disabled="suspend.state.busy">Suspend</button>
      <FormStatus :state="suspend.state" />
    </form>
  </article>
  <button v-if="selected" type="button" class="link-button" @click="router.push({ query: {} })">← Back to search</button>
</template>
