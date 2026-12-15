<script setup lang="ts">
import { id } from '@nuxt/ui/locale'

useSeoMeta({ title: 'Workspace | KoriStay', robots: 'noindex, nofollow' })
</script>
<template>
  <UApp :locale="id"><NuxtPage /></UApp>
</template>
