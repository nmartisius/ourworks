<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'
import { chapterProgress, formatDate, formatNumber } from '../format'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'
import TagGroups from '../components/TagGroups.vue'
import WorkCover from '../components/WorkCover.vue'
import AdultGate from '../components/AdultGate.vue'
import AppealForm from '../components/AppealForm.vue'
import AppealStatus from '../components/AppealStatus.vue'
import ReportButton from '../components/ReportButton.vue'
import WorkModerationPanel from '../components/WorkModerationPanel.vue'

const route = useRoute()
const work = ref(null)
// The author's appeal against the current hiding, if they made one.
const appeal = ref(null)
const appealChecked = ref(false)
// Set when the API refuses an adult-rated work to this reader.
const gated = ref(false)

const load = useAction(async () => {
  gated.value = false
  try {
    work.value = (await api.get(`/works/${route.params.id}`)).data
  } catch (error) {
    if (error.status !== 403) throw error
    work.value = null
    gated.value = true
    return
  }
  document.title = `${work.value.title} — OurWorks`

  appeal.value = null
  appealChecked.value = false
  if (work.value.can_edit && work.value.hidden_at && !work.value.locked) {
    const appeals = (await api.get('/user/appeals')).data
    appeal.value = appeals.find((item) => item.subject_type === 'work' && item.work?.id === work.value.id && item.decision_at === work.value.hidden_at) ?? null
    appealChecked.value = true
  }
})

watch(() => route.params.id, () => load.run(), { immediate: true })

const firstChapter = computed(() => work.value?.chapters.find((chapter) => chapter.published_at) ?? work.value?.chapters[0])
</script>

<template>
  <FormStatus :state="load.state" />
  <AdultGate v-if="gated" @confirmed="load.run()" />

  <article v-if="work" class="work-page">
    <div v-if="work.locked && work.can_edit" class="alert alert-error">
      This work is under review by moderators. It is hidden, and you can't change or delete it right now.
    </div>
    <div v-else-if="work.hidden_at" class="alert alert-error">
      A moderator hid this work: <em>{{ work.hidden_reason }}</em>.
      <template v-if="work.can_edit"> Only you and moderators can see it. You can still edit or delete it.</template>
    </div>
    <section v-if="appealChecked" class="appeal-panel">
      <AppealStatus v-if="appeal" :appeal="appeal" />
      <details v-else>
        <summary>Think this was a mistake? Appeal</summary>
        <AppealForm subject-type="work" :work-id="work.id" @submitted="(created) => (appeal = created)" />
      </details>
    </section>
    <div v-if="!work.published_at" class="alert alert-draft">
      This work is a draft — only you can see it.
      <RouterLink :to="`/works/${work.id}/edit`">Publish it from the editor.</RouterLink>
    </div>

    <header class="work-header">
      <WorkCover :work="work" class="work-header-cover" eager />

      <div class="work-header-info">
        <h1 class="work-title">{{ work.title }}</h1>
        <p class="byline">
          by <RouterLink :to="{ path: '/works', query: { pseudonym: work.pseudonym.id } }">{{ work.pseudonym.name }}</RouterLink>
        </p>

        <div class="work-actions">
          <RouterLink v-if="firstChapter" :to="`/works/${work.id}/chapters/${firstChapter.id}`" class="button">Start reading</RouterLink>
          <RouterLink v-if="work.can_edit && !work.locked" :to="`/works/${work.id}/edit`" class="button secondary">Edit work</RouterLink>
          <ReportButton v-if="!work.can_edit" subject-type="work" :subject-id="work.id" label="Report work" />
          <ReportButton v-if="!work.can_edit" subject-type="pseudonym" :subject-id="work.pseudonym.id" :label="`Report ${work.pseudonym.name}`" />
        </div>

        <TagGroups :tags="work.tags" />

        <dl class="work-stats">
          <div><dt>Words</dt><dd>{{ formatNumber(work.word_count) }}</dd></div>
          <div><dt>Chapters</dt><dd>{{ chapterProgress(work) }}</dd></div>
          <div><dt>Language</dt><dd>{{ work.language }}</dd></div>
          <div v-if="work.published_at"><dt>Published</dt><dd>{{ formatDate(work.published_at) }}</dd></div>
          <div v-if="work.content_updated_at"><dt>Updated</dt><dd>{{ formatDate(work.content_updated_at) }}</dd></div>
          <div v-if="work.is_complete"><dt>Status</dt><dd>Complete</dd></div>
        </dl>
      </div>
    </header>

    <WorkModerationPanel v-if="work.can_moderate && !work.can_edit" :work="work" @updated="(updated) => (work = { ...work, ...updated, chapters: work.chapters })" />

    <section v-if="work.summary_html" class="work-summary">
      <h2>Summary</h2>
      <div class="prose" v-html="work.summary_html" />
    </section>

    <section class="toc">
      <h2>Chapters</h2>
      <ol v-if="work.chapters.length">
        <li v-for="(chapter, index) in work.chapters" :key="chapter.id">
          <RouterLink :to="`/works/${work.id}/chapters/${chapter.id}`">
            <span class="toc-number">{{ index + 1 }}.</span>
            <span class="toc-title">{{ chapter.title || `Chapter ${index + 1}` }}</span>
          </RouterLink>
          <span v-if="!chapter.published_at" class="badge badge-draft">Draft</span>
          <span class="muted">{{ formatNumber(chapter.word_count) }} words</span>
        </li>
      </ol>
      <p v-else class="muted">No chapters yet.</p>
    </section>
  </article>
</template>
