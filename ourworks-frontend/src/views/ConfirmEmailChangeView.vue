<script setup>
import { onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api'
import { setUser } from '../auth'
import { useAction } from '../useAction'
import FormStatus from '../components/FormStatus.vue'

const route = useRoute()

// The link carries the account, the new address's hash and a signature; forward them as-is.
const confirm = useAction(async () => {
  const { id, hash, ...signature } = route.query
  const query = new URLSearchParams(signature).toString()
  setUser((await api.post(`/user/email/confirm/${id}/${hash}?${query}`)).data)
  confirm.state.success = 'Your email address has been changed.'
})

onMounted(() => confirm.run())
</script>

<template>
  <section>
    <h2>Confirm your new email address</h2>
    <p v-if="confirm.state.busy">Confirming…</p>
    <FormStatus :state="confirm.state" />
    <p><RouterLink to="/account">Go to your account</RouterLink></p>
  </section>
</template>
