<script setup lang="ts">
import type { DropdownMenuItem, TableColumn } from '@nuxt/ui'

type Tenant = {
  id: string
  name: string
  slug: string
  status: string
  email?: string | null
  phone?: string | null
  timezone?: string | null
  owner?: { name: string; email: string } | null
  owner_invitation?: { id: string; email: string; status: string; expires_at: string } | null
  archived_at?: string | null
}
type Step = 'suspend' | 'reactivate' | 'archive' | 'restore' | 'resend' | 'revoke'

const { intent, open: openWorkspace } = useConsole()
const toast = useToast()
const search = ref('')
const status = ref('all')
const archived = ref(false)
const { rows, total, page, loading, failed, load, reload, refresh, send } = useWorkspaceList<Tenant>(
  'admin/tenants',
  () => ({
    ...(search.value.trim() && { search: search.value.trim() }),
    ...(status.value !== 'all' && { status: status.value }),
    ...(archived.value && { archived: 1 }),
  }),
)
let timer: ReturnType<typeof setTimeout>
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(refresh, 300)
})
watch([status, archived], refresh)
onBeforeUnmount(() => clearTimeout(timer))
const filtered = computed(() => !!search.value.trim() || status.value !== 'all')

const statuses = [
  { label: 'Menunggu aktivasi', value: 'pending_activation', color: 'warning' as const },
  { label: 'Aktif', value: 'active', color: 'success' as const },
  { label: 'Ditangguhkan', value: 'suspended', color: 'error' as const },
]
const zones = [
  { label: 'WIB · Jakarta', value: 'Asia/Jakarta' },
  { label: 'WIB · Pontianak', value: 'Asia/Pontianak' },
  { label: 'WITA · Makassar', value: 'Asia/Makassar' },
  { label: 'WIT · Jayapura', value: 'Asia/Jayapura' },
]
const statusOf = (value: string) => statuses.find((s) => s.value === value)

const wide = { th: 'hidden md:table-cell', td: 'hidden md:table-cell' }
const columns: TableColumn<Tenant>[] = [
  { accessorKey: 'name', header: 'Tenant' },
  { id: 'owner', header: 'Owner', meta: { class: wide } },
  { accessorKey: 'status', header: 'Status' },
  { id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') },
]
function actions(row: Tenant): DropdownMenuItem[][] {
  const ask = (step: Step) => () => (pending.value = { row, step })
  if (row.archived_at)
    return [[{ label: 'Pulihkan', icon: 'i-lucide-archive-restore', onSelect: ask('restore') }]]
  const main: DropdownMenuItem[] = []
  if (row.status === 'active')
    main.push({
      label: 'Buka workspace',
      icon: 'i-lucide-log-in',
      onSelect: () => openWorkspace(row.slug),
    })
  main.push({ label: 'Ubah profil', icon: 'i-lucide-pencil', onSelect: () => edit(row) })
  const invite: DropdownMenuItem[] = []
  if (row.status === 'pending_activation') {
    if (row.owner_invitation)
      invite.push(
        { label: 'Kirim ulang undangan owner', icon: 'i-lucide-send', onSelect: ask('resend') },
        { label: 'Cabut undangan owner', icon: 'i-lucide-ban', onSelect: ask('revoke') },
      )
    else invite.push({ label: 'Undang owner', icon: 'i-lucide-user-plus', onSelect: () => invite_(row) })
  }
  const state: DropdownMenuItem[] = []
  if (row.status === 'active')
    state.push({ label: 'Tangguhkan', icon: 'i-lucide-pause', onSelect: ask('suspend') })
  if (row.status === 'suspended')
    state.push({ label: 'Aktifkan kembali', icon: 'i-lucide-play', onSelect: ask('reactivate') })
  state.push({ label: 'Arsipkan', icon: 'i-lucide-archive', color: 'error', onSelect: ask('archive') })
  return [main, invite, state].filter((group) => group.length)
}

const mode = ref<'' | 'create' | 'edit' | 'invite'>('')
const target = ref<Tenant>()
const state = reactive({
  name: '',
  slug: '',
  owner_email: '',
  timezone: undefined as string | undefined,
  email: '',
  phone: '',
})
const errors = reactive({ name: '', slug: '', owner_email: '', email: '' })
const saving = ref(false)
const issue = ref('')
const slugTouched = ref(false)
function begin(next: 'create' | 'edit' | 'invite', row?: Tenant) {
  target.value = row
  Object.assign(state, {
    name: row?.name || '',
    slug: row?.slug || '',
    owner_email: '',
    timezone: row?.timezone || undefined,
    email: row?.email || '',
    phone: row?.phone || '',
  })
  Object.assign(errors, { name: '', slug: '', owner_email: '', email: '' })
  slugTouched.value = next !== 'create'
  issue.value = ''
  mode.value = next
}
const create = () => begin('create')
const edit = (row: Tenant) => begin('edit', row)
const invite_ = (row: Tenant) => begin('invite', row)
watch(
  () => state.name,
  (name) => {
    if (!slugTouched.value)
      state.slug = name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-|-$/g, '')
  },
)
const mail = (value: string) => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(value.trim())
const failure = (code?: number) =>
  code === 409
    ? 'Status tenant sudah berubah atau syaratnya belum terpenuhi. Daftar dimuat ulang.'
    : code === 429
      ? 'Terlalu banyak permintaan dalam satu menit. Coba lagi sebentar.'
      : code === 403
        ? 'Tindakan ini hanya untuk super admin dengan email terverifikasi.'
        : code === 404
          ? 'Tenant atau undangan tidak lagi tersedia.'
          : 'Permintaan gagal. Coba lagi.'
