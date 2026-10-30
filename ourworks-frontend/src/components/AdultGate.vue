<script setup>
import { useRoute } from 'vue-router'
import { api } from '../api'
import { auth, setUser } from '../auth'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

// Shown instead of a work rated Mature, Explicit or Not Rated: guests are
// asked to log in, members to confirm their age once.
const emit = defineEmits(['confirmed'])
const route = useRoute()

const confirmAge = useAction(async () => {
  setUser((await api.post('/user/adult-confirmation')).data)
  emit('confirmed')
})
</script>

<template>
  <section class="adult-gate">
    <h1>Adult content</h1>
    <template v-if="!auth.user">
      <p>This work is rated for adults, so it is only available to registered users.</p>
      <div class="adult-gate-actions">
        <RouterLink :to="{ path: '/login', query: { redirect: route.fullPath } }" class="button">Log in</RouterLink>
        <RouterLink to="/register" class="button secondary">Join</RouterLink>
      </div>
    </template>
    <template v-else>
      <p>This work is rated for adults. Please confirm that you are 18 or older. You'll only be asked once.</p>
      <div class="adult-gate-actions">
        <button type="button" :disabled="confirmAge.state.busy" @click="confirmAge.run()">I'm 18 or older</button>
        <RouterLink to="/works" class="button secondary">Back to browsing</RouterLink>
      </div>
      <FormStatus :state="confirmAge.state" />
    </template>
  </section>
</template>
