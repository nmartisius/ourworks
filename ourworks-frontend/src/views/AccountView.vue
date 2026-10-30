<script setup>
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { auth, loadUser, setUser } from '../auth'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'
import AvatarControl from '../components/AvatarControl.vue'
import EmailSettings from '../components/EmailSettings.vue'
import TwoFactorSettings from '../components/TwoFactorSettings.vue'

const router = useRouter()

const formatDate = (value) => (value ? new Date(value).toLocaleString() : '—')

// --- Email verification ---
const resend = useAction(async () => {
  resend.state.success = (await api.post('/auth/email/verification-notification')).message
})

// --- Pseudonyms ---
const newPseudonym = ref('')
const renameDrafts = reactive({})
const pseudonymActions = reactive({})

function actionFor(pseudonym) {
  return (pseudonymActions[pseudonym.id] ??= useAction(async (fn) => fn()))
}

function renamePseudonym(pseudonym) {
  const action = actionFor(pseudonym)
  return action.run(async () => {
    await api.put(`/user/pseudonyms/${pseudonym.id}`, { name: renameDrafts[pseudonym.id] ?? pseudonym.name })
    delete renameDrafts[pseudonym.id]
    await loadUser()
    action.state.success = 'Renamed.'
  })
}

function deletePseudonym(pseudonym) {
  let works
  if (pseudonym.work_count > 0) {
    works = prompt(
      `"${pseudonym.name}" has ${pseudonym.work_count} work(s). Type "orphan" to keep them online under orphan_account, or "delete" to delete them permanently.`,
    )
    if (works === null) return
  } else if (!confirm(`Delete pseudonym "${pseudonym.name}"?`)) {
    return
  }

  return actionFor(pseudonym).run(async () => {
    await api.delete(`/user/pseudonyms/${pseudonym.id}`, works ? { works: works.trim().toLowerCase() } : undefined)
    await loadUser()
  })
}

const addPseudonym = useAction(async () => {
  await api.post('/user/pseudonyms', { name: newPseudonym.value })
  newPseudonym.value = ''
  await loadUser()
  addPseudonym.state.success = 'Pseudonym added.'
})

function replacePseudonym(updated) {
  const index = auth.user.pseudonyms.findIndex((p) => p.id === updated.id)
  if (index !== -1) auth.user.pseudonyms[index] = updated
}

// --- Password ---
const passwordForm = reactive({ current_password: '', password: '', password_confirmation: '' })
const changePassword = useAction(async () => {
  await api.put('/user/password', passwordForm)
  Object.assign(passwordForm, { current_password: '', password: '', password_confirmation: '' })
  changePassword.state.success = 'Password changed. Other sessions will be signed out.'
})

// --- Account deletion ---
const deleteForm = reactive({ password: '', works: null })
const deleteAccount = useAction(async () => {
  if (!confirm('Permanently delete your account? This cannot be undone.')) return
  await api.delete('/user', deleteForm)
  setUser(null)
  router.push('/login')
})

const refresh = useAction(loadUser)
</script>

