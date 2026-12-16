<script setup lang="ts">
import { useMarketingLocale } from '~/features/localization/composables/useMarketingLocale'
import ReservationPreview from '~/features/product-features/components/ReservationPreview.vue'
import { ArrowRight, CalendarDays, Globe2, Users, ArrowUpRight, ChevronRight } from '@lucide/vue'
const { en, t } = useMarketingLocale()

const features = [
  {
    id: 'calendar',
    label: t('Reservasi', 'Reservations'),
    icon: CalendarDays,
    text: t(
      'Pilih nama tamu untuk melihat tanggal menginap dan jumlah tamu.',
      'Choose a guest to see stay dates and party size.',
    ),
  },
  {
    id: 'website',
    label: t('Website villa', 'Villa website'),
    icon: Globe2,
    text: t(
      'Tampilkan kamar dan harga agar tamu bisa memesan langsung.',
      'Show rooms and rates so guests can book directly.',
    ),
  },
  {
    id: 'team',
    label: t('Akses tim', 'Team access'),
    icon: Users,
    text: t(
      'Pilih villa untuk melihat peran dan akses staf di tiap properti.',
      'Choose a villa to see staff roles and access at each property.',
    ),
  },
] as const
const active = ref<(typeof features)[number]['id']>('calendar')
const route = useRoute()
onMounted(() => {
  if (route.query.preview === 'team') active.value = 'team'
})
const { villaUrl } = useRuntimeConfig().public
const demoHref = computed(() => (en.value ? new URL('/en', villaUrl).href : villaUrl))
const teams = [
  {
    villa: 'Villa Teluk',
    people: [
      ['Dian Putri', t('Manajer', 'Manager')],
      ['Bayu Arif', t('Resepsionis', 'Front desk')],
      ['Maya Sari', 'Housekeeping'],
    ],
  },
  {
    villa: 'Villa Taman',
    people: [
      ['Dian Putri', t('Manajer', 'Manager')],
      ['Nadia Dewi', 'Housekeeping'],
      ['Rizal Hadi', t('Resepsionis', 'Front desk')],
    ],
  },
] as const
const property = ref(0)
const team = computed(() => teams[property.value]!)
</script>

