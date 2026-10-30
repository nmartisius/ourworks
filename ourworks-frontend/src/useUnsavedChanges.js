import { onBeforeUnmount, onMounted } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'

// Ask before leaving a page with unsaved edits, whether by navigating in the app or closing the tab.
export function useUnsavedChanges(isDirty) {
  const onBeforeUnload = (event) => {
    if (isDirty()) {
      event.preventDefault()
      event.returnValue = ''
    }
  }

  onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))
  onBeforeRouteLeave(() => !isDirty() || confirm('You have unsaved changes. Leave without saving?'))
}

// A cheap way to tell whether a form differs from what was last saved.
export const snapshot = (value) => JSON.stringify(value)
