<script setup lang="ts">
import type { DropdownMenuItem, TableColumn } from '@nuxt/ui'

type Named = { id: string; name: string }
type Invitation = { id: string; email: string; role: Named; status: string; expires_at: string }

const { full, intent, can } = useConsole()
const toast = useToast()
const { rows, total, page, loading, failed, load, reload, all, send } =
  useWorkspaceList<Invitation>('erp/staff/invitations')

const mayInvite = computed(() => can('staff.invite') && can('roles.view'))
const until = (iso: string) =>
  new Date(iso).toLocaleString('id-ID', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  })

const columns = computed<TableColumn<Invitation>[]>(() => [
  { accessorKey: 'email', header: 'Email' },
  {
    id: 'role',
    header: 'Role',
    meta: { class: { th: 'hidden sm:table-cell', td: 'hidden sm:table-cell' } },
  },
  { accessorKey: 'status', header: 'Status' },
  {
    accessorKey: 'expires_at',
    header: 'Berlaku sampai',
    meta: { class: { th: 'hidden md:table-cell', td: 'hidden md:table-cell' } },
  },
  ...(can('staff.invite')
    ? [{ id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') }]
    : []),
])
const actions = (row: Invitation): DropdownMenuItem[][] => [
  [
    {
      label: 'Kirim ulang',
      icon: 'i-lucide-send',
      onSelect: () => (pending.value = { row, step: 'resend' }),
    },
  ],
  [
    {
      label: 'Cabut',
      icon: 'i-lucide-ban',
      color: 'error',
      onSelect: () => (pending.value = { row, step: 'revoke' }),
    },
  ],
]

const open = ref(false)
const roles = ref<Named[]>([])
const state = reactive({ email: '', role_id: undefined as string | undefined })
const errors = reactive({ email: '', role_id: '' })
const preparing = ref(false)
const saving = ref(false)
const issue = ref('')

async function create() {
  Object.assign(state, { email: '', role_id: undefined })
  Object.assign(errors, { email: '', role_id: '' })
  issue.value = ''
  open.value = true
  preparing.value = true
  try {
    roles.value = await all<Named>('erp/roles')
  } catch {
    issue.value = 'Daftar role tidak dapat dimuat.'
  } finally {
    preparing.value = false
  }
}
const failure = (code?: number) =>
  code === 409
    ? 'Email ini sudah memiliki undangan terbuka atau sudah menjadi anggota.'
    : code === 403
      ? 'Tindakan ini di luar kewenangan Anda.'
      : code === 429
        ? 'Terlalu banyak undangan dalam satu menit. Coba lagi sebentar.'
        : code === 404
          ? 'Undangan atau role tidak lagi tersedia.'
          : 'Permintaan gagal. Coba lagi.'
async function save() {
  errors.email = /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(state.email.trim()) ? '' : 'Email tidak valid'
  errors.role_id = state.role_id ? '' : 'Pilih role'
  if (errors.email || errors.role_id) return
  saving.value = true
  issue.value = ''
  try {
    await send('erp/staff/invitations', 'POST', { email: state.email.trim(), role_id: state.role_id })
    open.value = false
    toast.add({
      title: 'Undangan dikirim',
      description: 'Berlaku 72 jam untuk ' + state.email.trim().toLowerCase(),
      icon: 'i-lucide-send',
      color: 'success',
    })
    if (page.value === 1) await load()
    else page.value = 1
  } catch (err) {
    const fields = errorFields(err)
    if (errorStatus(err) === 422 && fields.includes('email')) errors.email = 'Email tidak diterima'
    else if (errorStatus(err) === 422 && fields.includes('role_id'))
      errors.role_id = 'Role tidak tersedia'
    else issue.value = failure(errorStatus(err))
  } finally {
    saving.value = false
  }
}

const pending = ref<{ row: Invitation; step: 'resend' | 'revoke' }>()
const stepIssue = ref('')
watch(pending, () => (stepIssue.value = ''))
async function run() {
  const { row, step } = pending.value!
  saving.value = true
  stepIssue.value = ''
  try {
    if (step === 'resend') await send('erp/staff/invitations/' + row.id + '/resend', 'POST', {})
    else await send('erp/staff/invitations/' + row.id, 'DELETE')
    pending.value = undefined
    toast.add({
      title: step === 'resend' ? 'Undangan dikirim ulang' : 'Undangan dicabut',
      icon: 'i-lucide-check',
      color: 'success',
    })
    await reload(step === 'revoke')
  } catch (err) {
    stepIssue.value =
      errorStatus(err) === 403 && !full.value
        ? 'Hanya pengundang, owner atau super admin yang dapat mengubah undangan ini.'
        : failure(errorStatus(err))
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  if (!intent.value.startsWith('staff/invitations|')) return
  intent.value = ''
  if (mayInvite.value) create()
})
</script>

<template>
  <div class="grid gap-4 max-w-6xl w-full mx-auto">
    <div class="flex flex-wrap items-center gap-3">
      <p class="text-sm text-muted max-w-xl">
        Undangan yang belum diterima. Setiap undangan berlaku 72 jam dan hanya bisa dipakai sekali.
      </p>
      <UButton v-if="mayInvite" icon="i-lucide-user-plus" class="ms-auto" @click="create"
        >Undang staf</UButton
      >
    </div>

    <ListCard
      v-model:page="page"
      :total="total"
      :loading="loading"
      :failed="failed"
      noun="undangan"
      @retry="load"
    >
      <UTable :data="rows" :columns="columns" :loading="loading" class="w-full">
        <template #email-cell="{ row }">
          <div class="grid">
            <span class="font-medium text-highlighted break-all whitespace-normal">{{
              row.original.email
            }}</span>
            <span class="text-xs text-muted sm:hidden">{{ row.original.role.name }}</span>
          </div>
        </template>
        <template #role-cell="{ row }">{{ row.original.role.name }}</template>
        <template #status-cell="{ row }">
          <UBadge variant="subtle" :color="row.original.status === 'pending' ? 'warning' : 'neutral'">{{
            row.original.status === 'pending' ? 'Menunggu' : 'Kedaluwarsa'
          }}</UBadge>
        </template>
        <template #expires_at-cell="{ row }">{{ until(row.original.expires_at) }}</template>
        <template #actions-cell="{ row }">
          <div class="flex justify-end">
            <UDropdownMenu :items="actions(row.original)" :content="{ align: 'end' }">
              <UButton
                icon="i-lucide-ellipsis"
                color="neutral"
                variant="ghost"
                :aria-label="'Aksi untuk ' + row.original.email"
              />
            </UDropdownMenu>
          </div>
        </template>
        <template #empty>
          <div class="py-10 grid gap-2 justify-items-center text-center">
            <UIcon name="i-lucide-mail" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">Tidak ada undangan terbuka</p>
            <p class="text-sm text-muted max-w-sm">
              Undangan yang sudah diterima atau dicabut tidak tampil di sini.
            </p>
          </div>
        </template>
      </UTable>
    </ListCard>

    <UModal
      v-model:open="open"
      title="Undang staf"
      description="Penerima mendapat email berisi tautan undangan. Akses properti diatur setelah undangan diterima."
      :dismissible="!saving"
      :ui="{ footer: 'justify-end' }"
    >
      <template #body>
        <form id="invite-form" class="grid gap-4" novalidate @submit.prevent="save">
          <UFormField label="Email staf" required :error="errors.email || undefined">
            <UInput v-model="state.email" type="email" autocomplete="off" class="w-full" />
          </UFormField>
          <UFormField label="Role" required :error="errors.role_id || undefined">
            <USelect
              v-model="state.role_id"
              :items="roles.map((r) => ({ label: r.name, value: r.id }))"
              :loading="preparing"
              :placeholder="!preparing && !roles.length ? 'Belum ada role' : 'Pilih role'"
              :disabled="!preparing && !roles.length"
              class="w-full"
            />
          </UFormField>
          <p v-if="!preparing && !roles.length" class="text-sm text-muted">
            Buat role lebih dulu di menu Role.
          </p>
          <p v-if="issue" role="alert" class="text-sm text-error">{{ issue }}</p>
        </form>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="saving" @click="open = false"
          >Batal</UButton
        >
        <UButton
          type="submit"
          form="invite-form"
          :loading="saving"
          :disabled="preparing || !roles.length"
          >Kirim undangan</UButton
        >
      </template>
    </UModal>

    <UModal
      :open="!!pending"
      :title="pending?.step === 'resend' ? 'Kirim ulang undangan?' : 'Cabut undangan?'"
      :description="
        pending?.step === 'resend'
          ? 'Tautan lama untuk ' + pending.row.email + ' tidak berlaku lagi. Tautan baru berlaku 72 jam.'
          : 'Tautan untuk ' + (pending?.row.email || '') + ' tidak dapat dipakai lagi.'
      "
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
          :color="pending?.step === 'revoke' ? 'error' : 'primary'"
          :loading="saving"
          @click="run"
          >{{ pending?.step === 'resend' ? 'Kirim ulang' : 'Cabut' }}</UButton
        >
      </template>
    </UModal>
  </div>
</template>
