<script setup lang="ts">
import TemplatePreview from '~/features/templates/components/TemplatePreview.vue'
import { ArrowDown, ArrowRight, ArrowUpRight, MapPin } from '@lucide/vue'
import { templateGroups, demoProfiles, type VillaTemplate } from '../../../../layers/shared/templates'
import { templatePaths, templateDemo } from '~/features/templates/data/templateCatalog'
import { pricingPaths } from '~/features/pricing/data/pricing'

definePageMeta({ alias: '/en/templates', key: (route) => route.path })
const en = useRoute().path.startsWith('/en/')
const lang = en ? 'en' : 'id'
const { villaUrl } = useRuntimeConfig().public
const crumbs = [
  { name: en ? 'Home' : 'Beranda', item: '/' },
  { name: en ? 'Templates' : 'Template', item: templatePaths[lang] },
]
const title = en
  ? 'Villa website templates for direct bookings'
  : 'Template Website Villa untuk Pemesanan Langsung'
const description = en
  ? 'Explore minimalist, modern, retro and nature-inspired villa websites. Compare desktop and mobile layouts and try each demo in English or Indonesian.'
  : 'Bandingkan template website villa minimalis, modern, retro, dan alam di layar komputer dan ponsel. Buka demo pemesanan langsung dalam bahasa Indonesia atau Inggris.'
