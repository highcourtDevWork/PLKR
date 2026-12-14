/// <reference types="vitest/config" />
import tailwindcss from '@tailwindcss/vite'
import react from '@vitejs/plugin-react'
import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vite'
import { viteStaticCopy } from 'vite-plugin-static-copy'

// Laravel API during development. Proxying keeps the SPA and API same-origin (see docs/architecture.md AD-1).
const apiTarget = process.env.VITE_API_PROXY_TARGET ?? 'http://localhost:8000'

// Python runs in the browser with Pyodide. Its runtime files are served from /pyodide/ by this app (no CDN)
// and downloaded only when the user first runs Python code.
const pyodideFiles = ['pyodide.mjs', 'pyodide.asm.mjs', 'pyodide.asm.wasm', 'python_stdlib.zip', 'pyodide-lock.json']

export default defineConfig({
  plugins: [
    react(),
    tailwindcss(),
    viteStaticCopy({
      targets: pyodideFiles.map((file) => ({ src: `node_modules/pyodide/${file}`, dest: 'pyodide', rename: { stripBase: true } })),
    }),
  ],
  optimizeDeps: { exclude: ['pyodide'] },
  worker: { format: 'es' },
  resolve: {
    alias: { '@': fileURLToPath(new URL('./src', import.meta.url)) },
  },
  server: {
    port: 5173,
    strictPort: true,
    proxy: {
      '/api': { target: apiTarget },
      '/sanctum': { target: apiTarget },
    },
  },
  test: {
    environment: 'jsdom',
    setupFiles: ['./src/test/setup.ts'],
    css: false,
  },
})
