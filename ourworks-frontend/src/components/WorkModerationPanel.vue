<script setup>
import { ref } from 'vue'
import { api } from '../api'
import { isAdmin } from '../auth'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

// Hide, restore or lock a work as evidence. Emits the updated work.
const props = defineProps({
  work: { type: Object, required: true },
})
const emit = defineEmits(['updated'])

const reason = ref('')
const lockReason = ref('')

const hide = useAction(async () => {
  emit('updated', (await api.post(`/moderation/works/${props.work.id}/hide`, { reason: reason.value })).data)
  reason.value = ''
})

const restore = useAction(async () => {
  emit('updated', (await api.delete(`/moderation/works/${props.work.id}/hide`)).data)
})

const lock = useAction(async () => {
  if (!confirm('Lock this work as evidence? It will be hidden and frozen, and its author\'s account details preserved. Only an admin can release it.')) return
  emit('updated', (await api.post(`/moderation/works/${props.work.id}/lock`, { reason: lockReason.value })).data)
  lockReason.value = ''
})
</script>

<template>
  <section class="moderation-panel">
    <h2>Moderation</h2>

    <template v-if="work.locked">
      <p class="alert alert-error">
        Locked as evidence. The work is hidden and frozen; its author can't change or delete it.
        <RouterLink v-if="isAdmin()" to="/moderation/evidence">See the evidence</RouterLink>
      </p>
    </template>
    <template v-else-if="work.hidden_at">
      <p>Hidden: <em>{{ work.hidden_reason }}</em></p>
      <button type="button" :disabled="restore.state.busy" @click="restore.run()">Restore work</button>
      <FormStatus :state="restore.state" />
    </template>
    <form v-else class="inline" @submit.prevent="hide.run()">
      <input v-model="reason" type="text" maxlength="1000" placeholder="Reason, shown to the author" required />
      <button type="submit" class="danger" :disabled="hide.state.busy || !reason.trim()">Hide work</button>
      <FormStatus :state="hide.state" />
    </form>

    <details v-if="!work.locked" class="lock-details">
      <summary>Suspected illegal content? Lock as evidence</summary>
      <p class="muted">
        Hides the work and freezes it so its author can't edit or delete it, and preserves their account details for
        the authorities. The author isn't told why, only that it's under review.
      </p>
      <form class="inline" @submit.prevent="lock.run()">
        <input v-model="lockReason" type="text" maxlength="2000" placeholder="What's suspected (staff only)" required />
        <button type="submit" class="danger" :disabled="lock.state.busy || !lockReason.trim()">Lock as evidence</button>
      </form>
      <FormStatus :state="lock.state" />
    </details>

    <RouterLink :to="{ path: '/moderation/log', query: { subject_type: 'work', subject_id: work.id } }" class="muted">History</RouterLink>
  </section>
</template>
