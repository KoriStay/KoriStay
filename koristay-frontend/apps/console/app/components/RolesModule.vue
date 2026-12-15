<script setup lang="ts">
import type { DropdownMenuItem, TableColumn } from '@nuxt/ui'

type Role = { id: string; name: string; description?: string | null; permissions: string[] }

const { full, access, intent, can } = useConsole()
const toast = useToast()
const { rows, total, page, loading, failed, load, reload, send, get } =
  useWorkspaceList<Role>('erp/roles')

const groups: Record<string, string> = {
  dashboard: 'Dashboard',
  properties: 'Properti',
  units: 'Unit',
  bookings: 'Reservasi',
  payments: 'Pembayaran',
  staff: 'Staf',
  roles: 'Role',
  settings: 'Pengaturan',
  'activity-logs': 'Aktivitas',
}
const verbs: Record<string, string> = {
  view: 'Lihat',
  create: 'Tambah',
  update: 'Ubah',
  delete: 'Hapus',
  cancel: 'Batalkan',
  'check-in': 'Check-in dan selesaikan',
  record: 'Catat',
  refund: 'Refund',
  invite: 'Undang',
  remove: 'Keluarkan',
}
const catalog = ref<string[]>([])
const grouped = computed(() => {
  const map = new Map<string, string[]>()
  for (const name of catalog.value) {
    const group = name.split('.')[0]!
    map.set(group, [...(map.get(group) || []), name])
  }
  const order = Object.keys(groups)
  const rank = Object.keys(verbs)
  for (const names of map.values())
    names.sort((x, y) => rank.indexOf(x.split('.')[1]!) - rank.indexOf(y.split('.')[1]!))
  return [...map.entries()].sort((a, b) => order.indexOf(a[0]) - order.indexOf(b[0]))
})
const verb = (name: string) => verbs[name.split('.')[1]!] || name
// Staf hanya boleh memberi izin yang ia miliki sendiri. Laravel memeriksa ulang.
const grantable = (name: string) => full.value || !!access.value?.permissions.includes(name)

