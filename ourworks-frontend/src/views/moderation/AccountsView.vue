<script setup>
import { reactive, ref } from 'vue'
import { api } from '../../api'
import { auth } from '../../auth'
import { formatDate } from '../../format'
import { useAction } from '../../useAction'
import FormStatus from '../../components/FormStatus.vue'

// Admins only: the one place emails and shared pseudonyms are visible.
const filters = reactive({ q: '', role: '' })
const users = ref([])
const meta = ref(null)

const search = useAction(async () => {
  const params = new URLSearchParams(Object.entries(filters).filter(([, value]) => value))
  const response = await api.get(`/admin/users?${params}`)
  users.value = response.data
  meta.value = response.meta
})
search.run()

const act = useAction(async (fn) => fn())

function resetTwoFactor(user) {
  if (!confirm(`Turn off two-factor authentication for ${user.email}? Only do this once you're sure it's really them.`)) return
  return act.run(async () => {
    const updated = (await api.delete(`/admin/users/${user.id}/two-factor`)).data
    users.value = users.value.map((item) => (item.id === updated.id ? updated : item))
  })
}

function setRole(user, role) {
  if (!confirm(`Make ${user.email} ${role === 'user' ? 'a regular user' : `a ${role}`}?`)) return search.run()
  return act.run(async () => {
    const updated = (await api.put(`/admin/users/${user.id}/role`, { role })).data
    users.value = users.value.map((item) => (item.id === updated.id ? updated : item))
  })
}
</script>

<template>
  <form class="mod-filters" @submit.prevent="search.run()">
    <input v-model="filters.q" type="search" placeholder="Email contains…" />
    <select v-model="filters.role" aria-label="Role" @change="search.run()">
      <option value="">Everyone</option>
      <option value="moderator">Moderators</option>
      <option value="admin">Admins</option>
    </select>
    <button type="submit" :disabled="search.state.busy">Search</button>
  </form>
  <FormStatus :state="search.state" />
  <FormStatus :state="act.state" />

  <table class="mod-table">
    <thead>
      <tr><th>Account</th><th>Pseudonyms</th><th>Role</th></tr>
    </thead>
    <tbody>
      <tr v-for="user in users" :key="user.id">
        <td>
          <strong>{{ user.email }}</strong>
          <span v-if="!user.email_verified" class="badge badge-draft">Unverified</span>
          <br /><span class="muted">#{{ user.id }} · joined {{ formatDate(user.created_at) }}</span>
          <template v-if="user.two_factor_enabled">
            <br /><span class="badge badge-complete">2FA on</span>
            <button v-if="user.id !== auth.user.id" type="button" class="link-button" :disabled="act.state.busy" @click="resetTwoFactor(user)">Reset 2FA</button>
          </template>
          <p v-if="user.suspension" class="field-error">
            Suspended {{ user.suspension.until ? `until ${formatDate(user.suspension.until)}` : 'until lifted' }}: {{ user.suspension.reason }}
          </p>
        </td>
        <td>
          <RouterLink v-for="pseudonym in user.pseudonyms" :key="pseudonym.id" :to="{ path: '/moderation/pseudonyms', query: { id: pseudonym.id } }" class="chip chip-link">
            {{ pseudonym.name }}
          </RouterLink>
        </td>
        <td>
          <span v-if="user.id === auth.user.id" class="muted">{{ user.role }} (you)</span>
          <select v-else :value="user.role" aria-label="Role" :disabled="act.state.busy" @change="setRole(user, $event.target.value)">
            <option value="user">User</option>
            <option value="moderator">Moderator</option>
            <option value="admin">Admin</option>
          </select>
        </td>
      </tr>
    </tbody>
  </table>
  <p v-if="meta" class="muted">{{ meta.total }} {{ meta.total === 1 ? 'account' : 'accounts' }}</p>
</template>
