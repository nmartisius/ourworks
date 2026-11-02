<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import { api } from '../api'

// A textarea with formatting buttons and a preview rendered by the server, exactly as readers will see it.
const props = defineProps({
  modelValue: { type: String, default: '' },
  rows: { type: Number, default: 8 },
  maxlength: { type: Number, default: undefined },
  placeholder: { type: String, default: '' },
  inputId: { type: String, default: undefined },
  large: { type: Boolean, default: false },
  // Images are shown in chapters only. uploadImage(file) resolves to the URL to put in the
  // Markdown; without it the image button explains why it is unavailable.
  allowImages: { type: Boolean, default: false },
  uploadImage: { type: Function, default: null },
})
const emit = defineEmits(['update:modelValue'])

const textarea = ref(null)
const fileInput = ref(null)
const tab = ref('write')
const preview = ref({ html: '', busy: false, error: null })
const uploads = ref(0)
const imageError = ref(null)

const wordCount = computed(() => (props.modelValue.match(/\S+/g) ?? []).length)
const nearLimit = computed(() => props.maxlength && props.modelValue.length > props.maxlength * 0.9)
const canUploadImages = computed(() => props.allowImages && Boolean(props.uploadImage))

function update(value, selectStart, selectEnd = selectStart) {
  emit('update:modelValue', value)
  nextTick(() => {
    textarea.value.focus()
    textarea.value.setSelectionRange(selectStart, selectEnd)
  })
}

// Wrap the selection in markers, e.g. **bold**, keeping the wrapped text selected.
function wrap(before, after, placeholder) {
  const { selectionStart: start, selectionEnd: end, value } = textarea.value
  const selected = value.slice(start, end) || placeholder
  update(value.slice(0, start) + before + selected + after + value.slice(end), start + before.length, start + before.length + selected.length)
}

// The whole lines the selection (or just the cursor) touches.
function selectedLines() {
  const { selectionStart, selectionEnd, value } = textarea.value
  const start = value.lastIndexOf('\n', selectionStart - 1) + 1
  const nextBreak = value.indexOf('\n', selectionEnd)
  const end = nextBreak === -1 ? value.length : nextBreak
  return { value, start, end, lines: value.slice(start, end).split('\n') }
}

// Rewrite every line the selection touches. transform(line, index) returns the new line.
function transformLines(transform) {
  const { value, start, end, lines } = selectedLines()
  const block = lines.map(transform).join('\n')
  update(value.slice(0, start) + block + value.slice(end), start, start + block.length)
}

const HEADING = /^#{1,6}\s+/

function setHeading(level) {
  transformLines((line) => (level ? '#'.repeat(level) + ' ' : '') + line.replace(HEADING, ''))
}

// Quotes and lists toggle: applied to every line, or removed if every line already has them.
function toggleLinePrefix(pattern, prefixFor) {
  const allHave = selectedLines().lines.every((line) => pattern.test(line))
  transformLines((line, index) => (allHave ? line.replace(pattern, '') : prefixFor(index) + line.replace(pattern, '')))
}

function insertBlock(text, selectFrom = text.length, selectTo = selectFrom) {
  const { selectionStart, selectionEnd, value } = textarea.value
  const before = value.slice(0, selectionStart)
  const lead = before === '' || before.endsWith('\n\n') ? '' : before.endsWith('\n') ? '\n' : '\n\n'
  const inserted = lead + text + '\n\n'
  const at = selectionStart + lead.length
  update(before + inserted + value.slice(selectionEnd), at + selectFrom, at + selectTo)
}

const tools = computed(() => [
  [
    { label: 'B', title: 'Bold (Ctrl+B)', class: 'tool-bold', key: 'b', run: () => wrap('**', '**', 'bold text') },
    { label: 'I', title: 'Italic (Ctrl+I)', class: 'tool-italic', key: 'i', run: () => wrap('*', '*', 'italic text') },
    { label: 'S', title: 'Strikethrough', class: 'tool-strike', run: () => wrap('~~', '~~', 'struck text') },
  ],
  [
    { label: '“ ”', title: 'Quote', run: () => toggleLinePrefix(/^>\s?/, () => '> ') },
    { label: '•', title: 'Bulleted list', run: () => toggleLinePrefix(/^[-*]\s+/, () => '- ') },
    { label: '1.', title: 'Numbered list', run: () => toggleLinePrefix(/^\d+\.\s+/, (index) => `${index + 1}. `) },
  ],
  [
    { label: 'Link', title: 'Link (Ctrl+K)', key: 'k', run: () => wrap('[', '](https://)', 'link text') },
    ...(props.allowImages
      ? [{
          label: uploads.value ? 'Uploading…' : 'Image',
          title: canUploadImages.value ? 'Insert an image (or paste / drop one into the text)' : 'Save the work as a draft first to add images',
          disabled: !canUploadImages.value || uploads.value > 0,
          run: () => fileInput.value.click(),
        }]
      : []),
    { label: '⁂', title: 'Scene break', run: () => insertBlock('* * *') },
  ],
])

