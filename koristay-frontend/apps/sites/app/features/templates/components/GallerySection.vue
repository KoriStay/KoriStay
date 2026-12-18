<script setup lang="ts">
import { ArrowLeft, ArrowRight } from '@lucide/vue'
import type { WebsitePhoto } from '../../../../shared/types/website'
import SectionImage from './SectionImage.vue'
defineProps<{ photos: WebsitePhoto[]; carousel: boolean; en: boolean }>()
const track = ref<HTMLElement>()
function move(direction: number) {
  const el = track.value
  if (!el) return
  const next = el.scrollLeft + direction * ((el.firstElementChild?.clientWidth || 0) + 16)
  const end = el.scrollWidth - el.clientWidth
  el.scrollTo({
    left:
      direction === 1 && el.scrollLeft >= end - 1
        ? 0
        : direction === -1 && el.scrollLeft <= 1
          ? end
          : next,
  })
}
</script>
<template>
  <div class="gallery-heading">
    <slot />
    <div v-if="carousel && photos.length > 1" class="controls">
      <button type="button" :aria-label="en ? 'Previous photo' : 'Foto sebelumnya'" @click="move(-1)">
        <ArrowLeft :size="20" />
      </button>
      <button type="button" :aria-label="en ? 'Next photo' : 'Foto berikutnya'" @click="move(1)">
        <ArrowRight :size="20" />
      </button>
    </div>
  </div>
  <div ref="track" class="images" :class="{ carousel }">
    <SectionImage
      v-for="(photo, i) in photos"
      :key="i"
      :photo="photo"
      :en="en"
      sizes="(max-width: 720px) 85vw, 44vw"
    />
  </div>
</template>
<style scoped>
.gallery-heading,
.controls,
button {
  display: flex;
  align-items: center;
  gap: 10px;
}
.gallery-heading {
  justify-content: space-between;
  flex-wrap: wrap;
  margin-bottom: 28px;
}
.controls {
  margin-left: auto;
}
button {
  width: 44px;
  height: 44px;
  justify-content: center;
  cursor: pointer;
  border-radius: 50%;
  border: 1px solid currentColor;
}
.images {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 16px;
}
img {
  border-radius: var(--corners);
  width: 100%;
  aspect-ratio: 1.45;
  object-fit: cover;
}
.images:not(.carousel) img:first-child:nth-last-child(odd) {
  grid-column: 1 / -1;
  aspect-ratio: 2.6;
}
@media (min-width: 761px) {
  .images:not(.carousel):has(img:nth-child(3):last-child) {
    grid-template-columns: 1.65fr 1fr;
  }
  .images:not(.carousel) img:first-child:nth-last-child(3) {
    grid-column: 1;
    grid-row: span 2;
    height: 100%;
    aspect-ratio: auto;
    min-height: 0;
  }
}
.carousel {
  display: flex;
  overflow-x: auto;
  scroll-snap-type: x mandatory;
  scrollbar-width: thin;
}
.carousel img {
  flex: none;
  width: 46%;
  scroll-snap-align: start;
}
@media (prefers-reduced-motion: no-preference) {
  .carousel {
    scroll-behavior: smooth;
  }
}
@media (max-width: 720px) {
  .carousel img {
    width: 85%;
  }
  .images:not(.carousel) img:first-child:nth-last-child(odd) {
    aspect-ratio: 1.55;
  }
  .images:not(.carousel) img {
    aspect-ratio: 1;
  }
}
</style>
