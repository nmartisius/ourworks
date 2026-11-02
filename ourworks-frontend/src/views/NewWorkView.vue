<script setup>
import { onBeforeUnmount, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { auth } from '../auth'
import { showFlash } from '../flash'
import { useAction } from '../useAction'
import { useStagedImages } from '../stagedImages'
import { snapshot, useUnsavedChanges } from '../useUnsavedChanges'
import { chapterPayload, emptyChapterForm, emptyWorkForm, workPayload } from '../workForm'
import ChapterFields from '../components/ChapterFields.vue'
import FieldError from '../components/FieldError.vue'
import FormStatus from '../components/FormStatus.vue'
import WorkDetailsForm from '../components/WorkDetailsForm.vue'

// A new work and its first chapter in one form, posted together.
const router = useRouter()

const form = ref(emptyWorkForm(auth.user.pseudonyms[0]?.id))
const chapter = ref(emptyChapterForm())
const chapterErrors = reactive({})
// Images added to the first chapter wait in the browser until the work exists.
const images = useStagedImages()
onBeforeUnmount(images.release)
const rules = ref(null)
const agreed = ref(false)
api.get('/content-rules').then((response) => (rules.value = response.data))
const initial = snapshot([form.value, chapter.value])
let saved = false

useUnsavedChanges(() => !saved && snapshot([form.value, chapter.value]) !== initial)

const submit = useAction(async (publish) => {
  Object.keys(chapterErrors).forEach((key) => delete chapterErrors[key])
  if (!chapter.value.body.trim()) {
    chapterErrors.body = ['Write the first chapter before saving.']
    throw new Error('The first chapter is empty.')
  }

  const work = (await api.post('/works', {
    ...workPayload(form.value),
    content_rules_version: agreed.value ? rules.value?.version : undefined,
  })).data
  saved = true

  // The work exists now; if the chapter or publishing fails, carry on in the full editor.
  let failedImages
  try {
    const { notes, body, end_notes } = chapter.value
    const { texts, failed } = await images.upload(work.id, { notes, body, end_notes })
    failedImages = failed
    await api.post(`/works/${work.id}/chapters`, { ...chapterPayload({ ...chapter.value, ...texts }), published: publish })
    if (publish) await api.put(`/works/${work.id}`, { published: true })
  } catch (error) {
    showFlash(`Your work was saved as a draft, but: ${error.message}`, 'error')
    router.push(`/works/${work.id}/edit`)
    return
  }

  if (failedImages.length) {
    showFlash(`${publish ? 'Published' : 'Draft saved'}, but these images could not be uploaded and were left out: ${failedImages.join(', ')}`, 'error')
  } else {
    showFlash(publish ? 'Your work is published!' : 'Draft saved. Publish it whenever you are ready.')
  }
  router.push(publish ? `/works/${work.id}` : `/works/${work.id}/edit`)
})
</script>

<template>
  <form class="editor" @submit.prevent="submit.run(true)">
    <div class="page-header">
      <h1>New work</h1>
    </div>

    <section class="editor-section">
      <h2>About the work</h2>
      <WorkDetailsForm v-model="form" :errors="submit.state.errors" />
    </section>

    <section class="editor-section">
      <h2>First chapter</h2>
      <ChapterFields v-model="chapter" :errors="chapterErrors" :stage-image="images.stage" />
    </section>

    <section class="editor-section">
      <h2>Content rules</h2>
      <p class="muted">Everything posted here must follow these rules. Please read them before posting.</p>
      <div v-if="rules" class="rules-box prose" tabindex="0" aria-label="Content rules" v-html="rules.html" />
      <label class="check rules-agree">
        <input v-model="agreed" type="checkbox" required />
        I have read the content rules, and this work follows them.
      </label>
      <FieldError :errors="submit.state.errors" name="content_rules_version" />
    </section>

    <div class="editor-actions">
      <FormStatus :state="submit.state" />
      <div class="editor-actions-buttons">
        <span v-if="!agreed" class="muted">Agree to the content rules to post</span>
        <button type="button" class="secondary" :disabled="submit.state.busy || !agreed" @click="submit.run(false)">Save as draft</button>
        <button type="submit" :disabled="submit.state.busy || !agreed">{{ submit.state.busy ? 'Posting…' : 'Publish' }}</button>
      </div>
    </div>
  </form>
</template>
