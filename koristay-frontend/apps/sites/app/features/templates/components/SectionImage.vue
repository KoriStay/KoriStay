<script setup lang="ts">
import type { WebsitePhoto } from '../../../../shared/types/website'
import { local, language } from '../sections'
const props = defineProps<{ photo?: WebsitePhoto; en: boolean; sizes: string; priority?: boolean }>()
const variants = computed(() => props.photo?.variants.filter((v) => /^(https?:\/\/|\/[^/])/.test(v.url)))
</script>
<template>
  <img
    v-if="photo && variants?.length"
    :src="variants.at(-1)!.url"
    :srcset="variants.map((v) => v.url + ' ' + v.width + 'w').join(', ')"
    :sizes="sizes"
    :width="photo.width"
    :height="photo.height"
    :alt="local(photo.alt, en)"
    :lang="language(photo.alt, en)"
    :fetchpriority="priority ? 'high' : 'auto'"
    :loading="priority ? 'eager' : 'lazy'"
  />
</template>
