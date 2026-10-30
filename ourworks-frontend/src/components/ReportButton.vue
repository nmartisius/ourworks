<script setup>
import { reactive, ref } from 'vue'
import { api } from '../api'
import { auth } from '../auth'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

// "Report" link that opens a small form. Moderators never see who reported.
const props = defineProps({
  subjectType: { type: String, required: true },
  subjectId: { type: Number, required: true },
  label: { type: String, default: 'Report' },
})

const REASONS = {
  content_rules: 'Breaks the content rules',
  spam: 'Spam or advertising',
  harassment: 'Harassment or hate',
  missing_warnings: 'Wrong rating or missing warnings',
  plagiarism: 'Plagiarism or copyright',
  illegal: 'Illegal content',
  other: 'Something else',
}

const dialog = ref(null)
const form = reactive({ reason: '', details: '' })

const submit = useAction(async () => {
  await api.post('/reports', { subject_type: props.subjectType, subject_id: props.subjectId, ...form })
  submit.state.success = 'Thank you. A moderator will look at it.'
  form.reason = ''
  form.details = ''
})

function open() {
  submit.state.success = null
  submit.state.error = null
  dialog.value.showModal()
}
</script>

<template>
  <span v-if="auth.user">
    <button type="button" class="link-button report-link" @click="open">{{ label }}</button>
    <dialog ref="dialog" class="modal" @click.self="dialog.close()">
      <form method="dialog" class="modal-body" @submit.prevent="submit.run()">
        <h2>Report this {{ subjectType }}</h2>
        <fieldset>
          <legend>What's wrong?</legend>
          <label v-for="(text, value) in REASONS" :key="value" class="check">
            <input v-model="form.reason" type="radio" name="reason" :value="value" required />
            {{ text }}
          </label>
        </fieldset>
        <label>
          Details <span class="muted">(optional)</span>
          <textarea v-model="form.details" rows="3" maxlength="2000" />
        </label>
        <FormStatus :state="submit.state" />
        <div class="modal-actions">
          <button type="button" class="secondary" @click="dialog.close()">{{ submit.state.success ? 'Close' : 'Cancel' }}</button>
          <button v-if="!submit.state.success" type="submit" :disabled="submit.state.busy || !form.reason">Send report</button>
        </div>
      </form>
    </dialog>
  </span>
</template>
