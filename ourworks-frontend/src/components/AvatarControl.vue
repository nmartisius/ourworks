<script setup>
import { ref } from 'vue'
import { api } from '../api'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

// endpoint: e.g. "/user/avatar" or "/user/pseudonyms/3/avatar". Emits the updated resource.
// compact: just the picture, with small change/remove links under it.
const props = defineProps({
  endpoint: { type: String, required: true },
  avatarUrl: { type: String, default: null },
  label: { type: String, default: 'Avatar' },
  compact: { type: Boolean, default: false },
})
const emit = defineEmits(['updated'])

const fileInput = ref(null)

// Uploads as soon as a file is picked.
const upload = useAction(async () => {
  const file = fileInput.value.files[0]
  if (!file) return

  const form = new FormData()
  form.append('avatar', file)
  try {
    emit('updated', (await api.post(props.endpoint, form)).data)
  } finally {
    fileInput.value.value = ''
  }
  upload.state.success = 'Avatar updated.'
})

const remove = useAction(async () => {
  emit('updated', (await api.delete(props.endpoint)).data)
  remove.state.success = 'Avatar removed.'
})
</script>

<template>
  <div class="avatar-control" :class="{ compact }">
    <img v-if="avatarUrl" :src="avatarUrl" :alt="label" class="avatar" />
    <div v-else class="avatar avatar-empty" role="img" :aria-label="`${label}: none`">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
        <circle cx="12" cy="9" r="4" />
        <path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6" stroke-linecap="round" />
      </svg>
    </div>
    <div class="avatar-actions">
      <label class="avatar-choose" :class="compact ? 'link-button' : 'button secondary'" :aria-disabled="upload.state.busy">
        {{ upload.state.busy ? 'Uploading…' : avatarUrl ? 'Change' : compact ? 'Add' : 'Upload image' }}
        <input
          ref="fileInput"
          type="file"
          accept="image/jpeg,image/png,image/webp"
          class="visually-hidden"
          :aria-label="`Choose ${label}`"
          :disabled="upload.state.busy"
          @change="upload.run()"
        />
      </label>
      <button v-if="avatarUrl" type="button" :class="compact ? 'link-button' : 'secondary'" :disabled="remove.state.busy" @click="remove.run()">
        Remove
      </button>
    </div>
    <FormStatus :state="upload.state" />
    <FormStatus :state="remove.state" />
  </div>
</template>
