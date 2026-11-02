<script setup>
import { reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'
import { auth, loadUser, setUser } from '../auth'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'
import AvatarControl from '../components/AvatarControl.vue'
import EmailSettings from '../components/EmailSettings.vue'
import ThemePicker from '../components/ThemePicker.vue'
import TwoFactorSettings from '../components/TwoFactorSettings.vue'

const router = useRouter()

const formatDate = (value) => (value ? new Date(value).toLocaleString() : '—')
const formatDay = (value) => new Date(value).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' })

const sections = [
  { id: 'appearance', label: 'Appearance' },
  { id: 'profile', label: 'Avatar' },
  { id: 'pseudonyms', label: 'Pseudonyms' },
  { id: 'security', label: 'Sign-in & security' },
  { id: 'delete', label: 'Delete account' },
]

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
</script>

<template>
  <div v-if="auth.user" class="account">
    <header class="account-header">
      <img v-if="auth.user.avatar_url" :src="auth.user.avatar_url" alt="" class="avatar account-avatar" />
      <div v-else class="avatar account-avatar avatar-empty" aria-hidden="true">{{ auth.user.email[0].toUpperCase() }}</div>
      <div class="account-header-text">
        <h1>Your account</h1>
        <p class="account-email">{{ auth.user.email }}</p>
        <p class="account-meta">
          <span v-if="auth.user.email_verified" class="badge badge-complete">Verified</span>
          <span v-else class="badge badge-warning">Email not verified</span>
          <span v-if="auth.user.role !== 'user'" class="badge">{{ auth.user.role[0].toUpperCase() + auth.user.role.slice(1) }}</span>
          <span class="muted">Member since {{ formatDay(auth.user.created_at) }} · #{{ auth.user.id }}</span>
        </p>
      </div>
    </header>

    <div v-if="!auth.user.email_verified" class="alert alert-draft account-verify">
      <span>Verify your email to add pseudonyms, avatars and works.</span>
      <button class="secondary" :disabled="resend.state.busy" @click="resend.run()">Resend verification email</button>
    </div>
    <FormStatus :state="resend.state" />

    <nav class="account-nav" aria-label="Account sections">
      <a v-for="section in sections" :key="section.id" :href="`#${section.id}`">{{ section.label }}</a>
    </nav>

    <section id="appearance">
      <h2>Appearance</h2>
      <ThemePicker />
    </section>

    <section id="profile">
      <h2>Account avatar</h2>
      <p class="muted">Requires a verified email. JPG, PNG or WebP, 64–2048px, up to 2 MB.</p>
      <AvatarControl endpoint="/user/avatar" :avatar-url="auth.user.avatar_url" label="Account avatar" @updated="setUser" />
    </section>

    <section id="pseudonyms">
      <h2>Pseudonyms</h2>
      <p class="muted">The names you publish under. Requires a verified email. Up to 5; renames have a 7-day cooldown.</p>

      <article v-for="pseudonym in auth.user.pseudonyms" :key="pseudonym.id" class="pseudonym">
        <AvatarControl
          :endpoint="`/user/pseudonyms/${pseudonym.id}/avatar`"
          :avatar-url="pseudonym.avatar_url"
          :label="`${pseudonym.name} avatar`"
          compact
          @updated="replacePseudonym"
        />
        <div class="pseudonym-body">
          <h3 class="pseudonym-name">{{ pseudonym.name }}</h3>
          <p class="muted">
            {{ pseudonym.work_count ?? 0 }} {{ pseudonym.work_count === 1 ? 'work' : 'works' }} · since {{ formatDay(pseudonym.created_at) }}
            <template v-if="pseudonym.renamable_at"> · can be renamed after {{ formatDate(pseudonym.renamable_at) }}</template>
          </p>
          <form class="inline" @submit.prevent="renamePseudonym(pseudonym)">
            <input
              type="text"
              :aria-label="`New name for ${pseudonym.name}`"
              :value="renameDrafts[pseudonym.id] ?? pseudonym.name"
              @input="renameDrafts[pseudonym.id] = $event.target.value"
            />
            <button class="secondary" :disabled="actionFor(pseudonym).state.busy">Rename</button>
            <button
              type="button"
              class="link-button pseudonym-delete"
              :disabled="actionFor(pseudonym).state.busy"
              @click="deletePseudonym(pseudonym)"
            >
              Delete
            </button>
          </form>
          <FormStatus :state="actionFor(pseudonym).state" />
        </div>
      </article>

      <form class="inline pseudonym-add" @submit.prevent="addPseudonym.run()">
        <input v-model="newPseudonym" type="text" placeholder="New pseudonym" aria-label="New pseudonym" required />
        <button :disabled="addPseudonym.state.busy">Add pseudonym</button>
      </form>
      <FormStatus :state="addPseudonym.state" />
    </section>

    <h2 id="security" class="account-group-heading">Sign-in &amp; security</h2>

    <EmailSettings />

    <section>
      <h2>Password</h2>
      <form @submit.prevent="changePassword.run()">
        <label>
          Current password
          <input v-model="passwordForm.current_password" type="password" autocomplete="current-password" required />
        </label>
        <div class="form-row">
          <label>
            New password
            <input v-model="passwordForm.password" type="password" autocomplete="new-password" required />
          </label>
          <label>
            Confirm new password
            <input v-model="passwordForm.password_confirmation" type="password" autocomplete="new-password" required />
          </label>
        </div>
        <button :disabled="changePassword.state.busy">Change password</button>
      </form>
      <FormStatus :state="changePassword.state" />
    </section>

    <TwoFactorSettings />

    <section id="delete" class="danger">
      <h2>Delete account</h2>
      <p class="muted">Permanently removes your account, pseudonyms and avatars. This cannot be undone.</p>
      <details class="account-delete">
        <summary>I want to delete my account</summary>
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
      </details>
      <FormStatus :state="deleteAccount.state" />
    </section>
  </div>
</template>
