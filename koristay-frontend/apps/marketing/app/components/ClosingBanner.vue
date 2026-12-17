<script setup lang="ts">
import { useMarketingUser } from '~/features/account/composables/useMarketingUser'
import { useMarketingLocale } from '~/features/localization/composables/useMarketingLocale'
import { ArrowUpRight, ArrowRight } from '@lucide/vue'
const userName = useMarketingUser()
const { en, t } = useMarketingLocale()
const { villaUrl, consoleUrl } = useRuntimeConfig().public
const demoHref = computed(() => (en.value ? new URL('/en', villaUrl).href : villaUrl))
</script>

<template>
  <section class="closing" aria-labelledby="closing-title">
    <picture>
      <source media="(max-width:650px)" srcset="/images/bay-sm.webp" />
      <img src="/images/bay.webp" width="1820" height="1180" loading="lazy" alt="" />
    </picture>
    <div class="ks-eyebrow">{{ t('Website villa Anda', 'Your villa website') }}</div>
    <h2 id="closing-title" class="ks-title">
      {{ t('Lihat dari sisi tamu.', 'See it as your guests do.') }}
    </h2>
    <p>
      {{
        t(
          'Coba pilih villa, atur jumlah tamu, dan lihat harga per malam di website contoh.',
          'Choose a villa, set the party size and explore nightly rates on our demo website.',
        )
      }}
    </p>
    <div class="actions">
      <a class="ks-button" :href="demoHref" target="_blank" rel="noopener"
        >{{ t('Buka demo villa', 'Open villa demo') }} <ArrowUpRight :size="18"
      /></a>
      <a class="login" :href="consoleUrl"
        >{{
          userName
            ? t('Buka dashboard', 'Open dashboard')
            : t('Sudah diundang? Masuk', 'Already invited? Sign in')
        }}
        <ArrowRight :size="17"
      /></a>
    </div>
  </section>
</template>

<style scoped>
.closing {
  isolation: isolate;
  position: relative;
  overflow: hidden;
  border-radius: 26px;
  background: #113d30;
  color: white;
  padding: clamp(50px, 6vw, 98px) 6%;
  margin-bottom: clamp(20px, 2.5vw, 42px);
}
picture,
img,
.closing::before {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  z-index: -2;
}
.closing::before {
  content: '';
  background: linear-gradient(90deg, #071e1bf5, #0b2f29b8 48%, #0b2a231a);
  z-index: -1;
}
.ks-eyebrow {
  color: var(--ks-lime);
}
.ks-title {
  margin: 18px 0;
}
p {
  max-width: 45ch;
  font-size: clamp(15px, 1.2vw, 18px);
  line-height: 1.7;
}
.actions,
.login {
  display: flex;
  align-items: center;
}
.actions {
  margin-top: 30px;
  gap: 26px;
  flex-wrap: wrap;
}
.login {
  font-weight: 500;
  font-size: 14px;
  gap: 8px;
}
.login:hover {
  text-decoration: underline;
  text-underline-offset: 5px;
}
@media (max-width: 650px) {
  .closing {
    border-radius: var(--ks-radius);
    padding: 42px 6%;
  }
  .closing::before {
    background: linear-gradient(90deg, #071e1bed, #0b2f2999);
  }
  .actions {
    flex-direction: column;
    align-items: start;
    gap: 20px;
  }
  .login {
    font-size: 13px;
  }
}
</style>
