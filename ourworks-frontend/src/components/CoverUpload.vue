<script setup>
import { ref } from 'vue'
import { api } from '../api'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'
import WorkCover from './WorkCover.vue'

// Emits the new cover URL (or null) after uploading or removing.
const props = defineProps({
  work: { type: Object, required: true },
})
const emit = defineEmits(['updated'])

const fileInput = ref(null)

const upload = useAction(async () => {
  const file = fileInput.value.files[0]
  if (!file) return

  const form = new FormData()
  form.append('cover', file)
  emit('updated', (await api.post(`/works/${props.work.id}/cover`, form)).data.cover_url)
  fileInput.value.value = ''
})

const remove = useAction(async () => {
  emit('updated', (await api.delete(`/works/${props.work.id}/cover`)).data.cover_url)
})
</script>

<template>
  <div class="cover-upload">
    <WorkCover :work="work" eager />
    <div class="cover-upload-actions">
      <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" hidden @change="upload.run()" />
      <button type="button" :disabled="upload.state.busy" @click="fileInput.click()">
        {{ upload.state.busy ? 'Uploading…' : work.cover_url ? 'Replace cover' : 'Upload cover' }}
      </button>
      <button v-if="work.cover_url" type="button" class="secondary" :disabled="remove.state.busy" @click="remove.run()">Remove</button>
      <p class="muted">JPG, PNG or WebP up to 4 MB. Cropped to a 2:3 book cover from the centre.</p>
      <FormStatus :state="upload.state" />
      <FormStatus :state="remove.state" />
    </div>
  </div>
</template>
