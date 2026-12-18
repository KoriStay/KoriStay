<script setup lang="ts">
import VillaSite from '~/features/site/components/VillaSite.vue'
const route = useRoute()
</script>
<template><VillaSite :key="route.path" :page-slug="String(route.params.pageSlug)" /></template>
