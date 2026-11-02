import { api } from './api'

// Public site settings from the backend (bot check key, Discord invite), fetched once.
let configPromise

export function loadPublicConfig() {
  configPromise ??= api
    .get('/config')
    .then((response) => response.data)
    .catch((error) => {
      configPromise = undefined
      throw error
    })
  return configPromise
}
