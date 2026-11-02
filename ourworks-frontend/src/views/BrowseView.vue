<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api'
import { auth } from '../auth'
import { formatNumber } from '../format'
import { getTag, loadCategories, NO_WARNINGS, OPEN_CATEGORIES, rememberTag } from '../tags'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'
import TagPicker from '../components/TagPicker.vue'
import WorkCard from '../components/WorkCard.vue'

// The URL is the source of truth for filters, so filtered views can be shared and bookmarked.
// On /tags/:id that tag is a filter too; changing any filter moves on to /works.
const route = useRoute()
const router = useRouter()

const categories = ref([])
const works = ref([])
const meta = ref(null)
const tagsById = reactive({})
const pickerCategory = ref('fandom')
const pickerMode = ref('include')
const lookupMessage = ref(null)

const ids = (value) => [...new Set([].concat(value ?? []).map(Number).filter(Boolean))]
const filters = computed(() => ({
  tags: ids([route.params.id, ...[].concat(route.query.tags ?? [])]),
  exclude: ids(route.query.exclude),
  pseudonym: Number(route.query.pseudonym) || null,
  page: Number(route.query.page) || 1,
}))

const presets = (category) => categories.value.find((c) => c.category === category)?.presets ?? []
// Guests never get adult-rated works, so there's nothing to toggle for them.
const ratings = computed(() => presets('rating').filter((tag) => auth.user || !tag.is_adult))
const warnings = computed(() => presets('warning').filter((tag) => tag.name !== NO_WARNINGS))
const openCategories = computed(() => categories.value.filter((c) => OPEN_CATEGORIES.includes(c.category)))
const presetIds = computed(() => new Set([...ratings.value, ...presets('warning')].map((tag) => tag.id)))

// Tag filters listed in the sidebar; excluded ratings and warnings show as their checkboxes instead.
const chips = computed(() => [
  ...filters.value.tags.map((id) => ({ id, mode: 'include' })),
  ...filters.value.exclude.filter((id) => !presetIds.value.has(id)).map((id) => ({ id, mode: 'exclude' })),
])
const pseudonymName = computed(() => works.value.find((work) => work.pseudonym.id === filters.value.pseudonym)?.pseudonym.name)
const tagPage = computed(() => route.params.id ? tagsById[route.params.id] : null)
const hasFilters = computed(() => filters.value.tags.length || filters.value.exclude.length || filters.value.pseudonym)

const search = useAction(async () => {
  const query = new URLSearchParams()
  filters.value.tags.forEach((id) => query.append('tags[]', id))
  filters.value.exclude.forEach((id) => query.append('exclude_tags[]', id))
  if (filters.value.pseudonym) query.set('pseudonym', filters.value.pseudonym)
  if (filters.value.page > 1) query.set('page', filters.value.page)

  const response = await api.get(`/works?${query}`)
  works.value = response.data
  meta.value = response.meta
})

async function resolveTagNames() {
  const missing = [...filters.value.tags, ...filters.value.exclude].filter((id) => !tagsById[id])
  await Promise.all(missing.map(async (id) => {
    try {
      tagsById[id] = await getTag(id)
    } catch {
      tagsById[id] = { id, name: `Tag #${id}` }
    }
  }))
}

watch(() => route.fullPath, () => {
  search.run()
  resolveTagNames()
}, { immediate: true })

watch(tagPage, (tag) => {
  if (tag) document.title = `${tag.name} fan fiction — OurWorks`
})

onMounted(async () => {
  categories.value = await loadCategories()
  categories.value.forEach((category) => category.presets?.forEach(rememberTag))
})

function setFilters({ tags = filters.value.tags, exclude = filters.value.exclude, pseudonym = filters.value.pseudonym, page = 1 }) {
  router.push({
    path: '/works',
    query: {
      tags: tags.length ? tags : undefined,
      exclude: exclude.length ? exclude : undefined,
      pseudonym: pseudonym ?? undefined,
      page: page > 1 ? page : undefined,
    },
  })
}

function addTag(tag, mode = pickerMode.value) {
  rememberTag(tag)
  tagsById[tag.id] = tag
  lookupMessage.value = null
  const { tags, exclude } = filters.value
  if (mode === 'include') {
    setFilters({ tags: [...tags.filter((id) => id !== tag.id), tag.id], exclude: exclude.filter((id) => id !== tag.id) })
  } else {
    setFilters({ exclude: [...exclude.filter((id) => id !== tag.id), tag.id], tags: tags.filter((id) => id !== tag.id) })
  }
}

// Typed text that wasn't picked from the suggestions: find the tag by exact name, official or not.
async function submitTag(name, clear) {
  const category = openCategories.value.find((c) => c.category === pickerCategory.value)
  try {
    const params = new URLSearchParams({ category: pickerCategory.value, name })
    addTag((await api.get(`/tags/lookup?${params}`)).data)
    clear()
  } catch (error) {
    lookupMessage.value = error.status === 404
      ? `No work is tagged "${name}" in ${category?.label.toLowerCase() ?? 'this category'} yet.`
      : error.message
  }
}

function toggleMode(id) {
  addTag(tagsById[id] ?? { id }, filters.value.tags.includes(id) ? 'exclude' : 'include')
}