async function save() {
  const profile = mode.value !== 'invite'
  errors.name = profile && !state.name.trim() ? 'Nama wajib diisi' : ''
  errors.slug =
    profile && !/^[a-z0-9]+(-[a-z0-9]+)*$/.test(state.slug) ? 'Huruf kecil, angka dan tanda hubung' : ''
  errors.owner_email = mode.value !== 'edit' && !mail(state.owner_email) ? 'Email tidak valid' : ''
  errors.email = profile && state.email.trim() && !mail(state.email) ? 'Email tidak valid' : ''
  if (errors.name || errors.slug || errors.owner_email || errors.email) return
  const body: Record<string, unknown> = profile
    ? {
        name: state.name.trim(),
        slug: state.slug,
        email: state.email.trim() || null,
        phone: state.phone.trim() || null,
        ...(state.timezone && { timezone: state.timezone }),
      }
    : {}
  if (mode.value !== 'edit') body.owner_email = state.owner_email.trim()
  if (mode.value === 'create') body.country_code = 'ID'
  saving.value = true
  issue.value = ''
  try {
    if (mode.value === 'create') await send('admin/tenants', 'POST', body)
    else if (mode.value === 'edit') await send('admin/tenants/' + target.value!.id, 'PATCH', body)
    else await send('admin/tenants/' + target.value!.id + '/owner-invitations', 'POST', body)
    toast.add({
      title:
        mode.value === 'create'
          ? 'Tenant dibuat dan owner diundang'
          : mode.value === 'edit'
            ? 'Profil tenant diperbarui'
            : 'Undangan owner dikirim',
      icon: 'i-lucide-check',
      color: 'success',
    })
    mode.value = ''
    await load()
  } catch (err) {
    const code = errorStatus(err)
    const fields = errorFields(err)
    if (code === 422 && fields.includes('slug'))
      errors.slug = 'Slug sudah dipakai atau dicadangkan sistem'
    else if (code === 422 && fields.includes('owner_email')) errors.owner_email = 'Email tidak diterima'
    else if (code === 422 && fields.includes('name')) errors.name = 'Nama tidak diterima'
    else issue.value = failure(code)
    if (code === 409) await load()
  } finally {
    saving.value = false
  }
}

const pending = ref<{ row: Tenant; step: Step }>()
const stepIssue = ref('')
watch(pending, () => (stepIssue.value = ''))
const copy: Record<
  Step,
  { title: string; text: string; done: string; label: string; danger?: boolean }
