<script setup lang="ts">
import { paymentLabels } from '~/features/payments/types/payment'
import SelectField from '~/components/ui/atoms/SelectField.vue'
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import BookingDetailsDialog from './BookingDetailsDialog.vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import PlanButton from '~/features/plans/components/PlanButton.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import type { CollectionFilter } from '~/shared/types/api'

import { ArrowRight } from '@lucide/vue'
import { bookingsApi } from '../api/bookings.api'
import { unitsApi } from '~/features/units/api/units.api'
import StayPrice from '~/features/units/components/StayPrice.vue'
import { useStayQuote } from '~/features/units/composables/useStayQuote'
import type { Unit } from '~/features/units/types/unit'
import type { Booking, BookingInput, BookingTransition, BookingPreset } from '../types/booking'
import { collectPages } from '~/shared/api/client'
import { day, money } from '~/shared/utils/format'

const props = defineProps<{ guestEmail?: string }>()
const guest = ref(props.guestEmail)
const manualPayments = String(useRuntimeConfig().public.manualPayments) === 'true'
const details = ref<InstanceType<typeof BookingDetailsDialog>>()
const context = useWorkspaceContext()
const api = bookingsApi(context.api)
const { result, page, loading, message, failed, load } = useCollection<Booking>(
  (query, signal) => api.list(guest.value ? { ...query, guest_email: guest.value } : query, signal),
  context.expired,
)
const reload = () => load()
function clearGuest() {
  guest.value = undefined
  void load(1)
}
const {
  dialog,
  item,
  mode,
  title,
  issue,
  busy,
  ready,
  edit: begin,
  save: commit,
} = useResourceDialog<Booking>(reload, context.expired)
const filters: CollectionFilter[] = [
  {
    key: 'status',
    label: 'Semua status',
    kind: 'select',
    options: ['pending', 'confirmed', 'checked_in', 'completed', 'cancelled'].map((value) => ({
      value,
      label: value,
    })),
  },
  { key: 'check_in_from', label: 'Check-in dari', kind: 'date' },
  { key: 'check_in_to', label: 'Sampai', kind: 'date', minKey: 'check_in_from' },
]
if (manualPayments && context.can('payments.view')) {
  filters.push({
    key: 'transfer_proof',
    label: 'Semua bukti transfer',
    kind: 'select',
    options: [{ value: 'waiting', label: 'Menunggu verifikasi' }],
  })
}
defineExpose({ refresh: reload, loading, create: edit })

const options = ref<Unit[]>([])
interface BookingDraft extends Omit<BookingInput, 'unit_id'> {
  unit_id: number | ''
}
const form = reactive<BookingDraft>({
  unit_id: '',
  guests: 1,
  check_in: '',
  check_out: '',
  guest_name: '',
  guest_email: '',
  guest_phone: '',
  locale: 'id',
  internal_note: '',
})
const capacity = computed(
  () => options.value.find((unit) => unit.id === Number(form.unit_id))?.max_guests,
)
const firstCheckout = computed(() =>
  form.check_in ? new Date(Date.parse(form.check_in) + 86400000).toISOString().slice(0, 10) : undefined,
)
const { quote, state: quoteState } = useStayQuote(
  context.api,
  () => ({
    unitId: Number(form.unit_id) || undefined,
    checkIn: form.check_in,
    checkOut: form.check_out,
    enabled: mode.value === 'form' && context.can('units.view'),
  }),
  context.expired,
)
function edit(preset?: BookingPreset) {
  Object.assign(form, {
    unit_id: '',
    guests: 1,
    check_in: preset?.date ?? '',
    check_out: '',
    guest_name: '',
    guest_email: '',
    guest_phone: '',
    locale: 'id',
    internal_note: '',
  })
  options.value = []
  return begin('form', 'Tambah reservasi', undefined, async (signal) => {
    const propertyId = preset?.propertyId
    const inventory = await collectPages((query) =>
      unitsApi(context.api).list(propertyId ? { ...query, property_id: propertyId } : query, signal),
    )
    if (signal.aborted) return
    options.value = propertyId ? inventory.filter((unit) => unit.property_id === propertyId) : inventory
    if (preset?.unitId && options.value.some((unit) => unit.id === preset.unitId))
      form.unit_id = preset.unitId
  })
}
function transition(action: BookingTransition, label: string, row: Booking) {
  return begin(action, label, row)
}
function save() {
  return commit((signal) =>
    mode.value === 'form'
      ? api.create({ ...form, unit_id: Number(form.unit_id), guests: Number(form.guests) }, signal)
      : api.transition(item.value!.id, mode.value as BookingTransition, signal),
  )
}
</script>

