<script setup lang="ts">
import { ArrowUpRight, MapPin } from '@lucide/vue'
import { villaTemplates, demoProfiles, type VillaTemplate } from '../../../../layers/shared/templates'

const selected = ref<VillaTemplate>('pesisir')
const profile = computed(() => demoProfiles[selected.value])
const { villaUrl } = useRuntimeConfig().public
const demoUrl = computed(() => {
  const url = new URL(villaUrl)
  if (profile.value.domain) url.hostname = profile.value.domain + '.' + url.hostname
  return url.href
})
</script>

<template>
  <section aria-labelledby="template-title" class="gallery">
    <div class="toolbar">
      <div>
        <div class="ks-eyebrow">Template website</div>
        <h2 id="template-title" class="ks-title">Pilih gaya website.</h2>
      </div>
      <div class="picker" role="group" aria-label="Pilih template">
        <button
          v-for="theme in villaTemplates"
          :key="theme"
          type="button"
          :aria-pressed="selected === theme"
          aria-controls="devices"
          @click="selected = theme"
        >
          {{ theme }}
        </button>
      </div>
    </div>
    <div id="devices" class="stage" :class="selected" aria-hidden="true">
      <div v-for="device in ['desktop', 'phone']" :key="device" :class="device">
        <div class="chrome"><i /><i /><i /></div>
        <div class="screen">
          <img
            class="photo"
            :src="'/images/' + profile.photo + '-sm.webp'"
            width="820"
            height="640"
            loading="lazy"
            alt=""
          />
          <div class="mast">
            <img src="/mark.svg" width="24" height="26" alt="" />{{ profile.name }}<span>EN</span
            ><b>Pilihan villa ↓</b>
          </div>
          <div class="headline">
            <small>{{ profile.location }}</small>
            <div class="title">{{ profile.name }}</div>
            <p>Pilih villa dan pesan langsung dengan tim kami.</p>
          </div>
        </div>
        <div class="units">Pilihan menginap</div>
      </div>
    </div>
    <div class="caption">
      <div aria-live="polite" aria-atomic="true">
        <strong>{{ profile.name }}</strong>
        <span><MapPin :size="15" />{{ profile.location }}</span>
      </div>
      <a :href="demoUrl" target="_blank" rel="noopener">Buka demo <ArrowUpRight :size="17" /></a>
    </div>
  </section>
</template>

<style scoped>
.gallery {
  padding: var(--ks-section) 4% 0;
}
.toolbar,
.caption,
.caption span,
.caption a,
.picker,
.chrome,
.mast {
  display: flex;
  align-items: center;
}
.toolbar,
.caption {
  justify-content: space-between;
  gap: 20px;
}
.ks-title {
  margin-bottom: 0;
}
.picker {
  border-radius: var(--ks-pill);
  background: var(--ks-sage);
  padding: 5px;
  align-self: end;
}
button {
  font-size: 14px;
  font-weight: 500;
  text-transform: capitalize;
  border-radius: var(--ks-pill);
  padding: 12px clamp(16px, 2vw, 32px);
  transition:
    background var(--ks-motion),
    color var(--ks-motion);
}
button:hover {
  background: #d9e8d4;
}
button[aria-pressed='true'],
.caption a {
  background: var(--green);
  color: white;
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
  width: 69%;
  border-radius: 1.2em;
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
.caption {
  padding-bottom: 28px;
  border-bottom: 1px solid var(--ks-line);
}
.caption strong {
  font-size: clamp(17px, 1.6vw, 24px);
  font-weight: 500;
  letter-spacing: -0.035em;
}
.caption span {
  margin-top: 5px;
  gap: 5px;
  color: var(--muted);
  font-size: 14px;
}
.caption a {
  padding: 14px 22px;
  border-radius: var(--ks-pill);
  font-weight: 500;
  gap: 10px;
  font-size: 14px;
  white-space: nowrap;
}
.caption a:hover {
  background: var(--ks-ink);
}
@media (max-width: 700px) {
  .toolbar {
    align-items: start;
    flex-direction: column;
  }
  .picker {
    align-self: start;
  }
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
  .gallery {
    padding-inline: 3%;
  }
  .picker {
    width: 100%;
  }
  button {
    flex: 1;
    padding: 10px 5px;
    font-size: 13px;
  }
  .stage {
    aspect-ratio: 1.17;
    border-radius: var(--ks-radius);
    margin-bottom: 16px;
  }
  .desktop {
    width: 92%;
    left: 4%;
    top: 7%;
    font-size: 1.34cqw;
  }
  .phone {
    right: 7%;
    bottom: 4%;
    width: 25%;
    height: 55%;
    font-size: 1.47cqw;
  }
  .caption {
    flex-direction: column;
    align-items: flex-start;
    gap: 14px;
  }
  .caption span {
    font-size: 12px;
  }
  .caption a {
    padding: 11px 15px;
    font-size: 13px;
    gap: 5px;
  }
}
</style>
