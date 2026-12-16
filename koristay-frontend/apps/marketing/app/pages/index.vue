<script setup lang="ts">
import { useMarketingLocale } from '~/features/localization/composables/useMarketingLocale'
import PricingPlans from '~/features/pricing/components/PricingPlans.vue'
import MarketingFaq from '~/features/faq/components/MarketingFaq.vue'
import TemplateGallery from '~/features/templates/components/TemplateGallery.vue'
import FeatureShowcase from '~/features/product-features/components/FeatureShowcase.vue'
import HowItWorks from '~/features/guide/components/HowItWorks.vue'
import { ArrowUpRight, ArrowRight, ArrowLeft } from '@lucide/vue'
const { en, t } = useMarketingLocale()

const { villaUrl } = useRuntimeConfig().public
const demoHref = computed(() => (en.value ? new URL('/en', villaUrl).href : villaUrl))
definePageMeta({ alias: '/en', key: (route) => route.path })
const title = t('Website dan pengelolaan villa', 'Villa websites and management')
const description = t(
  'Buat website pemesanan langsung, pantau reservasi, dan atur akses tim untuk villa di seluruh Indonesia.',
  'Build a direct booking website, track reservations and manage your team across villas in Indonesia.',
)
const socialTitle = title + ' | KoriStay'
const image = new URL('/images/terrace.webp', useSiteConfig().url).href
useHead({
  link: [
    { rel: 'alternate', hreflang: 'id', href: new URL('/', useSiteConfig().url).href },
    { rel: 'alternate', hreflang: 'en', href: new URL('/en', useSiteConfig().url).href },
    {
      rel: 'preload',
      as: 'image',
      href: '/images/terrace-sm.webp',
      media: '(max-width: 640px)',
      fetchpriority: 'high',
    },
    {
      rel: 'preload',
      as: 'image',
      href: '/images/terrace.webp',
      media: '(width > 640px)',
      fetchpriority: 'high',
    },
  ],
})
useSeoMeta({
  title,
  description,
  ogTitle: socialTitle,
  ogLocale: en.value ? 'en_US' : 'id_ID',
  ogDescription: description,
  ogImage: image,
  twitterTitle: socialTitle,
  twitterDescription: description,
  twitterImage: image,
  twitterCard: 'summary_large_image',
})
const slides = [
  {
    photo: 'terrace',
    alt: t(
      'Kolam renang dan pendopo kayu di tepi air',
      'Swimming pool and wooden pavilion by the water',
    ),
    label: t('Teras kolam', 'Pool terrace'),
  },
  {
    photo: 'suite',
    alt: t(
      'Kamar bernuansa kayu dengan pintu menuju taman',
      'Wooden bedroom with doors opening onto a garden',
    ),
    label: t('Suite taman', 'Garden suite'),
  },
  {
    photo: 'pool',
    alt: t('Villa modern dengan kolam pribadi', 'Modern villa with a private pool'),
    label: t('Villa pribadi', 'Private villa'),
  },
]
const current = ref(0)
const slide = computed(() => slides[current.value]!)
function move(step: number) {
  current.value = (current.value + step + slides.length) % slides.length
}
</script>

<template>
  <div class="homepage">
    <section
      id="beranda"
      class="hero"
      :aria-label="t('KoriStay untuk pemilik villa', 'KoriStay for villa owners')"
    >
      <picture :key="slide.photo">
        <source media="(max-width: 640px)" :srcset="'/images/' + slide.photo + '-sm.webp'" />
        <img
          :src="'/images/' + slide.photo + '.webp'"
          :alt="slide.alt"
          width="1820"
          height="1180"
          fetchpriority="high"
        />
      </picture>
      <div class="copy">
        <div class="ks-eyebrow">
          {{ t('Untuk villa di seluruh Indonesia', 'For villas across Indonesia') }}
        </div>
        <h1>{{ t('Satu pintu,', 'One gateway,') }}<br />{{ t('banyak villa.', 'many villas.') }}</h1>
        <p>
          {{
            t(
              'Kelola website, reservasi, dan tim di setiap villa Anda dari satu tempat.',
              'Manage websites, reservations and teams across your villas in one place.',
            )
          }}
        </p>
        <div class="actions">
          <a :href="demoHref" class="ks-button"
            >{{ t('Lihat contoh website', 'Explore a demo website') }} <ArrowUpRight :size="19"
          /></a>
          <a href="#fitur">{{ t('Jelajahi fitur', 'Explore features') }} <ArrowRight :size="17" /></a>
        </div>
      </div>
      <div class="slider">
        <span aria-live="polite" class="sr-only">{{ slide.label }}</span>
        <span>0{{ current + 1 }}</span
        ><span class="track"><i :style="{ width: ((current + 1) * 100) / 3 + '%' }" /></span
        ><span>03</span>
        <button :aria-label="t('Foto sebelumnya', 'Previous photo')" @click="move(-1)">
          <ArrowLeft :size="19" />
        </button>
        <button :aria-label="t('Foto berikutnya', 'Next photo')" @click="move(1)">
          <ArrowRight :size="19" />
        </button>
      </div>
    </section>
    <FeatureShowcase id="fitur" />
    <HowItWorks id="cara-kerja" />
    <TemplateGallery id="template" />
    <PricingPlans id="harga" :en="en" />
    <MarketingFaq id="faq" />
    <ClosingBanner />
  </div>
