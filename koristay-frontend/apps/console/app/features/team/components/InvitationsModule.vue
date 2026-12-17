<script setup lang="ts">
import { roleLabel } from '../utils/roleLabel'
import SelectField from '~/components/ui/atoms/SelectField.vue'
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import PlanButton from '~/features/plans/components/PlanButton.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import type { CollectionFilter } from '~/shared/types/api'

import { Mail } from '@lucide/vue'
import type { StaffInvitation, TeamRole } from '../types/team'
import { teamApi } from '../api/team.api'
import { collectPages } from '~/shared/api/client'
import { day, clock } from '~/shared/utils/format'

const context = useWorkspaceContext()
const api = teamApi(context.api)
const { result, page, loading, message, failed, load } = useCollection<StaffInvitation>(
  (query, signal) => api.invitations(query, signal),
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
} = useResourceDialog<StaffInvitation>(changed, context.expired)
const filters: CollectionFilter[] = []
defineExpose({ refresh: reload, loading, create: () => edit() })

const options = ref<TeamRole[]>([])
const form = reactive({ email: '', role_id: '' })
function edit() {
  Object.assign(form, { email: '', role_id: '' })
  options.value = []
  return begin('invite', 'Undang staf', undefined, async (signal) => {
    options.value = await collectPages((query) => api.roles(query, signal))
  })
}
function save() {
  return commit((signal) =>
    mode.value === 'invite'
      ? api.invite(form, signal)
      : mode.value === 'resend'
        ? api.resend(item.value!.id, signal)
        : api.revoke(item.value!.id, signal),
  )
}
</script>

<template>
  <ModuleFrame
    title="Undangan"
    hint="Pantau masa berlaku undangan dan kirim ulang jika diperlukan."
    section="staff/invitations"
    :result="result"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    :filters="filters"
    search="Cari email undangan"
    @filter="load(1, $event)"
    @page="load"
    @refresh="reload"
  >
    <template #actions
      ><PlanButton
        v-if="context.can('staff.invite') && context.can('roles.view')"
        resource="staff"
        @click="edit"
        >Undang staf</PlanButton
      ></template
    >
    <template #default="{ row }"
      ><header>
        <span class="avatar"><Mail /></span>
        <div>
          <strong>{{ row.email }}</strong><small>{{ roleLabel(row.role.name) }}</small>
        </div>
      </header>
      <div><small>Berlaku hingga</small>{{ day(row.expires_at) }} {{ clock(row.expires_at) }}</div>
      <StatusBadge :status="row.status" />
      <footer v-if="context.can('staff.invite')">
        <UButton variant="outline" @click="begin('resend', 'Kirim ulang undangan', row)"
          >Kirim ulang</UButton
        ><UButton variant="ghost" color="error" @click="begin('revoke', 'Cabut undangan', row)"
          >Cabut</UButton
        >
      </footer></template
    >
  </ModuleFrame>
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="item?.email"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    :danger="mode === 'revoke'"
    :submit-label="mode === 'invite' ? 'Kirim undangan' : title"
    @submit="save"
    ><template v-if="mode === 'invite'"
      ><label>Email staf<input v-model="form.email" type="email" name="email" required /></label
      ><label
        >Role<SelectField
          v-model="form.role_id"
          :options="options.map((option) => ({ value: option.id, label: roleLabel(option.name) }))"
          placeholder="Pilih role"
          name="role_id"
          required /></label
    ></template>
    <p v-else class="warn">
      {{
        mode === 'resend'
          ? 'Tautan lama akan diganti dengan undangan baru.'
          : 'Tautan undangan ini tidak bisa digunakan lagi.'
      }}
    </p></ResourceDialog
  >
</template>
