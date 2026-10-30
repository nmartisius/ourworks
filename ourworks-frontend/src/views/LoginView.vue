<script setup>
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api'
import { setUser } from '../auth'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'

const route = useRoute()
const router = useRouter()
const form = reactive({ email: '', password: '', remember: false })
// After a correct password, accounts with two-factor authentication need a code too.
const needsCode = ref(false)
const code = ref('')

function finish(user) {
  setUser(user)
  router.push(route.query.redirect || '/works')
}

const login = useAction(async () => {
  const response = await api.post('/auth/login', form)
  if (response.two_factor_required) {
    needsCode.value = true
    return
  }
  finish(response.data)
})

const challenge = useAction(async () => {
  try {
    finish((await api.post('/auth/two-factor-challenge', { code: code.value })).data)
  } catch (error) {
    // An expired sign-in starts over with the password.
    if (error.errors?.code?.[0]?.startsWith('Your sign-in has expired')) needsCode.value = false
    throw error
  }
})
</script>

<template>
  <section>
    <h2>Log in</h2>

    <form v-if="!needsCode" @submit.prevent="login.run()">
      <label>Email <input v-model="form.email" type="email" autocomplete="username" required /></label>
      <label>Password <input v-model="form.password" type="password" autocomplete="current-password" required /></label>
      <label class="check"><input v-model="form.remember" type="checkbox" /> Remember me</label>
      <button :disabled="login.state.busy">Log in</button>
    </form>

    <form v-else @submit.prevent="challenge.run()">
      <p>Enter the 6-digit code from your authenticator app, or one of your recovery codes.</p>
      <label>
        Code
        <input v-model="code" type="text" autocomplete="one-time-code" maxlength="20" required autofocus />
      </label>
      <button :disabled="challenge.state.busy">Verify</button>
      <button type="button" class="link-button" @click="needsCode = false">Use a different account</button>
    </form>

    <FormStatus :state="needsCode ? challenge.state : login.state" />
    <p class="muted">
      <RouterLink to="/forgot-password">Forgot password?</RouterLink> ·
      <RouterLink to="/register">Create an account</RouterLink>
    </p>
  </section>
</template>
