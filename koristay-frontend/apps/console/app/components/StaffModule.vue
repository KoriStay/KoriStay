<script setup lang="ts">
import type { DropdownMenuItem, TableColumn } from '@nuxt/ui'

type Named = { id: string; name: string }
type Member = {
  id: string
  user: { name: string; email?: string }
  status?: string
  property_access?: string
  roles: Named[]
}
type Assignment = { property_access: string; property_ids: string[] | null }

const { full, access, can, go } = useConsole()
const toast = useToast()
const { rows, total, page, loading, failed, load, all, send, get } =
  useWorkspaceList<Member>('erp/staff')

const mayRoles = computed(() => can('staff.update') && can('roles.view'))
const mayPlaces = computed(() => can('staff.update') && can('properties.view'))
const mayInvite = computed(() => can('staff.view') && can('staff.invite') && can('roles.view'))
// Hanya pengelola dengan cakupan semua properti yang boleh memberi cakupan yang sama.
const mayGrantAll = computed(() => full.value || access.value?.property_access === 'all')

const columns = computed<TableColumn<Member>[]>(() => [
  { id: 'user', header: 'Staf' },
  { id: 'roles', header: 'Role' },
  {
    accessorKey: 'property_access',
    header: 'Akses properti',
    meta: { class: { th: 'hidden sm:table-cell', td: 'hidden sm:table-cell' } },
  },
  ...(mayRoles.value || mayPlaces.value
    ? [{ id: 'actions', header: () => h('span', { class: 'sr-only' }, 'Aksi') }]
    : []),
])
function actions(row: Member): DropdownMenuItem[][] {
  const list: DropdownMenuItem[] = []
  if (mayRoles.value)
    list.push({ label: 'Atur role', icon: 'i-lucide-shield-check', onSelect: () => editRoles(row) })
  if (mayPlaces.value)
    list.push({
      label: 'Atur akses properti',
      icon: 'i-lucide-map-pin',
      onSelect: () => editPlaces(row),
    })
  return [list]
}

const mode = ref<'' | 'roles' | 'places'>('')
const target = ref<Member>()
const options = ref<Named[]>([])
const selected = ref<string[]>([])
const scope = ref('selected')
const preparing = ref(false)
const saving = ref(false)
const issue = ref('')
const blocked = ref(false)

async function begin(next: 'roles' | 'places', row: Member, prepare: () => Promise<void>) {
  mode.value = next
  target.value = row
  options.value = []
  selected.value = []
  issue.value = ''
  blocked.value = false
  preparing.value = true
  try {
    await prepare()
  } catch (err) {
    blocked.value = true
    issue.value =
      errorStatus(err) === 404
        ? 'Akses properti staf ini berada di luar cakupan Anda.'
        : 'Pilihan tidak dapat dimuat. Periksa izin Anda.'
  } finally {
    preparing.value = false
  }
}
const editRoles = (row: Member) =>
  begin('roles', row, async () => {
    options.value = await all<Named>('erp/roles')
    selected.value = row.roles.map((r) => r.id)
  })
const editPlaces = (row: Member) =>
  begin('places', row, async () => {
    const [list, current] = await Promise.all([
      all<Named>('erp/properties'),
      get<{ data: Assignment }>('erp/staff/' + row.id + '/properties'),
    ])
    options.value = list
    scope.value = current.data.property_access
    selected.value = current.data.property_ids || []
  })
