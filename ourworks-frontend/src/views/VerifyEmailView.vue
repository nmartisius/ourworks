<script setup>
import { onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'
import { setUser } from '../auth'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'

const route = useRoute()

// The emailed link carries id, hash and the signature; the API route is signed, so forward them as-is.
const verify = useAction(async () => {
  const { id, hash, ...signature } = route.query
  const query = new URLSearchParams(signature).toString()
  setUser((await api.post(`/auth/email/verify/${id}/${hash}?${query}`)).data)
  verify.state.success = 'Your email is verified.'
})

onMounted(() => verify.run())
</script>

<template>
  <section>
    <h2>Verify email</h2>
    <p v-if="verify.state.busy">Verifying…</p>
    <FormStatus :state="verify.state" />
    <p><RouterLink to="/account">Go to your account</RouterLink></p>
  </section>
</template>
