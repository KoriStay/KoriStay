<script setup lang="ts">
import { ArrowRight, ArrowUpRight, CalendarDays, Globe2, Users } from '@lucide/vue'
import { features, featurePath } from '~/features/product-features/data/features'

definePageMeta({ alias: '/en/features/:slug?', key: (route) => route.path })
const route = useRoute()
const en = route.path.startsWith('/en/')
const lang = en ? 'en' : 'id'
const root = featurePath(lang)
const feature = features.find((item) => item[lang].slug === route.params.slug)
if (route.params.slug && !feature)
  throw createError({ statusCode: 404, statusMessage: 'Feature not found' })
const detail = feature?.[lang]
const heading = en ? 'KoriStay features.' : 'Fitur KoriStay.'
const title = detail?.title ?? (en ? 'Villa management features' : 'Fitur Pengelolaan Villa')
const description =
  detail?.description ??
  (en
    ? 'Explore direct bookings, bilingual villa websites and staff access for properties across Indonesia.'
    : 'Kelola reservasi, terima pesanan dari website villa, dan atur akses staf di setiap properti dengan KoriStay.')
const crumbs = [
  { name: en ? 'Home' : 'Beranda', item: '/' },
  { name: en ? 'Features' : 'Fitur', item: root },
]
if (detail) crumbs.push({ name: detail.name, item: featurePath(lang, feature) })
const icons = { team: Users, website: Globe2, calendar: CalendarDays }
const cards = features.filter((item) => item !== feature)
const { villaUrl } = useRuntimeConfig().public
const demo = feature?.key === 'website'
const demoHref = en ? new URL('/en', villaUrl).href : villaUrl
</script>

<template>
  <div class="catalog">
    <MarketingPageTools
      :lang="lang"
      :paths="{ id: featurePath('id', feature), en: featurePath('en', feature) }"
      :title="title"
      :description="description"
      :photo="feature?.photo ?? 'terrace'"
      :crumbs="crumbs"
    />
    <template v-if="detail && feature">
      <section class="lead">
        <div>
          <div class="ks-eyebrow">{{ detail.name }}</div>
          <h1>{{ detail.heading }}</h1>
          <p>{{ description }}</p>
          <NuxtLink
            class="cta"
            :to="demo ? demoHref : feature.key === 'team' ? '/?preview=team#fitur' : '/#fitur'"
            >{{
              demo
                ? en
                  ? 'View villa demo'
                  : 'Buka demo villa'
                : en
                  ? 'Try the preview'
                  : 'Coba pratinjau'
            }}
            <ArrowUpRight :size="18"
          /></NuxtLink>
        </div>
        <img
          :src="'/images/' + feature.photo + '.webp'"
          :srcset="
            '/images/' + feature.photo + '-sm.webp 820w, /images/' + feature.photo + '.webp 1820w'
          "
          sizes="(max-width: 760px) 88vw, 42vw"
          :alt="detail.alt"
          width="1820"
          height="1180"
          fetchpriority="high"
        />
      </section>
      <section class="steps" :aria-label="en ? 'How it works' : 'Cara kerja'">
        <div v-for="([label, text], i) in detail.steps" :key="label">
          <span class="number">0{{ i + 1 }}</span>
          <h2>{{ label }}</h2>
          <p>{{ text }}</p>
        </div>
      </section>
      <h2 class="ks-title">{{ en ? 'Explore other features' : 'Fitur lainnya' }}</h2>
    </template>
    <div v-else class="intro">
      <h1>{{ heading }}</h1>
      <p>{{ description }}</p>
    </div>
    <div class="cards" :class="{ related: detail }">
      <NuxtLink
        v-for="item in cards"
        :key="item.key"
        :to="featurePath(lang, item)"
        class="card"
        :prefetch="false"
      >
        <img
          :src="'/images/' + item.photo + '-sm.webp'"
          width="820"
          height="640"
          alt=""
          :loading="detail ? 'lazy' : 'eager'"
        />
        <span class="symbol"><component :is="icons[item.key]" :size="23" :stroke-width="1.6" /></span>
        <div class="card-copy">
          <component :is="detail ? 'h3' : 'h2'">{{ item[lang].name }}</component>
          <p>{{ item[lang].description }}</p>
          <span class="read"
            >{{ en ? 'Explore feature' : 'Lihat selengkapnya' }}<ArrowRight :size="17"
          /></span>
        </div>
      </NuxtLink>
    </div>
    <div class="end">
      <p>{{ en ? 'See how it works for guests.' : 'Ingin melihat tampilan untuk tamu?' }}</p>
      <a :href="demoHref"
        >{{ en ? 'Explore the demo' : 'Lihat demo villa' }} <ArrowUpRight :size="18"
      /></a>
    </div>
  </div>