const columns = computed<TableColumn<Role>[]>(() => [
  { accessorKey: 'name', header: 'Role' },
  { accessorKey: 'permissions', header: 'Izin' },
  ...(can('roles.update') || can('roles.delete')
    ? [{ id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') }]
    : []),
])
function actions(row: Role): DropdownMenuItem[][] {
  const list: DropdownMenuItem[][] = []
  if (can('roles.update'))
    list.push([{ label: 'Ubah', icon: 'i-lucide-pencil', onSelect: () => edit(row) }])
  if (can('roles.delete'))
    list.push([
      {
        label: 'Hapus',
        icon: 'i-lucide-trash-2',
        color: 'error',
        onSelect: () => (removing.value = row),
      },
    ])
  return list
}
const areas = (role: Role) =>
  [...new Set(role.permissions.map((p) => groups[p.split('.')[0]!] || p))].join(', ') || 'Belum ada izin'

const open = ref(false)
const editing = ref<Role>()
const state = reactive({ name: '', description: '', permissions: [] as string[] })
const errors = reactive({ name: '', permissions: '' })
const preparing = ref(false)
const saving = ref(false)
const issue = ref('')

async function prepare(row?: Role) {
  editing.value = row
  Object.assign(state, {
    name: row?.name || '',
    description: row?.description || '',
    permissions: [...(row?.permissions || [])],
  })
  Object.assign(errors, { name: '', permissions: '' })
  issue.value = ''
  open.value = true
  if (catalog.value.length) return
  preparing.value = true
  try {
    catalog.value = (await get<{ data: string[] }>('erp/permissions')).data
  } catch {
    issue.value = 'Daftar izin tidak dapat dimuat.'
  } finally {
    preparing.value = false
  }
}
const create = () => prepare()
const edit = (row: Role) => prepare(row)
function toggleGroup(names: string[]) {
  const usable = names.filter(grantable)
  const every = usable.every((n) => state.permissions.includes(n))
  state.permissions = every
    ? state.permissions.filter((n) => !usable.includes(n))
    : [...new Set([...state.permissions, ...usable])]
}
async function save() {
  errors.name = /^[\p{L}\p{N}][\p{L}\p{N} _-]*$/u.test(state.name.trim())
    ? state.name.trim().length > 100
      ? 'Maksimal 100 karakter'
      : ''
    : 'Awali dengan huruf atau angka. Boleh spasi, tanda hubung dan garis bawah.'
  errors.permissions = ''
  if (errors.name) return
  saving.value = true
  issue.value = ''
  try {
    await send(
      'erp/roles' + (editing.value ? '/' + editing.value.id : ''),
      editing.value ? 'PATCH' : 'POST',
      {
        name: state.name.trim(),
        description: state.description.trim() || null,
        permissions: state.permissions,
      },
    )
    open.value = false
    toast.add({
      title: editing.value ? 'Role diperbarui' : 'Role dibuat',
      icon: 'i-lucide-check',
      color: 'success',
    })
    await load()
  } catch (err) {
    const code = errorStatus(err)
    const fields = errorFields(err)
    if (code === 422 && fields.includes('name'))
      errors.name = 'Nama ini sudah dipakai atau dilindungi sistem'
    else if (code === 422 && fields.some((f) => f.startsWith('permissions')))
      errors.permissions = 'Ada izin yang tidak dapat diberikan'
    else
      issue.value =
        code === 403
          ? 'Role ini sedang dipakai atau memuat izin di luar kewenangan Anda.'
          : code === 404
            ? 'Role tidak lagi tersedia.'
            : 'Role gagal disimpan. Coba lagi.'
  } finally {
    saving.value = false
  }
}

const removing = ref<Role>()
const removeIssue = ref('')
watch(removing, () => (removeIssue.value = ''))
async function remove() {
  saving.value = true
  removeIssue.value = ''
  try {
    await send('erp/roles/' + removing.value!.id, 'DELETE')
    removing.value = undefined
    toast.add({ title: 'Role dihapus', icon: 'i-lucide-trash-2', color: 'success' })
    await reload(true)
  } catch (err) {
    const code = errorStatus(err)
    removeIssue.value =
      code === 409
        ? 'Role masih ditugaskan ke staf atau pernah dipakai di undangan, jadi tidak bisa dihapus.'
        : code === 403
          ? 'Anda tidak memiliki izin menghapus role ini.'
          : 'Role gagal dihapus. Coba lagi.'
  } finally {
    saving.value = false
  }
}

onMounted(() => {
  if (!intent.value.startsWith('roles|')) return
  intent.value = ''
  if (can('roles.create')) create()
})
</script>

<template>
  <div class="grid gap-4 max-w-6xl w-full mx-auto">
    <div class="flex flex-wrap items-center gap-3">
      <p class="text-sm text-muted max-w-xl">
        Role menentukan apa yang boleh dilakukan staf. Properti yang boleh diakses diatur per staf.
      </p>
      <UButton v-if="can('roles.create')" icon="i-lucide-plus" class="ms-auto" @click="create"
        >Buat role</UButton
      >
    </div>

    <ListCard
      v-model:page="page"
      :total="total"
      :loading="loading"
      :failed="failed"
      noun="role"
      @retry="load"
    >
      <UTable :data="rows" :columns="columns" :loading="loading" class="w-full">
        <template #name-cell="{ row }">
          <div class="grid">
            <span class="font-medium text-highlighted">{{ row.original.name }}</span>
            <span
              v-if="row.original.description"
              class="text-xs text-muted whitespace-normal max-w-md"
              >{{ row.original.description }}</span
            >
          </div>
        </template>
        <template #permissions-cell="{ row }">
          <div class="grid whitespace-normal">
            <span>{{ row.original.permissions.length }} izin</span>
            <span class="text-xs text-muted hidden sm:block">{{ areas(row.original) }}</span>
          </div>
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
            <UIcon name="i-lucide-shield-check" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">Belum ada role</p>
            <p class="text-sm text-muted max-w-sm">Buat role lalu pakai saat mengundang staf.</p>
          </div>
        </template>
      </UTable>
    </ListCard>

    <USlideover
      v-model:open="open"
      :title="editing ? 'Ubah role' : 'Buat role'"
      :description="
        editing
          ? 'Perubahan berlaku untuk semua staf yang memakai role ini.'
          : 'Pilih izin yang dimiliki role ini.'
      "
      :dismissible="!saving"
    >
      <template #body>
        <form id="role-form" class="grid gap-5" novalidate @submit.prevent="save">
          <UFormField label="Nama role" required :error="errors.name || undefined">
            <UInput v-model="state.name" maxlength="100" class="w-full" />
          </UFormField>
          <UFormField label="Deskripsi">
            <UTextarea v-model="state.description" :rows="2" maxlength="2000" class="w-full" />
          </UFormField>

          <div class="grid gap-3">
            <div class="flex items-center justify-between gap-3">
              <span class="text-sm font-medium text-highlighted">Izin</span>
              <span class="text-xs text-muted">{{ state.permissions.length }} dipilih</span>
            </div>
            <p v-if="errors.permissions" role="alert" class="text-sm text-error">
              {{ errors.permissions }}
            </p>
            <div v-if="preparing" class="grid gap-3" role="status" aria-label="Memuat izin">
              <USkeleton v-for="n in 4" :key="n" class="h-16" />
            </div>
            <fieldset
              v-for="[group, names] in grouped"
              v-else
              :key="group"
              class="rounded-lg border border-default p-3 grid gap-2"
            >
              <legend class="sr-only">{{ groups[group] || group }}</legend>
              <div class="flex items-center justify-between gap-3">
                <span class="text-sm font-medium text-highlighted" aria-hidden="true">{{
                  groups[group] || group
                }}</span>
                <UButton
                  v-if="names.some(grantable)"
                  size="xs"
                  color="neutral"
                  variant="link"
                  class="p-0"
                  :aria-label="'Pilih semua izin ' + (groups[group] || group)"
                  @click="toggleGroup(names)"
                  >{{
                    names.filter(grantable).every((n) => state.permissions.includes(n))
                      ? 'Kosongkan'
                      : 'Pilih semua'
                  }}</UButton
                >
              </div>
              <div class="grid gap-2 sm:grid-cols-2">
                <UCheckbox
                  v-for="name in names"
                  :key="name"
                  :model-value="state.permissions.includes(name)"
                  :label="verb(name)"
                  :disabled="!grantable(name) && !state.permissions.includes(name)"
                  :aria-label="(groups[group] || group) + ': ' + verb(name)"
                  @update:model-value="
                    (on) =>
                      (state.permissions = on
                        ? [...state.permissions, name]
                        : state.permissions.filter((n) => n !== name))
                  "
                />
              </div>
            </fieldset>
            <p v-if="!full" class="text-xs text-muted">
              Anda hanya dapat memberi izin yang Anda miliki sendiri.
            </p>
          </div>
        </form>
      </template>
      <template #footer>
        <p v-if="issue" role="alert" class="text-sm text-error me-auto">{{ issue }}</p>
        <UButton
          color="neutral"
          variant="outline"
          :disabled="saving"
          class="ms-auto"
          @click="open = false"
          >Batal</UButton
        >
        <UButton type="submit" form="role-form" :loading="saving" :disabled="preparing">Simpan</UButton>
      </template>
    </USlideover>

    <UModal
      :open="!!removing"
      title="Hapus role?"
      :description="'Role ' + (removing?.name || '') + ' akan dihapus permanen.'"
      :dismissible="!saving"
      :ui="{ footer: 'justify-end' }"
      @update:open="(value) => value || (removing = undefined)"
    >
      <template v-if="removeIssue" #body>
        <p role="alert" class="text-sm text-error">{{ removeIssue }}</p>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="saving" @click="removing = undefined"
          >Batal</UButton
        >
        <UButton color="error" :loading="saving" @click="remove">Hapus</UButton>
      </template>
    </UModal>
  </div>
</template>