> = {
  suspend: {
    title: 'Tangguhkan tenant?',
    text: 'Owner dan staf tidak dapat membuka workspace ini sampai diaktifkan kembali.',
    done: 'Tenant ditangguhkan',
    label: 'Tangguhkan',
    danger: true,
  },
  reactivate: {
    title: 'Aktifkan kembali tenant?',
    text: 'Owner dan staf dapat membuka workspace ini lagi.',
    done: 'Tenant diaktifkan kembali',
    label: 'Aktifkan',
  },
  archive: {
    title: 'Arsipkan tenant?',
    text: 'Tenant hilang dari daftar aktif dan semua undangan terbukanya dicabut. Akun pengguna tidak dihapus.',
    done: 'Tenant diarsipkan',
    label: 'Arsipkan',
    danger: true,
  },
  restore: {
    title: 'Pulihkan tenant?',
    text: 'Tenant kembali ke daftar aktif. Undangan yang dicabut tidak dihidupkan lagi.',
    done: 'Tenant dipulihkan',
    label: 'Pulihkan',
  },
  resend: {
    title: 'Kirim ulang undangan owner?',
    text: 'Tautan lama tidak berlaku lagi. Tautan baru berlaku 72 jam.',
    done: 'Undangan owner dikirim ulang',
    label: 'Kirim ulang',
  },
  revoke: {
    title: 'Cabut undangan owner?',
    text: 'Tautan undangan tidak dapat dipakai lagi. Tenant tetap menunggu aktivasi.',
    done: 'Undangan owner dicabut',
    label: 'Cabut',
    danger: true,
  },
}
async function run() {
  const { row, step } = pending.value!
  const base = 'admin/tenants/' + row.id
  saving.value = true
  stepIssue.value = ''
  try {
    if (step === 'archive') await send(base, 'DELETE')
    else if (step === 'revoke')
      await send(base + '/owner-invitations/' + row.owner_invitation!.id, 'DELETE')
    else if (step === 'resend')
      await send(base + '/owner-invitations/' + row.owner_invitation!.id + '/resend', 'POST', {})
    else await send(base + '/' + step, 'POST', {})
    pending.value = undefined
    toast.add({ title: copy[step].done, icon: 'i-lucide-check', color: 'success' })
    await reload(step === 'archive' || step === 'restore')
  } catch (err) {
    stepIssue.value = failure(errorStatus(err))
    if (errorStatus(err) === 409) await load()
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  if (!intent.value.startsWith('tenants|')) return
  intent.value = ''
  create()
})
</script>

