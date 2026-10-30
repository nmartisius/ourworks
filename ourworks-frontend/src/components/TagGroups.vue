<script setup>
import { computed, onMounted, ref } from 'vue'
import { groupTags, loadCategories, ratingClass } from '../tags'

// A work's tags grouped by category; each tag links to browsing works with that tag.
const props = defineProps({
  tags: { type: Array, required: true },
})

const categories = ref([])
onMounted(async () => (categories.value = await loadCategories()))

const groups = computed(() => groupTags(props.tags, categories.value))

function tagClass(tag) {
  if (tag.category === 'rating') return ['badge', ratingClass(tag.name)]
  if (tag.category === 'warning') return ['badge', 'badge-warning']
  return ['chip', 'chip-link']
}
</script>

<template>
  <dl class="tag-groups">
    <template v-for="group in groups" :key="group.category">
      <dt>{{ group.label }}</dt>
      <dd>
        <RouterLink v-for="tag in group.tags" :key="tag.id" :to="{ path: '/works', query: { tags: tag.id } }" :class="tagClass(tag)">
          {{ tag.name }}
        </RouterLink>
      </dd>
    </template>
  </dl>
</template>