function onKeydown(event) {
  if (!(event.ctrlKey || event.metaKey)) return
  const tool = tools.value.flat().find((candidate) => candidate.key === event.key.toLowerCase())
  if (tool) {
    event.preventDefault()
    tool.run()
  }
}

async function uploadImage(file) {
  if (!canUploadImages.value || !file.type.startsWith('image/')) return

  imageError.value = null
  uploads.value++
  try {
    const url = await props.uploadImage(file)
    const description = file.name.replace(/\.[^.]+$/, '').replace(/[[\]]/g, '') || 'image'
    // The description is selected afterwards, so the author can type a better one straight away.
    insertBlock(`![${description}](${url})`, 2, 2 + description.length)
  } catch (error) {
    imageError.value = error.errors?.image?.[0] ?? error.message
  } finally {
    uploads.value--
  }
}

function onFilesChosen(event) {
  ;[...event.target.files].forEach(uploadImage)
  event.target.value = ''
}

function imageFiles(list) {
  return [...(list ?? [])].filter((file) => file.type.startsWith('image/'))
}

function onPaste(event) {
  const files = imageFiles(event.clipboardData?.files)
  if (canUploadImages.value && files.length) {
    event.preventDefault()
    files.forEach(uploadImage)
  }
}

function onDrop(event) {
  const files = imageFiles(event.dataTransfer?.files)
  if (canUploadImages.value && files.length) {
    event.preventDefault()
    files.forEach(uploadImage)
  }
}

async function loadPreview() {
  preview.value = { html: preview.value.html, busy: true, error: null }
  try {
    const { html } = (await api.post('/markdown/preview', { markdown: props.modelValue, images: props.allowImages })).data
    preview.value = { html: props.allowImages ? showLocalImages(html) : html, busy: false, error: null }
  } catch (error) {
    preview.value = { html: '', busy: false, error: error.message }
  }
}

// Images not uploaded yet (see stagedImages.js) live at blob: URLs, which the server renders
// as links rather than images. Show them as the images they will become.
function showLocalImages(html) {
  if (!html.includes('href="blob:')) return html

  const doc = new DOMParser().parseFromString(html, 'text/html')
  for (const link of doc.querySelectorAll('a[href^="blob:"]')) {
    const image = doc.createElement('img')
    image.src = link.getAttribute('href')
    image.alt = link.textContent
    link.replaceWith(image)
  }
  return doc.body.innerHTML
}

watch(tab, (current) => current === 'preview' && loadPreview())
</script>

<template>
  <div class="md-editor" :class="{ large }">
    <div class="md-toolbar">
      <div class="md-tabs" role="tablist">
        <button type="button" role="tab" :aria-selected="tab === 'write'" :class="{ active: tab === 'write' }" @click="tab = 'write'">
          Write
        </button>
        <button type="button" role="tab" :aria-selected="tab === 'preview'" :class="{ active: tab === 'preview' }" @click="tab = 'preview'">
          Preview
        </button>
      </div>

      <div v-show="tab === 'write'" class="md-tools" role="toolbar" aria-label="Formatting">
        <select class="md-style" aria-label="Text style" value="" @change="setHeading(Number($event.target.value)); $event.target.value = ''">
          <option value="" disabled>Style</option>
          <option value="0">Normal text</option>
          <option value="1">Heading</option>
          <option value="2">Subheading</option>
          <option value="3">Small heading</option>
        </select>
        <div v-for="(group, index) in tools" :key="index" class="md-tool-group">
          <button
            v-for="tool in group"
            :key="tool.title"
            type="button"
            :title="tool.title"
            :aria-label="tool.title"
            :class="tool.class"
            :disabled="tool.disabled"
            @click="tool.run"
          >
            {{ tool.label }}
          </button>
        </div>
      </div>
    </div>

    <textarea
      v-show="tab === 'write'"
      :id="inputId"
      ref="textarea"
      :value="modelValue"
      :rows="rows"
      :placeholder="placeholder"
      :maxlength="maxlength"
      @input="emit('update:modelValue', $event.target.value)"
      @keydown="onKeydown"
      @paste="onPaste"
      @dragover.prevent
      @drop="onDrop"
    />
    <input v-if="allowImages" ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" multiple hidden @change="onFilesChosen" />

    <div v-if="tab === 'preview'" class="md-preview prose" :style="{ minHeight: `${rows * 1.6}em` }">
      <p v-if="preview.busy && !preview.html" class="muted">Rendering…</p>
      <p v-else-if="preview.error" class="field-error">{{ preview.error }}</p>
      <p v-else-if="!preview.html" class="muted">Nothing to preview yet.</p>
      <div v-else v-html="preview.html" />
    </div>

    <div class="md-footer muted">
      <span>Markdown · {{ wordCount }} {{ wordCount === 1 ? 'word' : 'words' }}</span>
      <span v-if="imageError" class="field-error">{{ imageError }}</span>
      <span v-if="nearLimit" :class="{ 'field-error': modelValue.length >= maxlength }">
        {{ modelValue.length.toLocaleString() }} / {{ maxlength.toLocaleString() }} characters
      </span>
    </div>
  </div>
</template>
