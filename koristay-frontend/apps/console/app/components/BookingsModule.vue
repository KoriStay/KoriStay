<script setup lang="ts">
import * as z from 'zod'
import type { DropdownMenuItem, FormSubmitEvent, TableColumn } from '@nuxt/ui'

type Booking = {
  id: number
  booking_code: string
  status: string
  source?: string
  unit_id: number
  property_id?: string | null
  check_in: string
  check_out: string
  guests: number
  guest_name: string
  guest_email?: string
  guest_phone?: string | null
  total_price?: number
  expires_at?: string | null
  created_at?: string
}
type Unit = { id: number; name: string; base_price?: number; max_guests?: number }
type Page<T> = { data: T[]; meta: { total: number; last_page: number } }
type Step = { key: string; label: string; done: string; permission: string; color?: 'error' }

const { slug, can, api } = useConsole()
const toast = useToast()
// Dipasang ulang setiap workspace berganti. Respons yang tiba setelah itu dibuang.
const tenant = slug.value
let generation = 0
let alive = true
onBeforeUnmount(() => {
  alive = false
  generation++
})

const statuses = [
  { label: 'Menunggu', value: 'pending', color: 'warning' as const },
  { label: 'Dikonfirmasi', value: 'confirmed', color: 'info' as const },
  { label: 'Check-in', value: 'checked_in', color: 'primary' as const },
  { label: 'Selesai', value: 'completed', color: 'success' as const },
  { label: 'Dibatalkan', value: 'cancelled', color: 'neutral' as const },
]
const sources: Record<string, string> = {
  villa_web: 'Website villa',
  marketplace: 'Marketplace',
  erp_manual: 'Manual',
}
const sorts = [
  { label: 'Check-in terbaru', value: '-check_in' },
  { label: 'Check-in terlama', value: 'check_in' },
  { label: 'Dibuat terbaru', value: '-created_at' },
]
const steps: Record<string, Step[]> = {
  pending: [
    {
      key: 'confirm',
      label: 'Konfirmasi',
      done: 'Reservasi dikonfirmasi',
      permission: 'bookings.update',
    },
    {
      key: 'cancel',
      label: 'Batalkan',
      done: 'Reservasi dibatalkan',
      permission: 'bookings.cancel',
      color: 'error',
    },
  ],
  confirmed: [
    { key: 'check-in', label: 'Check-in', done: 'Tamu check-in', permission: 'bookings.check-in' },
    {
      key: 'cancel',
      label: 'Batalkan',
      done: 'Reservasi dibatalkan',
      permission: 'bookings.cancel',
      color: 'error',
    },
  ],
  checked_in: [
    { key: 'complete', label: 'Selesaikan', done: 'Reservasi selesai', permission: 'bookings.check-in' },
  ],
}
const allowed = (row: Booking) => (steps[row.status] || []).filter((s) => can(s.permission))
const statusOf = (value: string) => statuses.find((s) => s.value === value)

// Tanggal menginap tidak punya zona waktu, jadi diformat sebagai UTC supaya tidak bergeser.
const day = (iso: string) =>
  new Date(iso + 'T00:00:00Z').toLocaleDateString('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  })
const nights = (from: string, to: string) =>
  Math.round((Date.parse(to + 'T00:00:00Z') - Date.parse(from + 'T00:00:00Z')) / 86400000)
const money = (value?: number) =>
  value === undefined || value === null ? '—' : 'Rp' + value.toLocaleString('id-ID')
const moment = (iso?: string | null) =>
  iso
    ? new Date(iso).toLocaleString('id-ID', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
      })
    : '—'

const status = ref('all')
const from = ref('')
const to = ref('')
const sort = ref('-check_in')
const page = ref(1)
const rows = ref<Booking[]>([])
const total = ref(0)
const loading = ref(true)
const failed = ref(false)

