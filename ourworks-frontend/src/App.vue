<script setup>
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { auth, canModerate, logout } from './auth'
import { loadPublicConfig } from './config'
import { formatDate } from './format'
import { flash } from './flash'
import { theme, toggleTheme } from './theme'
import { useAction } from './useAction'
import DiscordCallout from './components/DiscordCallout.vue'
import FormStatus from './components/FormStatus.vue'

const route = useRoute()
const router = useRouter()

const discordInviteUrl = ref(null)
loadPublicConfig().then((config) => (discordInviteUrl.value = config.discord_invite_url)).catch(() => {})

const switchTheme = useAction(toggleTheme)
const isDark = () => theme.active === 'dark'

const signOut = useAction(async () => {
  await logout()
  router.push('/login')
})
</script>

<template>
  <header class="site-header">
    <RouterLink to="/" class="brand">OurWorks</RouterLink>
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
      <button
        type="button"
        class="theme-toggle"
        :aria-label="isDark() ? 'Switch to light theme' : 'Switch to dark theme'"
        :title="isDark() ? 'Light theme' : 'Dark theme'"
        @click="switchTheme.run()"
      >
        <svg v-if="isDark()" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true">
          <circle cx="12" cy="12" r="4" />
          <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" />
        </svg>
        <svg v-else viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z" />
        </svg>
      </button>
    </nav>
  </header>

  <main :class="{ narrow: route.meta.narrow, wide: route.meta.wide, 'reader-main': route.meta.reader }">
    <DiscordCallout v-if="!route.meta.reader" />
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
    <FormStatus :state="switchTheme.state" />
    <RouterView />
  </main>

  <footer v-if="!route.meta.reader" class="site-footer">
    <RouterLink to="/rules">Content rules</RouterLink>
    <RouterLink to="/terms">Terms of Service</RouterLink>
    <RouterLink to="/privacy">Privacy</RouterLink>
    <RouterLink to="/legal-notice">Legal notice &amp; contact</RouterLink>
    <a v-if="discordInviteUrl" :href="discordInviteUrl" target="_blank" rel="noopener noreferrer">Discord</a>
  </footer>
</template>
