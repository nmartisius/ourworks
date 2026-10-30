<script setup>
import { computed } from 'vue'

// A work's cover, or a typographic stand-in at the same 2:3 shape.
const props = defineProps({
  work: { type: Object, required: true },
  // Covers at the top of a page load straight away; those in lists wait until scrolled near.
  eager: { type: Boolean, default: false },
})

const hue = computed(() => (props.work.id * 47) % 360)
</script>

<template>
  <div class="cover">
    <img
      v-if="work.cover_url"
      :src="work.cover_url"
      :alt="`Cover of ${work.title}`"
      width="400"
      height="600"
      :loading="eager ? 'eager' : 'lazy'"
    />
    <div v-else class="cover-placeholder" :style="{ '--hue': hue }" aria-hidden="true">
      <span class="cover-placeholder-title">{{ work.title }}</span>
      <span class="cover-placeholder-author">{{ work.pseudonym.name }}</span>
    </div>
  </div>
</template>
