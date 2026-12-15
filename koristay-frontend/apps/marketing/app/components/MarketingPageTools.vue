<script setup lang="ts">
import { ChevronRight, Globe2 } from '@lucide/vue'
const {
  lang,
  paths,
  title,
  description,
  photo,
  crumbs,
  faq = [],
} = defineProps<{
  lang: 'id' | 'en'
  paths: { id: string; en: string }
  title: string
  description: string
  faq?: { question: string; answer: string }[]
  photo: string
  crumbs: { name: string; item: string }[]
}>()
const other = lang === 'en' ? 'id' : 'en'
const base = useSiteConfig().url!
const absolute = (path: string) => new URL(path, base).href
const image = absolute('/images/' + photo + '.webp')
useHead({
  link: (['id', 'en'] as const).map((locale) => ({
    rel: 'alternate',
    hreflang: locale,
    href: absolute(paths[locale]),
  })),
})
useSeoMeta({
  title,
  description,
  ogTitle: title + ' | KoriStay',
  ogDescription: description,
  ogUrl: absolute(paths[lang]),
  ogType: 'website',
  ogLocale: lang === 'en' ? 'en_US' : 'id_ID',
  ogImage: image,
  twitterCard: 'summary_large_image',
  twitterTitle: title + ' | KoriStay',
  twitterDescription: description,
  twitterImage: image,
})
useSchemaOrg([
  defineWebPage({
    name: title,
    description,
    inLanguage: lang,
    ...(faq.length ? { '@type': 'FAQPage' as const } : {}),
  }),
  ...faq.map(({ question, answer }) =>
    defineQuestion({ name: question, acceptedAnswer: answer, inLanguage: lang }),
  ),
  defineBreadcrumb({
    itemListElement: crumbs.map((crumb) => ({ ...crumb, item: absolute(crumb.item) })),
  }),
])
</script>
<template>
  <div class="tools">
    <nav aria-label="Breadcrumb">
      <template v-for="(crumb, index) in crumbs" :key="crumb.item">
        <ChevronRight v-if="index" :size="14" aria-hidden="true" />
        <a v-if="index < crumbs.length - 1" :href="crumb.item">{{ crumb.name }}</a>
        <span v-else aria-current="page">{{ crumb.name }}</span>
      </template>
    </nav>
    <a class="language" :href="paths[other]" :hreflang="other" :lang="other"
      ><Globe2 :size="16" />{{ other.toUpperCase() }}</a
    >
  </div>
</template>
<style scoped>
.tools,
nav,
.language {
  display: flex;
  align-items: center;
  gap: var(--ks-space);
}
.tools {
  justify-content: space-between;
  padding-top: calc(var(--ks-space) * 4);
  font-size: 13px;
  color: var(--muted);
}
nav {
  flex-wrap: wrap;
}
a:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}
nav span,
.language {
  color: var(--green);
  font-weight: 500;
}
@media (max-width: 760px) {
  .tools {
    font-size: 12px;
    padding-top: 24px;
  }
  nav {
    gap: 4px;
  }
}
</style>
