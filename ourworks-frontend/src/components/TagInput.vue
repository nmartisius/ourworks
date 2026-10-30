<script setup>
import { computed, ref } from 'vue'
import { useTagSuggestions } from '../tags'

// Free-text tag entry: type anything, press Enter or comma to add it, or pick a popular suggestion.
const props = defineProps({
  modelValue: { type: Array, required: true },
  category: { type: String, required: true },
  placeholder: { type: String, default: '' },
  inputId: { type: String, default: undefined },
})
const emit = defineEmits(['update:modelValue'])

const input = ref(null)
const open = ref(false)
const highlighted = ref(-1)
const { query, suggestions } = useTagSuggestions(() => props.category)

const has = (name) => props.modelValue.some((existing) => existing.toLowerCase() === name.toLowerCase())
const visibleSuggestions = computed(() => suggestions.value.filter((tag) => !has(tag.name)))

function add(name) {
  const clean = name.replace(/,/g, ' ').replace(/\s+/g, ' ').trim()
  if (clean && !has(clean)) emit('update:modelValue', [...props.modelValue, clean])
  query.value = ''
  highlighted.value = -1
}

function remove(index) {
  emit('update:modelValue', props.modelValue.filter((_, i) => i !== index))
}

function onInput(event) {
  const parts = event.target.value.split(',')
  parts.slice(0, -1).forEach(add)
  query.value = parts.at(-1)
  open.value = true
}

function onKeydown(event) {
  const count = visibleSuggestions.value.length

  if (event.key === 'ArrowDown' && count) {
    event.preventDefault()
    open.value = true
    highlighted.value = (highlighted.value + 1) % count
  } else if (event.key === 'ArrowUp' && count) {
    event.preventDefault()
    highlighted.value = highlighted.value <= 0 ? count - 1 : highlighted.value - 1
  } else if (event.key === 'Enter') {
    if (highlighted.value >= 0 && open.value && count) {
      event.preventDefault()
      add(visibleSuggestions.value[highlighted.value].name)
    } else if (query.value.trim()) {
      event.preventDefault()
      add(query.value)
    }
  } else if (event.key === 'Backspace' && !query.value && props.modelValue.length) {
    remove(props.modelValue.length - 1)
  } else if (event.key === 'Escape') {
    open.value = false
  }
}

// Leaving the field keeps what was typed, so a half-entered tag isn't silently lost.
function onBlur() {
  open.value = false
  if (query.value.trim()) add(query.value)
}
</script>

<template>
  <div class="tag-input" @click="input.focus()">
    <span v-for="(name, index) in modelValue" :key="name" class="chip">
      {{ name }}
      <button type="button" class="chip-remove" :aria-label="`Remove ${name}`" @click.stop="remove(index)">×</button>
    </span>
    <input
      :id="inputId"
      ref="input"
      :value="query"
      :placeholder="modelValue.length ? '' : placeholder"
      autocomplete="off"
      role="combobox"
      :aria-expanded="open && visibleSuggestions.length > 0"
      @input="onInput"
      @keydown="onKeydown"
      @focus="open = true"
      @blur="onBlur"
    />
    <ul v-if="open && visibleSuggestions.length" class="suggestions" role="listbox">
      <li
        v-for="(tag, index) in visibleSuggestions"
        :key="tag.id"
        role="option"
        :aria-selected="index === highlighted"
        :class="{ active: index === highlighted }"
        @mousedown.prevent="add(tag.name)"
      >
        <span>{{ tag.name }}</span>
        <span class="muted">{{ tag.work_count }}</span>
      </li>
    </ul>
  </div>
</template>
