import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: '.',
  testMatch: '*.integration.ts',
  workers: 1,
  reporter: 'list',
  webServer: [
    { command: 'bash tests/laravel.sh', cwd: process.cwd(), port: 4120 },
    {
      command: 'node apps/sites/.output/server/index.mjs',
      cwd: process.cwd(),
      port: 4121,
      env: {
        NUXT_PUBLIC_PREVIEW_ORIGIN: 'http://127.0.0.1:4121',
        NUXT_PUBLIC_EDITOR_ORIGIN: 'http://127.0.0.1:4122',
        HOST: '127.0.0.1',
        PORT: '4121',
        NUXT_API_BASE: 'http://127.0.0.1:4120/api',
        NUXT_SITE_HOSTS: JSON.stringify({
          'villa.example': {
            name: 'Villa Kori Canggu',
            tenant: 'kori-canggu',
            location: 'Canggu, Bali',
            photo: 'pool',
          },
        }),
      },
    },
    {
      command: 'node apps/console/.output/server/index.mjs',
      cwd: process.cwd(),
      port: 4122,
      env: {
        NUXT_PUBLIC_PREVIEW_ORIGIN: 'http://127.0.0.1:4121',
        NUXT_PUBLIC_EDITOR_ORIGIN: 'http://127.0.0.1:4122',
        HOST: '127.0.0.1',
        PORT: '4122',
        NUXT_CONSOLE_ORIGIN: 'http://127.0.0.1:4122',
        NUXT_API_BASE: 'http://127.0.0.1:4120/api',
      },
    },
  ],
})
