export default defineNuxtConfig({
  compatibilityDate: '2026-01-01',
  extends: ['../../layers/shared'],
  css: ['~/assets/main.css'],
  modules: ['@nuxt/eslint', '@nuxt/ui'],
  ssr: false,
  ui: { fonts: false, colorMode: false },
  runtimeConfig: {
    public: { unitWrites: false },
    apiBase: 'http://127.0.0.1:8000/api',
    consoleOrigin: 'http://localhost:3102',
  },
  routeRules: {
    '/**': { headers: { 'x-robots-tag': 'noindex, nofollow', 'cache-control': 'private, no-store' } },
  },
})
