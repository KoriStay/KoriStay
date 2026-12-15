<script setup lang="ts">
defineProps<{ total: number; loading: boolean; failed: boolean; noun: string }>()
defineEmits<{ retry: [] }>()
const page = defineModel<number>('page', { required: true })
</script>

<template>
  <UAlert
    v-if="failed"
    color="error"
    variant="subtle"
    icon="i-lucide-triangle-alert"
    :title="'Data ' + noun + ' tidak dapat dimuat'"
    description="Periksa koneksi atau akses workspace Anda."
    :actions="[
      { label: 'Coba lagi', color: 'neutral', variant: 'outline', onClick: () => $emit('retry') },
    ]"
  />
  <div v-else class="rounded-xl border border-default bg-default overflow-hidden">
    <slot />
  </div>
  <div class="flex flex-wrap items-center justify-between gap-3">
    <p v-if="!failed && !loading" class="text-sm text-muted">
      {{ total.toLocaleString('id-ID') }} {{ noun }}
    </p>
    <UPagination
      v-if="total > 20"
      v-model:page="page"
      :total="total"
      :items-per-page="20"
      class="ms-auto"
    />
  </div>
</template>
