<script setup lang="ts">
import { RotateCcw, Check } from '@lucide/vue'
import {
  defaultTheme as defaults,
  type WebsiteTheme,
} from '../../../../../../layers/shared/website/content'
import { themeFields } from '../fields'
const props = defineProps<{ allowed: boolean; readonly: boolean }>()
const theme = defineModel<WebsiteTheme | null>({ required: true })
const headings: Record<keyof WebsiteTheme, string> = {
  heading_font: 'Huruf judul',
  heading_weight: 'Ketebalan judul',
  corners: 'Sudut kartu dan tombol',
  photo_shape: 'Bentuk foto utama',
}
const labels: Record<WebsiteTheme[keyof WebsiteTheme], string> = {
  template: 'Bawaan',
  sans: 'Poppins',
  serif: 'Georgia',
  regular: 'Sedang',
  bold: 'Tebal',
  square: 'Tegas',
  soft: 'Lembut',
  round: 'Bulat',
  plain: 'Ikuti sudut',
  arch: 'Lengkung',
}
const keys = Object.keys(themeFields) as (keyof WebsiteTheme)[]
const current = computed(() => theme.value ?? defaults)
const confirming = ref(false)
function select(key: keyof WebsiteTheme, option: WebsiteTheme[keyof WebsiteTheme]) {
  if (!props.allowed || props.readonly || !themeFields[key].options.includes(option)) return
  confirming.value = false
  const next = { ...current.value, [key]: option }
  theme.value = keys.every((k) => next[k] === defaults[k]) ? null : next
}
function resetTheme() {
  if (props.readonly) return
  theme.value = null
  confirming.value = false
}
</script>
<template>
  <div class="choices">
    <p>Gunakan Pratinjau untuk melihat hasilnya. Pilihan bawaan mengikuti template yang aktif.</p>
    <p v-if="!allowed" class="plan">
      {{
        theme
          ? 'Tema dari paket sebelumnya tetap digunakan. Anda bisa kembali ke tampilan bawaan.'
          : 'Ubah tema dengan paket Professional atau Business.'
      }}
    </p>
    <fieldset v-for="key in keys" :key="key" :disabled="readonly || !allowed">
      <legend>{{ headings[key] }}</legend>
      <div class="options">
        <button
          v-for="option in themeFields[key].options"
          :key="option"
          type="button"
          :class="option"
          :aria-pressed="current[key] === option"
          @click="select(key, option as WebsiteTheme[keyof WebsiteTheme])"
        >
          <Check v-if="current[key] === option" :size="15" aria-hidden="true" />
          <span v-if="option === 'template'" aria-hidden="true"><RotateCcw :size="18" /></span>
          <span v-else-if="key.startsWith('heading')" aria-hidden="true">Aa</span>
          <span v-else class="sample" aria-hidden="true" />
          {{ labels[option as WebsiteTheme[keyof WebsiteTheme]] }}
        </button>
      </div>
    </fieldset>
    <div v-if="theme && !readonly" class="flex flex-wrap items-center gap-3">
      <template v-if="confirming"
        ><span>Kembalikan semua pilihan ke bawaan template?</span>
        <UButton variant="outline" @click="confirming = false">Batal</UButton>
        <UButton @click="resetTheme">Ya, kembalikan</UButton></template
      >
      <UButton v-else variant="outline" @click="confirming = true"
        ><RotateCcw :size="15" />Kembali ke bawaan</UButton
      >
    </div>
  </div>
</template>
<style scoped>
.choices {
  display: grid;
  gap: 22px;
  font-size: 14px;
}
p {
  color: var(--sub);
}
.plan {
  background: var(--soft);
  padding: 12px;
  border-radius: 12px;
}
legend {
  font-weight: 600;
  margin-bottom: 10px;
}
.options {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(110px, 100%), 1fr));
  gap: 8px;
}
button[aria-pressed] {
  position: relative;
  display: grid;
  gap: 4px;
  justify-items: center;
  border: 1px solid var(--line);
  border-radius: 12px;
  padding: 12px 4px;
  font-size: 13px;
}
button[aria-pressed='true'],
button[aria-pressed]:enabled:hover {
  background: var(--soft);
  color: var(--accent);
  border-color: var(--accent);
}
button[aria-pressed] > svg {
  position: absolute;
  top: 8px;
  right: 8px;
}
.options span {
  height: 32px;
  display: grid;
  align-items: center;
  font-size: 22px;
  font-weight: 500;
}
.serif span {
  font-family: Georgia, serif;
}
.bold span {
  font-weight: 700;
}
.options .sample {
  width: 38px;
  background: currentColor;
  opacity: 0.75;
  height: 26px;
  margin-block: 3px;
}
.soft .sample {
  border-radius: 6px;
}
.round .sample {
  border-radius: 12px;
}
.plain .sample {
  background: none;
  border: 2px dashed currentColor;
}
.arch .sample {
  border-radius: 50% 50% 0 0;
}
</style>
