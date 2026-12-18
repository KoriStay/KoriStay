<script setup lang="ts">
import { ArrowDown, ArrowUpRight, Check, MapPin } from '@lucide/vue'
import type { PublishedSite } from '../../../shared/types/site'
import type { WebsiteHome, WebsitePhoto } from '../../../shared/types/website'
import { local, language, sectionAnchor, visibleSections } from './sections'
import SectionImage from './components/SectionImage.vue'
import UnitCards from './components/UnitCards.vue'
import GallerySection from './components/GallerySection.vue'
import { themeStyle } from './theme'
import './pesisir/theme.css'
import './laras/theme.css'
import './rimba/theme.css'
const props = defineProps<{
  site: PublishedSite
  home: WebsiteHome
  en: boolean
  bookingStatusPath?: string
}>()
const rows = computed(() => visibleSections(props.site, props.home))
const hero = computed(() => rows.value.find((row) => row.section.type === 'hero')?.section)
const destination = computed(() => {
  const row = rows.value.find((row) => row.section.type === 'units')
  return row ? '#' + sectionAnchor(row.section) : null
})
function images(ids: string[]): WebsitePhoto[] {
  return ids.flatMap((id) => props.home.media[id] ?? [])
}
</script>
<template>
  <div
    class="villa-home"
    :data-custom-shape="(site.theme && site.theme.photo_shape !== 'template') || undefined"
    :data-custom-corners="(site.theme && site.theme.corners !== 'template') || undefined"
    :data-custom-weight="(site.theme && site.theme.heading_weight !== 'template') || undefined"
    :style="[
      themeStyle(site.theme),
      site.brand?.color
        ? { '--ink': site.brand.color, '--accent': site.brand.color, '--label': 'white' }
        : undefined,
    ]"
    :class="site.template"
  >
    <p v-if="site.demo" class="demo">
      {{
        en
          ? 'Demo site · Sample photos and rates. Booking is disabled.'
          : 'Situs contoh · Foto dan harga ilustrasi. Pemesanan dinonaktifkan.'
      }}
    </p>
    <div class="page">
      <header :class="{ overlay: rows[0]?.section.type === 'hero' }">
        <a class="brand" :href="en ? '/en' : '/'"
          ><SectionImage
            v-if="site.logo"
            :photo="site.logo"
            :en="en"
            sizes="40px"
            style="width: 40px; height: 40px; object-fit: contain; filter: none"
          /><img v-else src="/mark.svg" alt="" width="29" height="32" />{{ site.name }}</a
        >
        <details v-if="site.pages?.length" class="page-menu">
          <summary>Menu</summary>
          <nav>
            <a :href="en ? '/en' : '/'">{{ en ? 'Home' : 'Beranda' }}</a>
            <a
              v-for="p in site.pages"
              :key="p.slug"
              :aria-current="site.pageSlug === p.slug ? 'page' : undefined"
              :href="(en ? '/en/' : '/') + p.slug"
              :lang="language(p.title, en)"
              >{{ local(p.title, en) }}</a
            >
            <a v-if="bookingStatusPath" class="mobile-lookup" :href="bookingStatusPath">{{
              en ? 'Check booking' : 'Cek booking'
            }}</a>
          </nav>
        </details>
        <a v-if="bookingStatusPath" class="lookup" :href="bookingStatusPath">{{
          en ? 'Check booking' : 'Cek booking'
        }}</a>
        <a
          class="lang"
          :href="
            site.pageSlug
              ? (en ? '/' : '/en/') + site.pageSlug
              : site.propertySlug
                ? (en ? '' : '/en') + '/properti/' + site.propertySlug
                : en
                  ? '/'
                  : '/en'
          "
          :hreflang="en ? 'id' : 'en'"
          >{{ en ? 'ID' : 'EN' }}</a
        >
      </header>
      <h1 v-if="!hero" class="fallback">
        {{ site.pageTitle ? local(site.pageTitle, en) || site.name : site.name }}
      </h1>
      <section
        v-for="({ section, units, properties, amenities }, index) in rows"
        :id="sectionAnchor(section)"
        :key="section.id"
        :data-section="section.type"
        :class="section.type"
      >
        <template v-if="section.type === 'hero'">
          <SectionImage
            v-if="section.content.photo"
            :photo="home.media[section.content.photo]"
            :en="en"
            sizes="100vw"
            :priority="index === 0"
          />
          <div class="headline" :class="section.content.alignment">
            <div v-if="site.location" class="eyebrow"><MapPin :size="16" />{{ site.location }}</div>
            <h1 :lang="language(section.content.title, en)">
              {{ local(section.content.title, en) || site.name }}
            </h1>
            <p v-if="section.content.subtitle.id" :lang="language(section.content.subtitle, en)">
              {{ local(section.content.subtitle, en) }}
            </p>
            <a
              v-if="destination"
              class="action"
              :href="destination"
              :lang="language(section.content.button_label, en)"
              >{{ local(section.content.button_label, en) }}<ArrowDown :size="17"
            /></a>
          </div>
        </template>
        <template v-else-if="section.type === 'units'">
          <UnitCards :units="units" :en="en">
            <h2 v-if="section.content.heading.id" :lang="language(section.content.heading, en)">
              {{ local(section.content.heading, en) }}
            </h2>
            <p v-if="section.content.intro.id" :lang="language(section.content.intro, en)">
              {{ local(section.content.intro, en) }}
            </p>
          </UnitCards>
        </template>
        <template v-else-if="section.type === 'gallery'">
          <GallerySection
            :photos="images(section.content.photos)"
            :carousel="section.content.layout === 'carousel'"
            :en="en"
          >
            <h2 v-if="section.content.heading.id" :lang="language(section.content.heading, en)">
              {{ local(section.content.heading, en) }}
            </h2>
          </GallerySection>
        </template>
        <template v-else-if="section.type === 'text'">
          <SectionImage
            v-if="section.content.photo"
            :class="section.content.photo_side"
            :photo="home.media[section.content.photo]"
            :en="en"
            sizes="(max-width:720px) 90vw, 42vw"
          />
          <div>
            <h2 v-if="section.content.heading.id" :lang="language(section.content.heading, en)">
              {{ local(section.content.heading, en) }}
            </h2>
            <p :lang="language(section.content.body, en)">{{ local(section.content.body, en) }}</p>
          </div>
        </template>
        <template v-else>
          <h2 v-if="section.content.heading.id" :lang="language(section.content.heading, en)">
            {{ local(section.content.heading, en) }}
          </h2>
          <template v-if="section.type === 'amenities' || section.type === 'contact'">
            <p v-if="section.content.intro.id" :lang="language(section.content.intro, en)">
              {{ local(section.content.intro, en) }}
            </p>
            <ul v-if="section.type === 'amenities'">
              <li v-for="item in amenities" :key="item">
                <Check :size="18" />{{ item.replaceAll('_', ' ') }}
              </li>
            </ul>
            <ul v-else>
              <li v-if="home.contact.whatsapp">
                <a :href="'https://wa.me/' + home.contact.whatsapp.slice(1)"
                  >WhatsApp <ArrowUpRight :size="16"
                /></a>
              </li>
              <li v-if="home.contact.email">
                <a :href="'mailto:' + home.contact.email"
                  >{{ home.contact.email }} <ArrowUpRight :size="16"
                /></a>
              </li>
              <li v-if="home.contact.instagram">
                <a :href="'https://www.instagram.com/' + home.contact.instagram + '/'"
                  >Instagram <ArrowUpRight :size="16"
                /></a>
              </li>
            </ul>
          </template>
          <template v-else-if="section.type === 'faq'">
            <details v-for="item in section.content.items" :key="item.id">
              <summary :lang="language(item.content.question, en)">
                {{ local(item.content.question, en) }}
              </summary>
              <p :lang="language(item.content.answer, en)">{{ local(item.content.answer, en) }}</p>
            </details>
          </template>
          <template v-else-if="section.type === 'cta'">
            <SectionImage
              v-if="section.content.photo"
              :photo="home.media[section.content.photo]"
              :en="en"
              sizes="90vw"
            />
            <p v-if="section.content.text.id" :lang="language(section.content.text, en)">
              {{ local(section.content.text, en) }}
            </p>
            <a
              v-if="destination"
              class="action"
              :href="destination"
              :lang="language(section.content.button_label, en)"
              >{{ local(section.content.button_label, en) }}<ArrowUpRight :size="18"
            /></a>
          </template>
          <template v-else-if="section.type === 'location' || section.type === 'rules'">
            <article v-for="property in properties" :key="property.id">
              <h3 v-if="home.properties.length > 1">
                <a v-if="property.slug" :href="(en ? '/en' : '') + '/properti/' + property.slug"
                  >{{ property.name }} <ArrowUpRight :size="16" /></a
                ><template v-else>{{ property.name }}</template>
              </h3>
              <template v-if="section.type === 'location'">
                <p>{{ property.address }}</p>
                <p v-if="property.directions.id" :lang="language(property.directions, en)">
                  {{ local(property.directions, en) }}
                </p>
                <a
                  v-if="section.content.show_map && property.coordinates"
                  :href="
                    'https://www.google.com/maps/search/?api=1&query=' +
                    property.coordinates.latitude +
                    ',' +
                    property.coordinates.longitude
                  "
                  ><MapPin :size="18" />{{ en ? 'View map' : 'Lihat peta' }}</a
                >
              </template>
              <template v-else>
                <p v-if="property.checkIn">Check-in · {{ property.checkIn }}</p>
                <p v-if="property.checkOut">Check-out · {{ property.checkOut }}</p>
                <p v-if="property.rules.id" :lang="language(property.rules, en)">
                  {{ local(property.rules, en) }}
                </p>
              </template>
            </article>
          </template>
        </template>
      </section>
      <p v-if="!site.units.length" class="empty">
        {{ en ? 'No matching stays.' : 'Belum ada unit yang sesuai.' }}
      </p>
    </div>
    <footer>
      {{
        [site.legal?.entity || site.name, site.legal?.address || site.location]
          .filter(Boolean)
          .join(' · ')
      }}
    </footer>
  </div>
</template>
<style scoped src="./sections.css"></style>

<style scoped>
.page-menu {
  position: relative;
  font-size: 14px;
  flex-shrink: 0;
}
.page-menu summary {
  cursor: pointer;
  padding: 8px 0;
}
.page-menu nav {
  position: absolute;
  z-index: 10;
  right: 0;
  top: 100%;
  width: min(255px, 55vw);
  max-height: 60vh;
  overflow: auto;
  background: white;
  color: #163729;
  box-shadow: 0 12px 36px #0002;
  border-radius: 12px;
  padding: 8px;
}
.page-menu nav a {
  display: block;
  padding: 10px;
  overflow-wrap: anywhere;
  color: inherit;
}
@media (min-width: 601px) {
  .page-menu nav a.mobile-lookup {
    display: none;
  }
}
@media (max-width: 600px) {
  .page-menu + .lookup {
    display: none;
  }
  .page-menu nav {
    width: min(255px, 68vw);
  }
}
.page-menu nav a:hover,
.page-menu nav a[aria-current] {
  background: #eef5ec;
  border-radius: 6px;
}
</style>
