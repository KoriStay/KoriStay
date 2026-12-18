<script setup lang="ts">
import SectionImage from './SectionImage.vue'
import { Users, ChevronDown, ArrowUpRight } from '@lucide/vue'
import type { SiteUnit } from '../../../../shared/types/site'
const props = defineProps<{ units: SiteUnit[]; en: boolean }>()
const guests = ref(1)
const max = computed(() => Math.max(1, ...props.units.map((u) => u.capacity)))
watch(max, (n) => {
  guests.value = Math.min(guests.value, n)
})
const price = new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
})
</script>
<template>
  <div class="unit-head">
    <div><slot /></div>
    <label
      ><Users :size="18" /><select v-model="guests" :aria-label="en ? 'Guests' : 'Jumlah tamu'">
        <option v-for="n in max" :key="n" :value="n">
          {{ n }} {{ en ? (n === 1 ? 'guest' : 'guests') : 'tamu' }}
        </option></select
      ><ChevronDown :size="16"
    /></label>
  </div>
  <div class="rooms">
    <a
      v-for="room in units.filter((r) => r.capacity >= guests)"
      :key="room.id"
      :href="(en ? '/en' : '') + '/unit/' + encodeURIComponent(room.slug)"
    >
      <SectionImage
        v-if="room.photos?.length"
        :photo="room.photos[0]"
        :en="en"
        sizes="(max-width:760px) 88vw, 40vw"
      /><img
        v-else
        :src="'/images/' + room.image + '-sm.webp'"
        width="820"
        height="640"
        loading="lazy"
        :alt="en ? room.en : room.name"
      />
      <h3>{{ en ? room.en : room.name }} <ArrowUpRight :size="20" /></h3>
      <p>
        {{ room.capacity }} {{ en ? 'guests' : 'tamu' }} · {{ price.format(room.price) }} /
        {{ en ? 'night' : 'malam' }}
      </p>
    </a>
  </div>
</template>
<style scoped>
.unit-head,
label,
h3 {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}
.unit-head {
  flex-wrap: wrap;
  margin-bottom: 30px;
}
label {
  position: relative;
  border: 1px solid currentColor;
  border-radius: var(--corners);
  padding: 12px 18px;
  font: 500 14px var(--ks-font);
}
select {
  appearance: none;
  cursor: pointer;
  padding-right: 26px;
}
label svg:last-child {
  position: absolute;
  right: 16px;
  pointer-events: none;
}
.rooms {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 32px;
}
img {
  width: 100%;
  aspect-ratio: 1.4;
  object-fit: cover;
  border-radius: var(--corners);
}
h3 {
  margin: 18px 0 8px;
  font-size: 20px;
  font-weight: 500;
  letter-spacing: -0.025em;
}
p {
  font: 14px/1.7 var(--ks-font);
}
a:only-child {
  grid-column: 1/-1;
  display: grid;
  grid-template-columns: 1.2fr 1fr;
  column-gap: 6%;
  align-items: center;
}
a:only-child img {
  grid-row: span 2;
}
a:only-child h3 {
  align-self: end;
  font-size: clamp(24px, 3vw, 44px);
}
a:only-child p {
  align-self: start;
}
@media (max-width: 760px) {
  .rooms {
    grid-template-columns: 1fr;
  }
  a:only-child {
    display: block;
  }
}
</style>
