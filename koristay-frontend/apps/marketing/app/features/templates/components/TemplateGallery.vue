<script setup lang="ts">
import { useMarketingLocale } from '~/features/localization/composables/useMarketingLocale'
import TemplatePreview from '~/features/templates/components/TemplatePreview.vue'
import { templatePaths, templateDemo } from '~/features/templates/data/templateCatalog'
import { ArrowRight, ArrowUpRight, MapPin } from '@lucide/vue'
import {
  featuredTemplates,
  demoProfiles,
  type VillaTemplate,
} from '../../../../../../layers/shared/templates'
const { en, lang, t } = useMarketingLocale()

const selected = ref<VillaTemplate>('pesisir')
const profile = computed(() => demoProfiles[selected.value])
const { villaUrl } = useRuntimeConfig().public
const demoUrl = computed(() => templateDemo(villaUrl, selected.value, lang.value))
</script>

<template>
  <section aria-labelledby="template-title" class="gallery">
    <div class="toolbar">
      <div>
        <div class="ks-eyebrow">{{ t('Template website', 'Website templates') }}</div>
        <h2 id="template-title" class="ks-title">
          {{ t('Pilih gaya website.', 'Choose your website style.') }}
        </h2>
      </div>
      <div class="picker" role="group" :aria-label="t('Pilih template', 'Choose a template')">
        <button
          v-for="theme in featuredTemplates"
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
    <TemplatePreview id="devices" :key="selected" :theme="selected" :en="en" />
    <div class="caption">
      <div aria-live="polite" aria-atomic="true">
        <strong>{{ profile.name }}</strong>
        <span><MapPin :size="15" />{{ profile.location }}</span>
      </div>
      <div class="actions">
        <NuxtLink class="catalog" :to="templatePaths[lang] + '#' + selected"
          >{{ t('Semua template', 'All templates') }} <ArrowRight :size="17"
        /></NuxtLink>
        <a :href="demoUrl" target="_blank" rel="noopener"
          >{{ t('Buka demo', 'Open demo') }} <ArrowUpRight :size="17"
        /></a>
      </div>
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
.picker {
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
.actions {
  display: flex;
  align-items: center;
  gap: calc(2 * var(--ks-space));
  flex-wrap: wrap;
}
.caption .catalog {
  color: var(--green);
  background: transparent;
  padding-inline: 0;
}
.caption .catalog:hover {
  background: transparent;
  text-decoration: underline;
}
@media (max-width: 380px) {
  .actions {
    gap: var(--ks-space);
  }
  .caption a {
    font-size: 12px;
  }
}
</style>
