<script setup>
import { computed, ref } from 'vue'
import { api } from '../api'
import { auth, loadUser } from '../auth'
import { formatDate } from '../format'
import { useAction } from '../useAction'
import AppealForm from '../components/AppealForm.vue'
import AppealStatus from '../components/AppealStatus.vue'
import FormStatus from '../components/FormStatus.vue'

const appeals = ref([])
const load = useAction(async () => (appeals.value = (await api.get('/user/appeals')).data))
load.run()

// The current suspension can be appealed once.
const suspensionAppeal = computed(() => appeals.value.find((appeal) => appeal.subject_type === 'suspension' && appeal.decision_at === auth.user.suspension?.since))

async function onSubmitted(appeal) {
  appeals.value = [appeal, ...appeals.value]
  await loadUser()
}
</script>

<template>
  <h1>Appeals</h1>
  <FormStatus :state="load.state" />

  <section v-if="auth.user.suspension">
    <h2>Your suspension</h2>
    <p>
      Suspended {{ auth.user.suspension.until ? `until ${formatDate(auth.user.suspension.until)}` : 'until a moderator lifts it' }}:
      <em>{{ auth.user.suspension.reason }}</em>
    </p>
    <AppealStatus v-if="suspensionAppeal" :appeal="suspensionAppeal" />
    <AppealForm v-else-if="!load.state.busy" subject-type="suspension" @submitted="onSubmitted" />
  </section>

  <section>
    <h2>Your appeals</h2>
    <p class="muted">To appeal a hidden work, open the work and use the appeal form there.</p>
    <p v-if="!load.state.busy && !appeals.length" class="muted">You haven't made any appeals.</p>
    <article v-for="appeal in appeals" :key="appeal.id" class="appeal-item">
      <h3>
        <template v-if="appeal.subject_type === 'work'">
          Hidden work: <RouterLink v-if="appeal.work" :to="`/works/${appeal.work.id}`">{{ appeal.work.title }}</RouterLink><span v-else>deleted work</span>
        </template>
        <template v-else>Account suspension</template>
      </h3>
      <p class="muted">Reason given: {{ appeal.original_reason }}</p>
      <AppealStatus :appeal="appeal" />
    </article>
  </section>
</template>
