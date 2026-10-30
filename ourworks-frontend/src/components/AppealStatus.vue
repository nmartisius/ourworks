<script setup>
import { formatDate } from '../format'

defineProps({
  appeal: { type: Object, required: true },
})

const LABELS = { open: 'Waiting for a moderator', granted: 'Granted', upheld: 'Decision upheld' }
</script>

<template>
  <div class="appeal-status">
    <p>
      <strong>Your appeal:</strong> {{ LABELS[appeal.status] }}
      <span class="muted">· sent {{ formatDate(appeal.created_at) }}</span>
    </p>
    <blockquote class="report-details">{{ appeal.message }}</blockquote>
    <p v-if="appeal.decision_note"><strong>Moderator's reason:</strong> {{ appeal.decision_note }}</p>
  </div>
</template>
