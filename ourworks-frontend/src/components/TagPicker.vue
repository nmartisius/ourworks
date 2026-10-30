<script setup>
import { ref } from 'vue'
import { useTagSuggestions } from '../tags'

// Picks a tag to filter by. Arrow keys choose a suggestion; Enter without one
// submits the typed text, so tags that aren't suggested can be used too.
const props = defineProps({
  category: { type: String, required: true },
  placeholder: { type: String, default: 'Type a tag, press Enter…' },
})
// "submit" gets the typed text and a function that clears the field once it's been used.
const emit = defineEmits(['select', 'submit'])

const open = ref(false)
const highlighted = ref(-1)
const { query, suggestions } = useTagSuggestions(() => props.category)

function clear() {
  query.value = ''
  highlighted.value = -1
}

function select(tag) {
  emit('select', tag)
  clear()
}

function onKeydown(event) {
  const count = suggestions.value.length

  if (event.key === 'ArrowDown' && count) {
    event.preventDefault()
    open.value = true
    highlighted.value = (highlighted.value + 1) % count
  } else if (event.key === 'ArrowUp' && count) {
    event.preventDefault()
    highlighted.value = highlighted.value <= 0 ? count - 1 : highlighted.value - 1
  } else if (event.key === 'Enter') {
    event.preventDefault()
    if (open.value && highlighted.value >= 0 && count) {
      select(suggestions.value[highlighted.value])
    } else if (query.value.trim()) {
      emit('submit', query.value.trim(), clear)
    }
  } else if (event.key === 'Escape') {
    open.value = false
  }
}
</script>

<template>
  <div class="tag-input tag-picker">
    <input
      v-model="query"
      :placeholder="placeholder"
      autocomplete="off"
      role="combobox"
      :aria-expanded="open && suggestions.length > 0"
      @input="highlighted = -1"
      @keydown="onKeydown"
      @focus="open = true"
      @blur="open = false"
    />
    <ul v-if="open && suggestions.length" class="suggestions" role="listbox">
      <li
        v-for="(tag, index) in suggestions"
        :key="tag.id"
        role="option"
        :aria-selected="index === highlighted"
        :class="{ active: index === highlighted }"
        @mousedown.prevent="select(tag)"
      >
        <span>{{ tag.name }}</span>
        <span class="muted">{{ tag.work_count }}</span>
      </li>
    </ul>
  </div>
</template>
