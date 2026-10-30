const numberFormat = new Intl.NumberFormat()

export const formatNumber = (value) => numberFormat.format(value ?? 0)

export const formatDate = (value) =>
  value ? new Date(value).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : '—'

export const plural = (count, word) => `${formatNumber(count)} ${word}${count === 1 ? '' : 's'}`

// "3/10" or "3/?" when the author hasn't said how many chapters there will be.
export const chapterProgress = (work) => `${work.chapter_count}/${work.expected_chapters ?? '?'}`
