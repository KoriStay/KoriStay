<script setup lang="ts">
import { marketingLocalePaths } from '~/features/localization/data/routes'
import MarketingHeader from '~/components/shell/MarketingHeader.vue'
import MarketingFooter from '~/components/shell/MarketingFooter.vue'
import { faqPaths } from '~/features/faq/data/faqPaths'
import { pricingPaths } from '~/features/pricing/data/pricing'
import { templatePaths } from '~/features/templates/data/templateCatalog'
import { guidePaths } from '~/features/guide/data/guide'
import titleFont from '@fontsource/poppins/files/poppins-latin-600-normal.woff2?url'
import bodyFont from '@fontsource/poppins/files/poppins-latin-400-normal.woff2?url'
useHead({
  link: [titleFont, bodyFont].map((href) => ({
    rel: 'preload',
    href,
    as: 'font',
    type: 'font/woff2',
    crossorigin: 'anonymous' as const,
  })),
})
const route = useRoute()
const en = computed(() => route.path === '/en' || route.path.startsWith('/en/'))
// Merge after the SEO module's default HTML language at the same priority.
useHead({ htmlAttrs: { lang: () => (en.value ? 'en' : 'id') } }, { tagPriority: 'low' })
const home = computed(() => ['/', '/en', '/en/'].includes(route.path))
const languagePaths = computed(() => marketingLocalePaths(route.path))
const links = computed(() => [
  { label: en.value ? 'Home' : 'Beranda', id: 'beranda', href: en.value ? '/en' : '/' },
  { label: en.value ? 'Features' : 'Fitur', id: 'fitur', href: en.value ? '/en/features' : '/fitur' },
  {
    label: en.value ? 'How it works' : 'Cara kerja',
    id: 'cara-kerja',
    href: en.value ? guidePaths.en : guidePaths.id,
  },
  {
    label: en.value ? 'Templates' : 'Template',
    id: 'template',
    href: en.value ? templatePaths.en : templatePaths.id,
  },
  {
    label: en.value ? 'Pricing' : 'Harga',
    id: 'harga',
    href: en.value ? pricingPaths.en : pricingPaths.id,
  },
  { label: 'FAQ', id: 'faq', href: en.value ? faqPaths.en : faqPaths.id },
])
useSchemaOrg([defineOrganization({ name: 'KoriStay', logo: '/mark.svg' })])
</script>
<template>
  <div class="marketing" :class="{ interior: !home }">
    <a class="skip" href="#main-content">{{ en ? 'Skip to content' : 'Langsung ke konten' }}</a>
    <MarketingHeader :links="links" :home="home" :en="en" :language-paths="languagePaths" />
    <main id="main-content" tabindex="-1"><slot /></main>
    <MarketingFooter :links="links" :en="en" />
  </div>
</template>
<style scoped>
.skip {
  position: fixed;
  top: var(--ks-space);
  left: var(--ks-space);
  z-index: 20;
  padding: calc(2 * var(--ks-space));
  color: white;
  background: var(--ks-ink);
  border-radius: var(--ks-radius);
  transform: translateY(-150%);
}
.skip:focus {
  transform: none;
}
main:focus {
  outline: none;
}
.marketing {
  --nav-height: 86px;
}
.interior {
  padding-top: var(--nav-height);
}
@media (max-width: 760px) {
  .skip {
    position: fixed;
    top: var(--ks-space);
    left: var(--ks-space);
    z-index: 20;
    padding: calc(2 * var(--ks-space));
    color: white;
    background: var(--ks-ink);
    border-radius: var(--ks-radius);
    transform: translateY(-150%);
  }
  .skip:focus {
    transform: none;
  }
  main:focus {
    outline: none;
  }
  .marketing {
    --nav-height: 76px;
  }
}
</style>
