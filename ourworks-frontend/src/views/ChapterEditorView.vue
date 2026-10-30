<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api'
import { showFlash } from '../flash'
import { useAction } from '../useAction'
import { snapshot, useUnsavedChanges } from '../useUnsavedChanges'
import { chapterPayload, chapterToForm, emptyChapterForm } from '../workForm'
import ChapterFields from '../components/ChapterFields.vue'
import FormStatus from '../components/FormStatus.vue'

const route = useRoute()
const router = useRouter()

const work = ref(null)
const chapter = ref(null)
const form = ref(null)
const savedForm = ref('')
// Bumped to rebuild the fields (and their show/hide state) when another chapter loads.
const formKey = ref(0)

const isNew = computed(() => !route.params.chapterId)
const isDirty = () => form.value !== null && snapshot(form.value) !== savedForm.value
useUnsavedChanges(isDirty)

const chapterNumber = computed(() => {
  if (!work.value) return null
  const index = work.value.chapters.findIndex((item) => item.id === chapter.value?.id)
  return index === -1 ? work.value.chapters.length + 1 : index + 1
})

function setForm(data) {
  form.value = data
  savedForm.value = snapshot(data)
  formKey.value++
}

const load = useAction(async () => {
  const { workId, chapterId } = route.params
  const [workResponse, chapterResponse] = await Promise.all([
    api.get(`/works/${workId}`),
    chapterId ? api.get(`/works/${workId}/chapters/${chapterId}`) : null,
  ])
  if (!workResponse.data.can_edit) {
    router.replace(`/works/${workId}`)
    return
  }
  work.value = workResponse.data
  chapter.value = chapterResponse?.data ?? null
  setForm(chapter.value ? chapterToForm(chapter.value) : emptyChapterForm())
})

watch(() => [route.params.workId, route.params.chapterId], () => load.run(), { immediate: true })

// published: true/false to change it, undefined to leave it as it is.
const save = useAction(async (published) => {
  const payload = { ...chapterPayload(form.value), ...(published === undefined ? {} : { published }) }
  const base = `/works/${work.value.id}/chapters`

  chapter.value = isNew.value
    ? (await api.post(base, { published: false, ...payload })).data
    : (await api.put(`${base}/${chapter.value.id}`, payload)).data
  savedForm.value = snapshot(form.value)
  work.value = (await api.get(`/works/${work.value.id}`)).data

  if (isNew.value) router.replace(`${base}/${chapter.value.id}/edit`)

  save.state.success = published === true ? 'Chapter published.' : published === false ? 'Chapter unpublished.' : 'Saved.'
})

const publishWork = useAction(async () => {
  work.value = (await api.put(`/works/${work.value.id}`, { published: true })).data
  showFlash('Your work is published!')
  router.push(`/works/${work.value.id}/chapters/${chapter.value.id}`)
})

// Ctrl+S / Cmd+S saves without changing whether the chapter is published.
function onKeydown(event) {
  if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
    event.preventDefault()
    if (!save.state.busy) save.run()
  }
}
onMounted(() => window.addEventListener('keydown', onKeydown))
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown))
</script>

<template>
  <FormStatus :state="load.state" />

  <form v-if="work && form" class="editor" @submit.prevent="save.run()">
    <div class="page-header">
      <div>
        <p class="muted"><RouterLink :to="`/works/${work.id}/edit`">← {{ work.title }}</RouterLink></p>
        <h1>{{ isNew ? 'New chapter' : `Chapter ${chapterNumber}` }}</h1>
      </div>
      <div class="page-header-actions">
        <span v-if="chapter?.published_at" class="badge badge-complete">Published</span>
        <span v-else class="badge badge-draft">Draft</span>
        <RouterLink v-if="chapter" :to="`/works/${work.id}/chapters/${chapter.id}`" class="button secondary">View as reader</RouterLink>
      </div>
    </div>

    <section class="editor-section">
      <ChapterFields :key="formKey" v-model="form" :errors="save.state.errors" :work-id="work.id" />
    </section>

    <div v-if="chapter?.published_at && !work.published_at" class="alert alert-draft publish-hint">
      <span>This chapter is published, but the work is still a draft, so nobody else can see it yet.</span>
      <button type="button" :disabled="publishWork.state.busy" @click="publishWork.run()">Publish the work</button>
      <FormStatus :state="publishWork.state" />
    </div>

    <div class="editor-actions sticky">
      <FormStatus :state="save.state" />
      <div class="editor-actions-buttons">
        <span v-if="isDirty()" class="muted">Unsaved changes · Ctrl+S to save</span>
        <template v-if="chapter?.published_at">
          <button type="button" class="secondary" :disabled="save.state.busy" @click="save.run(false)">Unpublish</button>
          <button type="submit" :disabled="save.state.busy">Save changes</button>
        </template>
        <template v-else>
          <button type="submit" class="secondary" :disabled="save.state.busy">Save draft</button>
          <button type="button" :disabled="save.state.busy" @click="save.run(true)">Publish chapter</button>
        </template>
      </div>
    </div>
  </form>
</template>
