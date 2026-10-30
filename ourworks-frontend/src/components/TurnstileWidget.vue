<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'

// Cloudflare's bot check. Emits a token once passed; tokens are single-use,
// so call reset() after a failed submit.
const props = defineProps({
  siteKey: { type: String, required: true },
})
const emit = defineEmits(['token'])

const container = ref(null)
let widgetId = null

let scriptPromise
function loadScript() {
  scriptPromise ??= new Promise((resolve, reject) => {
    const script = document.createElement('script')
    script.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
    script.async = true
    script.onload = resolve
    script.onerror = reject
    document.head.append(script)
  })
  return scriptPromise
}

onMounted(async () => {
  await loadScript()
  widgetId = window.turnstile.render(container.value, {
    sitekey: props.siteKey,
    callback: (token) => emit('token', token),
    'expired-callback': () => emit('token', null),
    'error-callback': () => emit('token', null),
  })
})

onBeforeUnmount(() => widgetId !== null && window.turnstile?.remove(widgetId))

function reset() {
  if (widgetId !== null) window.turnstile.reset(widgetId)
  emit('token', null)
}

defineExpose({ reset })
</script>

<template>
  <div ref="container" class="turnstile" />
</template>
