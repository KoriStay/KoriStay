import tailwindcss from '@tailwindcss/vite'
export default defineNuxtConfig({
  compatibilityDate: '2026-01-01',
  extends: ['../../layers/shared'],
  css: ['~/assets/main.css'],
  modules: ['@nuxt/eslint', '@nuxt/image', '@nuxt/fonts', '@nuxtjs/i18n'],
  vite: { plugins: [tailwindcss()] },
  fonts: { provider: 'local' },
  i18n: {
    locales: [
      { code: 'id', language: 'id-ID' },
      { code: 'en', language: 'en' },
    ],
    defaultLocale: 'id',
    strategy: 'prefix_except_default',
    detectBrowserLanguage: false,
  },
  runtimeConfig: {
    public: {
      previewOrigin:
        process.env.NODE_ENV === 'production'
          ? 'https://preview.koristay.com'
          : 'http://preview.localhost:3101',
      editorOrigin:
        process.env.NODE_ENV === 'production' ? 'https://app.koristay.com' : 'http://localhost:3102',
      manualPayments: true,
    },
    apiBase: 'http://127.0.0.1:8000/api',
    siteHosts: '',
    demo: false,
    proxyHops: '',
  },
  routeRules: {
    '/**': { headers: { 'cache-control': 'private, no-store' } },
    '/cek-booking': { headers: { 'x-robots-tag': 'noindex, nofollow' } },
    '/en/cek-booking': { headers: { 'x-robots-tag': 'noindex, nofollow' } },
  },
})
