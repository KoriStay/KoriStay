<script setup lang="ts">
import { roleLabel } from '../utils/roleLabel'
import SelectField from '~/components/ui/atoms/SelectField.vue'
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import type { CollectionFilter } from '~/shared/types/api'

import type { Staff, TeamRole, StaffPropertyAccess } from '../types/team'
import type { Property } from '~/features/properties/types/property'
import { teamApi } from '../api/team.api'
import { propertiesApi } from '~/features/properties/api/properties.api'
import { collectPages } from '~/shared/api/client'

const context = useWorkspaceContext()
const api = teamApi(context.api)
const { result, page, loading, message, failed, load } = useCollection<Staff>(
  (query, signal) => api.staff(query, signal),
  context.expired,
)
const reload = () => load()
async function changed() {
  await Promise.all([reload(), context.reloadPlan()])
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
} = useResourceDialog<Staff>(changed, context.expired)
const filters: CollectionFilter[] = []
defineExpose({ refresh: reload, loading })

const options = ref<TeamRole[]>([])
const selected = ref<string[]>([])
const scope = ref<StaffPropertyAccess['property_access']>('selected')
function edit(action: 'assign' | 'roles', row: Staff) {
  selected.value = []
  options.value = []
  scope.value = 'selected'
  return begin(action, action === 'assign' ? 'Akses properti' : 'Role staf', row, async (signal) => {
    if (action === 'assign') {
      const properties: Property[] = await collectPages((query) =>
        propertiesApi(context.api).list(query, signal),
      )
      const { data } = await api.staffProperties(row.id, signal)
      options.value = properties
      selected.value = data.property_ids || []
      scope.value = data.property_access
    } else {
      options.value = await collectPages((query) => api.roles(query, signal))
      selected.value = row.roles.map((role) => role.id)
    }
  })
}
function save() {
  return commit((signal) =>
    mode.value === 'remove'
      ? api.removeStaff(item.value!.id, signal)
      : mode.value === 'roles'
        ? api.assignRoles(item.value!.id, selected.value, signal)
        : api.assignProperties(
            item.value!.id,
            {
              property_access: scope.value,
              property_ids: scope.value === 'all' ? null : selected.value,
            },
            signal,
          ),
  )
}
</script>

<template>
  <ModuleFrame
    title="Staf"
    hint="Atur role dan cakupan properti setiap anggota tim."
    section="staff"
    :result="result"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    :filters="filters"
    search="Cari nama atau email"
    @filter="load(1, $event)"
    @page="load"
    @refresh="reload"
  >
    <template #default="{ row }"
      ><header>
        <span class="avatar">{{ row.user.name.slice(0, 1) }}</span>
        <div>
          <strong>{{ row.user.name }}</strong><small>{{ row.user.email }}</small>
        </div>
      </header>
      <div>
        {{ row.roles.map((role) => roleLabel(role.name)).join(', ') || 'Tanpa role'
        }}<small>{{ row.property_access === 'all' ? 'Semua properti' : 'Akses terbatas' }}</small>
      </div>
      <StatusBadge :status="row.status" />
      <footer>
        <UButton
          v-if="context.can('staff.update') && context.can('properties.view')"
          variant="outline"
          @click="edit('assign', row)"
          >Properti</UButton
        ><UButton
          v-if="context.can('staff.update') && context.can('roles.view')"
          variant="outline"
          @click="edit('roles', row)"
          >Role</UButton
        ><UButton
          v-if="context.can('staff.remove') && row.user.id !== context.userId"
          color="error"
          variant="ghost"
          @click="begin('remove', 'Keluarkan staf', row)"
          >Keluarkan</UButton
        >
      </footer></template
    >
  </ModuleFrame>
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="item?.user.name"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    :danger="mode === 'remove'"
    :submit-label="mode === 'remove' ? title : 'Simpan'"
    @submit="save"
    ><p v-if="mode === 'remove'" class="warn">
      Role dan akses properti staf ini akan dicabut hanya di workspace ini. Akun dan akses ke workspace
      lain tetap aktif.
    </p>
    <template v-else
      ><label v-if="mode === 'assign'"
        >Cakupan<SelectField
          v-model="scope"
          :options="[
            { value: 'selected' as const, label: 'Lokasi terpilih' },
            ...(context.access.value?.property_access === 'all'
              ? [{ value: 'all' as const, label: 'Semua lokasi' }]
              : []),
          ]"
          placeholder="Pilih cakupan"
      /></label>
      <fieldset v-if="mode === 'roles' || scope === 'selected'">
        <legend>{{ mode === 'assign' ? 'Properti' : 'Role' }}</legend>
        <label v-for="option in options" :key="option.id"
          ><input v-model="selected" type="checkbox" :value="option.id" />{{ mode === 'roles' ? roleLabel(option.name) : option.name }}</label
        >
      </fieldset></template
    ></ResourceDialog
  >
</template>
