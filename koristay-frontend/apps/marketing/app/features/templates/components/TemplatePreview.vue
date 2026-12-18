<script setup lang="ts">
import '../../../../../../layers/shared/villa-themes.css'
import { demoUnits } from '../../../../../../layers/shared/demoUnits'
import {
  villaLayouts,
  demoProfiles,
  type VillaTemplate,
} from '../../../../../../layers/shared/templates'
const {
  theme,
  en = false,
  priority = false,
} = defineProps<{ theme: VillaTemplate; en?: boolean; priority?: boolean }>()
const currency = new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
})
const profile = computed(() => demoProfiles[theme])
</script>
<template>
  <div class="stage" :class="theme" :data-villa-layout="villaLayouts[theme]">
    <div v-for="device in ['desktop', 'phone']" :key="device" :class="device">
      <div class="chrome"><i /><i /><i /></div>
      <div
        class="viewport"
        tabindex="0"
        role="region"
        :aria-label="
          en
            ? profile.name + ' ' + device + ' preview'
            : 'Pratinjau ' + (device === 'phone' ? 'HP' : 'desktop') + ' ' + profile.name
        "
      >
        <div class="screen">
          <img
            class="photo"
            :src="'/images/' + profile.photo + '-sm.webp'"
            width="820"
            height="640"
            :loading="priority ? 'eager' : 'lazy'"
            :fetchpriority="priority ? 'high' : 'auto'"
            alt=""
          />
          <div class="mast" aria-hidden="true">
            <img src="/mark.svg" width="24" height="26" alt="" />{{ profile.name }}<span>EN</span
            ><b>{{ en ? 'Browse villas' : 'Pilihan villa' }} ↓</b>
          </div>
          <div class="headline">
            <small>{{ profile.location }}</small>
            <div class="title">{{ profile.name }}</div>
            <p>
              {{
                en
                  ? 'Choose a villa and book directly with our team.'
                  : 'Pilih villa dan pesan langsung dengan tim kami.'
              }}
            </p>
          </div>
        </div>
        <div class="units">{{ en ? 'Places to stay' : 'Pilihan menginap' }}</div>
        <div class="rooms">
          <div
            v-for="[slug, name, english, guests, price, image] in demoUnits[profile.inventory]"
            :key="slug"
          >
            <img :src="'/images/' + image + '-sm.webp'" width="820" height="640" loading="lazy" alt="" />
            <div>
              <strong>{{ en ? english : name }}</strong>
              <p>
                {{ guests }} {{ en ? 'guests' : 'tamu' }} · {{ currency.format(price) }} /
                {{ en ? 'night' : 'malam' }}
              </p>
            </div>
          </div>
        </div>
        <div class="credit">{{ profile.name }} · {{ profile.location }}</div>
      </div>
    </div>
  </div>
