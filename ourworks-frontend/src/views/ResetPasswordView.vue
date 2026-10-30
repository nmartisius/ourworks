<script setup>
import { reactive } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'

const route = useRoute()
const form = reactive({
  token: route.query.token ?? '',
  email: route.query.email ?? '',
  password: '',
  password_confirmation: '',
})

const reset = useAction(async () => {
  reset.state.success = (await api.post('/auth/reset-password', form)).message
})
</script>

<template>
  <section>
    <h2>Reset password</h2>
    <p v-if="!form.token" class="alert alert-error">This page needs the token from a password reset email.</p>
    <form @submit.prevent="reset.run()">
      <label>Email <input v-model="form.email" type="email" autocomplete="username" required /></label>
      <label>New password <input v-model="form.password" type="password" autocomplete="new-password" required /></label>
      <label>
        Confirm new password
        <input v-model="form.password_confirmation" type="password" autocomplete="new-password" required />
      </label>
      <button :disabled="reset.state.busy || !form.token">Reset password</button>
    </form>
    <FormStatus :state="reset.state" />
    <p v-if="reset.state.success"><RouterLink to="/login">Log in with your new password</RouterLink></p>
  </section>
</template>
