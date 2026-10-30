<script setup>
import { useRoute, useRouter } from 'vue-router'
import { auth, canModerate, logout } from './auth'
import { formatDate } from './format'
import { flash } from './flash'
import { useAction } from './useAction'
import FormStatus from './components/FormStatus.vue'

const route = useRoute()
const router = useRouter()

const signOut = useAction(async () => {
  await logout()
  router.push('/login')
})
</script>

<template>
  <header class="site-header">
    <RouterLink to="/works" class="brand">OurWorks</RouterLink>
    <nav class="site-nav">
      <RouterLink to="/works">Browse</RouterLink>
      <template v-if="auth.user">
        <RouterLink to="/my-works">My works</RouterLink>
        <RouterLink v-if="canModerate()" to="/moderation">Moderation</RouterLink>
        <RouterLink to="/account">Account</RouterLink>
        <RouterLink to="/works/new" class="button nav-button">Write</RouterLink>
        <button type="button" class="link-button" :disabled="signOut.state.busy" @click="signOut.run()">Log out</button>
      </template>
      <template v-else>
        <RouterLink to="/login">Log in</RouterLink>
        <RouterLink to="/register" class="button nav-button">Join</RouterLink>
      </template>
    </nav>
  </header>

  <main :class="{ narrow: route.meta.narrow, 'reader-main': route.meta.reader }">
    <div v-if="flash.message" class="alert flash" :class="flash.kind === 'error' ? 'alert-error' : 'alert-success'" role="status">
      {{ flash.message }}
      <button type="button" class="chip-remove" aria-label="Dismiss" @click="flash.message = null">×</button>
    </div>
    <div v-if="auth.user?.suspension" class="alert alert-error" role="status">
      Your account is suspended {{ auth.user.suspension.until ? `until ${formatDate(auth.user.suspension.until)}` : 'until a moderator lifts it' }}:
      {{ auth.user.suspension.reason }}. You can still read and delete your works, but not post or edit.
      <RouterLink to="/appeals">Appeal this decision</RouterLink>
    </div>
    <FormStatus :state="signOut.state" />
    <RouterView />
  </main>

  <footer v-if="!route.meta.reader" class="site-footer">
    <RouterLink to="/rules">Content rules</RouterLink>
    <RouterLink to="/terms">Terms of Service</RouterLink>
    <RouterLink to="/privacy">Privacy</RouterLink>
    <RouterLink to="/legal-notice">Legal notice &amp; contact</RouterLink>
  </footer>
</template>
