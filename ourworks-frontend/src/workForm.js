import { OPEN_CATEGORIES } from './tags'

// The editor keeps tags split by category; the API takes one {category, name} list.

export function emptyWorkForm(pseudonymId = null) {
  return {
    pseudonym_id: pseudonymId,
    title: '',
    summary: '',
    language: 'en',
    expected_chapters: '',
    rating: '',
    warnings: [],
    ...Object.fromEntries(OPEN_CATEGORIES.map((category) => [category, []])),
  }
}

export function workToForm(work) {
  const names = (category) => work.tags.filter((tag) => tag.category === category).map((tag) => tag.name)

  return {
    pseudonym_id: work.pseudonym.id,
    title: work.title,
    summary: work.summary ?? '',
    language: work.language,
    expected_chapters: work.expected_chapters ?? '',
    rating: names('rating')[0] ?? '',
    warnings: names('warning'),
    ...Object.fromEntries(OPEN_CATEGORIES.map((category) => [category, names(category)])),
  }
}

export function workPayload(form) {
  return {
    pseudonym_id: form.pseudonym_id,
    title: form.title,
    summary: form.summary || null,
    language: form.language || 'en',
    expected_chapters: form.expected_chapters === '' || form.expected_chapters === null ? null : Number(form.expected_chapters),
    tags: [
      ...(form.rating ? [{ category: 'rating', name: form.rating }] : []),
      ...form.warnings.map((name) => ({ category: 'warning', name })),
      ...OPEN_CATEGORIES.flatMap((category) => form[category].map((name) => ({ category, name }))),
    ],
  }
}

export function emptyChapterForm() {
  return { title: '', notes: '', body: '', end_notes: '' }
}

export function chapterToForm(chapter) {
  return {
    title: chapter.title ?? '',
    notes: chapter.notes ?? '',
    body: chapter.body ?? '',
    end_notes: chapter.end_notes ?? '',
  }
}

export function chapterPayload(form) {
  return {
    title: form.title || null,
    notes: form.notes || null,
    body: form.body,
    end_notes: form.end_notes || null,
  }
}
