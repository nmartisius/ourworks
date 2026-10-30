<script setup>
import { ref } from 'vue'
import { api } from '../api'
import { auth, canModerate, loadUser } from '../auth'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

const password = ref('')
const code = ref('')
const setup = ref(null)
const recoveryCodes = ref(null)

const begin = useAction(async () => {
  setup.value = (await api.post('/user/two-factor', { password: password.value })).data
  password.value = ''
})

const confirm = useAction(async () => {
  recoveryCodes.value = (await api.post('/user/two-factor/confirm', { code: code.value })).data.recovery_codes
  setup.value = null
  code.value = ''
  await loadUser()
})

const disable = useAction(async () => {
  await api.delete('/user/two-factor', { password: password.value, code: code.value })
  password.value = ''
  code.value = ''
  recoveryCodes.value = null
  await loadUser()
})

const regenerate = useAction(async () => {
  recoveryCodes.value = (await api.post('/user/two-factor/recovery-codes', { password: password.value })).data.recovery_codes
  password.value = ''
})

function copyCodes() {
  navigator.clipboard?.writeText(recoveryCodes.value.join('\n'))
}
</script>

<template>
  <section>
    <h2>Two-factor authentication</h2>
    <p class="muted">
      Sign in with a code from an authenticator app (such as Aegis, 2FAS, Google Authenticator or 1Password) as well as your password.
      <strong v-if="canModerate()">Required for staff to use the moderation tools.</strong>
    </p>

    <div v-if="recoveryCodes" class="alert alert-success">
      <p><strong>Save these recovery codes</strong> somewhere safe. Each one signs you in once if you lose your phone. They won't be shown again.</p>
      <ul class="recovery-codes">
        <li v-for="item in recoveryCodes" :key="item"><code>{{ item }}</code></li>
      </ul>
      <button type="button" class="secondary" @click="copyCodes">Copy</button>
      <button type="button" class="link-button" @click="recoveryCodes = null">I've saved them</button>
    </div>

    <template v-if="auth.user.two_factor_enabled">
      <p><span class="badge badge-complete">On</span></p>
      <form @submit.prevent="disable.run()">
        <label>Password <input v-model="password" type="password" autocomplete="current-password" required /></label>
        <label>Code from your app <input v-model="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="20" required /></label>
        <div class="inline-actions">
          <button type="submit" class="danger" :disabled="disable.state.busy">Turn off</button>
          <button type="button" class="secondary" :disabled="regenerate.state.busy || !password" @click="regenerate.run()">New recovery codes</button>
        </div>
      </form>
      <FormStatus :state="disable.state" />
      <FormStatus :state="regenerate.state" />
    </template>

    <template v-else-if="setup">
      <ol class="two-factor-steps">
        <li>
          Scan this QR code with your authenticator app:
          <div class="qr" v-html="setup.qr_svg" />
          <span class="muted">Or enter this key by hand: <code>{{ setup.secret }}</code></span>
        </li>
        <li>
          <form class="inline" @submit.prevent="confirm.run()">
            <input v-model="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="6-digit code" required />
            <button type="submit" :disabled="confirm.state.busy">Turn on</button>
          </form>
        </li>
      </ol>
      <FormStatus :state="confirm.state" />
    </template>

    <template v-else>
      <form class="inline" @submit.prevent="begin.run()">
        <input v-model="password" type="password" autocomplete="current-password" placeholder="Your password" required />
        <button type="submit" :disabled="begin.state.busy">Set up</button>
      </form>
      <FormStatus :state="begin.state" />
    </template>
  </section>
</template>