async function load() {
  const version = ++generation
  loading.value = true
  failed.value = false
  const query: Record<string, unknown> = { page: page.value, sort: sort.value }
  if (status.value !== 'all') query.status = status.value
  if (from.value) query.from = from.value
  if (to.value) query.to = to.value
  try {
    const res = await api<Page<Booking>>('erp/bookings', { query }, tenant)
    if (version !== generation) return
    rows.value = res.data
    total.value = res.meta.total
  } catch {
    if (version !== generation) return
    rows.value = []
    total.value = 0
    failed.value = true
  } finally {
    if (version === generation) loading.value = false
  }
}
watch([status, from, to, sort], () => (page.value === 1 ? load() : (page.value = 1)))
watch(page, load)
const filtered = computed(() => status.value !== 'all' || !!from.value || !!to.value)
function clear() {
  status.value = 'all'
  from.value = ''
  to.value = ''
}

// Nama unit hanya tersedia bila role punya units.view. Tanpa itu tabel menampilkan nomor unit.
const units = ref<Unit[]>([])
const unitsReady = ref(false)
async function loadUnits() {
  if (!can('units.view')) return
  try {
    const list: Unit[] = []
    for (let i = 1; i <= 10; i++) {
      const res = await api<Page<Unit>>('erp/units', { query: { page: i } }, tenant)
      list.push(...res.data)
      if (i >= res.meta.last_page) break
    }
    if (!alive) return
    units.value = list
    unitsReady.value = true
  } catch {
    // Tabel tetap berguna tanpa nama unit.
  }
}
const unitName = (id: number) => units.value.find((u) => u.id === id)?.name || 'Unit #' + id
const mayCreate = computed(() => can('bookings.create') && unitsReady.value && units.value.length > 0)

const wide = { th: 'hidden lg:table-cell', td: 'hidden lg:table-cell' }
const mid = { th: 'hidden sm:table-cell', td: 'hidden sm:table-cell' }
const columns: TableColumn<Booking>[] = [
  { accessorKey: 'guest_name', header: 'Tamu' },
  { accessorKey: 'unit_id', header: 'Unit', meta: { class: wide } },
  { accessorKey: 'check_in', header: 'Menginap', meta: { class: mid } },
  { accessorKey: 'total_price', header: 'Total', meta: { class: wide } },
  { accessorKey: 'source', header: 'Sumber', meta: { class: wide } },
  { accessorKey: 'status', header: 'Status' },
  { id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') },
]
function actions(row: Booking): DropdownMenuItem[][] {
  const list: DropdownMenuItem[][] = [
    [{ label: 'Lihat detail', icon: 'i-lucide-eye', onSelect: () => (detail.value = row) }],
  ]
  const next = allowed(row)
  if (next.length)
    list.push(next.map((s) => ({ label: s.label, color: s.color, onSelect: () => ask(row, s) })))
  return list
}

const detail = ref<Booking>()
const pending = ref<{ row: Booking; step: Step }>()
const working = ref(false)
const stepIssue = ref('')
function ask(row: Booking, step: Step) {
  stepIssue.value = ''
  pending.value = { row, step }
}
async function run() {
  const { row, step } = pending.value!
  working.value = true
  stepIssue.value = ''
  try {
    const res = await api<{ data: Booking }>(
      'erp/bookings/' + row.id + '/' + step.key,
      { method: 'POST', body: {} },
      tenant,
    )
    pending.value = undefined
    if (detail.value?.id === row.id) detail.value = res.data
    toast.add({ title: step.done, icon: 'i-lucide-check', color: 'success' })
    await load()
  } catch (err) {
    const code = (err as { statusCode?: number }).statusCode
    if (code === 409) {
      stepIssue.value = 'Status reservasi sudah berubah. Daftar dimuat ulang.'
      detail.value = undefined
      await load()
    } else
      stepIssue.value =
        code === 403
          ? 'Tindakan ini di luar izin Anda.'
          : code === 404
            ? 'Reservasi tidak lagi tersedia untuk Anda.'
            : 'Tindakan gagal. Coba lagi.'
  } finally {
    working.value = false
  }
}

const today = new Date().toLocaleDateString('en-CA')
const date = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, 'Pilih tanggal')
const schema = z
  .object({
    unit_id: z.number({ error: 'Pilih unit' }).int().min(1, 'Pilih unit'),
    check_in: date,
    check_out: date,
    guests: z.number({ error: 'Isi jumlah tamu' }).int().min(1, 'Minimal 1 tamu'),
    guest_name: z.string().trim().min(1, 'Nama tamu wajib diisi').max(255),
    guest_email: z.email('Email tidak valid').max(255),
    guest_phone: z.string().trim().max(30, 'Maksimal 30 karakter'),
  })
  .refine((v) => !v.check_in || !v.check_out || v.check_out > v.check_in, {
    path: ['check_out'],
    message: 'Check-out harus setelah check-in',
  })
