<script setup lang="ts">
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { day } from '~/shared/utils/format'
import { guestsApi } from '../api/guests.api'
import type { Guest } from '../types/guest'

const emit = defineEmits<{ reservations: [email: string] }>()
const context = useWorkspaceContext()
const api = guestsApi(context.api)
const { result, page, loading, message, failed, load } = useCollection<Guest>(
  (query, signal) => api.list(query, signal),
  context.expired,
)
// The guest's email is the list key within the active workspace.
const rows = computed(
  () =>
    result.value && {
      ...result.value,
      data: result.value.data.map((guest) => ({ ...guest, id: guest.email })),
    },
)
const refresh = () => load()
defineExpose({ refresh, loading })
</script>

<template>
  <ModuleFrame
    title="Daftar tamu"
    hint="Lihat kontak dan riwayat reservasi dari properti yang dapat Anda akses."
    section="guests"
    search="Cari nama, email, atau nomor HP"
    :result="rows"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    cards
    @filter="load(1, $event)"
    @page="load"
    @refresh="refresh"
  >
    <template #default="{ row }">
      <header>
        <span class="avatar" aria-hidden="true">{{ row.name.slice(0, 1) }}</span>
        <div>
          <strong>{{ row.name }}</strong
          ><small>{{ row.email }}</small>
        </div>
      </header>
      <p v-if="row.phone" class="col-span-full text-sm">{{ row.phone }}</p>
      <dl class="col-span-full grid grid-cols-2 gap-3 text-sm">
        <div>
          <dt>Total reservasi</dt>
          <dd>{{ row.bookings }}</dd>
        </div>
        <div>
          <dt>Check-in terakhir tercatat</dt>
          <dd>{{ day(row.last_check_in) }}</dd>
        </div>
      </dl>
      <footer>
        <UButton variant="outline" @click="emit('reservations', row.email)">Lihat reservasi</UButton>
      </footer>
    </template>
  </ModuleFrame>
</template>

<style scoped>
dt {
  color: var(--sub);
}
dd {
  font-weight: 600;
}
</style>
