import { ref, toValue, watch } from 'vue'
import { api } from './api'

export const NO_WARNINGS = 'No Warnings Apply'
export const OPEN_CATEGORIES = ['fandom', 'pairing', 'character', 'freeform']

// The categories, their rules and preset tags rarely change, so fetch them once.
let categoriesPromise

export function loadCategories() {
  categoriesPromise ??= api
    .get('/tags/categories')
    .then((response) => response.data)
    .catch((error) => {
      categoriesPromise = undefined
      throw error
    })
  return categoriesPromise
}

const tagCache = new Map()

export function rememberTag(tag) {
  tagCache.set(tag.id, tag)
}

export async function getTag(id) {
  id = Number(id)
  if (!tagCache.has(id)) tagCache.set(id, (await api.get(`/tags/${id}`)).data)
  return tagCache.get(id)
}

// Group a work's tags by category, in the categories' display order, skipping empty groups.
export function groupTags(tags, categories) {
  return categories
    .map((category) => ({ ...category, tags: tags.filter((tag) => tag.category === category.category) }))
    .filter((group) => group.tags.length)
}

const RATING_CLASSES = {
  'General Audiences': 'rating-general',
  'Teen and Up': 'rating-teen',
  Mature: 'rating-mature',
  Explicit: 'rating-explicit',
}

export const ratingClass = (name) => RATING_CLASSES[name] ?? 'rating-unrated'

// Debounced suggestions for what's being typed into a tag field.
export function useTagSuggestions(category) {
  const query = ref('')
  const suggestions = ref([])
  let timer
  let latest = 0

  watch([query, () => toValue(category)], ([text, currentCategory]) => {
    clearTimeout(timer)
    const term = text.trim()
    if (!term) {
      suggestions.value = []
      return
    }

    timer = setTimeout(async () => {
      const request = ++latest
      try {
        const params = new URLSearchParams({ category: currentCategory, q: term })
        const results = (await api.get(`/tags/suggestions?${params}`)).data
        if (request === latest) suggestions.value = results
      } catch {
        if (request === latest) suggestions.value = []
      }
    }, 200)
  })

  return { query, suggestions }
}
