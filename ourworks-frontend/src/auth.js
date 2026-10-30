import { reactive } from 'vue'
import { api } from './api'

export const auth = reactive({
  user: null,
  loaded: false,
})

export function setUser(user) {
  auth.user = user
  auth.loaded = true
}

export async function loadUser() {
  try {
    setUser((await api.get('/user')).data)
  } catch (error) {
    if (error.status !== 401) throw error
    setUser(null)
  }
}

export async function logout() {
  await api.post('/auth/logout')
  setUser(null)
}

export const canModerate = () => ['moderator', 'admin'].includes(auth.user?.role)
export const isAdmin = () => auth.user?.role === 'admin'