</template>

<style scoped>
.homepage > section:not(.hero) {
  width: min(95%, 1580px);
  margin-inline: auto;
  scroll-margin-top: var(--nav-height);
}
a,
button,
.actions,
.slider {
  display: flex;
  align-items: center;
}
a,
button {
  font-size: 14px;
  font-weight: 500;
  gap: 10px;
}
.hero {
  position: relative;
  min-height: 100vh;
  min-height: 100dvh;
  isolation: isolate;
  overflow: hidden;
  color: white;
  background: #254634;
  display: flex;
  align-items: center;
}
picture,
picture img,
.hero:after {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  z-index: -2;
}
picture img {
  object-position: center 57%;
}
.hero:after {
  content: '';
  z-index: -1;
  background:
    linear-gradient(180deg, #081511d9, transparent 37%),
    linear-gradient(90deg, rgba(5, 28, 23, 0.83), rgba(7, 29, 20, 0.38) 48%, transparent 88%),
    linear-gradient(0deg, #061c1a85, transparent 34%);
}
.copy {
  padding: 130px 6% 104px;
}
.copy .ks-eyebrow {
  color: #e0f6cc;
}
h1 {
  font-weight: 600;
  letter-spacing: -0.059em;
  line-height: 1.03;
  font-size: clamp(66px, 7.1vw, 116px);
  margin: 27px 0 22px;
}
p {
  color: var(--muted);
  line-height: 1.75;
  font-size: var(--ks-body);
}
.copy p {
  color: #fff;
  max-width: 480px;
  font-size: clamp(16px, 1.35vw, 20px);
  line-height: 1.65;
}
.actions {
  gap: 30px;
  margin-top: 34px;
}
.slider {
  position: absolute;
  bottom: 6%;
  right: 6%;
  gap: 12px;
  font-size: 13px;
  font-variant-numeric: tabular-nums;
}
.slider button {
  justify-content: center;
  border: 1px solid #ffffff90;
  background: #14251b42;
  backdrop-filter: blur(10px);
  border-radius: 50%;
  width: 43px;
  height: 43px;
}
.slider button:hover {
  background: #ffffff45;
}
.slider button:first-of-type {
  margin-left: 13px;
}
.track {
  width: 82px;
  height: 2px;
  background: #fff6;
}
.track i {
  display: block;
  height: 100%;
  background: white;
  transition: width 0.3s;
}
@media (max-width: 760px) {
  .copy {
    padding: 112px 6% 96px;
  }
  h1 {
    font-size: clamp(42px, 11.9vw, 70px);
    line-height: 1.08;
  }
  .copy p {
    font-size: var(--ks-body);
    max-width: 350px;
  }
  .actions {
    align-items: flex-start;
    flex-direction: column;
    gap: 20px;
  }
  .actions a {
    font-size: 13px;
  }
  .hero:after {
    background:
      linear-gradient(180deg, #061c17c9, transparent 27%, #041f1877),
      linear-gradient(90deg, #0e211ac9, #061b152e);
  }
  .slider {
    left: 6%;
    right: auto;
    bottom: 5%;
  }
  .slider button {
    width: 39px;
    height: 39px;
  }
}
@media (max-width: 380px) {
  .copy h1 {
    font-size: 11vw;
  }
}
</style>
