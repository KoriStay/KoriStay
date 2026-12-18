<script setup lang="ts">
import VillaSite from '~/features/site/components/VillaSite.vue'
</script>
<template>
  <VillaSite :key="String($route.params.slug)" :property="String($route.params.slug)" />
</template>
