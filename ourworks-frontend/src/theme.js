import { reactive, watch } from 'vue'
import { api } from './api'
import { auth, setUser } from './auth'

// The site's colour themes. Each id needs a matching [data-theme] block in style.css
// and a case in the backend's App\Theme enum. `scheme` says which way the header toggle flips.
export const THEMES = [
  { id: 'light', name: 'Light', description: 'Cream paper and dark ink.', scheme: 'light' },
  { id: 'dark', name: 'Dark', description: 'Lamplight on old leather.', scheme: 'dark' },
]

// The chosen theme lives on the account when signed in, and in this browser otherwise.
// It is mirrored to localStorage either way so index.html can apply it before the first paint.
// null means "follow the device's light or dark setting".
const STORAGE_KEY = 'ourworks.theme'
const darkQuery = window.matchMedia('(prefers-color-scheme: dark)')

function readStored() {
  try {
    const id = localStorage.getItem(STORAGE_KEY)
    return THEMES.some((item) => item.id === id) ? id : null
  } catch {
    return null
  }
}

function store(id) {
  try {
    if (id) localStorage.setItem(STORAGE_KEY, id)
    else localStorage.removeItem(STORAGE_KEY)
  } catch {
    // Storage may be unavailable (private mode); the choice then lasts for this visit only.
  }
}

export const theme = reactive({
  chosen: readStored(),
  deviceDark: darkQuery.matches,
  get active() {
    return this.chosen ?? (this.deviceDark ? 'dark' : 'light')
  },
})

darkQuery.addEventListener('change', (event) => (theme.deviceDark = event.matches))
watch(() => theme.active, (id) => (document.documentElement.dataset.theme = id), { immediate: true })

// Signing in switches to the account's theme; signing out keeps whatever was showing.
watch(
  () => auth.user,
  (user) => {
    if (!user) return
    theme.chosen = user.theme
    store(user.theme)
  },
)

export async function chooseTheme(id) {
  const previous = theme.chosen
  theme.chosen = id
  store(id)
  if (!auth.user) return

  try {
    setUser((await api.put('/user/preferences', { theme: id })).data)
  } catch (error) {
    theme.chosen = previous
    store(previous)
    throw error
  }
}

// Flip between a light and a dark theme, for the header button.
export function toggleTheme() {
  const scheme = THEMES.find((item) => item.id === theme.active).scheme
  return chooseTheme(THEMES.find((item) => item.scheme !== scheme).id)
}
