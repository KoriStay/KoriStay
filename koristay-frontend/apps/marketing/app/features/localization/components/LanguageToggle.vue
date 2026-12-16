<script setup lang="ts">
import type { LocalePaths } from '../types/locale'
defineProps<{ paths: LocalePaths; en: boolean }>()
</script>

<template>
  <div class="language-toggle" :aria-label="en ? 'Page language' : 'Bahasa halaman'" role="group">
    <a
      :href="paths.id"
      hreflang="id"
      lang="id"
      :aria-current="!en ? 'page' : undefined"
      aria-label="Bahasa Indonesia"
      >ID</a
    >
    <a
      :href="paths.en"
      hreflang="en"
      lang="en"
      :aria-current="en ? 'page' : undefined"
      aria-label="English"
      >EN</a
    >
  </div>
</template>

<style scoped>
.language-toggle {
  display: inline-flex;
  align-items: center;
  padding: 3px;
  border: 1px solid currentColor;
  border-radius: var(--ks-pill);
  gap: 2px;
}
a {
  display: grid;
  place-items: center;
  min-width: 35px;
  min-height: 32px;
  padding: 4px 7px;
  font-size: 11px;
  font-weight: 600;
  border-radius: var(--ks-pill);
}
a[aria-current] {
  background: var(--ks-sage);
  color: var(--green);
}
a:hover {
  background: var(--ks-sage);
  color: var(--green);
}
a:focus-visible {
  outline: 2px solid currentColor;
  outline-offset: 2px;
}
</style>
