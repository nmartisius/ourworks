<script setup>
import { reactive, ref, watch } from 'vue'
import { api } from '../../api'
import { formatNumber } from '../../format'
import { useAction } from '../../useAction'
import FormStatus from '../../components/FormStatus.vue'

const filters = reactive({ q: '', category: '', filter: '' })
const tags = ref([])
const meta = ref(null)
const page = ref(1)
const editing = reactive({})
const mergeTargets = reactive({})

const load = useAction(async () => {
  const params = new URLSearchParams(Object.entries({ ...filters, page: page.value }).filter(([, value]) => value))
  const response = await api.get(`/moderation/tags?${params}`)
  tags.value = response.data
  meta.value = response.meta
})
watch(filters, () => {
  page.value = 1
  load.run()
}, { deep: true })
watch(page, () => load.run(), { immediate: true })

const act = useAction(async (fn) => fn())

function replace(updated) {
  const index = tags.value.findIndex((tag) => tag.id === updated.id)
  if (index !== -1) tags.value[index] = updated
}

const OVERRIDES = { auto: null, always: true, never: false }
const overrideKey = (tag) => Object.keys(OVERRIDES).find((key) => OVERRIDES[key] === tag.official_override)

function setOverride(tag, key) {
  return act.run(async () => replace((await api.put(`/moderation/tags/${tag.id}`, { official_override: OVERRIDES[key] })).data))
}

function rename(tag) {
  return act.run(async () => {
    replace((await api.put(`/moderation/tags/${tag.id}`, { name: editing[tag.id] })).data)
    delete editing[tag.id]
  })
}

// Merge target: found by exact name in the same category, official or not.
function merge(tag) {
  return act.run(async () => {
    const params = new URLSearchParams({ category: tag.category, name: mergeTargets[tag.id] })
    const target = (await api.get(`/tags/lookup?${params}`)).data
    if (!confirm(`Merge "${tag.name}" into "${target.name}"? Its works move over and its name becomes a synonym.`)) return
    await api.post(`/moderation/tags/${tag.id}/merge`, { into_id: target.id })
    delete mergeTargets[tag.id]
    await load.run()
  })
}
</script>

<template>
  <div class="mod-filters">
    <input v-model.lazy="filters.q" type="search" placeholder="Search tags…" />
    <select v-model="filters.category" aria-label="Category">
      <option value="">All categories</option>
      <option v-for="category in ['fandom', 'pairing', 'character', 'freeform', 'rating', 'warning']" :key="category" :value="category">{{ category }}</option>
    </select>
    <select v-model="filters.filter" aria-label="Show">
      <option value="">All tags</option>
      <option value="official">Official</option>
      <option value="unofficial">Unofficial</option>
      <option value="synonyms">Synonyms</option>
    </select>
  </div>

  <FormStatus :state="load.state" />
  <FormStatus :state="act.state" />

  <table class="mod-table">
    <thead>
      <tr><th>Tag</th><th>Works</th><th>Official</th><th>Actions</th></tr>
    </thead>
    <tbody>
      <tr v-for="tag in tags" :key="tag.id">
        <td>
          <span class="muted">{{ tag.category }}</span><br />
          <form v-if="editing[tag.id] !== undefined" class="inline" @submit.prevent="rename(tag)">
            <input v-model="editing[tag.id]" type="text" maxlength="100" />
            <button type="submit">Save</button>
            <button type="button" class="secondary" @click="delete editing[tag.id]">Cancel</button>
          </form>
          <strong v-else>{{ tag.name }}</strong>
          <span v-if="tag.canonical" class="muted"> → synonym of {{ tag.canonical.name }}</span>
          <span v-if="tag.synonyms?.length" class="muted"><br />Synonyms: {{ tag.synonyms.map((s) => s.name).join(', ') }}</span>
        </td>
        <td>{{ formatNumber(tag.work_count) }}</td>
        <td>
          <span v-if="['rating', 'warning'].includes(tag.category)" class="muted">Preset</span>
          <span v-else-if="tag.canonical" class="muted">—</span>
          <select v-else :value="overrideKey(tag)" aria-label="Official status" @change="setOverride(tag, $event.target.value)">
            <option value="auto">Automatic ({{ tag.is_official ? 'yes' : 'no' }})</option>
            <option value="always">Always official</option>
            <option value="never">Never suggest</option>
          </select>
        </td>
        <td>
          <template v-if="!['rating', 'warning'].includes(tag.category) && !tag.canonical">
            <button v-if="editing[tag.id] === undefined" type="button" class="secondary" @click="editing[tag.id] = tag.name">Rename</button>
            <form class="inline" @submit.prevent="merge(tag)">
              <input v-model="mergeTargets[tag.id]" type="text" placeholder="Merge into…" maxlength="100" required />
              <button type="submit" class="secondary" :disabled="act.state.busy">Merge</button>
            </form>
          </template>
        </td>
      </tr>
    </tbody>
  </table>

  <nav v-if="meta && meta.last_page > 1" class="pagination">
    <button type="button" class="secondary" :disabled="page <= 1" @click="page--">← Previous</button>
    <span class="muted">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
    <button type="button" class="secondary" :disabled="page >= meta.last_page" @click="page++">Next →</button>
  </nav>
</template>
