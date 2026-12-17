<script setup lang="ts">
import { useMarketingLocale } from '~/features/localization/composables/useMarketingLocale'
import FaqList from '~/features/faq/components/FaqList.vue'
import { ArrowRight } from '@lucide/vue'
import { faqGroups } from '~/features/faq/data/faq'
import { faqPaths } from '~/features/faq/data/faqPaths'
const { lang, t } = useMarketingLocale()
const questions = computed(() =>
  faqGroups(lang.value)
    .flatMap((group) => group.items)
    .filter((item) => item.home),
)
</script>
<template>
  <section class="faq" aria-labelledby="faq-title">
    <div>
      <div class="ks-eyebrow">FAQ</div>
      <h2 id="faq-title" class="ks-title">{{ t('Pertanyaan umum.', 'Common questions.') }}</h2>
      <NuxtLink :to="faqPaths[lang]"
        >{{ t('Lihat semua FAQ', 'Browse all FAQs') }} <ArrowRight :size="17"
      /></NuxtLink>
    </div>
    <FaqList :questions="questions" />
  </section>
</template>

<style scoped>
.faq {
  display: grid;
  grid-template-columns: 1fr 2fr;
  gap: 6%;
  padding: var(--ks-section) 4%;
}
.ks-title {
  max-width: 11ch;
  margin-bottom: 0;
}
a {
  display: inline-flex;
  align-items: center;
  gap: var(--ks-space);
  font-size: 14px;
  font-weight: 500;
  color: var(--green);
  margin-top: calc(2 * var(--ks-space));
}
a:hover {
  text-decoration: underline;
}
@media (max-width: 760px) {
  .faq {
    grid-template-columns: 100%;
    gap: 24px;
    padding-inline: 3%;
  }
  .ks-title {
    max-width: none;
  }
}
</style>