type Form = z.output<typeof schema>
const blank = () => ({
  unit_id: undefined as number | undefined,
  check_in: '',
  check_out: '',
  guests: 1,
  guest_name: '',
  guest_email: '',
  guest_phone: '',
})
const state = reactive(blank())
const creating = ref(false)
const saving = ref(false)
const issue = ref('')
const form = useTemplateRef('form')
const chosen = computed(() => units.value.find((u) => u.id === state.unit_id))
const estimate = computed(() => {
  const n = state.check_in && state.check_out ? nights(state.check_in, state.check_out) : 0
  return chosen.value?.base_price !== undefined && n > 0
    ? { n, total: chosen.value.base_price * n }
    : undefined
})
function create() {
  Object.assign(state, blank())
  issue.value = ''
  creating.value = true
}
const messages: Record<string, string> = {
  unit_id: 'Unit tidak tersedia untuk Anda',
  check_in: 'Tanggal check-in tidak diterima',
  check_out: 'Tanggal check-out tidak diterima',
  guests: 'Jumlah tamu melebihi kapasitas unit',
  guest_email: 'Email tidak diterima',
}
async function save(event: FormSubmitEvent<Form>) {
  saving.value = true
  issue.value = ''
  try {
    await api(
      'erp/bookings',
      { method: 'POST', body: { ...event.data, guest_phone: event.data.guest_phone || null } },
      tenant,
    )
    creating.value = false
    toast.add({ title: 'Reservasi dibuat', icon: 'i-lucide-check', color: 'success' })
    if (page.value === 1) await load()
    else page.value = 1
  } catch (err) {
    const { statusCode, data } = err as { statusCode?: number; data?: { data?: { fields?: string[] } } }
    if (statusCode === 409) {
      form.value?.setErrors([{ name: 'check_in', message: 'Unit sudah terisi pada tanggal ini' }])
      issue.value = 'Pilih tanggal atau unit lain.'
      return
    }
    const fields = (data?.data?.fields || []).filter((name) => name in state)
    if (statusCode === 422 && fields.length) {
      form.value?.setErrors(
        fields.map((name) => ({ name, message: messages[name] || 'Nilai tidak diterima' })),
      )
      issue.value = 'Periksa isian yang ditandai.'
    } else
      issue.value =
        statusCode === 403
          ? 'Anda tidak memiliki izin membuat reservasi.'
          : 'Reservasi gagal dibuat. Coba lagi.'
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  load()
  loadUnits()
})
</script>

