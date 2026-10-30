<script setup>
import { ref } from 'vue'
import { api } from '../api'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

// endpoint: e.g. "/user/avatar" or "/user/pseudonyms/3/avatar". Emits the updated resource.
const props = defineProps({
  endpoint: { type: String, required: true },
  avatarUrl: { type: String, default: null },
  label: { type: String, default: 'Avatar' },
})
const emit = defineEmits(['updated'])

const fileInput = ref(null)

const upload = useAction(async () => {
  const file = fileInput.value.files[0]
  if (!file) throw new Error('Choose an image first.')

  const form = new FormData()
  form.append('avatar', file)
  emit('updated', (await api.post(props.endpoint, form)).data)
  fileInput.value.value = ''
  upload.state.success = 'Avatar updated.'
})

const remove = useAction(async () => {
  emit('updated', (await api.delete(props.endpoint)).data)
  remove.state.success = 'Avatar removed.'
})
</script>

<template>
  <div class="avatar-control">
    <img v-if="avatarUrl" :src="avatarUrl" :alt="label" class="avatar" />
    <div v-else class="avatar avatar-empty">none</div>
    <form class="inline" @submit.prevent="upload.run()">
      <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" />
      <button :disabled="upload.state.busy">Upload</button>
      <button type="button" class="secondary" :disabled="!avatarUrl || remove.state.busy" @click="remove.run()">
        Remove
      </button>
    </form>
    <FormStatus :state="upload.state" />
    <FormStatus :state="remove.state" />
  </div>
</template>
