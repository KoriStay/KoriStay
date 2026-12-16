<script setup lang="ts">
import { guidePaths } from '~/features/guide/data/guide'
import { ArrowUpRight, MailOpen, Users, KeyRound } from '@lucide/vue'

const { consoleUrl } = useRuntimeConfig().public
const steps = [
  {
    title: 'Terima undangan',
    text: 'Buka tautan di email dan masuk dengan akun yang diundang sebagai pemilik villa.',
    photo: 'pool',
    alt: 'Villa dua lantai dengan kolam renang pribadi',
    icon: MailOpen,
    status: 'Undangan diterima',
    detail: 'Villa Nusa · Pemilik',
  },
  {
    title: 'Siapkan villa dan tim',
    text: 'Tambahkan properti, kaitkan unit yang tersedia, lalu undang staf sesuai peran dan lokasi kerja.',
    photo: 'suite',
    alt: 'Kamar villa yang sudah disiapkan untuk tamu',
    icon: Users,
    status: 'Akses staf diberikan',
    detail: 'Maya Sari · Housekeeping',
  },
  {
    title: 'Sambut tamu',
    text: 'Periksa tanggal reservasi dan unit yang dipesan. Saat tamu tiba, catat check-in.',
    photo: 'ocean',
    alt: 'Kamar villa dengan teras menghadap laut',
    icon: KeyRound,
    status: 'Check-in berhasil',
    detail: 'Bima · Villa Pantai · 2 malam',
  },
]
const current = ref(0)
const visited = ref(new Set([0]))
function showStep(index: number) {
  visited.value.add(index)
  current.value = index
}
const selected = computed(() => steps[current.value]!)
</script>

<template>
  <section class="process" aria-labelledby="process-title">
    <div class="intro">
      <div class="ks-eyebrow">Cara kerja</div>
      <h2 id="process-title" class="ks-title">Dari undangan sampai check-in.</h2>
    </div>
    <div id="step-preview" class="scene">
      <template v-for="(step, index) in steps" :key="step.photo">
        <img
          v-if="visited.has(index)"
          :src="'/images/' + step.photo + '-sm.webp'"
          :alt="step.alt"
          :aria-hidden="index !== current"
          :class="{ visible: index === current }"
          width="820"
          height="640"
          loading="lazy"
        />
      </template>
      <span class="tag">Contoh alur</span>
      <div class="notice" aria-live="polite" aria-atomic="true">
        <span class="icon"><component :is="selected.icon" :size="21" :stroke-width="1.7" /></span>
        <div>
          <strong>{{ selected.status }}</strong><span>{{ selected.detail }}</span>
        </div>
      </div>
    </div>
    <div class="steps">
      <ol>
        <li v-for="(step, index) in steps" :key="step.title">
          <button
            type="button"
            :aria-pressed="current === index"
            aria-controls="step-preview"
            :aria-describedby="'step-' + index"
            @click="showStep(index)"
          >
            <span class="number" aria-hidden="true">0{{ index + 1 }}</span
            >{{ step.title }}
          </button>
          <p :id="'step-' + index">{{ step.text }}</p>
        </li>
      </ol>
      <div class="links">
        <a :href="guidePaths.id">Baca panduan lengkap <ArrowUpRight :size="18" /></a>
        <a :href="consoleUrl">Masuk ke workspace <ArrowUpRight :size="18" /></a>
      </div>
    </div>
  </section>
</template>

<style scoped>
.process {
  display: grid;
  grid-template-columns: 1fr 1fr;
  grid-template-areas: 'scene intro' 'scene steps';
  column-gap: 6%;
  padding: clamp(28px, 4.3vw, 72px);
  border-radius: 26px;
  background: var(--ks-sage);
  --circle: clamp(36px, 3vw, 44px);
  --offset: calc(var(--circle) + 16px);
}
.intro {
  grid-area: intro;
}
.ks-title {
  max-width: 15ch;
  margin-bottom: clamp(18px, 2vw, 32px);
  line-height: 1.1;
}
.scene {
  grid-area: scene;
  position: relative;
  isolation: isolate;
  overflow: hidden;
  border-radius: var(--ks-radius);
  background: var(--ks-ink);
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  align-items: flex-start;
  padding: clamp(16px, 2vw, 32px);
}
.scene img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  z-index: -2;
  opacity: 0;
  transition: opacity 340ms ease;
}
.scene img.visible {
  opacity: 1;
}
.scene::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: linear-gradient(0deg, #081e1999, transparent 42%);
}
.tag {
  color: white;
  background: #10281fbd;
  border-radius: var(--ks-pill);
  padding: 7px 14px;
  font-size: 12px;
  font-weight: 500;
}
.notice {
  display: flex;
  align-items: center;
  gap: 12px;
  background: white;
  border-radius: 14px;
  padding: 16px 20px;
  box-shadow: 0 6px 20px #10251e22;
  font-size: clamp(13px, 1.1vw, 16px);
}
.notice strong {
  display: block;
  font-weight: 600;
  letter-spacing: -0.02em;
}
.notice div span {
  font-size: 0.88em;
  color: var(--muted);
}
.icon,
.number {
  display: grid;
  place-items: center;
  border-radius: 50%;
  width: var(--circle);
  height: var(--circle);
  flex: none;
  background: var(--ks-lime);
  color: var(--green);
}
.steps {
  grid-area: steps;
}
li {
  position: relative;
  padding-bottom: clamp(12px, 1.6vw, 24px);
}
li:not(:last-child)::before {
  content: '';
  position: absolute;
  top: var(--circle);
  bottom: 0;
  left: calc(var(--circle) / 2);
  width: 1px;
  background: #bbcebf;
}
button {
  display: flex;
  align-items: center;
  gap: 16px;
  text-align: left;
  font-size: clamp(16px, 1.38vw, 21px);
  font-weight: 500;
  letter-spacing: -0.025em;
  transition: color var(--ks-motion);
}
.number {
  background: transparent;
  border: 1px solid #adc3b2;
  font-size: 13px;
  font-weight: 600;
  transition:
    background var(--ks-motion),
    color var(--ks-motion);
}
button:hover .number {
  background: var(--ks-lime);
}
button[aria-pressed='true'] .number {
  background: var(--green);
  color: white;
  border-color: var(--green);
}
button[aria-pressed='true'],
button:hover {
  color: var(--green);
}
p {
  color: var(--muted);
  font-size: clamp(13px, 1vw, 16px);
  line-height: 1.65;
  padding-left: var(--offset);
  max-width: 52ch;
}
.links {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ks-space) calc(3 * var(--ks-space));
  margin: var(--ks-space) 0 0 var(--offset);
}
a {
  display: inline-flex;
  align-items: center;
  gap: 10px;

  font-weight: 500;
  font-size: 14px;
  color: var(--green);
}
a:hover {
  text-decoration: underline;
  text-underline-offset: 5px;
}
@media (max-width: 760px) {
  .process {
    grid-template-columns: 100%;
    grid-template-areas: 'intro' 'scene' 'steps';
    padding: 24px 5%;
    border-radius: var(--ks-radius);
    --circle: 34px;
    --offset: 46px;
  }
  .ks-title {
    max-width: 20ch;
  }
  .scene {
    height: clamp(180px, 52vw, 300px);
    margin-bottom: 20px;
    padding: 12px;
  }
  .notice {
    padding: 10px 12px;
    gap: 8px;
  }
  .tag {
    font-size: 11px;
    padding: 5px 10px;
  }
  button {
    gap: 12px;
  }
  p {
    max-width: none;
  }
  .links {
    margin-left: 0;
  }
}
</style>
