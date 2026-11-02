<script setup>
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { setUser } from '../auth'
import { loadPublicConfig } from '../config'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'
import TurnstileWidget from '../components/TurnstileWidget.vue'

const router = useRouter()
const form = reactive({
  email: '',
  pseudonym: '',
  password: '',
  password_confirmation: '',
  age_confirmed: false,
  terms_accepted: false,
  turnstile_token: null,
})

// The bot check is shown when the backend has Turnstile turned on.
const siteKey = ref(null)
const turnstile = ref(null)
loadPublicConfig().then((config) => (siteKey.value = config.turnstile_site_key))

const register = useAction(async () => {
  try {
    setUser((await api.post('/auth/register', form)).data)
  } catch (error) {
    turnstile.value?.reset()
    throw error
  }
  router.push('/account')
})
</script>

<template>
  <section>
    <h2>Create an account</h2>
    <form @submit.prevent="register.run()">
      <label>Email <input v-model="form.email" type="email" autocomplete="email" required /></label>
      <label>
        Pseudonym
        <input v-model="form.pseudonym" type="text" required />
        <span class="muted">3–30 letters/numbers, optionally joined by single "_" or "-".</span>
      </label>
      <label>
        Password
        <input v-model="form.password" type="password" autocomplete="new-password" required />
        <span class="muted">At least 12 characters.</span>
      </label>
      <label>
        Confirm password
        <input v-model="form.password_confirmation" type="password" autocomplete="new-password" required />
      </label>
      <label class="check">
        <input v-model="form.age_confirmed" type="checkbox" required />
        I am at least 16 years old.
      </label>
      <label class="check">
        <input v-model="form.terms_accepted" type="checkbox" required />
        <span>
          I agree to the <RouterLink to="/terms" target="_blank">Terms of Service</RouterLink>
          and <RouterLink to="/privacy" target="_blank">Privacy Policy</RouterLink>.
        </span>
      </label>
      <TurnstileWidget v-if="siteKey" ref="turnstile" :site-key="siteKey" @token="(token) => (form.turnstile_token = token)" />
      <button :disabled="register.state.busy || !form.age_confirmed || !form.terms_accepted || (siteKey && !form.turnstile_token)">Register</button>
    </form>
    <FormStatus :state="register.state" />
  </section>
</template>
