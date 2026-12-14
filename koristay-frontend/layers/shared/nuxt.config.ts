import { fileURLToPath } from 'node:url'
export default defineNuxtConfig({
  css: [fileURLToPath(new URL('./app/assets/base.css', import.meta.url))],
  app: { head: { htmlAttrs: { lang: 'id' }, link: [{ rel: 'icon', href: '/mark.svg' }] } },
  typescript: { strict: true },
  devtools: { enabled: false },
  telemetry: false,
})
