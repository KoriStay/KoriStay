<script setup lang="ts">
import { ArrowUpRight, ArrowRight, ArrowLeft, Menu, X } from '@lucide/vue'

const { consoleUrl, villaUrl } = useRuntimeConfig().public
const title = 'Website dan pengelolaan villa'
const description =
  'Buat website pemesanan langsung, pantau reservasi, dan atur akses tim untuk villa di seluruh Indonesia.'
useSeoMeta({
  title,
  description,
  ogTitle: title,
  ogDescription: description,
  ogImage: new URL('/images/terrace.webp', useSiteConfig().url).href,
  twitterCard: 'summary_large_image',
})
useSchemaOrg([defineOrganization({ name: 'KoriStay', logo: '/mark.svg' })])
const menu = ref(false)
const slides = [
  { photo: 'terrace', alt: 'Kolam renang dan pendopo kayu di tepi air', label: 'Teras kolam' },
  { photo: 'suite', alt: 'Kamar bernuansa kayu dengan pintu menuju taman', label: 'Suite taman' },
  { photo: 'pool', alt: 'Villa modern dengan kolam pribadi', label: 'Villa pribadi' },
]
const current = ref(0)
const slide = computed(() => slides[current.value]!)
function move(step: number) {
  current.value = (current.value + step + slides.length) % slides.length
}
const links = [
  { label: 'Fitur', id: 'fitur' },
  { label: 'Cara kerja', id: 'cara-kerja' },
  { label: 'Template', id: 'template' },
  { label: 'Harga', id: 'harga' },
  { label: 'FAQ', id: 'faq' },
]
const scrolled = ref(false)
const activeSection = ref('')
function updateNavigation() {
  scrolled.value = window.scrollY > 8
  const atBottom = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2
  const marker = Math.max(100, window.innerHeight * 0.32)
  const currentSection = links.findLast(({ id }) => {
    const section = document.getElementById(id)
    return section && section.getBoundingClientRect().top <= marker
  })
  activeSection.value = atBottom ? 'faq' : (currentSection?.id ?? '')
}
onMounted(() => {
  updateNavigation()
  window.addEventListener('scroll', updateNavigation, { passive: true })
  window.addEventListener('resize', updateNavigation)
})
onUnmounted(() => {
  window.removeEventListener('scroll', updateNavigation)
  window.removeEventListener('resize', updateNavigation)
})
</script>

<template>
  <div class="marketing" @keydown.esc="menu = false">
    <header :class="{ scrolled }">
      <a href="#beranda" class="mark" aria-label="Beranda KoriStay" @click="menu = false" />
      <nav id="navigation" :class="{ open: menu }" aria-label="Navigasi utama">
        <a
          v-for="link in links"
          :key="link.id"
          :href="'#' + link.id"
          :aria-current="activeSection === link.id ? 'location' : undefined"
          @click="menu = false"
          >{{ link.label }}</a
        >
      </nav>
      <a class="login" :href="consoleUrl">Masuk <ArrowUpRight :size="18" /></a>
      <button
        class="menu"
        aria-controls="navigation"
        :aria-expanded="menu"
        aria-label="Menu"
        @click="menu = !menu"
      >
        <X v-if="menu" /><Menu v-else />
      </button>
    </header>
    <main>
      <section id="beranda" class="hero" aria-label="KoriStay untuk pemilik villa">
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
          <div class="ks-eyebrow">Untuk villa di seluruh Indonesia</div>
          <h1>Satu pintu,<br />banyak villa.</h1>
          <p>Kelola website, reservasi, dan tim di setiap villa Anda dari satu tempat.</p>
          <div class="actions">
            <a :href="villaUrl" class="ks-button">Lihat contoh website <ArrowUpRight :size="19" /></a>
            <a href="#fitur">Jelajahi fitur <ArrowRight :size="17" /></a>
          </div>
        </div>
        <div class="slider">
          <span aria-live="polite" class="sr-only">{{ slide.label }}</span>
          <span>0{{ current + 1 }}</span
          ><span class="track"><i :style="{ width: ((current + 1) * 100) / 3 + '%' }" /></span
          ><span>03</span>
          <button aria-label="Foto sebelumnya" @click="move(-1)"><ArrowLeft :size="19" /></button>
          <button aria-label="Foto berikutnya" @click="move(1)"><ArrowRight :size="19" /></button>
        </div>
      </section>
      <FeatureShowcase id="fitur" />
      <HowItWorks id="cara-kerja" />
      <TemplateGallery id="template" />
      <PricingPlans id="harga" />
      <MarketingFaq id="faq" />
      <ClosingBanner />
    </main>
    <MarketingFooter :links="links" />
  </div>
</template>

<style scoped>
.marketing {
  --nav-height: 86px;
}
main > section:not(.hero) {
  width: min(95%, 1580px);
  margin-inline: auto;
  scroll-margin-top: var(--nav-height);
}
header,
nav,
a,
button,
.actions,
.slider {
  display: flex;
  align-items: center;
}
header {
  justify-content: space-between;
}
header {
  height: var(--nav-height);
  position: fixed;
  inset: 0 0 auto;
  z-index: 10;
  padding-inline: 6%;
  color: white;
  transition: color 180ms ease;
}
header::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: white;
  box-shadow: 0 1px 12px #10261a12;
  transform: translateY(-105%);
  transition: transform 240ms ease;
}
header.scrolled::before {
  transform: translateY(0);
}
header.scrolled {
  color: black;
}
.mark {
  width: 37px;
  height: 40px;
  background: currentColor;
  mask: url('/mark.svg') center / contain no-repeat;
  transition: color 180ms ease;
}
.scrolled .mark,
nav a[aria-current] {
  color: var(--green);
}
@media (prefers-reduced-motion: reduce) {
  header::before {
    transition: none;
  }
}
nav {
  gap: clamp(18px, 3vw, 44px);
  position: absolute;
  left: 50%;
  transform: translateX(-50%);
}
a,
button {
  font-size: 14px;
  font-weight: 500;
  gap: 10px;
}
nav a:hover {
  text-decoration: underline;
  text-underline-offset: 5px;
}
.login {
  border-radius: 40px;
  padding: 13px 23px;
}
.login {
  background: white;
  color: #172d22;
  gap: 17px;
  border: 1px solid transparent;
  transition:
    border-color 200ms,
    background 200ms,
    color 200ms;
}
.scrolled .login {
  border-color: black;
  color: black;
}
.scrolled .login:hover {
  background: black;
  color: white;
}
.login:hover {
  background: var(--ks-lime);
}
.menu {
  display: none;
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
  .marketing {
    --nav-height: 76px;
  }
  header {
    gap: 12px;
  }
  .mark {
    width: 30px;
    height: 33px;
  }
  .menu {
    display: flex;
  }
  .login {
    margin-left: auto;
    font-size: 13px;
    padding: 10px 15px;
    gap: 7px;
  }
  nav {
    display: none;
  }
  nav.open {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    top: 70px;
    background: #fafbf7;
    color: black;
    width: 92%;
    padding: 12px 22px;
    border-radius: 14px;
    justify-content: space-around;
    gap: 10px;
    box-shadow: 0 8px 18px #0001;
  }
  nav.open a {
    min-height: 40px;
  }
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
  nav a {
    font-size: 12px;
  }
  nav.open {
    gap: 6px;
  }
  .login svg {
    display: none;
  }
  .login {
    padding: 9px 11px;
  }
  .copy h1 {
    font-size: 11vw;
  }
}
</style>
