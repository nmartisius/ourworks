<script setup>
import { ref } from 'vue'
import { api } from '../api'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

// Appeal a hidden work (pass workId) or the account's suspension. Emits the new appeal.
const props = defineProps({
  subjectType: { type: String, required: true },
  workId: { type: Number, default: null },
})
const emit = defineEmits(['submitted'])

const message = ref('')

const submit = useAction(async () => {
  const appeal = (await api.post('/appeals', { subject_type: props.subjectType, work_id: props.workId, message: message.value })).data
  message.value = ''
  emit('submitted', appeal)
})
</script>

<template>
  <form class="appeal-form" @submit.prevent="submit.run()">
    <label>
      Why should this decision be changed?
      <textarea v-model="message" rows="4" maxlength="2000" required placeholder="Explain what you think was wrong, or what you've changed." />
    </label>
    <p class="muted">A different moderator will review it, and you'll get an email with the outcome. You can appeal each decision once.</p>
    <button type="submit" :disabled="submit.state.busy || !message.trim()">Send appeal</button>
    <FormStatus :state="submit.state" />
  </form>
</template>
