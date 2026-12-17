<script setup lang="ts">
import SelectField from '~/components/ui/atoms/SelectField.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import BookingPayments from '~/features/payments/components/BookingPayments.vue'
import StayPrice from '~/features/units/components/StayPrice.vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { unitsApi } from '~/features/units/api/units.api'
import { collectPages } from '~/shared/api/client'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import { day, money } from '~/shared/utils/format'
import { statusCode } from '~/shared/utils/errors'
import { bookingsApi } from '../api/bookings.api'
import type { Booking, BookingChanges } from '../types/booking'

const props = defineProps<{ refresh: () => Promise<void> }>()
const context = useWorkspaceContext()
const api = bookingsApi(context.api)
const { dialog, mode, title, issue, busy, ready, edit, save } = useResourceDialog<Booking>(
  props.refresh,
  context.expired,
)
const booking = shallowRef<Booking>()
const showPayments = ref(false)
const manualPayments = String(useRuntimeConfig().public.manualPayments) === 'true'
let refreshBooking: AbortController | undefined

async function updatePaymentStatus() {
  const row = booking.value
  if (!row) return
  refreshBooking?.abort()
  refreshBooking = new AbortController()
  const { signal } = refreshBooking
  await Promise.all([
    props.refresh(),
    api
      .get(row.id, signal)
      .then(({ data }) => {
        if (!signal.aborted && booking.value?.id === row.id) booking.value = data
      })
      .catch((error) => {
        if (!signal.aborted && statusCode(error) === 401) context.expired()
      }),
  ])
}
onBeforeUnmount(() => refreshBooking?.abort())
const units = shallowRef<{ value: number; label: string; capacity?: number }[]>([])
const form = reactive({ unit_id: 0, check_in: '', check_out: '', guests: 1, internal_note: '' })
const editing = computed(() => mode.value === 'edit')
const active = computed(() => {
  const row = booking.value
  return (
    !!row &&
    ['pending', 'confirmed', 'checked_in'].includes(row.status) &&
    !(row.status === 'pending' && row.expires_at && Date.parse(row.expires_at) < Date.now())
  )
})
const capacity = computed(() => {
  const row = booking.value
  const unit = units.value.find((option) => option.value === form.unit_id)
  return row?.unit_id === form.unit_id && row.guests === form.guests ? undefined : unit?.capacity
})
const minCheckout = computed(() =>
  form.check_in ? new Date(Date.parse(form.check_in) + 86400000).toISOString().slice(0, 10) : undefined,
)
const changes = computed<BookingChanges>(() => {
  const row = booking.value
  if (!row) return {}
  const note = form.internal_note.trim() || null
  return {
    ...(active.value && {
      ...(form.unit_id !== row.unit_id && { unit_id: form.unit_id }),
      ...(row.status !== 'checked_in' && form.check_in !== row.check_in && { check_in: form.check_in }),
      ...(form.check_out !== row.check_out && { check_out: form.check_out }),
      ...(form.guests !== row.guests && { guests: Number(form.guests) }),
    }),
    ...(note !== (row.internal_note || null) && { internal_note: note }),
  }
})

function open(id: number) {
  refreshBooking?.abort()
  showPayments.value = false
  booking.value = undefined
  return edit('detail', 'Detail reservasi', undefined, async (signal) => {
    const { data } = await api.get(id, signal)
    if (!signal.aborted) booking.value = data
  })
}

function modify() {
  const row = booking.value
  if (!row || !context.can('bookings.update')) return
  Object.assign(form, {
    unit_id: row.unit_id,
    check_in: row.check_in,
    check_out: row.check_out,
    guests: row.guests,
    internal_note: row.internal_note ?? '',
  })
  units.value = [{ value: row.unit_id, label: row.unit_name }]
  return edit('edit', active.value ? 'Ubah reservasi' : 'Edit catatan internal', row, async (signal) => {
    if (!active.value || !context.can('units.view')) return
    const inventory = await collectPages((query) => unitsApi(context.api).list(query, signal))
    if (signal.aborted) return
    const choices = inventory.map((unit) => ({
      value: unit.id,
      label: unit.name + ' · #' + unit.id,
      capacity: unit.max_guests,
    }))
    units.value = choices.some((unit) => unit.value === row.unit_id)
      ? choices
      : [...units.value, ...choices]
  })
}
const fieldIssues: Record<string, string> = {
  unit_id: 'Unit tujuan tidak tersedia dalam cakupan akses Anda.',
  check_in: 'Periksa tanggal check-in dan status reservasi.',
  check_out: 'Check-out harus setelah check-in.',
  guests: 'Jumlah tamu melebihi kapasitas unit.',
  internal_note: 'Catatan internal maksimal 2.000 karakter.',
}