<template>
  <div class="grid gap-4 max-w-6xl w-full mx-auto">
    <div class="flex flex-wrap items-center gap-3">
      <UInput
        v-model="search"
        icon="i-lucide-search"
        placeholder="Cari nama atau slug"
        aria-label="Cari tenant"
        maxlength="100"
        class="w-full sm:w-72"
      />
      <USelect
        v-model="status"
        :items="[{ label: 'Semua status', value: 'all' }, ...statuses]"
        aria-label="Status"
        class="w-48"
      />
      <USwitch v-model="archived" label="Arsip" />
      <UButton icon="i-lucide-plus" class="ms-auto" @click="create">Buat tenant</UButton>
    </div>

    <ListCard
      v-model:page="page"
      :total="total"
      :loading="loading"
      :failed="failed"
      noun="tenant"
      @retry="load"
    >
      <UTable :data="rows" :columns="columns" :loading="loading" class="w-full">
        <template #name-cell="{ row }">
          <div class="grid">
            <span class="font-medium text-highlighted">{{ row.original.name }}</span>
            <span class="text-xs text-muted">{{ row.original.slug }}</span>
          </div>
        </template>
        <template #owner-cell="{ row }">
          <div v-if="row.original.owner" class="grid">
            <span>{{ row.original.owner.name }}</span>
            <span class="text-xs text-muted">{{ row.original.owner.email }}</span>
          </div>
          <div v-else-if="row.original.owner_invitation" class="grid">
            <span>{{ row.original.owner_invitation.email }}</span>
            <span class="text-xs text-muted">{{
              row.original.owner_invitation.status === 'pending'
                ? 'Undangan terkirim'
                : 'Undangan kedaluwarsa'
            }}</span>
          </div>
          <span v-else class="text-muted">Belum ada owner</span>
        </template>
        <template #status-cell="{ row }">
          <UBadge v-if="row.original.archived_at" color="neutral" variant="subtle">Diarsipkan</UBadge>
          <UBadge v-else variant="subtle" :color="statusOf(row.original.status)?.color || 'neutral'">{{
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
                :aria-label="'Aksi untuk ' + row.original.name"
              />
            </UDropdownMenu>
          </div>
        </template>
        <template #empty>
          <div class="py-10 grid gap-2 justify-items-center text-center">
            <UIcon name="i-lucide-briefcase-business" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">
              {{
                archived ? 'Arsip kosong' : filtered ? 'Tidak ada tenant yang cocok' : 'Belum ada tenant'
              }}
            </p>
            <p v-if="!archived && !filtered" class="text-sm text-muted max-w-sm">
              Buat tenant untuk mengundang owner pertamanya.
            </p>
          </div>
        </template>
      </UTable>
    </ListCard>

    <UModal
      :open="!!mode"
      :title="
        mode === 'create'
          ? 'Buat tenant dan undang owner'
          : mode === 'edit'
            ? 'Ubah profil tenant'
            : 'Undang owner'
      "
      :description="
        mode === 'edit'
          ? 'Status dan owner tidak berubah lewat form ini.'
          : 'Tenant aktif setelah owner menerima undangan. Undangan berlaku 72 jam.'
      "
      :dismissible="!saving"
      :ui="{ footer: 'justify-end' }"
      @update:open="(value) => value || (mode = '')"
    >
      <template #body>
        <form id="tenant-form" class="grid gap-4 sm:grid-cols-2" novalidate @submit.prevent="save">
          <template v-if="mode !== 'invite'">
            <UFormField
              label="Nama bisnis"
              required
              :error="errors.name || undefined"
              class="sm:col-span-2"
            >
              <UInput v-model="state.name" maxlength="255" class="w-full" />
            </UFormField>
            <UFormField
              label="Slug"
              required
              :error="errors.slug || undefined"
              description="Alamat workspace."
            >
              <UInput v-model="state.slug" maxlength="100" class="w-full" @input="slugTouched = true" />
            </UFormField>
            <UFormField label="Zona waktu">
              <USelect
                v-model="state.timezone"
                :items="zones"
                placeholder="Bawaan sistem"
                class="w-full"
              />
            </UFormField>
          </template>
          <UFormField
            v-if="mode !== 'edit'"
            label="Email owner"
            required
            :error="errors.owner_email || undefined"
            class="sm:col-span-2"
          >
            <UInput v-model="state.owner_email" type="email" autocomplete="off" class="w-full" />
          </UFormField>
          <template v-if="mode === 'edit'">
            <UFormField label="Email bisnis" :error="errors.email || undefined">
              <UInput v-model="state.email" type="email" class="w-full" />
            </UFormField>
            <UFormField label="Telepon bisnis">
              <UInput v-model="state.phone" type="tel" maxlength="30" class="w-full" />
            </UFormField>
          </template>
          <p v-if="issue" role="alert" class="text-sm text-error sm:col-span-2">{{ issue }}</p>
        </form>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="saving" @click="mode = ''">Batal</UButton>
        <UButton type="submit" form="tenant-form" :loading="saving">{{
          mode === 'edit' ? 'Simpan' : 'Kirim undangan'
        }}</UButton>
      </template>
    </UModal>

    <UModal
      :open="!!pending"
      :title="pending ? copy[pending.step].title : ''"
      :description="pending ? pending.row.name + '. ' + copy[pending.step].text : ''"
      :dismissible="!saving"
      :ui="{ footer: 'justify-end' }"
      @update:open="(value) => value || (pending = undefined)"
    >
      <template v-if="stepIssue" #body>
        <p role="alert" class="text-sm text-error">{{ stepIssue }}</p>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="saving" @click="pending = undefined"
          >Batal</UButton
        >
        <UButton
          v-if="pending"
          :color="copy[pending.step].danger ? 'error' : 'primary'"
          :loading="saving"
          @click="run"
          >{{ copy[pending.step].label }}</UButton
        >
      </template>
    </UModal>
  </div>
</template>
