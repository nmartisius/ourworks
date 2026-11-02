import { api } from './api'

// The backend's limits for chapter images (ChapterImageService), checked here so a
// bad file is refused when it is added rather than after the work has been saved.
const TYPES = ['image/jpeg', 'image/png', 'image/webp']
const MAX_BYTES = 8192 * 1024
const MIN_DIMENSION = 16
const MAX_DIMENSION = 3000

async function check(file) {
  if (!TYPES.includes(file.type)) throw new Error('Images must be JPG, PNG or WebP.')
  if (file.size > MAX_BYTES) throw new Error('Images can be up to 8 MB.')

  let bitmap
  try {
    bitmap = await createImageBitmap(file)
  } catch {
    throw new Error(`"${file.name}" could not be read as an image.`)
  }
  const { width, height } = bitmap
  bitmap.close()
  if (Math.min(width, height) < MIN_DIMENSION || Math.max(width, height) > MAX_DIMENSION) {
    throw new Error(`Images must be between ${MIN_DIMENSION} and ${MAX_DIMENSION} pixels on each side.`)
  }
}

const escapeRegExp = (text) => text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

// Images added to a chapter before its work exists. Each is kept in the browser under a
// blob: URL, which goes into the Markdown like an uploaded one, until upload() swaps in the real URL.
export function useStagedImages() {
  const files = new Map()

  async function stage(file) {
    await check(file)
    const url = URL.createObjectURL(file)
    files.set(url, file)
    return url
  }

  // Upload the staged images still used in texts (an object of Markdown strings) to the work.
  // Returns the texts with real URLs, and the names of any images that failed and were left out.
  async function upload(workId, texts) {
    const result = { ...texts }
    const failed = []

    for (const [blobUrl, file] of files) {
      if (!Object.values(result).some((text) => text?.includes(blobUrl))) continue

      let url = null
      try {
        const form = new FormData()
        form.append('image', file)
        url = (await api.post(`/works/${workId}/images`, form)).data.url
      } catch {
        failed.push(file.name)
      }

      const image = new RegExp(`!\\[[^\\]]*\\]\\(${escapeRegExp(blobUrl)}\\)\\n*`, 'g')
      for (const key of Object.keys(result)) {
        result[key] = url ? result[key]?.replaceAll(blobUrl, url) : result[key]?.replace(image, '')
      }
    }

    return { texts: result, failed }
  }

  function release() {
    files.forEach((_, url) => URL.revokeObjectURL(url))
    files.clear()
  }

  return { stage, upload, release }
}
