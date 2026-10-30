<script setup>
import { computed, onMounted, ref } from 'vue'
import { auth } from '../auth'
import { loadCategories, NO_WARNINGS, OPEN_CATEGORIES, ratingClass } from '../tags'
import FieldError from './FieldError.vue'
import MarkdownEditor from './MarkdownEditor.vue'
import TagInput from './TagInput.vue'

// The fields describing a work. The form object comes from workForm.js.
const form = defineModel({ type: Object, required: true })
defineProps({
  errors: { type: Object, default: () => ({}) },
})

const categories = ref([])
onMounted(async () => (categories.value = await loadCategories()))

const presets = (category) => categories.value.find((c) => c.category === category)?.presets ?? []
const openCategories = computed(() => categories.value.filter((c) => OPEN_CATEGORIES.includes(c.category)))

const PLACEHOLDERS = {
  fandom: 'e.g. Original Work — press Enter after each',
  pairing: 'e.g. Ada/Grace for romantic, Ada & Grace for platonic',
  character: 'Who appears in it?',
  freeform: 'Tropes, themes, moods…',
}

// "No Warnings Apply" stands alone; picking any other warning clears it, and vice versa.
function toggleWarning(name) {
  const warnings = form.value.warnings
  if (warnings.includes(name)) {
    form.value.warnings = warnings.filter((warning) => warning !== name)
  } else if (name === NO_WARNINGS) {
    form.value.warnings = [NO_WARNINGS]
  } else {
    form.value.warnings = [...warnings.filter((warning) => warning !== NO_WARNINGS), name]
  }
}
</script>

<template>
  <div class="form-grid">
    <label v-if="auth.user.pseudonyms.length > 1">
      Posting as
      <select v-model="form.pseudonym_id">
        <option v-for="pseudonym in auth.user.pseudonyms" :key="pseudonym.id" :value="pseudonym.id">{{ pseudonym.name }}</option>
      </select>
      <FieldError :errors="errors" name="pseudonym_id" />
    </label>

    <label>
      Title
      <input v-model="form.title" type="text" maxlength="200" required class="input-title" />
      <FieldError :errors="errors" name="title" />
    </label>

    <fieldset class="choice-group">
      <legend>Rating</legend>
      <label v-for="tag in presets('rating')" :key="tag.id" class="choice" :class="[ratingClass(tag.name), { selected: form.rating === tag.name }]">
        <input v-model="form.rating" type="radio" name="rating" :value="tag.name" />
        {{ tag.name }}
      </label>
    </fieldset>

    <fieldset class="choice-group">
      <legend>Content warnings <span class="muted">— choose all that apply</span></legend>
      <label v-for="tag in presets('warning')" :key="tag.id" class="choice" :class="{ selected: form.warnings.includes(tag.name) }">
        <input type="checkbox" :checked="form.warnings.includes(tag.name)" @change="toggleWarning(tag.name)" />
        {{ tag.name }}
      </label>
    </fieldset>
    <FieldError :errors="errors" name="tags" />

    <label v-for="category in openCategories" :key="category.category" :for="`tags-${category.category}`">
      {{ category.label }}
      <TagInput
        v-model="form[category.category]"
        :category="category.category"
        :input-id="`tags-${category.category}`"
        :placeholder="PLACEHOLDERS[category.category]"
      />
    </label>

    <label for="work-summary">
      Summary
      <MarkdownEditor v-model="form.summary" input-id="work-summary" :rows="4" :maxlength="2500" placeholder="What is it about? Shown on the work's card." />
      <FieldError :errors="errors" name="summary" />
    </label>

    <div class="form-row">
      <label>
        Language
        <input v-model="form.language" type="text" maxlength="35" placeholder="en" />
        <FieldError :errors="errors" name="language" />
      </label>
      <label>
        Planned chapters
        <input v-model="form.expected_chapters" type="number" min="1" max="5000" placeholder="? (unknown)" />
        <FieldError :errors="errors" name="expected_chapters" />
      </label>
    </div>
  </div>
</template>
