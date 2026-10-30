<script setup>
import { computed } from 'vue'
import { chapterProgress, formatDate, formatNumber } from '../format'
import { ratingClass } from '../tags'
import WorkCover from './WorkCover.vue'

const props = defineProps({
  work: { type: Object, required: true },
})

const MAX_TAGS = 10

const rating = computed(() => props.work.tags.find((tag) => tag.category === 'rating'))
const warnings = computed(() => props.work.tags.filter((tag) => tag.category === 'warning'))
const otherTags = computed(() => props.work.tags.filter((tag) => !['rating', 'warning'].includes(tag.category)))
</script>

<template>
  <article class="work-card">
    <RouterLink :to="`/works/${work.id}`" class="work-card-cover" tabindex="-1">
      <WorkCover :work="work" />
    </RouterLink>

    <div class="work-card-body">
      <header>
        <h3 class="work-card-title">
          <RouterLink :to="`/works/${work.id}`">{{ work.title }}</RouterLink>
        </h3>
        <p class="byline">
          by <RouterLink :to="{ path: '/works', query: { pseudonym: work.pseudonym.id } }">{{ work.pseudonym.name }}</RouterLink>
        </p>
      </header>

      <div class="badges">
        <span v-if="rating" class="badge" :class="ratingClass(rating.name)">{{ rating.name }}</span>
        <span v-for="warning in warnings" :key="warning.id" class="badge badge-warning">{{ warning.name }}</span>
        <span v-if="work.is_complete" class="badge badge-complete">Complete</span>
        <slot name="badges" />
      </div>

      <p v-if="otherTags.length" class="tag-line">
        <RouterLink v-for="tag in otherTags.slice(0, MAX_TAGS)" :key="tag.id" :to="{ path: '/works', query: { tags: tag.id } }" class="tag-link" :class="`tag-${tag.category}`">
          {{ tag.name }}
        </RouterLink>
        <span v-if="otherTags.length > MAX_TAGS" class="muted">+{{ otherTags.length - MAX_TAGS }} more</span>
      </p>

      <div v-if="work.summary_html" class="work-card-summary prose" v-html="work.summary_html" />

      <footer class="stats">
        <span>{{ formatNumber(work.word_count) }} words</span>
        <span>Chapters {{ chapterProgress(work) }}</span>
        <span>{{ work.language }}</span>
        <span v-if="work.content_updated_at">Updated {{ formatDate(work.content_updated_at) }}</span>
      </footer>

      <slot />
    </div>
  </article>
</template>
