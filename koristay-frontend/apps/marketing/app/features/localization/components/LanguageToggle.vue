<script setup lang="ts">
import type { LocalePaths } from '../types/locale'
// Vue Router treats the two locale aliases as the same route. Force the target path to render.
defineProps<{ paths: LocalePaths; en: boolean }>()
</script>

<template>
  <div class="language-toggle" :aria-label="en ? 'Page language' : 'Bahasa halaman'" role="group">
    <NuxtLink
      :to="{ path: paths.id, force: true }"
      hreflang="id"
      lang="id"
      :aria-current="!en ? 'page' : undefined"
      aria-label="Bahasa Indonesia"
      >ID</NuxtLink
    >
    <NuxtLink
      :to="{ path: paths.en, force: true }"
      hreflang="en"
      lang="en"
      :aria-current="en ? 'page' : undefined"
      aria-label="English"
      >EN</NuxtLink
    >
  </div>
</template>

<style scoped>
.language-toggle {
  display: inline-flex;
  align-items: center;
  overflow: hidden;
  border: 1px solid currentColor;
  border-radius: var(--ks-pill);
}
a {
  display: grid;
  place-items: center;
  min-width: 39px;
  min-height: 38px;
  padding: 4px 7px;
  font-size: 11px;
  font-weight: 600;
}
a[aria-current] {
  background: var(--language-active-bg, var(--ks-lime));
  color: var(--language-active-text, #10492c);
}
a:not([aria-current]):hover {
  background: var(--ks-sage);
  color: var(--green);
}
a:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: -4px;
}
</style>