async function submit() {
  const row = booking.value
  if (!editing.value || !row || !context.can('bookings.update') || !Object.keys(changes.value).length)
    return
  let message = ''
  await save(async (signal) => {
    try {
      await api.update(row.id, changes.value, signal)
    } catch (error) {
      const field = (error as { data?: { data?: { field?: string } } }).data?.data?.field
      if (statusCode(error) === 409) {
        message =
          field === 'check_in'
            ? 'Tanggal atau unit tujuan sudah terisi. Pilih jadwal lain.'
            : 'Reservasi sudah berubah atau kedaluwarsa. Buka kembali detail untuk memeriksa statusnya.'
      } else if (statusCode(error) === 422 && field) {
        message = fieldIssues[field] ?? ''
      }
      throw error
    }
  })
  if (message) issue.value = message
}
defineExpose({ open })
</script>

<template>
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="booking?.booking_code"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    :disabled="!editing || !Object.keys(changes).length"
    :wide="editing && active"
    submit-label="Simpan perubahan"
    @submit="submit"
  >
    <template v-if="booking && !editing">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <strong>{{ booking.guest_name }}</strong>
        <StatusBadge :status="booking.status" />
      </div>
      <dl class="grid grid-cols-2 gap-3 text-sm">
        <div>
          <dt>Check-in</dt>
          <dd>{{ day(booking.check_in) }}</dd>
        </div>
        <div>
          <dt>Check-out</dt>
          <dd>{{ day(booking.check_out) }}</dd>
        </div>
        <div>
          <dt>Unit</dt>
          <dd>{{ booking.unit_name }}</dd>
        </div>
        <div>
          <dt>Jumlah tamu</dt>
          <dd>{{ booking.guests }}</dd>
        </div>
        <div class="col-span-full">
          <dt>Kontak tamu</dt>
          <dd>{{ booking.guest_email }}</dd>
          <dd v-if="booking.guest_phone">{{ booking.guest_phone }}</dd>
        </div>
        <div>
          <dt>Total reservasi</dt>
          <dd v-if="booking.nightly_rates?.length">
            <StayPrice
              :nights="booking.nightly_rates"
              :total="booking.total_price"
              :currency="booking.currency_code"
              label=""
            />
          </dd>
          <dd v-else>{{ money.format(booking.total_price) }}</dd>
        </div>
        <div>
          <dt>Sumber</dt>
          <dd>
            {{
              booking.source === 'villa_web'
                ? 'Website villa'
                : booking.source === 'erp_manual'
                  ? 'Manual'
                  : booking.source
            }}
          </dd>
        </div>
        <div class="col-span-full rounded-lg border border-default p-3">
          <dt>Catatan internal</dt>
          <dd class="whitespace-pre-wrap">{{ booking.internal_note || 'Belum ada catatan.' }}</dd>
        </div>
      </dl>
      <UButton
        v-if="manualPayments && context.can('payments.view')"
        type="button"
        variant="outline"
        :aria-expanded="showPayments"
        @click="showPayments = !showPayments"
        >{{ showPayments ? 'Sembunyikan pembayaran' : 'Lihat pembayaran' }}</UButton
      >
      <BookingPayments
        v-if="showPayments"
        :booking-id="booking.id"
        :booking-status="booking.status"
        @changed="updatePaymentStatus"
      />
      <UButton v-if="context.can('bookings.update')" type="button" variant="outline" @click="modify">
        {{ active ? 'Ubah reservasi' : 'Edit catatan internal' }}
      </UButton>
    </template>
    <template v-else-if="booking && editing">
      <template v-if="active">
        <label v-if="context.can('units.view')">
          Unit<SelectField v-model="form.unit_id" :options="units" name="unit_id" required />
        </label>
        <label>
          Jumlah tamu<input
            v-model.number="form.guests"
            type="number"
            min="1"
            :max="capacity"
            required
          />
        </label>
        <label>
          Check-in<input
            v-model="form.check_in"
            type="date"
            :disabled="booking.status === 'checked_in'"
            required
          />
        </label>
        <label
          >Check-out<input v-model="form.check_out" type="date" :min="minCheckout" required
        /></label>
        <p class="col-span-full">
          Malam yang tetap di unit yang sama mempertahankan harganya. Malam baru memakai tarif saat ini,
          dan pindah unit menghitung ulang semua malam.
        </p>
      </template>
      <label class="col-span-full">
        Catatan internal
        <textarea v-model="form.internal_note" maxlength="2000" rows="4" />
      </label>
      <p class="col-span-full">Catatan hanya terlihat oleh staf di console.</p>
    </template>
  </ResourceDialog>
</template>

<style scoped>
dt {
  color: var(--sub);
}
dd {
  overflow-wrap: anywhere;
  font-weight: 500;
}
</style>