function toggle(id: string, on: boolean | 'indeterminate') {
  selected.value = on === true ? [...selected.value, id] : selected.value.filter((x) => x !== id)
}
async function save() {
  const row = target.value!
  saving.value = true
  issue.value = ''
  try {
    if (mode.value === 'roles')
      await send('erp/staff/' + row.id + '/roles', 'PUT', { role_ids: selected.value })
    else
      await send('erp/staff/' + row.id + '/properties', 'PUT', {
        property_access: scope.value,
        property_ids: scope.value === 'all' ? null : selected.value,
      })
    toast.add({
      title: mode.value === 'roles' ? 'Role staf diperbarui' : 'Akses properti diperbarui',
      icon: 'i-lucide-check',
      color: 'success',
    })
    mode.value = ''
    await load()
  } catch (err) {
    const code = errorStatus(err)
    issue.value =
      code === 403
        ? 'Perubahan ini di luar kewenangan Anda. Anda hanya dapat memberi izin dan properti yang Anda miliki.'
        : code === 404
          ? 'Staf, role atau properti tidak lagi tersedia.'
          : 'Perubahan gagal disimpan. Coba lagi.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="grid gap-4 max-w-6xl w-full mx-auto">
    <div class="flex flex-wrap items-center gap-3">
      <p class="text-sm text-muted max-w-xl">
        Staf aktif di workspace ini. Owner tidak ditampilkan karena selalu memiliki akses penuh.
      </p>
      <UButton
        v-if="mayInvite"
        icon="i-lucide-user-plus"
        class="ms-auto"
        @click="go('staff/invitations', 'staff/invitations|invite|Undang staf')"
        >Undang staf</UButton
      >
    </div>

    <ListCard
      v-model:page="page"
      :total="total"
      :loading="loading"
      :failed="failed"
      noun="staf"
      @retry="load"
    >
      <UTable :data="rows" :columns="columns" :loading="loading" class="w-full">
        <template #user-cell="{ row }">
          <div class="flex items-center gap-3 min-w-0">
            <UAvatar :alt="row.original.user.name" size="sm" />
            <div class="grid min-w-0">
              <span class="font-medium text-highlighted truncate">{{ row.original.user.name }}</span>
              <span class="text-xs text-muted truncate">{{ row.original.user.email }}</span>
            </div>
          </div>
        </template>
        <template #roles-cell="{ row }">
          <div class="flex flex-wrap gap-1 whitespace-normal">
            <UBadge v-for="r in row.original.roles" :key="r.id" color="neutral" variant="subtle">{{
              r.name
            }}</UBadge>
            <span v-if="!row.original.roles.length" class="text-muted">Tanpa role</span>
          </div>
        </template>
        <template #property_access-cell="{ row }">{{
          row.original.property_access === 'all' ? 'Semua properti' : 'Properti terpilih'
        }}</template>
        <template #actions-cell="{ row }">
          <div class="flex justify-end">
            <UDropdownMenu :items="actions(row.original)" :content="{ align: 'end' }">
              <UButton
                icon="i-lucide-ellipsis"
                color="neutral"
                variant="ghost"
                :aria-label="'Aksi untuk ' + row.original.user.name"
              />
            </UDropdownMenu>
          </div>
        </template>
        <template #empty>
          <div class="py-10 grid gap-2 justify-items-center text-center">
            <UIcon name="i-lucide-users" class="size-8 text-dimmed" />
            <p class="font-medium text-highlighted">Belum ada staf</p>
            <p class="text-sm text-muted max-w-sm">Staf muncul di sini setelah menerima undangan.</p>
          </div>
        </template>
      </UTable>
    </ListCard>

    <UModal
      :open="!!mode"
      :title="mode === 'roles' ? 'Atur role' : 'Atur akses properti'"
      :description="target?.user.name"
      :dismissible="!saving"
      :ui="{ footer: 'justify-end' }"
      @update:open="(value) => value || (mode = '')"
    >
      <template #body>
        <div v-if="preparing" class="grid gap-2" role="status" aria-label="Memuat pilihan">
          <USkeleton v-for="n in 3" :key="n" class="h-8" />
        </div>
        <form v-else-if="!blocked" id="staff-form" class="grid gap-4" @submit.prevent="save">
          <URadioGroup
            v-if="mode === 'places'"
            v-model="scope"
            legend="Cakupan"
            :items="[
              {
                label: 'Properti terpilih',
                description: 'Hanya properti yang dicentang di bawah.',
                value: 'selected',
              },
              {
                label: 'Semua properti',
                description: 'Termasuk properti yang ditambahkan kelak.',
                value: 'all',
                disabled: !mayGrantAll,
              },
            ]"
          />
          <fieldset v-if="mode === 'roles' || scope === 'selected'" class="grid gap-2">
            <legend class="text-sm font-medium text-highlighted mb-2">
              {{ mode === 'roles' ? 'Role' : 'Properti' }}
            </legend>
            <p v-if="!options.length" class="text-sm text-muted">
              {{
                mode === 'roles'
                  ? 'Belum ada role di workspace ini.'
                  : 'Belum ada properti yang dapat Anda tugaskan.'
              }}
            </p>
            <div class="grid gap-2 max-h-72 overflow-y-auto pe-1">
              <UCheckbox
                v-for="o in options"
                :key="o.id"
                :model-value="selected.includes(o.id)"
                :label="o.name"
                @update:model-value="(on) => toggle(o.id, on)"
              />
            </div>
          </fieldset>
          <p
            v-if="mode === 'places' && scope === 'selected' && !selected.length"
            class="text-xs text-muted"
          >
            Tanpa properti terpilih, staf ini tidak melihat data properti, unit dan reservasi.
          </p>
          <p v-if="mode === 'roles' && !selected.length" class="text-xs text-muted">
            Tanpa role, staf tetap menjadi anggota tetapi tidak memiliki izin.
          </p>
        </form>
        <p v-if="issue" role="alert" class="text-sm text-error mt-3">{{ issue }}</p>
      </template>
      <template #footer>
        <UButton color="neutral" variant="outline" :disabled="saving" @click="mode = ''">Batal</UButton>
        <UButton type="submit" form="staff-form" :loading="saving" :disabled="preparing || blocked"
          >Simpan</UButton
        >
      </template>
    </UModal>
  </div>
</template>