<template>
  <section class="showcase" aria-labelledby="features-heading">
    <div class="intro">
      <div class="ks-eyebrow">{{ t('Fitur KoriStay', 'KoriStay features') }}</div>
      <h2 id="features-heading" class="ks-title">
        {{ t('Kelola villa', 'Manage villas') }}<br />{{ t('sehari-hari.', 'every day.') }}
      </h2>
      <div class="choices" role="group" :aria-label="t('Pilih fitur', 'Choose a feature')">
        <button
          v-for="feature in features"
          :key="feature.id"
          type="button"
          :aria-pressed="active === feature.id"
          aria-controls="feature-preview"
          @click="active = feature.id"
        >
          <span class="symbol"><component :is="feature.icon" :size="21" :stroke-width="1.7" /></span>
          <span class="name">{{ feature.label }}</span>
          <ChevronRight class="arrow" :size="18" />
          <span class="explanation">{{ feature.text }}</span>
        </button>
      </div>
      <div class="mobile-text">
        <p v-for="item in features" :key="item.id" :class="{ inactive: item.id !== active }">
          {{ item.text }}
        </p>
      </div>
      <NuxtLink class="more" :to="en ? '/en/features' : '/fitur'"
        >{{ t('Lihat semua fitur', 'Explore all features') }} <ArrowRight :size="17"
      /></NuxtLink>
    </div>
    <div
      id="feature-preview"
      class="stage"
      :aria-label="t('Pratinjau fitur', 'Feature preview')"
      role="region"
    >
      <div class="window">
        <div class="bar">
          <span class="brand"><span class="gate" />KoriStay</span>
          <span class="demo">{{ t('Data contoh', 'Sample data') }}</span>
        </div>
        <div class="panels">
          <ReservationPreview :class="{ inactive: active !== 'calendar' }" />
          <div :class="{ inactive: active !== 'website' }" class="website">
            <img
              v-if="active === 'website'"
              src="/images/suite-sm.webp"
              :alt="t('Kamar dengan teras menghadap taman', 'Bedroom with a terrace facing the garden')"
              width="820"
              height="640"
              loading="lazy"
            />
            <div>
              <p>Ubud, Bali</p>
              <h3>Rumah Sawah Ubud</h3>
              <a class="ks-button" :href="demoHref"
                >{{ t('Lihat website', 'View website') }} <ArrowUpRight :size="16"
              /></a>
            </div>
          </div>
          <div :class="{ inactive: active !== 'team' }" class="team">
            <h3>{{ t('Akses tim', 'Team access') }}</h3>
            <div class="switcher" role="group" :aria-label="t('Pilih properti', 'Choose a property')">
              <button
                v-for="(item, index) in teams"
                :key="item.villa"
                :aria-pressed="property === index"
                @click="property = index"
              >
                {{ item.villa }}
              </button>
            </div>
            <ul aria-live="polite">
              <li v-for="[person, role] in team.people" :key="person">
                <span class="initial">{{ person[0] }}</span>{{ person }}<span>{{ role }}</span>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.more {
  display: inline-flex;
  align-items: center;
  color: var(--green);
  gap: var(--ks-space);
  font-weight: 500;
  font-size: 14px;
  margin-top: calc(var(--ks-space) * 3);
}
.more:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}
.showcase {
  display: grid;
  grid-template-columns: minmax(0, 0.82fr) minmax(0, 1.5fr);
  align-items: center;
  gap: 5%;
  padding: var(--ks-section) 4%;
}
.ks-title {
  margin-bottom: 28px;
  line-height: 1.1;
}
.choices {
  border-bottom: 1px solid var(--ks-line);
}
.choices button {
  display: grid;
  grid-template-columns: auto 1fr auto;
  align-items: center;
  text-align: left;
  width: 100%;
  column-gap: 14px;
  border-top: 1px solid var(--ks-line);
  padding: 17px 0;
}
.name {
  font-size: clamp(16px, 1.4vw, 21px);
  font-weight: 500;
  letter-spacing: -0.025em;
}
.symbol,
.initial {
  display: grid;
  place-items: center;
  border-radius: 50%;
  width: 42px;
  height: 42px;
  color: var(--green);
  background: var(--ks-sage);
  transition:
    background var(--ks-motion),
    color var(--ks-motion);
}
.choices button:hover .symbol {
  background: var(--ks-lime);
}
.choices button[aria-pressed='true'] .symbol {
  background: var(--green);
  color: white;
}
.choices button[aria-pressed='true'] {
  color: var(--green);
}
.arrow {
  transition: transform var(--ks-motion);
}
[aria-pressed='true'] .arrow {
  transform: rotate(90deg);
}
.explanation,
.mobile-text {
  color: var(--muted);
  line-height: 1.7;
  font-size: clamp(13px, 1.04vw, 15px);
}
.explanation {
  grid-column: 2/-1;
  padding: 4px 0 6px;
}
[aria-pressed='false'] .explanation,
.mobile-text {
  display: none;
}
.panels {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}
.panels > * {
  grid-area: 1/1;
}
.inactive {
  visibility: hidden;
}
.stage {
  background:
    radial-gradient(ellipse at top right, #e3f6c7, transparent 72%),
    linear-gradient(145deg, #e7f2e5, #b4d6bf);
  padding: clamp(28px, 4vw, 66px) 6%;
  border-radius: 26px;
  container-type: inline-size;
}
.window {
  background: white;
  border-radius: var(--ks-radius);
  box-shadow:
    0 20px 45px -16px #25553344,
    0 2px 6px #2346200a;
  overflow: hidden;
  font-size: clamp(12px, 2.4cqw, 15px);
}
.bar,
.brand,
.team li,
.switcher {
  display: flex;
  align-items: center;
}
.bar {
  justify-content: space-between;
  padding: 1.1em 5%;
  border-bottom: 1px solid #e8eee7;
}
.brand {
  gap: 6px;
  font-size: 1.15em;
  letter-spacing: -0.055em;
  font-weight: 600;
}
.gate {
  width: 1.1em;
  height: 1.2em;
  background: var(--green);
  mask: url('/mark.svg') center/contain no-repeat;
}
.demo {
  font-size: 0.85em;
  color: var(--muted);
}
.website,
.team {
  min-height: 24em;
}
.website {
  display: flex;
  position: relative;
  isolation: isolate;
  align-items: end;
  color: white;
  padding: 7%;
  background: #173f33;
}
.website img,
.website::before {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  z-index: -2;
}
.website::before {
  content: '';
  background: linear-gradient(0deg, #061e19df, transparent 95%);
  z-index: -1;
}
.website h3 {
  font-size: 2.4em;
  letter-spacing: -0.04em;
  font-weight: 500;
}
.website .ks-button {
  margin-top: 1em;
  padding: 0.8em 1.3em;
  font-size: 1em;
}
.team {
  padding: 5%;
}
.team h3 {
  font-size: 1.3em;
  font-weight: 600;
}
.switcher {
  gap: 6px;
  margin: 1em 0;
}
.switcher button {
  border-radius: var(--ks-pill);
  padding: 0.65em 1em;
  background: var(--ks-sage);
}
.switcher button[aria-pressed='true'] {
  background: var(--green);
  color: white;
}
.team li {
  gap: var(--ks-space);
  border-top: 1px solid var(--ks-line);
  padding: 1em 0;
  font-weight: 500;
}
.initial {
  width: 2.4em;
  height: 2.4em;
}
.team li span:last-child {
  margin-left: auto;
  font-size: 0.9em;
  color: var(--muted);
  font-weight: 400;
}
@media (max-width: 1000px) {
  .showcase {
    gap: 3%;
    padding-inline: 2.5%;
  }
  .choices button {
    column-gap: var(--ks-space);
  }
  .explanation {
    grid-column: 1/-1;
    padding-top: 10px;
  }
  .stage {
    padding-inline: 4%;
  }
}
@media (max-width: 760px) {
  .showcase {
    grid-template-columns: 100%;
    gap: 20px;
    padding-inline: 3%;
  }
  .ks-title br {
    display: none;
  }
  .ks-title {
    margin-bottom: 22px;
  }
  .choices {
    display: flex;
    border: none;
    gap: 6px;
  }
  .choices button {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 10px 0;
    border: 1px solid var(--ks-line);
    border-radius: 12px;
    text-align: center;
  }
  .choices button[aria-pressed='true'] {
    background: var(--green);
    color: white;
    border-color: var(--green);
  }
  .choices button .symbol,
  .choices button:hover .symbol {
    background: none;
    color: inherit;
    width: auto;
    height: auto;
  }
  .name {
    font-size: clamp(11px, 3vw, 14px);
  }
  .explanation,
  .arrow {
    display: none;
  }
  .mobile-text p {
    grid-area: 1/1;
  }
  .mobile-text {
    display: grid;
    margin-top: 14px;
    min-height: 3.4em;
  }
  .stage {
    padding: 20px 4%;
    border-radius: var(--ks-radius);
  }
}
</style>
