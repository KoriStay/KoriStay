import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './tests',
  workers: 1,
  reporter: 'list',
  timeout: 20000,
  webServer: [
    { command: 'node tests/stub.mjs', port: 4110 },
    {
      command: 'python3 -m http.server 4100 --bind 127.0.0.1 --directory apps/marketing/.output/public',
      port: 4100,
    },
    {
      command: 'node apps/sites/.output/server/index.mjs',
      port: 4101,
      env: {
        HOST: '127.0.0.1',
        PORT: '4101',
        NUXT_DEMO: 'true',
        NUXT_PUBLIC_MANUAL_PAYMENTS: 'true',
        NUXT_API_BASE: 'http://127.0.0.1:4110/api',
        NUXT_SITE_HOSTS: JSON.stringify({
          'group.example': { tenant: 'group', name: 'Legacy', location: 'Bali', photo: 'pool' },
          'villa.example': { name: 'Villa Live', tenant: 'villa-live', location: 'Bali', photo: 'pool' },
          'empty.example': { name: 'Villa Baru', tenant: 'empty', location: 'Bali', photo: 'pool' },
          'closed.example': {
            name: 'Villa Tutup',
            tenant: 'villa-closed',
            location: 'Bali',
            photo: 'pool',
          },
          'alias.example': { tenant: 'villa-live', primary: 'villa.example' },
        }),
      },
    },
    {
      command: 'node apps/console/.output/server/index.mjs',
      port: 4102,
      env: {
        HOST: '127.0.0.1',
        PORT: '4102',
        NUXT_CONSOLE_ORIGIN: 'http://127.0.0.1:4102',
        NUXT_PUBLIC_MARKETING_URL: 'http://127.0.0.1:4100',
        NUXT_PUBLIC_MANUAL_PAYMENTS: 'true',
        NUXT_API_BASE: 'http://127.0.0.1:4110/api',
      },
    },
  ],
})
