<script setup>
import { reactive } from 'vue'
import { api } from '../api'
import { auth, setUser } from '../auth'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

const form = reactive({ email: '', password: '' })

const request = useAction(async () => {
  setUser((await api.post('/user/email', form)).data)
  form.email = ''
  form.password = ''
})

const cancel = useAction(async () => setUser((await api.delete('/user/email/pending')).data))
</script>

<template>
  <section>
    <h2>Email address</h2>
    <p>Your email address is <strong>{{ auth.user.email }}</strong>. Only you and site administrators can see it.</p>

    <div v-if="auth.user.pending_email" class="alert alert-draft">
      We sent a link to <strong>{{ auth.user.pending_email }}</strong>. Open it while signed in to finish the change; it works for 60 minutes.
      <button type="button" class="link-button" :disabled="cancel.state.busy" @click="cancel.run()">Cancel the change</button>
    </div>

    <form @submit.prevent="request.run()">
      <label>New email address <input v-model="form.email" type="email" autocomplete="email" required /></label>
      <label>Password <input v-model="form.password" type="password" autocomplete="current-password" required /></label>
      <button type="submit" :disabled="request.state.busy">Change email</button>
    </form>
    <FormStatus :state="request.state" />
    <FormStatus :state="cancel.state" />
  </section>
</template>
