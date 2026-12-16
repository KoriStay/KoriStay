<script setup lang="ts">
defineProps<{ page: number; lastPage: number; loading: boolean }>()
const emit = defineEmits<{ change: [page: number] }>()
</script>

<template>
  <nav v-if="lastPage > 1" class="pagination" aria-label="Halaman data">
    <UButton variant="outline" :disabled="loading || page <= 1" @click="emit('change', page - 1)">Sebelumnya</UButton>
    <span aria-live="polite">{{ page }} / {{ lastPage }}</span>
    <UButton variant="outline" :disabled="loading || page >= lastPage" @click="emit('change', page + 1)"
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
  justify-content: center;
  color: var(--sub);
  font-variant-numeric: tabular-nums;
  font-size: 13px;
  margin-bottom: 24px;
}
.pagination :deep(button) {
  min-height: 44px;
  border-radius: 10px;
  color: var(--accent);
  background: white;
  --tw-ring-color: var(--line);
}
</style>
