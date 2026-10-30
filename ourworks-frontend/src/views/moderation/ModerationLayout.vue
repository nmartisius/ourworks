<script setup>
import { auth, isAdmin } from '../../auth'
</script>

<template>
  <div class="page-header">
    <h1>Moderation</h1>
  </div>
  <nav class="tabs" aria-label="Moderation sections">
    <RouterLink to="/moderation/reports">Reports</RouterLink>
    <RouterLink to="/moderation/appeals">Appeals</RouterLink>
    <RouterLink to="/moderation/pseudonyms">Pseudonyms</RouterLink>
    <RouterLink to="/moderation/tags">Tags</RouterLink>
    <RouterLink to="/moderation/log">Log</RouterLink>
    <RouterLink v-if="isAdmin()" to="/moderation/accounts">Accounts</RouterLink>
    <RouterLink v-if="isAdmin()" to="/moderation/evidence">Evidence</RouterLink>
  </nav>
  <div v-if="!auth.user.two_factor_enabled" class="alert alert-error">
    Staff accounts need two-factor authentication. <RouterLink to="/account">Turn it on on your account page</RouterLink> to use these tools.
  </div>
  <RouterView v-else />
</template>