const styles = {
  pesisir: {
    name: 'Pesisir',
    text: en
      ? 'A panoramic photo fills the screen behind a centered, italic title. Choose this layout when the view is the first thing you want guests to see.'
      : 'Foto panorama memenuhi layar dengan nama villa di tengah. Pilih gaya ini jika pemandangan laut, danau, atau pegunungan menjadi daya tarik utama villa Anda.',
  },
  laras: {
    name: 'Laras',
    text: en
      ? 'Warm cream tones frame a short introduction beside the photo. On phones the image sits above the text, keeping architectural details in view.'
      : 'Foto dan pengantar tampil berdampingan dengan latar krem hangat. Di ponsel, foto berada di atas teks sehingga detail arsitektur tetap terlihat.',
  },
  rimba: {
    name: 'Rimba',
    text: en
      ? 'A bold title sits near the bottom of the image, leaving space above for the roofline, garden or surrounding trees.'
      : 'Judul tegas berada di bagian bawah foto. Ruang di atasnya cocok untuk menampilkan atap villa, taman, atau pepohonan di sekitar bangunan.',
  },
  hening: {
    name: 'Hening',
    text: en
      ? 'A quiet two-column layout with a fine border around the photograph.'
      : 'Foto berbingkai tipis berdampingan dengan pengantar singkat.',
  },
  sela: {
    name: 'Sela',
    text: en
      ? 'A clean white title card rests over a full-width photograph.'
      : 'Panel putih menampilkan nama villa di atas foto lebar.',
  },
  garis: {
    name: 'Garis',
    text: en
      ? 'A wide seascape under a slim navigation bar and a centered title.'
      : 'Panorama lebar di bawah navigasi tipis dengan judul di tengah.',
  },
  aksis: {
    name: 'Aksis',
    text: en
      ? 'A dark split layout pairs electric lime details with a bold title.'
      : 'Bidang gelap dan aksen limau mengapit judul tebal di samping foto.',
  },
  prisma: {
    name: 'Prisma',
    text: en
      ? 'A cobalt panel cuts into a panoramic photograph.'
      : 'Panel biru kobalt menumpuk di atas foto panorama.',
  },
  orbit: {
    name: 'Orbit',
    text: en
      ? 'A circular photograph and clean type stand out against pale blue.'
      : 'Foto lingkaran dan huruf tegas tampil di atas latar biru muda.',
  },
  senja: {
    name: 'Senja',
    text: en
      ? 'An arched photograph and burnt orange lettering recall a vintage travel poster.'
      : 'Foto lengkung dan huruf jingga bata mengingatkan pada poster wisata lawas.',
  },
  pita: {
    name: 'Pita',
    text: en
      ? 'A cream postcard with a cherry red outline and offset shadow.'
      : 'Kartu pos krem dengan bingkai dan bayangan merah ceri.',
  },
  tempo: {
    name: 'Tempo',
    text: en
      ? 'A double border and slanted lettering frame a coastal photograph.'
      : 'Garis ganda dan judul miring membingkai foto pantai.',
  },
  lumut: {
    name: 'Lumut',
    text: en
      ? 'A tall leaf-shaped photograph sits beside a forest green introduction.'
      : 'Foto berbentuk daun berdampingan dengan pengantar hijau hutan.',
  },
  pasir: {
    name: 'Pasir',
    text: en
      ? 'A sand-coloured panel with a soft curved edge opens onto the sea.'
      : 'Panel warna pasir berujung lengkung membuka pandangan ke laut.',
  },
  telaga: {
    name: 'Telaga',
    text: en
      ? 'A cool green wash and centered serif lettering draw the eye to the view.'
      : 'Sapuan hijau sejuk dan judul serif di tengah menonjolkan pemandangan.',
  },
} satisfies Record<VillaTemplate, { name: string; text: string }>
</script>
<template>
  <div class="catalog">
    <MarketingPageTools
      :lang="lang"
      :paths="templatePaths"
      :title="title"
      :description="description"
      photo="bay"
      :crumbs="crumbs"
    />
    <div id="categories" class="intro">
      <h1>{{ en ? 'Villa website templates' : 'Template website villa' }}</h1>
      <p>
        {{
          en
            ? 'Compare 15 layouts on desktop and mobile. Each demo uses sample data and accepts no bookings.'
            : 'Bandingkan 15 gaya di layar komputer dan ponsel. Setiap demo memakai data contoh dan tidak menerima pesanan.'
        }}
      </p>
      <nav :aria-label="en ? 'Jump to template' : 'Lompat ke template'">
        <a v-for="group in templateGroups" :key="group.id" :href="'#' + group.id.toLowerCase()"
          >{{ group[lang] }} <ArrowDown :size="15"
        /></a>
      </nav>
    </div>
    <section
      v-for="(group, groupIndex) in templateGroups"
      :id="group.id.toLowerCase()"
      :key="group.id"
      :aria-label="group[lang]"
    >
      <div class="group-heading">
        <strong>{{ group[lang] }}</strong>
        <nav :aria-label="group[lang]">
          <a v-for="theme in group.themes" :key="theme" :href="'#' + theme">{{ styles[theme].name }}</a>
        </nav>
        <a href="#categories">{{ en ? 'Categories' : 'Kategori' }} ↑</a>
      </div>
      <article
        v-for="(theme, index) in group.themes"
        :id="theme"
        :key="theme"
        :aria-labelledby="theme + '-title'"
      >
        <TemplatePreview
          class="preview"
          :theme="theme"
          :en="en"
          :priority="groupIndex === 0 && index === 0"
        />
        <div class="description">
          <div class="ks-eyebrow">{{ group[lang] }} / 0{{ index + 1 }}</div>
          <h2 :id="theme + '-title'">{{ styles[theme].name }}</h2>
          <p>{{ styles[theme].text }}</p>
          <div class="place">
            <MapPin :size="16" />{{ demoProfiles[theme].name }} · {{ demoProfiles[theme].location }}
          </div>
          <a class="demo" :href="templateDemo(villaUrl, theme, lang)" target="_blank" rel="noopener"
            >{{ en ? 'View ' + styles[theme].name + ' demo' : 'Buka demo ' + styles[theme].name }}
            <ArrowUpRight :size="18"
          /></a>
        </div>
      </article>
    </section>
    <div class="end">
      <h2>{{ en ? 'Compare villa management plans' : 'Bandingkan paket KoriStay' }}</h2>
      <NuxtLink class="ks-button" :to="pricingPaths[lang]"
        >{{ en ? 'View pricing' : 'Lihat harga' }} <ArrowRight :size="17"
      /></NuxtLink>
    </div>
  </div>
