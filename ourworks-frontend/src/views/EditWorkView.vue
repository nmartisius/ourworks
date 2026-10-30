<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api'
import { showFlash } from '../flash'
import { formatDate, formatNumber } from '../format'
import { useAction } from '../useAction'
import { snapshot, useUnsavedChanges } from '../useUnsavedChanges'
import { workPayload, workToForm } from '../workForm'
import CoverUpload from '../components/CoverUpload.vue'
import FormStatus from '../components/FormStatus.vue'
import WorkDetailsForm from '../components/WorkDetailsForm.vue'

const route = useRoute()
const router = useRouter()

const work = ref(null)
const form = ref(null)
const savedForm = ref('')

const isDirty = () => form.value !== null && snapshot(form.value) !== savedForm.value
useUnsavedChanges(isDirty)

function setWork(data) {
  work.value = data
  form.value = workToForm(data)
  savedForm.value = snapshot(form.value)
}

const load = useAction(async () => {
  const data = (await api.get(`/works/${route.params.id}`)).data
  if (!data.can_edit) {
    router.replace(`/works/${data.id}`)
    return
  }
  setWork(data)
})

watch(() => route.params.id, () => load.run(), { immediate: true })

const hasPublishedChapter = computed(() => work.value?.chapters.some((chapter) => chapter.published_at))

const save = useAction(async () => {
  setWork((await api.put(`/works/${work.value.id}`, workPayload(form.value))).data)
  save.state.success = 'Saved.'
})

const publish = useAction(async (published) => {
  if (!published && !confirm('Unpublish this work? Readers will no longer be able to find it.')) return
  setWork((await api.put(`/works/${work.value.id}`, { published })).data)
  showFlash(published ? 'Your work is published!' : 'Your work is back to being a draft.')
})

const chapters = useAction(async (fn) => fn())

function move(index, direction) {
  const ids = work.value.chapters.map((chapter) => chapter.id)
  ;[ids[index], ids[index + direction]] = [ids[index + direction], ids[index]]
  return chapters.run(async () => {
    work.value.chapters = (await api.put(`/works/${work.value.id}/chapter-order`, { chapter_ids: ids })).data
  })
}

function deleteChapter(chapter, index) {
  if (!confirm(`Delete "${chapter.title || `Chapter ${index + 1}`}"? This cannot be undone.`)) return
  return chapters.run(async () => {
    await api.delete(`/works/${work.value.id}/chapters/${chapter.id}`)
    const data = (await api.get(`/works/${work.value.id}`)).data
    work.value = { ...data }
  })
}

const destroy = useAction(async () => {
  const answer = prompt(`This permanently deletes "${work.value.title}" and all its chapters.\n\nType the title to confirm:`)
  if (answer === null) return
  if (answer.trim() !== work.value.title.trim()) throw new Error('The title did not match, so nothing was deleted.')

  await api.delete(`/works/${work.value.id}`)
  savedForm.value = snapshot(form.value)
  showFlash('The work was deleted.')
  router.push('/my-works')
})
</script>

<template>
  <FormStatus :state="load.state" />

  <div v-if="work?.locked" class="alert alert-error">
    This work is under review by moderators. You can't change or delete it right now.
  </div>
  <div v-if="work" class="editor">
    <div class="page-header">
      <div>
        <p class="muted">Editing</p>
        <h1>{{ work.title }}</h1>
      </div>
      <RouterLink :to="`/works/${work.id}`" class="button secondary">View work</RouterLink>
    </div>

    <section class="editor-section publish-panel" :class="{ published: work.published_at }">
      <div>
        <h2>{{ work.published_at ? 'Published' : 'Draft' }}</h2>
        <p v-if="work.published_at" class="muted">Published {{ formatDate(work.published_at) }}. Anyone can read its published chapters.</p>
        <p v-else-if="hasPublishedChapter" class="muted">Only you can see this work. Publish it to share it.</p>
        <p v-else class="muted">Publish at least one chapter, then publish the work.</p>
      </div>
      <button v-if="work.published_at" type="button" class="secondary" :disabled="publish.state.busy" @click="publish.run(false)">Unpublish</button>
      <button v-else type="button" :disabled="publish.state.busy || !hasPublishedChapter" @click="publish.run(true)">Publish work</button>
      <FormStatus :state="publish.state" />
    </section>

    <section class="editor-section">
      <div class="section-header">
        <h2>Chapters</h2>
        <RouterLink :to="`/works/${work.id}/chapters/new`" class="button">+ Add chapter</RouterLink>
      </div>
      <ol v-if="work.chapters.length" class="chapter-manager">
        <li v-for="(chapter, index) in work.chapters" :key="chapter.id">
          <span class="toc-number">{{ index + 1 }}.</span>
          <RouterLink :to="`/works/${work.id}/chapters/${chapter.id}/edit`" class="chapter-manager-title">
            {{ chapter.title || `Chapter ${index + 1}` }}
          </RouterLink>
          <span v-if="chapter.published_at" class="badge badge-complete">Published</span>
          <span v-else class="badge badge-draft">Draft</span>
          <span class="muted">{{ formatNumber(chapter.word_count) }} words</span>
          <span class="chapter-manager-actions">
            <button type="button" class="secondary icon" :disabled="index === 0 || chapters.state.busy" aria-label="Move up" @click="move(index, -1)">↑</button>
            <button type="button" class="secondary icon" :disabled="index === work.chapters.length - 1 || chapters.state.busy" aria-label="Move down" @click="move(index, 1)">↓</button>
            <RouterLink :to="`/works/${work.id}/chapters/${chapter.id}/edit`" class="button secondary">Edit</RouterLink>
            <button type="button" class="danger" :disabled="chapters.state.busy" @click="deleteChapter(chapter, index)">Delete</button>
          </span>
        </li>
      </ol>
      <p v-else class="muted">No chapters yet.</p>
      <FormStatus :state="chapters.state" />
    </section>

    <form class="editor-section" @submit.prevent="save.run()">
      <h2>Details</h2>
      <div class="details-with-cover">
        <WorkDetailsForm v-model="form" :errors="save.state.errors" />
        <div>
          <h3 class="label-heading">Cover</h3>
          <CoverUpload :work="work" @updated="(url) => (work.cover_url = url)" />
        </div>
      </div>
      <div class="editor-actions">
        <FormStatus :state="save.state" />
        <div class="editor-actions-buttons">
          <span v-if="isDirty()" class="muted">Unsaved changes</span>
          <button type="submit" :disabled="save.state.busy">{{ save.state.busy ? 'Saving…' : 'Save details' }}</button>
        </div>
      </div>
    </form>

    <section class="editor-section danger">
      <h2>Delete work</h2>
      <p class="muted">Deletes the work and every chapter, permanently.</p>
      <button type="button" class="danger" :disabled="destroy.state.busy" @click="destroy.run()">Delete this work</button>
      <FormStatus :state="destroy.state" />
    </section>
  </div>
</template>
