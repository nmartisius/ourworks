import { reactive, watch } from 'vue'

// How the reader likes chapters displayed, remembered in this browser only.
const STORAGE_KEY = 'ourworks.reader'
const DEFAULTS = { fontSize: 19, font: 'serif', width: 'normal', theme: 'auto' }

function read() {
  try {
    return { ...DEFAULTS, ...JSON.parse(localStorage.getItem(STORAGE_KEY) ?? '{}') }
  } catch {
    return { ...DEFAULTS }
  }
}

export const readerSettings = reactive(read())

watch(readerSettings, (settings) => {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(settings))
  } catch {
    // Storage may be unavailable (private mode); settings then last for this visit only.
  }
})

export function resetReaderSettings() {
  Object.assign(readerSettings, DEFAULTS)
}