</template>
<style scoped>
.catalog {
  width: min(88%, 1340px);
  margin: auto;
  padding-bottom: var(--ks-section);
  --gap: clamp(36px, 4.5vw, 72px);
}
.intro,
section {
  scroll-margin-top: calc(var(--nav-height) + 16px);
}
.group-heading {
  display: flex;
  flex-wrap: wrap;
  gap: 16px;
  align-items: center;
  margin: var(--gap) 0 24px;
  padding-top: 24px;
  border-top: 1px solid var(--ks-line);
}
.group-heading strong {
  font-size: clamp(22px, 2vw, 32px);
  letter-spacing: -0.04em;
  font-weight: 500;
}
.group-heading > a {
  margin-left: auto;
  color: var(--green);
}
@media (max-width: 760px) {
  .group-heading nav {
    order: 1;
    width: 100%;
    justify-content: start;
  }
}
.intro {
  text-align: center;
  margin: var(--gap) auto;
}
h1,
h2 {
  letter-spacing: -0.055em;
  line-height: 1.1;
  font-weight: 600;
  text-wrap: balance;
}
h1 {
  font-size: clamp(38px, 4.9vw, 76px);
}
p {
  font-size: clamp(15px, 1.13vw, 18px);
  color: var(--muted);
  line-height: 1.72;
  text-wrap: pretty;
}
.intro p {
  margin: calc(2 * var(--ks-space)) auto calc(3 * var(--ks-space));
  max-width: 60ch;
  text-wrap: balance;
}
nav,
a,
.place,
.end {
  display: flex;
  align-items: center;
  gap: var(--ks-space);
}
nav {
  justify-content: center;
  flex-wrap: wrap;
}
a {
  font-size: 14px;
  font-weight: 500;
}
nav a,
.demo {
  border-radius: var(--ks-pill);
  padding: calc(1.5 * var(--ks-space)) calc(2.5 * var(--ks-space));
}
nav a {
  color: var(--green);
  background: var(--ks-sage);
}
nav a:hover {
  background: var(--ks-lime);
}
article {
  display: grid;
  grid-template-columns: 1.55fr 1fr;
  align-items: center;
  gap: var(--gap);
  scroll-margin-top: calc(var(--nav-height) + 2 * var(--ks-space));
}
article + article {
  margin-top: var(--gap);
  padding-top: var(--gap);
  border-top: 1px solid var(--ks-line);
}
.preview.stage {
  margin: 0;
  aspect-ratio: 1.95;
}
h2 {
  font-size: var(--ks-heading);
  margin: calc(2 * var(--ks-space)) 0;
}
.place {
  font-size: 13px;
  margin: calc(2 * var(--ks-space)) 0 calc(3 * var(--ks-space));
  color: var(--muted);
}
.place svg {
  flex: none;
  color: var(--green);
}
.demo {
  background: var(--green);
  color: white;
  width: fit-content;
  gap: calc(2 * var(--ks-space));
}
.demo:hover {
  background: var(--ks-ink);
}
.end {
  justify-content: space-between;
  flex-wrap: wrap;
  margin-top: var(--ks-section);
  background: var(--ks-ink);
  color: white;
  border-radius: var(--ks-radius);
  padding: clamp(24px, 3vw, 48px);
}
.end h2 {
  font-size: clamp(22px, 2.2vw, 32px);
  font-weight: 500;
  margin: 0;
  letter-spacing: -0.035em;
}
@media (min-width: 961px) {
  article:nth-of-type(even) {
    grid-template-columns: 1fr 1.55fr;
  }
  article:nth-of-type(even) .preview {
    order: 1;
  }
}
@media (max-width: 960px) {
  article {
    grid-template-columns: 1fr;
    gap: calc(3 * var(--ks-space));
  }
  .description {
    max-width: 60ch;
  }
}
@media (max-width: 600px) {
  .preview.stage {
    aspect-ratio: 1.17;
  }
  nav a {
    padding: calc(1.5 * var(--ks-space)) var(--ks-space);
    font-size: 13px;
    gap: 4px;
  }
  .end {
    gap: calc(3 * var(--ks-space));
  }
}
</style>