<template>
  <div v-if="auth.user">
    <section>
      <h2>Account</h2>
      <dl>
        <dt>ID</dt><dd>{{ auth.user.id }}</dd>
        <dt>Email</dt><dd>{{ auth.user.email }}</dd>
        <dt>Verified</dt><dd>{{ auth.user.email_verified ? 'Yes' : 'No' }}</dd>
        <dt>Created</dt><dd>{{ formatDate(auth.user.created_at) }}</dd>
      </dl>
      <form v-if="!auth.user.email_verified" class="inline" @submit.prevent="resend.run()">
        <button :disabled="resend.state.busy">Resend verification email</button>
      </form>
      <FormStatus :state="resend.state" />
    </section>

    <EmailSettings />
    <TwoFactorSettings />

    <section>
      <h2>Account avatar</h2>
      <p class="muted">Requires a verified email. JPG/PNG/WebP, 64–2048px, up to 2 MB.</p>
      <AvatarControl endpoint="/user/avatar" :avatar-url="auth.user.avatar_url" label="Account avatar" @updated="setUser" />
    </section>

    <section>
      <h2>Pseudonyms</h2>
      <p class="muted">Requires a verified email. Up to 5; renames have a 7-day cooldown.</p>

      <div v-for="pseudonym in auth.user.pseudonyms" :key="pseudonym.id" class="pseudonym">
        <strong>{{ pseudonym.name }}</strong>
        <span class="muted">
          #{{ pseudonym.id }} · {{ pseudonym.work_count ?? 0 }} work(s) · created {{ formatDate(pseudonym.created_at) }}
          <template v-if="pseudonym.renamable_at"> · renamable after {{ formatDate(pseudonym.renamable_at) }}</template>
        </span>
        <form class="inline" @submit.prevent="renamePseudonym(pseudonym)">
          <input
            type="text"
            :value="renameDrafts[pseudonym.id] ?? pseudonym.name"
            @input="renameDrafts[pseudonym.id] = $event.target.value"
          />
          <button :disabled="actionFor(pseudonym).state.busy">Rename</button>
          <button
            type="button"
            class="danger"
            :disabled="actionFor(pseudonym).state.busy"
            @click="deletePseudonym(pseudonym)"
          >
            Delete
          </button>
        </form>
        <FormStatus :state="actionFor(pseudonym).state" />
        <AvatarControl
          :endpoint="`/user/pseudonyms/${pseudonym.id}/avatar`"
          :avatar-url="pseudonym.avatar_url"
          :label="`${pseudonym.name} avatar`"
          @updated="replacePseudonym"
        />
      </div>

      <form class="inline" @submit.prevent="addPseudonym.run()">
        <input v-model="newPseudonym" type="text" placeholder="New pseudonym" required />
        <button :disabled="addPseudonym.state.busy">Add pseudonym</button>
      </form>
      <FormStatus :state="addPseudonym.state" />
    </section>

    <section>
      <h2>Change password</h2>
      <form @submit.prevent="changePassword.run()">
        <label>
          Current password
          <input v-model="passwordForm.current_password" type="password" autocomplete="current-password" required />
        </label>
        <label>
          New password
          <input v-model="passwordForm.password" type="password" autocomplete="new-password" required />
        </label>
        <label>
          Confirm new password
          <input v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" required />
        </label>
        <button :disabled="changePassword.state.busy">Change password</button>
      </form>
      <FormStatus :state="changePassword.state" />
    </section>

    <section class="danger">
      <h2>Delete account</h2>
      <form @submit.prevent="deleteAccount.run()">
        <fieldset>
          <legend>What should happen to your works?</legend>
          <label class="check">
            <input v-model="deleteForm.works" type="radio" value="orphan" /> Keep them online, credited to the orphan account
          </label>
          <label class="check">
            <input v-model="deleteForm.works" type="radio" value="delete" /> Delete them permanently
          </label>
        </fieldset>
        <label>
          Current password
          <input v-model="deleteForm.password" type="password" autocomplete="current-password" required />
        </label>
        <button class="danger" :disabled="deleteAccount.state.busy">Delete my account</button>
      </form>
      <FormStatus :state="deleteAccount.state" />
    </section>

    <section>
      <h2>Raw <code>GET /api/v1/user</code></h2>
      <button class="secondary" :disabled="refresh.state.busy" @click="refresh.run()">Refresh</button>
      <FormStatus :state="refresh.state" />
      <pre>{{ JSON.stringify(auth.user, null, 2) }}</pre>
    </section>
  </div>
</template>

<style scoped>
fieldset { border: 1px solid var(--border); border-radius: 6px; display: flex; flex-direction: column; gap: 0.4rem; }
legend { font-size: 0.9rem; padding: 0 0.25rem; }
</style>
