<script setup>
import { ref } from 'vue'
import { api } from '../api'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'

const email = ref('')

const send = useAction(async () => {
  send.state.success = (await api.post('/auth/forgot-password', { email: email.value })).message
})
</script>

<template>
  <section>
    <h2>Forgot password</h2>
    <form @submit.prevent="send.run()">
      <label>Email <input v-model="email" type="email" autocomplete="email" required /></label>
      <button :disabled="send.state.busy">Send reset link</button>
    </form>
    <FormStatus :state="send.state" />
    <p class="muted">With MAIL_MAILER=log, the link is written to ourworks-backend/storage/logs/laravel.log.</p>
  </section>
</template>