<template>
  <div class="grid gap-4 max-w-6xl w-full mx-auto">
    <div class="flex flex-wrap items-end gap-3">
      <USelect
        v-model="status"
        :items="[{ label: 'Semua status', value: 'all' }, ...statuses]"
        aria-label="Status"
        class="w-44"
      />
      <UFormField label="Check-in dari" size="sm">
        <UInput v-model="from" type="date" :max="to || undefined" />
      </UFormField>
      <UFormField label="Check-in sampai" size="sm">
        <UInput v-model="to" type="date" :min="from || undefined" />
      </UFormField>
      <USelect v-model="sort" :items="sorts" aria-label="Urutan" class="w-52" />
      <UButton v-if="filtered" color="neutral" variant="ghost" icon="i-lucide-x" @click="clear"
        >Hapus filter</UButton
      >
      <UButton v-if="mayCreate" icon="i-lucide-plus" class="ms-auto" @click="create"
        >Reservasi manual</UButton
      >
    </div>

    <UAlert
      v-if="failed"
      color="error"
      variant="subtle"
      icon="i-lucide-triangle-alert"
      title="Reservasi tidak dapat dimuat"
      description="Periksa koneksi atau akses workspace Anda."
      :actions="[{ label: 'Coba lagi', color: 'neutral', variant: 'outline', onClick: load }]"
    />

    <div v-else class="rounded-xl border border-default bg-default overflow-hidden">
      <UTable :data="rows" :columns="columns" :loading="loading" class="w-full">
        <template #guest_name-cell="{ row }">
          <div class="grid">
            <span class="font-medium text-highlighted">{{ row.original.guest_name }}</span>
            <span class="text-xs text-muted">{{ row.original.booking_code }}</span>
            <span class="text-xs text-muted sm:hidden"
              >{{ day(row.original.check_in) }} – {{ day(row.original.check_out) }}</span
            >
          </div>
        </template>
        <template #unit_id-cell="{ row }">{{ unitName(row.original.unit_id) }}</template>
        <template #check_in-cell="{ row }">
          <div class="grid">
            <span>{{ day(row.original.check_in) }} – {{ day(row.original.check_out) }}</span>
            <span class="text-xs text-muted"
              >{{ nights(row.original.check_in, row.original.check_out) }} malam ·
              {{ row.original.guests }} tamu</span
            >
          </div>
        </template>
        <template #total_price-cell="{ row }">
          <span class="tabular-nums">{{ money(row.original.total_price) }}</span>
        </template>
        <template #source-cell="{ row }">{{
          sources[row.original.source || ''] || row.original.source || '—'
        }}</template>
        <template #status-cell="{ row }">
          <UBadge variant="subtle" :color="statusOf(row.original.status)?.color || 'neutral'">{{
            statusOf(row.original.status)?.label || row.original.status
          }}</UBadge>
        </template>
        <template #actions-cell="{ row }">
          <div class="flex justify-end">
            <UDropdownMenu :items="actions(row.original)" :content="{ align: 'end' }">
              <UButton
                icon="i-lucide-ellipsis"
                color="neutral"
                variant="ghost"
                :aria-label="'Aksi untuk ' + row.original.guest_name"
              />
            </UDropdownMenu>
          </div>
        </template>
        <template #empty>
          <div class="py-10 grid gap-2 justify-items-center text-center">
            <UIcon name="i-lucide-calendar-x" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">
              {{ filtered ? 'Tidak ada reservasi yang cocok' : 'Belum ada reservasi' }}
            </p>
            <p class="text-sm text-muted max-w-sm">
              {{
                filtered
                  ? 'Ubah status atau rentang tanggal.'
                  : 'Reservasi dari website villa dan yang dicatat staf muncul di sini.'
              }}
            </p>
          </div>
        </template>
      </UTable>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
      <p v-if="!failed && !loading" class="text-sm text-muted">
        {{ total.toLocaleString('id-ID') }} reservasi
      </p>
      <UPagination
        v-if="total > 20"
        v-model:page="page"
        :total="total"
        :items-per-page="20"
        class="ms-auto"
      />
    </div>

    <USlideover
      :open="!!detail"
      :title="detail?.guest_name"
      :description="detail?.booking_code"
      @update:open="(value) => value || (detail = undefined)"
    >
      <template v-if="detail" #body>
        <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-3 text-sm">
          <dt class="text-muted">Status</dt>
          <dd>
            <UBadge variant="subtle" :color="statusOf(detail.status)?.color || 'neutral'">{{
              statusOf(detail.status)?.label || detail.status
            }}</UBadge>
          </dd>
          <dt class="text-muted">Unit</dt>
          <dd>{{ unitName(detail.unit_id) }}</dd>
          <dt class="text-muted">Check-in</dt>
          <dd>{{ day(detail.check_in) }}</dd>
          <dt class="text-muted">Check-out</dt>
          <dd>{{ day(detail.check_out) }}</dd>
          <dt class="text-muted">Lama</dt>
          <dd>{{ nights(detail.check_in, detail.check_out) }} malam · {{ detail.guests }} tamu</dd>
          <dt class="text-muted">Total</dt>
          <dd class="tabular-nums">{{ money(detail.total_price) }}</dd>
          <dt class="text-muted">Email</dt>
          <dd class="break-all">{{ detail.guest_email || '—' }}</dd>
          <dt class="text-muted">Telepon</dt>
          <dd>{{ detail.guest_phone || '—' }}</dd>
          <dt class="text-muted">Sumber</dt>
          <dd>{{ sources[detail.source || ''] || detail.source || '—' }}</dd>
          <dt class="text-muted">Dibuat</dt>
          <dd>{{ moment(detail.created_at) }}</dd>
          <template v-if="detail.status === 'pending' && detail.expires_at">
            <dt class="text-muted">Batas konfirmasi</dt>
            <dd>{{ moment(detail.expires_at) }}</dd>
          </template>
        </dl>
      </template>
      <template v-if="detail && allowed(detail).length" #footer>
        <UButton
          v-for="s in allowed(detail)"
          :key="s.key"
          :color="s.color || 'primary'"
          :variant="s.color ? 'outline' : 'solid'"
          :class="s.color ? 'me-auto' : ''"
          @click="ask(detail, s)"
          >{{ s.label }}</UButton
        >
      </template>
    </USlideover>

    <UModal
      :open="!!pending"
      :title="pending?.step.label + ' reservasi?'"
      :description="
        pending
          ? pending.row.guest_name +
            ' · ' +
            day(pending.row.check_in) +
            ' – ' +
            day(pending.row.check_out) +
            (pending.step.key === 'cancel' ? '. Pembatalan tidak bisa diurungkan.' : '')
          : ''
      "
      :dismissible="!working"
      :ui="{ footer: 'justify-end' }"
      @update:open="(value) => value || (pending = undefined)"
    >
      <template v-if="stepIssue" #body>
        <p role="alert" class="text-sm text-error">{{ stepIssue }}</p>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="working" @click="pending = undefined"
          >Kembali</UButton
        >
        <UButton :color="pending?.step.color || 'primary'" :loading="working" @click="run">{{
          pending?.step.label
        }}</UButton>
      </template>
    </UModal>

    <USlideover
      v-model:open="creating"
      title="Reservasi manual"
      description="Reservasi yang dicatat staf langsung berstatus dikonfirmasi."
      :dismissible="!saving"
    >
      <template #body>
        <UForm
          id="booking-form"
          ref="form"
          :schema="schema"
          :state="state"
          class="grid gap-4 sm:grid-cols-2"
          @submit="save"
        >
          <UFormField name="unit_id" label="Unit" required class="sm:col-span-2">
            <USelect
              v-model="state.unit_id"
              :items="units.map((u) => ({ label: u.name, value: u.id }))"
              placeholder="Pilih unit"
              class="w-full"
            />
          </UFormField>
          <UFormField name="check_in" label="Check-in" required>
            <UInput v-model="state.check_in" type="date" class="w-full" />
          </UFormField>
          <UFormField name="check_out" label="Check-out" required>
            <UInput
              v-model="state.check_out"
              type="date"
              :min="state.check_in || today"
              class="w-full"
            />
          </UFormField>
          <UFormField
            name="guests"
            label="Jumlah tamu"
            required
            :description="
              chosen?.max_guests ? 'Kapasitas unit ' + chosen.max_guests + ' tamu.' : undefined
            "
          >
            <UInput
              v-model.number="state.guests"
              type="number"
              min="1"
              :max="chosen?.max_guests"
              class="w-full"
            />
          </UFormField>
          <div class="grid content-end text-sm">
            <template v-if="estimate">
              <span class="text-muted">Perkiraan total · {{ estimate.n }} malam</span>
              <span class="text-lg font-semibold text-highlighted tabular-nums">{{
                money(estimate.total)
              }}</span>
            </template>
          </div>

          <USeparator class="sm:col-span-2" label="Tamu" />
          <UFormField name="guest_name" label="Nama tamu" required class="sm:col-span-2">
            <UInput v-model="state.guest_name" autocomplete="off" class="w-full" />
          </UFormField>
          <UFormField name="guest_email" label="Email tamu" required>
            <UInput v-model="state.guest_email" type="email" autocomplete="off" class="w-full" />
          </UFormField>
          <UFormField name="guest_phone" label="Telepon tamu">
            <UInput v-model="state.guest_phone" type="tel" autocomplete="off" class="w-full" />
          </UFormField>
        </UForm>
      </template>
      <template #footer>
        <p v-if="issue" role="alert" class="text-sm text-error me-auto">{{ issue }}</p>
        <UButton
          color="neutral"
          variant="outline"
          :disabled="saving"
          class="ms-auto"
          @click="creating = false"
          >Batal</UButton
        >
        <UButton type="submit" form="booking-form" :loading="saving">Buat reservasi</UButton>
      </template>
    </USlideover>
  </div>
</template>
