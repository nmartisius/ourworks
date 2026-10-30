import { reactive } from 'vue'

// A one-off message that survives navigation, e.g. "Published!" after leaving the editor.
export const flash = reactive({ message: null, kind: 'success' })

let timer

export function showFlash(message, kind = 'success') {
  flash.message = message
  flash.kind = kind
  clearTimeout(timer)
  timer = setTimeout(() => (flash.message = null), 6000)
}
