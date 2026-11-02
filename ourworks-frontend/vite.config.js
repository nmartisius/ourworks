import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

const backend = process.env.BACKEND_URL ?? 'http://localhost:8000'

// The backend expects the SPA at localhost:3000 (FRONTEND_URL / SANCTUM_STATEFUL_DOMAINS).
// Proxying keeps API calls same-origin, so Sanctum's session and XSRF cookies just work.
export default defineConfig({
  plugins: [vue()],
  server: {
    port: 3000,
    strictPort: true,
    proxy: {
      '/api': backend,
      '/sanctum': backend,
      '/robots.txt': backend,
      '/sitemap.xml': backend,
    },
  },
})