<template>
  <ModuleFrame
    title="Reservasi"
    :hint="
      guest
        ? 'Riwayat reservasi · ' + guest
        : 'Pantau kedatangan tamu dan proses reservasi hingga selesai.'
    "
    search="Cari kode booking atau tamu"
    section="bookings"
    :result="result"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    :filters="filters"
    @filter="load(1, $event)"
    @page="load"
    @refresh="reload"
  >
    <template #actions
      ><UButton v-if="guest" variant="outline" @click="clearGuest">Semua reservasi</UButton>
      <PlanButton
        v-if="context.can('bookings.create') && context.can('units.view')"
        resource="bookings"
        @click="edit()"
        >Tambah reservasi</PlanButton
      ></template
    >
    <template #default="{ row }"
      ><header>
        <span class="avatar">{{ row.guest_name.slice(0, 1) }}</span>
        <div>
          <strong>{{ row.guest_name }}</strong><small>{{ row.booking_code }}</small>
        </div>
      </header>
      <div>
        <span>{{ day(row.check_in) }} <ArrowRight :size="14" /> {{ day(row.check_out) }}</span
        ><small
          >{{ row.guests }} tamu · {{ row.unit_name }} ·
          {{
            row.source === 'erp_manual'
              ? 'Manual'
              : row.source === 'villa_web'
                ? 'Website villa'
                : row.source
          }}</small
        >
      </div>
      <b>{{ money.format(row.total_price) }}</b>
      <div>
        <StatusBadge :status="row.status" />
        <small
          v-if="
            manualPayments && context.can('payments.view') && row.transfer_proof?.status === 'submitted'
          "
        >
          {{ row.transfer_proof.overdue ? 'Bukti perlu ditinjau' : 'Bukti menunggu verifikasi' }}
        </small>
        <small v-if="manualPayments && context.can('payments.view') && row.payment">{{
          paymentLabels[row.payment.status]
        }}</small>
      </div>
      <footer>
        <UButton variant="outline" @click="details?.open(row.id)">Detail</UButton>
        <UButton
          v-if="row.status === 'pending' && context.can('bookings.update')"
          @click="transition('confirm', 'Konfirmasi reservasi', row)"
          >Konfirmasi</UButton
        ><UButton
          v-if="row.status === 'confirmed' && context.can('bookings.check-in')"
          @click="transition('check-in', 'Check-in tamu', row)"
          >Check-in</UButton
        ><UButton
          v-if="row.status === 'checked_in' && context.can('bookings.check-in')"
          @click="transition('complete', 'Selesaikan reservasi', row)"
          >Selesai</UButton
        ><UButton
          v-if="['pending', 'confirmed'].includes(row.status) && context.can('bookings.cancel')"
          color="error"
          variant="outline"
          @click="transition('cancel', 'Batalkan reservasi', row)"
          >Batalkan</UButton
        >
      </footer></template
    >
  </ModuleFrame>
  <BookingDetailsDialog ref="details" :refresh="reload" />
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="item?.guest_name"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    wide
    :danger="mode === 'cancel'"
    :submit-label="mode === 'form' ? 'Simpan' : title"
    @submit="save"
  >
    <p v-if="mode === 'cancel'" class="warn">
      Reservasi akan dibatalkan dan jadwal unit akan dibuka kembali.
    </p>
    <template v-if="mode === 'form'">
      <label
        >Unit<SelectField
          v-model="form.unit_id"
          :options="
            options.map((option) => ({ value: option.id, label: option.name + ' · #' + option.id }))
          "
          :placeholder="options.length ? 'Pilih unit' : 'Tidak ada unit untuk dipilih'"
          name="unit_id"
          required
      /></label>
      <label
        >Jumlah tamu<input
          v-model="form.guests"
          name="guests"
          type="number"
          min="1"
          :max="capacity"
          required
      /></label>
      <label>Check-in<input v-model="form.check_in" type="date" name="check_in" required /></label>
      <label
        >Check-out<input
          v-model="form.check_out"
          type="date"
          name="check_out"
          :min="firstCheckout"
          required
      /></label>
      <label
        >Nama tamu<input v-model="form.guest_name" name="guest_name" maxlength="255" required
      /></label>
      <label
        >Email tamu<input v-model="form.guest_email" name="guest_email" type="email" required
      /></label>
      <label
        >Telepon tamu<input v-model="form.guest_phone" name="guest_phone" type="tel" maxlength="30"
      /></label>
      <label
        >Bahasa tamu<SelectField
          v-model="form.locale"
          :options="[
            { value: 'id', label: 'Indonesia' },
            { value: 'en', label: 'English' },
          ]"
          name="locale"
          required
      /></label>
      <label class="col-span-full">
        Catatan internal (opsional)
        <textarea v-model="form.internal_note" maxlength="2000" rows="3" />
      </label>
      <p v-if="quoteState === 'loading'" role="status">Menghitung harga…</p>
      <div v-else-if="quote" class="col-span-full grid gap-1">
        <StayPrice
          :nights="quote.nights"
          :total="quote.total_price"
          :currency="quote.currency_code"
          label="Perkiraan total"
        />
        <p v-if="!quote.meets_min_nights">
          Tamu website wajib menginap minimal {{ quote.min_nights }} malam untuk tanggal kedatangan ini.
          Staf tetap dapat mencatat reservasi ini.
        </p>
      </div>
      <p v-else-if="quoteState === 'error'">Harga belum dapat dihitung.</p>
      <p>Ketersediaan dan total harga diperiksa saat reservasi dibuat.</p>
    </template>
  </ResourceDialog>
</template>
