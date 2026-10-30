// Thin fetch wrapper for the Laravel API, using Sanctum's cookie-based SPA auth.

export class ApiError extends Error {
  constructor(status, data) {
    super(data?.message || `Request failed with status ${status}`)
    this.status = status
    this.errors = data?.errors ?? {}
  }
}

function readCookie(name) {
  const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`))
  return match ? decodeURIComponent(match[1]) : null
}

async function fetchCsrfCookie() {
  await fetch('/sanctum/csrf-cookie', { credentials: 'include' })
}

export async function request(method, path, body, { retried = false } = {}) {
  if (method !== 'GET' && !readCookie('XSRF-TOKEN')) {
    await fetchCsrfCookie()
  }

  const headers = { Accept: 'application/json' }
  const xsrf = readCookie('XSRF-TOKEN')
  if (xsrf) headers['X-XSRF-TOKEN'] = xsrf

  let payload
  if (body instanceof FormData) {
    payload = body
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }

  const response = await fetch(`/api/v1${path}`, { method, headers, body: payload, credentials: 'include' })

  // 419 = CSRF token mismatch (e.g. the session expired). Refresh it and retry once.
  if (response.status === 419 && !retried) {
    await fetchCsrfCookie()
    return request(method, path, body, { retried: true })
  }

  const data = response.status === 204 ? null : await response.json().catch(() => null)

  if (!response.ok) {
    throw new ApiError(response.status, data)
  }

  return data
}

export const api = {
  get: (path) => request('GET', path),
  post: (path, body) => request('POST', path, body),
  put: (path, body) => request('PUT', path, body),
  delete: (path, body) => request('DELETE', path, body),
}
