<script setup>
import { ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../../api'
import { formatDate } from '../../format'
import { useAction } from '../../useAction'
import FormStatus from '../../components/FormStatus.vue'

// Admins only: evidence holds emails and IP addresses.
const route = useRoute()
const router = useRouter()
const records = ref([])
const record = ref(null)
const note = ref('')

const loadList = useAction(async () => (records.value = (await api.get('/admin/evidence')).data))
const loadRecord = useAction(async (id) => (record.value = (await api.get(`/admin/evidence/${id}`)).data))

watch(() => route.query.id, (id) => (id ? loadRecord.run(id) : ((record.value = null), loadList.run())), { immediate: true })

// Everything preserved, as a file to hand to the authorities.
function download() {
  const blob = new Blob([JSON.stringify(record.value, null, 2)], { type: 'application/json' })
  const link = document.createElement('a')
  link.href = URL.createObjectURL(blob)
  link.download = `ourworks-evidence-${record.value.id}.json`
  link.click()
  URL.revokeObjectURL(link.href)
}

const release = useAction(async () => {
  if (!confirm('Release this lock? The work stays hidden, but its author will be able to edit or delete it again.')) return
  record.value = (await api.delete(`/admin/evidence/${record.value.id}/lock`, { note: note.value || null })).data
  note.value = ''
})
</script>

<template>
  <template v-if="!route.query.id">
    <FormStatus :state="loadList.state" />
    <p v-if="!loadList.state.busy && !records.length" class="empty-state">Nothing has been locked as evidence.</p>
    <table v-if="records.length" class="mod-table">
      <thead>
        <tr><th>Work</th><th>Account</th><th>Reason</th><th>Locked</th></tr>
      </thead>
      <tbody>
        <tr v-for="item in records" :key="item.id">
          <td><RouterLink :to="{ query: { id: item.id } }">{{ item.work_title ?? 'Deleted work' }}</RouterLink></td>
          <td>{{ item.pseudonym }}<br /><span class="muted">{{ item.account_email }}</span></td>
          <td>{{ item.reason }}</td>
          <td>
            {{ formatDate(item.created_at) }}
            <span v-if="item.released_at" class="badge">Released</span>
            <span v-else class="badge badge-warning">Active</span>
          </td>
        </tr>
      </tbody>
    </table>
  </template>

  <template v-else>
    <button type="button" class="link-button" @click="router.push({ query: {} })">← All evidence</button>
    <FormStatus :state="loadRecord.state" />

    <article v-if="record" class="mod-card">
      <header class="mod-card-header">
        <h2>{{ record.content.work.title }}</h2>
        <button type="button" @click="download">Download as JSON</button>
      </header>
      <p><strong>Reason:</strong> {{ record.reason }}</p>
      <p class="muted">
        Locked {{ new Date(record.locked_at).toLocaleString() }} by {{ record.locked_by ?? 'a deleted account' }}
        <template v-if="record.report_id"> · from report #{{ record.report_id }}</template>
        <template v-if="record.work_id"> · <RouterLink :to="`/works/${record.work_id}`">Open the work</RouterLink></template>
      </p>

      <h3>Account</h3>
      <dl class="evidence-facts">
        <dt>Email</dt><dd>{{ record.author.account.email }}</dd>
        <dt>Pseudonym</dt><dd>{{ record.author.pseudonym.name }} (#{{ record.author.pseudonym.id }})</dd>
        <dt>All pseudonyms</dt><dd>{{ record.author.all_pseudonyms.map((p) => p.name).join(', ') }}</dd>
        <dt>Account created</dt><dd>{{ formatDate(record.author.account.created_at) }}</dd>
        <dt>Email verified</dt><dd>{{ record.author.account.email_verified_at ? formatDate(record.author.account.email_verified_at) : 'No' }}</dd>
        <dt>Active sessions</dt>
        <dd>
          <span v-if="!record.author.active_sessions.length" class="muted">None at the time of locking</span>
          <span v-for="session in record.author.active_sessions" :key="session.last_activity" class="evidence-session">
            {{ session.ip_address }} · {{ session.user_agent }} · {{ new Date(session.last_activity).toLocaleString() }}
          </span>
        </dd>
      </dl>
      <p v-if="record.author.account.is_orphan_account" class="alert alert-draft">This work was already orphaned when it was locked, so no author account is known.</p>

      <h3>Content</h3>
      <p>
        {{ record.content.chapters.length }} chapters ·
        {{ record.content.image_urls.length }} images ·
        {{ record.content.reports.length }} reports
      </p>
      <ol class="plain-list">
        <li v-for="chapter in record.content.chapters" :key="chapter.id">
          {{ chapter.position }}. {{ chapter.title || 'Untitled' }}
          <span v-if="!chapter.published_at" class="badge badge-draft">Draft</span>
        </li>
      </ol>

      <h3>Lock</h3>
      <template v-if="record.released_at">
        <p>Released {{ new Date(record.released_at).toLocaleString() }} by {{ record.released_by ?? 'a deleted account' }}.</p>
        <p v-if="record.release_note" class="muted">{{ record.release_note }}</p>
      </template>
      <form v-else class="inline" @submit.prevent="release.run()">
        <input v-model="note" type="text" maxlength="2000" placeholder="Note, e.g. reported to the police, case number" />
        <button type="submit" class="secondary" :disabled="release.state.busy">Release lock</button>
      </form>
      <FormStatus :state="release.state" />
    </article>
  </template>
</template>
