<script setup>
import { ref } from 'vue'
import { loadPublicConfig } from '../config'

// "We have a Discord server" banner, shown when an invite link is configured
// and until the visitor dismisses it (remembered in this browser only).
const STORAGE_KEY = 'ourworks.discordDismissed'

function wasDismissed() {
  try {
    return localStorage.getItem(STORAGE_KEY) === '1'
  } catch {
    return false
  }
}

const inviteUrl = ref(null)
const dismissed = ref(wasDismissed())
if (!dismissed.value) {
  loadPublicConfig().then((config) => (inviteUrl.value = config.discord_invite_url)).catch(() => {})
}

function dismiss() {
  dismissed.value = true
  try {
    localStorage.setItem(STORAGE_KEY, '1')
  } catch {
    // Storage may be unavailable (private mode); the banner then stays hidden for this visit only.
  }
}
</script>

<template>
  <aside v-if="inviteUrl && !dismissed" class="discord-callout">
    <div class="discord-callout-text">
      <h2>We have a Discord server</h2>
      <p>Chat with other readers and writers, share what you're working on, and hear about new features first.</p>
    </div>
    <a :href="inviteUrl" class="button discord-button" target="_blank" rel="noopener noreferrer">Join the Discord</a>
    <button type="button" class="chip-remove" aria-label="Dismiss" @click="dismiss">×</button>
  </aside>
</template>
