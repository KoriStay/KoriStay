import { faqPaths } from './app/features/faq/data/faqPaths'
import { templatePaths } from './app/features/templates/data/templateCatalog'
import { pricingPaths } from './app/features/pricing/data/pricing'
import { guidePaths } from './app/features/guide/data/guide'
import { featureRoutes } from './app/features/product-features/data/features'
import tailwindcss from '@tailwindcss/vite'
export default defineNuxtConfig({
  compatibilityDate: '2026-01-01',
  image: { dir: '../../layers/shared/public' },
  nitro: {
    compressPublicAssets: true,
    prerender: {
      routes: [
        '/en',
        ...featureRoutes,
        ...Object.values(guidePaths),
        ...Object.values(pricingPaths),
        ...Object.values(templatePaths),
        ...Object.values(faqPaths),
      ],
    },
  },
  extends: ['../../layers/shared'],
  css: ['~/assets/main.css'],
  modules: ['@nuxt/eslint', '@nuxt/image', '@nuxt/fonts', '@nuxtjs/seo'],
  vite: { plugins: [tailwindcss()] },
  fonts: { provider: 'local' },
  site: {
    url: process.env.NUXT_SITE_URL || 'https://koristay.com',
    name: 'KoriStay',
    defaultLocale: 'id',
  },
  ogImage: false,
  aiReady: false,
  skewProtection: false,
  linkChecker: { enabled: false },
  runtimeConfig: {
    public: {
      whatsapp: '',
      instagram: '',
      tiktok: '',
      threads: '',
      email: '',
      consoleUrl:
        process.env.NUXT_PUBLIC_CONSOLE_URL ||
        (process.env.NODE_ENV === 'production' ? 'https://app.koristay.com' : 'http://localhost:3102'),
      villaUrl:
        process.env.NUXT_PUBLIC_VILLA_URL ||
        (process.env.NODE_ENV === 'production' ? 'https://demo.koristay.com' : 'http://localhost:3101'),
    },
  },
})
