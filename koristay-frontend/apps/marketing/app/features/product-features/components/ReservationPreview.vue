<script setup lang="ts">
import { useMarketingLocale } from '~/features/localization/composables/useMarketingLocale'
const { t } = useMarketingLocale()
const units = [
  { name: t('Villa Kolam', 'Pool Villa'), photo: 'pool' },
  { name: t('Suite Taman', 'Garden Suite'), photo: 'suite' },
  { name: t('Villa Pantai', 'Beach Villa'), photo: 'ocean' },
]
const firstDay = 14
const days = [t('Sen', 'Mon'), t('Sel', 'Tue'), t('Rab', 'Wed'), t('Kam', 'Thu'), t('Jum', 'Fri')]
const stays = [
  { guest: 'Alya Putri', unit: 0, arrival: 14, nights: 3, guests: 2 },
  { guest: 'Dimas', unit: 0, arrival: 17, nights: 2, guests: 4 },
  { guest: 'Rina Dewi', unit: 1, arrival: 15, nights: 3, guests: 2 },
  { guest: 'Bima', unit: 2, arrival: 14, nights: 2, guests: 2 },
  { guest: 'Nadia Sari', unit: 2, arrival: 16, nights: 3, guests: 3 },
]
const selected = ref(stays[0]!)
</script>

<template>
  <div class="calendar">
    <div class="heading">
      <h3>{{ t('Jadwal reservasi', 'Reservation calendar') }}</h3>
      <span>{{ t('Desember 2026', 'December 2026') }}</span>
    </div>
    <div class="schedule" role="group" :aria-label="t('Pilih reservasi', 'Choose a reservation')">
      <span class="label">{{ t('Unit villa', 'Villa units') }}</span>
      <span v-for="(day, i) in days" :key="day" class="day"
        >{{ day }}<b>{{ firstDay + i }}</b></span
      >
      <template v-for="(unit, index) in units" :key="unit.name">
        <span class="unit" :style="{ gridRow: index + 2 }">
          <NuxtImg
            densities="x1 x2"
            :src="'/images/' + unit.photo + '-sm.webp'"
            alt=""
            width="36"
            height="36"
            loading="lazy"
          />{{ unit.name }}
        </span>
        <div class="gridlines" :style="{ gridRow: index + 2 }" />
      </template>
      <button
        v-for="stay in stays"
        :key="stay.guest"
        :style="{
          gridRow: stay.unit + 2,
          gridColumn: stay.arrival - firstDay + 2 + ' / span ' + stay.nights,
        }"
        :aria-pressed="selected.guest === stay.guest"
        :aria-label="stay.guest + ', ' + units[stay.unit]!.name"
        @click="selected = stay"
      >
        {{ stay.guest }}
      </button>
    </div>
    <div class="detail" aria-live="polite">
      <div>
        <strong>{{ selected.guest }}</strong><span
          >{{ units[selected.unit]!.name }} · {{ selected.guests }} {{ t('tamu', 'guests') }}</span
        >
      </div>
      <div>
        <strong
          >{{ selected.arrival }}–{{ selected.arrival + selected.nights }} {{ t('Des', 'Dec') }}</strong
        ><span>{{ selected.nights }} {{ t('malam', 'nights') }}</span>
      </div>
    </div>
  </div>
</template>

<style scoped>
.calendar {
  padding: 0 5%;
  min-height: 24em;
}
.heading,
.detail,
.unit {
  display: flex;
  align-items: center;
}
.heading,
.detail {
  justify-content: space-between;
}
.heading {
  padding: 1.5em 0;
}
h3 {
  font-size: 1.25em;
  letter-spacing: -0.035em;
  font-weight: 600;
}
.heading span,
.detail span {
  color: var(--muted);
  font-size: 0.88em;
}
.schedule {
  display: grid;
  grid-template-columns: 29% repeat(5, minmax(0, 1fr));
  grid-template-rows: 4em repeat(3, 4.25em);
  border-block: 1px solid #e4ebe4;
}
.label,
.day {
  align-self: center;
  color: var(--muted);
  font-size: 0.85em;
}
.day {
  text-align: center;
}
.day b {
  display: block;
  color: var(--ks-ink);
  font-weight: 500;
  font-size: 1.18em;
}
.unit,
.gridlines {
  border-top: 1px solid #e4ebe4;
}
.unit {
  grid-column: 1;
  gap: 0.6em;
  font-size: 0.87em;
  font-weight: 500;
}
.unit img {
  width: 2.6em;
  height: 2.6em;
  border-radius: 7px;
  object-fit: cover;
}
.gridlines {
  grid-column: 2/-1;
  background: linear-gradient(to right, #e4ebe4 1px, transparent 1px) 0 0 / 20% 100%;
  border-right: 1px solid #e4ebe4;
}
button {
  z-index: 1;
  align-self: center;
  height: 3.2em;
  margin-inline: 3px;
  font-size: 0.85em;
  font-weight: 500;
  border-radius: 7px;
  color: #155634;
  background: #d7eedf;
  transition: background var(--ks-motion);
}
button:nth-of-type(2),
button:nth-of-type(4) {
  background: #ffebc9;
  color: #754511;
}
button:nth-of-type(3) {
  background: #e3e7ff;
  color: #414880;
}
button:hover {
  box-shadow: inset 0 0 0 1px currentColor;
}
button[aria-pressed='true'] {
  color: white;
  background: var(--green);
}
.detail {
  padding: 1.2em 0;
}
.detail strong,
.detail span {
  display: block;
}
.detail strong {
  font-weight: 600;
  margin-bottom: 0.2em;
}
.detail div:last-child {
  text-align: right;
}
@container (max-width:420px) {
  .unit img {
    display: none;
  }
  .unit {
    font-size: 0.84em;
  }
  button {
    font-size: 0.8em;
  }
  .heading span {
    font-size: 0.82em;
  }
}
</style>
