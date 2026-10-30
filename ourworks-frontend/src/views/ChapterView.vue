<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api'
import { readerSettings, resetReaderSettings } from '../readerSettings'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'
import AdultGate from '../components/AdultGate.vue'
import ReportButton from '../components/ReportButton.vue'

const route = useRoute()
const router = useRouter()

const work = ref(null)
const chapter = ref(null)
const navigation = ref(null)
const showSettings = ref(false)
// Set when the API refuses an adult-rated work to this reader.
const gated = ref(false)

const load = useAction(async () => {
  const { workId, chapterId } = route.params
  gated.value = false
  let workResponse, chapterResponse
  try {
    ;[workResponse, chapterResponse] = await Promise.all([
      work.value?.id === Number(workId) ? { data: work.value } : api.get(`/works/${workId}`),
      api.get(`/works/${workId}/chapters/${chapterId}`),
    ])
  } catch (error) {
    if (error.status !== 403) throw error
    gated.value = true
    return
  }
  work.value = workResponse.data
  chapter.value = chapterResponse.data
  navigation.value = chapterResponse.navigation
  document.title = `${heading.value} — ${work.value.title}`
  window.scrollTo({ top: 0 })
})

watch(() => route.params.chapterId, () => route.params.chapterId && load.run(), { immediate: true })

const heading = computed(() => chapter.value?.title || `Chapter ${navigation.value?.number}`)
const chapterLink = (id) => `/works/${work.value.id}/chapters/${id}`

const readerStyle = computed(() => ({
  '--reader-size': `${readerSettings.fontSize}px`,
  '--reader-font': readerSettings.font === 'serif' ? 'var(--font-serif)' : 'var(--font-sans)',
  '--reader-width': { narrow: '34rem', normal: '40rem', wide: '50rem' }[readerSettings.width],
}))

function changeFontSize(step) {
  readerSettings.fontSize = Math.min(28, Math.max(14, readerSettings.fontSize + step))
}

function jumpTo(event) {
  router.push(chapterLink(event.target.value))
}

// Left/right arrow keys turn the page, unless the reader is typing somewhere.
function onKeydown(event) {
  if (event.altKey || event.ctrlKey || event.metaKey || ['INPUT', 'SELECT', 'TEXTAREA'].includes(event.target.tagName)) return
  const target = { ArrowLeft: navigation.value?.previous_id, ArrowRight: navigation.value?.next_id }[event.key]
  if (target) router.push(chapterLink(target))
}

onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
  <div class="reader" :class="`reader-theme-${readerSettings.theme}`" :style="readerStyle">
    <FormStatus :state="load.state" />
    <AdultGate v-if="gated" class="reader-gate" @confirmed="load.run()" />

    <template v-if="work && chapter">
      <nav class="reader-bar" aria-label="Chapter navigation">
        <RouterLink :to="`/works/${work.id}`" class="reader-work-link">← {{ work.title }}</RouterLink>
        <select :value="chapter.id" aria-label="Jump to chapter" @change="jumpTo">
          <option v-for="(item, index) in work.chapters" :key="item.id" :value="item.id">
            {{ index + 1 }}. {{ item.title || `Chapter ${index + 1}` }}
          </option>
        </select>
        <button type="button" class="secondary reader-settings-toggle" :aria-expanded="showSettings" @click="showSettings = !showSettings">
          Aa
        </button>
      </nav>

      <div v-if="showSettings" class="reader-settings" role="group" aria-label="Reading settings">
        <div>
          <span class="muted">Size</span>
          <button type="button" class="secondary" aria-label="Smaller text" @click="changeFontSize(-1)">A−</button>
          <span>{{ readerSettings.fontSize }}</span>
          <button type="button" class="secondary" aria-label="Larger text" @click="changeFontSize(1)">A+</button>
        </div>
        <div class="segmented">
          <button v-for="font in ['serif', 'sans']" :key="font" type="button" :class="{ active: readerSettings.font === font }" @click="readerSettings.font = font">
            {{ font === 'serif' ? 'Serif' : 'Sans' }}
          </button>
        </div>
        <div class="segmented">
          <button v-for="width in ['narrow', 'normal', 'wide']" :key="width" type="button" :class="{ active: readerSettings.width === width }" @click="readerSettings.width = width">
            {{ width[0].toUpperCase() + width.slice(1) }}
          </button>
        </div>
        <div class="segmented">
          <button v-for="theme in ['auto', 'light', 'sepia', 'dark']" :key="theme" type="button" :class="{ active: readerSettings.theme === theme }" @click="readerSettings.theme = theme">
            {{ theme[0].toUpperCase() + theme.slice(1) }}
          </button>
        </div>
        <button type="button" class="link-button" @click="resetReaderSettings">Reset</button>
      </div>

      <article class="chapter">
        <header class="chapter-header">
          <p class="chapter-kicker">
            Chapter {{ navigation.number }} of {{ navigation.total }}
            <span v-if="!chapter.published_at" class="badge badge-draft">Draft</span>
          </p>
          <h1>{{ heading }}</h1>
          <p class="muted">{{ work.title }} · by {{ work.pseudonym.name }}</p>
        </header>

        <aside v-if="chapter.notes_html" class="chapter-note">
          <h2>Author's note</h2>
          <div class="prose" v-html="chapter.notes_html" />
        </aside>

        <div class="prose chapter-body" v-html="chapter.body_html" />

        <aside v-if="chapter.end_notes_html" class="chapter-note">
          <h2>End note</h2>
          <div class="prose" v-html="chapter.end_notes_html" />
        </aside>

        <nav class="chapter-nav" aria-label="Previous and next chapter">
          <RouterLink v-if="navigation.previous_id" :to="chapterLink(navigation.previous_id)" class="button secondary">← Previous</RouterLink>
          <span v-else />
          <RouterLink v-if="navigation.next_id" :to="chapterLink(navigation.next_id)" class="button">Next chapter →</RouterLink>
          <RouterLink v-else :to="`/works/${work.id}`" class="button secondary">Back to the work</RouterLink>
        </nav>
        <p v-if="!work.can_edit" class="chapter-report">
          <ReportButton subject-type="chapter" :subject-id="chapter.id" label="Report this chapter" />
        </p>
      </article>
    </template>
  </div>
</template>
