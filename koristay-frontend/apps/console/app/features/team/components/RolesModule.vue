<script setup lang="ts">
import { roleLabel } from '../utils/roleLabel'
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import type { CollectionFilter } from '~/shared/types/api'

import { ShieldCheck } from '@lucide/vue'
import type { WorkspaceRole } from '../types/team'
import { teamApi } from '../api/team.api'

const context = useWorkspaceContext()
const api = teamApi(context.api)
const { result, page, loading, message, failed, load } = useCollection<WorkspaceRole>(
  (query, signal) => api.roles(query, signal),
  context.expired,
)
const reload = () => load()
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
} = useResourceDialog<WorkspaceRole>(reload, context.expired)
const filters: CollectionFilter[] = []
defineExpose({ refresh: reload, loading, create: () => edit() })

const permissions = ref<string[]>([])
const form = reactive({ name: '', description: '', permissions: [] as string[] })
function edit(row?: WorkspaceRole) {
  Object.assign(form, {
    name: row?.name || '',
    description: row?.description || '',
    permissions: [...(row?.permissions || [])],
  })
  permissions.value = []
  return begin('form', row ? 'Ubah role' : 'Buat role', row, async (signal) => {
    permissions.value = (await api.permissions(signal)).data
  })
}
function save() {
  return commit((signal) =>
    mode.value === 'remove'
      ? api.removeRole(item.value!.id, signal)
      : api.saveRole(form, item.value?.id, signal),
  )
}
</script>

<template>
  <ModuleFrame
    title="Role"
    hint="Tentukan izin untuk setiap tanggung jawab tim."
    section="roles"
    :result="result"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    :filters="filters"
    cards
    search="Cari nama atau deskripsi"
    @filter="load(1, $event)"
    @page="load"
    @refresh="reload"
  >
    <template #actions
      ><UButton v-if="context.can('roles.create')" @click="edit()">Buat role</UButton></template
    >
    <template #default="{ row }"
      ><header>
        <span class="avatar"><ShieldCheck /></span>
        <div>
          <strong>{{ roleLabel(row.name) }}</strong><small>{{ row.description }}</small>
        </div>
      </header>
      <details>
        <summary>{{ row.permissions.length }} izin</summary>
        <small v-for="permission in row.permissions" :key="permission">{{ permission }}</small>
      </details>
      <footer>
        <UButton
          v-if="context.can('roles.delete')"
          color="error"
          variant="ghost"
          @click="begin('remove', 'Hapus role', row)"
          >Hapus</UButton
        ><UButton v-if="context.can('roles.update')" variant="outline" @click="edit(row)">Ubah</UButton>
      </footer></template
    >
  </ModuleFrame>
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="item ? roleLabel(item.name) : undefined"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    :danger="mode === 'remove'"
    :submit-label="mode === 'remove' ? title : 'Simpan'"
    @submit="save"
    ><p v-if="mode === 'remove'" class="warn">Data ini akan dihapus. Pastikan sudah tidak digunakan.</p>
    <template v-else
      ><label>Nama<input v-model="form.name" name="name" required /></label
      ><label class="stretch"
        >Deskripsi<textarea v-model="form.description" name="description" rows="2" />
      </label>
      <fieldset>
        <legend>Izin</legend>
        <label v-for="permission in permissions" :key="permission"
          ><input v-model="form.permissions" type="checkbox" :value="permission" />{{
            permission
          }}</label
        >
      </fieldset></template
    ></ResourceDialog
  >
</template>
