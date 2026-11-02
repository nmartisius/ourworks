<script setup>
import { auth } from '../auth'
import { chooseTheme, theme, THEMES } from '../theme'
import { useAction } from '../useAction'
import FormStatus from './FormStatus.vue'

// Each preview is drawn with its own theme's colours by setting data-theme on it.
const options = [{ id: null, name: 'Match my device', description: 'Light or dark, following your system setting.' }, ...THEMES]

const choose = useAction(chooseTheme)
</script>

<template>
  <fieldset class="theme-picker" :disabled="choose.state.busy">
    <legend class="visually-hidden">Theme</legend>
    <label v-for="option in options" :key="option.id ?? 'device'" class="theme-option" :class="{ selected: theme.chosen === option.id }">
      <input type="radio" name="theme" :checked="theme.chosen === option.id" @change="choose.run(option.id)" />
      <span class="theme-preview" :class="{ split: !option.id }">
        <span v-for="id in option.id ? [option.id] : ['light', 'dark']" :key="id" :data-theme="id" class="theme-preview-page">
          <span class="theme-preview-title" />
          <span class="theme-preview-line" />
          <span class="theme-preview-line short" />
          <span class="theme-preview-button" />
        </span>
      </span>
      <span class="theme-option-name">{{ option.name }}</span>
      <span class="theme-option-description">{{ option.description }}</span>
    </label>
  </fieldset>
  <p class="muted">{{ auth.user ? 'Saved to your account, so it follows you to other devices.' : 'Remembered in this browser.' }}</p>
  <FormStatus :state="choose.state" />
</template>
