<script setup lang="ts">
defineProps<{ page: number; lastPage: number; loading: boolean }>()
const emit = defineEmits<{ change: [page: number] }>()
</script>

<template>
  <nav v-if="lastPage > 1" class="pagination" aria-label="Halaman data">
    <UButton :disabled="loading || page <= 1" @click="emit('change', page - 1)">Sebelumnya</UButton>
    {{ page }} / {{ lastPage }}
    <UButton :disabled="loading || page >= lastPage" @click="emit('change', page + 1)"
      >Berikutnya</UButton
    >
  </nav>
</template>
<style scoped>
.pagination {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 12px;
  padding-top: 20px;
  margin-bottom: 24px;
}
</style>
