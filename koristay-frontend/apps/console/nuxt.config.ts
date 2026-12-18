export default defineNuxtConfig({
  compatibilityDate: '2026-01-01',
  extends: ['../../layers/shared'],
  css: ['~/assets/main.css'],
  modules: ['@nuxt/eslint', '@nuxt/ui', '@pinia/nuxt'],
  ssr: false,
  hooks: {
    // Keep the private workspace out of the login page's idle downloads.
    'build:manifest'(manifest) {
      for (const chunk of Object.values(manifest)) chunk.prefetch = false
    },
  },
  ui: { fonts: false, colorMode: false },
  runtimeConfig: {
    public: {
      previewOrigin:
        process.env.NODE_ENV === 'production'
          ? 'https://preview.koristay.com'
          : 'http://preview.localhost:3101',

      unitWrites: true,
      manualPayments: true,
      marketingUrl:
        process.env.NODE_ENV === 'production' ? 'https://koristay.com' : 'http://localhost:3100',
    },
    apiBase: 'http://127.0.0.1:8000/api',
    consoleOrigin: 'http://localhost:3102',
    proxyHops: '',
    sessionDir: '.data/sessions',
  },
  routeRules: {
    '/**': { headers: { 'x-robots-tag': 'noindex, nofollow', 'cache-control': 'private, no-store' } },
  },
})
