<script setup>
import { computed, ref } from 'vue'
import { api } from '../api'
import FieldError from './FieldError.vue'
import MarkdownEditor from './MarkdownEditor.vue'

// The fields of a chapter. The notes stay tucked away until the author wants them.
const chapter = defineModel({ type: Object, required: true })
const props = defineProps({
  errors: { type: Object, default: () => ({}) },
  // Images upload to the work once it exists. Before that, pass stageImage(file) to hold them until it is saved.
  workId: { type: Number, default: null },
  stageImage: { type: Function, default: null },
})

const uploadImage = computed(() => {
  if (!props.workId) return props.stageImage
  return async (file) => {
    const form = new FormData()
    form.append('image', file)
    return (await api.post(`/works/${props.workId}/images`, form)).data.url
  }
})

const showNotes = ref(Boolean(chapter.value.notes))
const showEndNotes = ref(Boolean(chapter.value.end_notes))
</script>

<template>
  <div class="form-grid">
    <label>
      <span>Chapter title <span class="muted">(optional)</span></span>
      <input v-model="chapter.title" type="text" maxlength="200" />
      <FieldError :errors="errors" name="title" />
    </label>

    <label v-if="showNotes" for="chapter-notes">
      <span>Author's note <span class="muted">— shown before the chapter</span></span>
      <MarkdownEditor v-model="chapter.notes" input-id="chapter-notes" :rows="3" :maxlength="10000" allow-images :upload-image="uploadImage" />
      <FieldError :errors="errors" name="notes" />
    </label>
    <button v-else type="button" class="link-button" @click="showNotes = true">+ Add an author's note before the chapter</button>

    <label for="chapter-body">
      Chapter text
      <MarkdownEditor
        v-model="chapter.body"
        input-id="chapter-body"
        :rows="22"
        :maxlength="500000"
        large
        allow-images
        :upload-image="uploadImage"
        placeholder="Once upon a time…  (A blank line starts a new paragraph. Use * * * for a scene break.)"
      />
      <FieldError :errors="errors" name="body" />
    </label>

    <label v-if="showEndNotes" for="chapter-end-notes">
      <span>End note <span class="muted">— shown after the chapter</span></span>
      <MarkdownEditor v-model="chapter.end_notes" input-id="chapter-end-notes" :rows="3" :maxlength="10000" allow-images :upload-image="uploadImage" />
      <FieldError :errors="errors" name="end_notes" />
    </label>
    <button v-else type="button" class="link-button" @click="showEndNotes = true">+ Add an end note after the chapter</button>
  </div>
</template>