</template>
<style scoped>
.chrome,
.mast {
  display: flex;
  align-items: center;
}
.stage {
  container-type: inline-size;
  position: relative;
  overflow: hidden;
  isolation: isolate;
  aspect-ratio: 2.18;
  border-radius: 24px;
  margin-block: 32px 22px;
  background: linear-gradient(120deg, #d2e9ea, #a3ccc8);
  color: #103e4c;
  font-family: Georgia, serif;
}
.laras {
  background: linear-gradient(120deg, #f1e5d5, #d7bfa3);
  color: #482c20;
}
.rimba {
  background: linear-gradient(120deg, #e5edda, #b6cbb4);
  color: var(--ks-ink);
  font-family: var(--ks-font);
}
.desktop,
.phone {
  position: absolute;
  overflow: hidden;
  background: white;
  box-shadow: 0 2cqw 4cqw -1cqw #0e2e3240;
  font-size: 1cqw;
}
.desktop {
  left: 11%;
  top: 10%;
  height: 90%;
  width: 69%;
  border-radius: 1.2em;
}
.viewport {
  height: 100%;
  overflow-y: auto;
  scrollbar-width: thin;
  scrollbar-color: #78938a88 transparent;
}
.viewport:focus-visible {
  outline: 3px solid var(--green);
  outline-offset: -3px;
}
.desktop .viewport {
  height: calc(100% - 2.6em);
}
.rooms {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 1.25em;
  padding: 0 6% 5%;
}
.desktop .rooms {
  padding-right: 12%;
}
.desktop .rooms > div:only-child {
  grid-column: 1/-1;
  display: grid;
  grid-template-columns: 50% 1fr;
  align-items: center;
  gap: 2em;
  font-size: 1.2em;
}
.rooms img {
  width: 100%;
  aspect-ratio: 1.4;
  object-fit: cover;
  border-radius: 0.75em;
  margin-bottom: 0.7em;
}
.rooms strong {
  font-size: 1.25em;
  font-weight: 500;
}
.rooms p,
.credit {
  font: 0.85em/1.6 var(--ks-font);
  margin-top: 0.3em;
}
.credit {
  padding: 3% 6%;
  border-top: 1px solid var(--ks-line);
}
.phone .rooms {
  grid-template-columns: 1fr;
  font-size: 0.78em;
  padding: 0 7% 10%;
}
.phone .credit {
  font-size: 0.62em;
  padding: 7%;
}
.chrome {
  height: 2.6em;
  gap: 0.42em;
  padding: 0 1.2em;
}
.chrome i {
  width: 0.63em;
  height: 0.63em;
  background: #cbd5d3;
  border-radius: 50%;
}
.phone {
  right: 10%;
  bottom: 4%;
  width: 16%;
  height: 65%;
  border: 0.52em solid #16231f;
  border-radius: 2.6em;
  box-shadow: 0 1.2em 2.4em #07171755;
}
.phone .chrome,
.phone b {
  display: none;
}
.screen {
  color: white;
  position: relative;
  isolation: isolate;
  background: #173d3b;
  height: 31em;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 0 6% 5%;
}
.photo,
.screen::before {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  z-index: -2;
}
.screen::before {
  content: '';
  z-index: -1;
  background: linear-gradient(#061d29a8, transparent 38%, #051d17ce);
}
.mast {
  gap: 0.55em;
  height: 4.5em;
  font-size: 1.38em;
  letter-spacing: -0.035em;
  border-bottom: 1px solid #ffffff55;
}
.mast img {
  width: 1em;
}
.mast span,
.mast b,
small,
.headline p {
  font-family: var(--ks-font);
}
.mast span {
  margin-left: auto;
  font-size: 0.66em;
}
.mast b {
  font-size: 0.62em;
  font-weight: 500;
  color: #132e26;
  background: white;
  padding: 0.8em 1.5em;
  border-radius: 4em;
}
.headline small {
  font-size: 0.78em;
  text-transform: uppercase;
  letter-spacing: 0.15em;
}
.title {
  font-size: 4.6em;
  line-height: 1.1;
  letter-spacing: -0.045em;
  margin: 0.15em 0;
}
.units {
  font-size: 2em;
  padding: 4% 6%;
  letter-spacing: -0.04em;
  line-height: 1.1;
}
.pesisir .headline {
  margin: auto 0;
  text-align: center;
}
.pesisir .title {
  font-style: italic;
  font-size: 6em;
}
.pesisir .screen::before {
  background: linear-gradient(#001c33a6, #042f4094, #042f4099);
}
.laras .screen {
  background: #efe4d3;
  color: inherit;
}
.laras .screen::before {
  display: none;
}
.laras .photo {
  left: auto;
  width: 50%;
}
.laras .mast {
  border: 0;
}
.laras .mast img {
  filter: brightness(0.25);
}
.laras .mast span {
  color: white;
}
.laras .mast b {
  background: #482c20;
  color: white;
  border-radius: 0.25em;
}
.laras .headline {
  width: 47%;
  margin: auto 0;
}
.laras .title {
  font-size: 4em;
}
.phone .screen {
  height: 84%;
  padding: 0 7% 11%;
}
.phone .mast {
  font-size: 0.9em;
  height: 5em;
}
.phone small {
  font-size: 0.52em;
  letter-spacing: 0.08em;
}
.phone .title {
  font-size: 2em;
}
.phone p {
  font-size: 0.67em;
}
.phone .units {
  font-size: 1.34em;
  padding: 9% 7%;
}
.laras .phone .mast {
  height: 3.5em;
}
.laras .phone .mast span {
  color: inherit;
}
.laras .phone .photo {
  position: static;
  width: 100%;
  height: 42%;
  order: 1;
}
.laras .phone .headline {
  width: auto;
  order: 2;
}
.laras .phone .title {
  font-size: 1.6em;
}
@media (max-width: 900px) {
  .stage {
    margin-top: 20px;
    aspect-ratio: 1.95;
  }
  .desktop {
    left: 6%;
    width: 78%;
    font-size: 1.13cqw;
  }
  .phone {
    right: 6%;
    width: 18%;
    font-size: 1.06cqw;
  }
}
@media (max-width: 600px) {
  .stage {
    aspect-ratio: 1.17;
    border-radius: var(--ks-radius);
    margin-bottom: 16px;
  }
  .desktop {
    width: 92%;
    left: 4%;
    top: 7%;
    height: 72%;
    font-size: 1.34cqw;
  }
  .desktop .rooms {
    padding-right: 33%;
  }
  .phone {
    right: 7%;
    bottom: 4%;
    width: 25%;
    height: 55%;
    font-size: 1.47cqw;
  }
}
</style>