function removeTag(id) {
  setFilters({ tags: filters.value.tags.filter((x) => x !== id), exclude: filters.value.exclude.filter((x) => x !== id) })
}

// A checked box means "show"/"hide" respectively; both are stored as exclusions.
function toggleExcluded(tag) {
  const { exclude } = filters.value
  setFilters({ exclude: exclude.includes(tag.id) ? exclude.filter((id) => id !== tag.id) : [...exclude, tag.id] })
}

function goToPage(page) {
  setFilters({ page })
  window.scrollTo({ top: 0, behavior: 'smooth' })
}
</script>

<template>
  <div class="browse">
    <aside class="filters">
      <details open class="filters-panel">
        <summary><h2>Filters</h2></summary>

        <fieldset>
          <legend>Ratings shown</legend>
          <label v-for="tag in ratings" :key="tag.id" class="check">
            <input type="checkbox" :checked="!filters.exclude.includes(tag.id)" @change="toggleExcluded(tag)" />
            {{ tag.name }}
          </label>
        </fieldset>

        <fieldset>
          <legend>Hide works warned for</legend>
          <label v-for="tag in warnings" :key="tag.id" class="check">
            <input type="checkbox" :checked="filters.exclude.includes(tag.id)" @change="toggleExcluded(tag)" />
            {{ tag.name }}
          </label>
        </fieldset>

        <fieldset>
          <legend>Tags</legend>
          <div class="segmented" role="radiogroup" aria-label="Include or exclude">
            <button type="button" :class="{ active: pickerMode === 'include' }" :aria-checked="pickerMode === 'include'" role="radio" @click="pickerMode = 'include'">
              Must have
            </button>
            <button type="button" :class="{ active: pickerMode === 'exclude' }" :aria-checked="pickerMode === 'exclude'" role="radio" @click="pickerMode = 'exclude'">
              Exclude
            </button>
          </div>
          <select v-model="pickerCategory" aria-label="Tag category">
            <option v-for="category in openCategories" :key="category.category" :value="category.category">{{ category.label }}</option>
          </select>
          <TagPicker :category="pickerCategory" @select="addTag" @submit="submitTag" />
          <p v-if="lookupMessage" class="muted" role="status">{{ lookupMessage }}</p>

          <ul v-if="chips.length" class="filter-tags">
            <li v-for="chip in chips" :key="chip.id" :class="chip.mode">
              <button
                type="button"
                class="filter-mode"
                :title="chip.mode === 'include' ? 'Must have — click to exclude instead' : 'Excluded — click to require instead'"
                :aria-label="`${chip.mode === 'include' ? 'Must have' : 'Excluded'}: switch`"
                @click="toggleMode(chip.id)"
              >
                {{ chip.mode === 'include' ? '+' : '−' }}
              </button>
              <span class="filter-tag-name">{{ tagsById[chip.id]?.name ?? '…' }}</span>
              <button type="button" class="chip-remove" :aria-label="`Remove ${tagsById[chip.id]?.name}`" @click="removeTag(chip.id)">×</button>
            </li>
          </ul>
        </fieldset>
      </details>
    </aside>

    <section class="results">
      <header class="results-header">
        <div>
          <h1>{{ pseudonymName ? `Works by ${pseudonymName}` : tagPage ? `Works tagged ${tagPage.name}` : 'Browse works' }}</h1>
          <p v-if="meta" class="muted">{{ formatNumber(meta.total) }} {{ meta.total === 1 ? 'work' : 'works' }}</p>
        </div>
      </header>

      <p v-if="!auth.user" class="adult-notice">
        Works rated Mature, Explicit or Not Rated are only available to registered users.
        <RouterLink :to="{ path: '/login', query: { redirect: route.fullPath } }">Log in</RouterLink> or
        <RouterLink to="/register">join</RouterLink> to see them.
      </p>

      <div v-if="hasFilters" class="active-filters">
        <span v-if="filters.pseudonym" class="chip">
          by {{ pseudonymName ?? `#${filters.pseudonym}` }}
          <button type="button" class="chip-remove" aria-label="Remove author filter" @click="setFilters({ pseudonym: null })">×</button>
        </span>
        <RouterLink to="/works" class="clear-filters">Clear all</RouterLink>
      </div>

      <FormStatus :state="search.state" />

      <div v-if="!search.state.busy && meta && !works.length" class="empty-state">
        <p>No works match these filters.</p>
        <RouterLink v-if="hasFilters" to="/works">Clear filters</RouterLink>
      </div>

      <div class="work-list" :class="{ loading: search.state.busy }">
        <WorkCard v-for="work in works" :key="work.id" :work="work" />
      </div>

      <nav v-if="meta && meta.last_page > 1" class="pagination" aria-label="Pages">
        <button type="button" class="secondary" :disabled="meta.current_page <= 1" @click="goToPage(meta.current_page - 1)">← Newer</button>
        <span class="muted">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
        <button type="button" class="secondary" :disabled="meta.current_page >= meta.last_page" @click="goToPage(meta.current_page + 1)">Older →</button>
      </nav>
    </section>
  </div>
</template>
