import { reactive } from 'vue'

// Wraps an async call with busy/error/success state for a form.
export function useAction(fn) {
  const state = reactive({ busy: false, error: null, errors: {}, success: null })

  async function run(...args) {
    state.busy = true
    state.error = null
    state.errors = {}
    state.success = null

    try {
      return await fn(...args)
    } catch (error) {
      state.error = error.message
      state.errors = error.errors ?? {}
    } finally {
      state.busy = false
    }
  }

  return { state, run }
}