</template>

<style scoped>
.catalog {
  width: min(88%, 1340px);
  margin: auto;
  padding-bottom: var(--ks-section);
  --gap: clamp(16px, 2vw, 32px);
}
.read,
.cta,
.end,
.end a {
  display: flex;
  align-items: center;
  gap: var(--ks-space);
}
.end {
  justify-content: space-between;
}
.end a:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}
.end a {
  color: var(--green);
  font-weight: 500;
}
.intro {
  text-align: center;
  max-width: 720px;
  margin: clamp(32px, 4vw, 64px) auto;
}
h1 {
  font-size: clamp(42px, 5.7vw, 88px);
  font-weight: 600;
  line-height: 1.06;
  letter-spacing: -0.06em;
}
p {
  font-size: var(--ks-body);
  line-height: 1.72;
  color: var(--muted);
}
.intro p,
.lead p {
  font-size: clamp(16px, 1.3vw, 20px);
  margin-top: calc(var(--ks-space) * 2.5);
  text-wrap: pretty;
}
.cards,
.steps {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: var(--gap);
}
.card {
  border-radius: var(--ks-radius);
  background: var(--ks-ink);
  position: relative;
  isolation: isolate;
  overflow: hidden;
  color: white;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  gap: 56px;
  min-height: clamp(390px, 34vw, 515px);
  padding: clamp(20px, 2.2vw, 36px);
}
.card img,
.card::after {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  z-index: -2;
  transition: transform 0.5s ease;
}
.card::after {
  content: '';
  z-index: -1;
  background: linear-gradient(180deg, #031d1622 12%, #021d1899 46%, #031811f7);
}
.card:hover img {
  transform: scale(1.045);
}
.symbol,
.number {
  display: grid;
  place-items: center;
  width: 46px;
  height: 46px;
  border-radius: 50%;
  background: var(--ks-paper);
  color: var(--green);
}
.card h2,
.card h3,
.end p {
  font-size: clamp(24px, 2.2vw, 34px);
  line-height: 1.22;
  letter-spacing: -0.04em;
  font-weight: 500;
}
.card p {
  color: white;
  font-size: clamp(13px, 1.03vw, 16px);
  margin: 12px 0 24px;
  line-height: 1.6;
}
.read {
  color: var(--ks-lime);
  font-size: 14px;
  font-weight: 500;
}
.card:hover .read {
  text-decoration: underline;
  text-underline-offset: 4px;
}
.end {
  margin-top: var(--gap);
  padding: var(--gap);
  border-radius: var(--ks-radius);
  background: var(--ks-sage);
  flex-wrap: wrap;
}
.end p {
  font-size: clamp(18px, 1.5vw, 24px);
  color: var(--ks-ink);
}
.end a,
.cta {
  font-size: 14px;
  font-weight: 500;
}
.lead {
  display: grid;
  grid-template-columns: 1fr 1fr;
  align-items: center;
  gap: 6%;
  margin: clamp(32px, 4vw, 64px) 0 var(--ks-section);
}
.lead img {
  object-fit: cover;
  border-radius: var(--ks-radius);
  width: 100%;
  height: 100%;
  min-height: 340px;
  max-height: 540px;
}
.lead h1 {
  font-size: clamp(36px, 4.25vw, 68px);
  margin-top: 24px;
  text-wrap: balance;
  line-height: 1.12;
}
.cta {
  width: fit-content;
  margin-top: 28px;
  border-radius: var(--ks-pill);
  background: var(--green);
  color: white;
  padding: 16px 24px;
}
.cta:hover {
  background: var(--ks-ink);
}
.steps {
  gap: 4%;
  margin-bottom: var(--ks-section);
}
.steps > div {
  border-top: 1px solid var(--ks-line);
  padding-top: var(--gap);
}
.number {
  background: var(--ks-sage);
  font-size: 14px;
  font-weight: 600;
}
.steps h2 {
  font-weight: 500;
  font-size: clamp(19px, 1.55vw, 25px);
  letter-spacing: -0.03em;
  margin: 20px 0 10px;
}
.related {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}
.related .card {
  min-height: 310px;
}
@media (max-width: 760px) {
  .cards,
  .lead,
  .steps {
    grid-template-columns: 1fr;
    gap: 24px;
  }
  .card {
    min-height: 350px;
    gap: 64px;
  }
  .lead img {
    height: auto;
    min-height: 0;
    aspect-ratio: 1.4;
  }
  .intro {
    text-align: left;
  }
  .intro p,
  .lead p {
    font-size: 15px;
  }
  .end {
    gap: 16px;
    padding: 24px;
  }
}
</style>
