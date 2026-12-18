<script setup lang="ts">
import SelectField from '~/components/ui/atoms/SelectField.vue'
import ModuleFrame from '~/components/ui/molecules/ModuleFrame.vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import StatusBadge from '~/components/ui/atoms/StatusBadge.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useCollection } from '~/shared/composables/useCollection'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import type { CollectionFilter } from '~/shared/types/api'

import { Building2 } from '@lucide/vue'
import type { Tenant, TenantAction } from '../types/tenant'
import type { Staff } from '~/features/team/types/team'
import { tenantsApi } from '../api/tenants.api'
import { teamApi } from '~/features/team/api/team.api'
import { createConsoleApi, collectPages } from '~/shared/api/client'
import { zones } from '~/features/properties/data/options'
import { day } from '~/shared/utils/format'
import type { PlanName } from '~/features/plans/types/plan'
import PlanFields from '~/features/plans/components/PlanFields.vue'
import { planLabels, planNames, planPeriod, planUsage, trialDays } from '~/features/plans/utils/plan'

const context = useWorkspaceContext()
const api = tenantsApi(context.api)
const { result, page, loading, message, failed, load } = useCollection<Tenant>(
  (query, signal) => api.list(query, signal),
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
} = useResourceDialog<Tenant>(reload, context.expired)
const filters: CollectionFilter[] = [
  {
    key: 'status',
    label: 'Semua status',
    kind: 'select',
    options: ['pending_activation', 'active', 'suspended'].map((value) => ({ value, label: value })),
  },
  { key: 'archived', label: 'Saat ini', kind: 'select', options: [{ value: '1', label: 'Arsip' }] },
]
defineExpose({ refresh: reload, loading, create: () => edit('form', 'Buat tenant dan undang owner') })

const emit = defineEmits<{ switch: [slug: string] }>()
const options = ref<Staff[]>([])
const subdomain = ref('')
const form = reactive({
  name: '',
  slug: '',
  timezone: '',
  email: '',
  phone: '',
  owner_email: '',
  new_owner_id: '',
  plan: 'starter' as PlanName,
})
const planDraft = ref({ plan: 'starter' as PlanName, is_trial: false, ends_on: '' })
const planOptions = planNames.map((value) => ({ value, label: planLabels[value] }))
const warnings: Record<string, string> = {
  archive: 'Akses workspace dihentikan dan semua undangan terbuka dicabut.',
  restore: 'Workspace akan dipulihkan. Undangan yang dicabut tetap tidak berlaku.',
  suspend: 'Anggota akan kehilangan akses sampai tenant diaktifkan kembali.',
  reactivate: 'Anggota aktif dapat kembali mengakses workspace.',
  'transfer-ownership':
    'Role dan cakupan properti kedua akun akan diatur ulang. Owner lama kehilangan hak pemilik.',
  resend: 'Tautan lama akan diganti dengan undangan baru.',
  revoke: 'Tautan undangan ini tidak bisa digunakan lagi.',
}
function edit(action: string, label: string, row?: Tenant) {
  subdomain.value = row?.subdomain || ''
  Object.assign(form, {
    name: row?.name || '',
    slug: row?.slug || '',
    timezone: row?.timezone || '',
    email: row?.email || '',
    phone: row?.phone || '',
    owner_email: '',
    new_owner_id: '',
    plan: 'starter',
  })
  planDraft.value = {
    plan: row?.plan?.name ?? 'starter',
    is_trial: row?.plan?.is_trial ?? false,
    ends_on: row?.plan?.ends_on ?? '',
  }
  options.value = []
  return begin(action, label, row, async (signal) => {
    if (action === 'transfer-ownership' && row)
      options.value = (
        await collectPages((query) => teamApi(createConsoleApi(row.slug)).staff(query, signal))
      ).filter((staff) => staff.user.id !== row.owner?.id && staff.status === 'active')
  })
}
function save() {
  return commit((signal) => {
    if (mode.value === 'subdomain') return api.subdomain(item.value!.id, subdomain.value, signal)
    if (mode.value === 'form')
      return api.save(
        {
          name: form.name,
          slug: form.slug,
          timezone: form.timezone,
          email: form.email,
          phone: form.phone,
          country_code: 'ID',
          ...(!item.value ? { owner_email: form.owner_email, plan: form.plan } : {}),
        },
        item.value?.id,
        signal,
      )
    if (mode.value === 'plan')
      return api.plan(
        item.value!.id,
        { ...planDraft.value, ends_on: planDraft.value.ends_on || null },
        signal,
      )
    if (mode.value === 'resend' || mode.value === 'revoke')
      return api.invitation(
        item.value!.id,
        item.value!.owner_invitation!.id,
        mode.value === 'resend',
        signal,
      )
    const body =
      mode.value === 'transfer-ownership'
        ? { new_owner_id: form.new_owner_id, current_owner_id: item.value!.owner!.id }
        : mode.value === 'owner-invitations'
          ? { owner_email: form.owner_email }
          : {}
    return api.action(item.value!.id, mode.value as TenantAction, body, signal)
  })
}
</script>

<template>
  <ModuleFrame
    title="Tenant"
    hint="Kelola workspace, kepemilikan, dan akses tenant."
    section="tenants"
    :result="result"
    :page="page"
    :loading="loading"
    :message="message"
    :failed="failed"
    :filters="filters"
    search="Cari nama atau slug"
    @filter="load(1, $event)"
    @page="load"
    @refresh="reload"
  >
    <template #actions
      ><UButton @click="edit('form', 'Buat tenant dan undang owner')">Buat tenant</UButton></template
    >
    <template #default="{ row }"
      ><header>
        <span class="avatar"><Building2 /></span>
        <div>
          <strong>{{ row.name }}</strong><small>{{ row.slug }}</small
          ><small v-if="row.subdomain">Subdomain · {{ row.subdomain }}</small>
        </div>
      </header>
      <div>
        {{ row.owner?.name || 'Belum ada owner'
        }}<small>{{ row.owner?.email || row.owner_invitation?.email || row.timezone }}</small
        ><small v-if="row.owner_invitation"
          >Undangan hingga {{ day(row.owner_invitation.expires_at) }}</small
        >
      </div>
      <div v-if="row.plan">
        {{ planLabels[row.plan.name] }}<small>{{ planPeriod(row.plan) }}</small
        ><small>{{ planUsage(row.plan) }}</small>
      </div>
      <StatusBadge :status="row.archived_at ? 'archived' : row.status" />
      <footer>
        <UButton v-if="row.archived_at" @click="edit('restore', 'Pulihkan tenant', row)"
          >Pulihkan</UButton
        ><template v-else
          ><UButton variant="outline" @click="edit('form', 'Ubah tenant', row)">Ubah</UButton
          ><UButton
            v-if="row.subdomain"
            variant="outline"
            @click="edit('subdomain', 'Ubah subdomain', row)"
            >Subdomain</UButton
          ><UButton v-if="row.plan" variant="outline" @click="edit('plan', 'Paket tenant', row)"
            >Paket</UButton
          ><UButton
            v-if="!row.owner && !row.owner_invitation"
            @click="edit('owner-invitations', 'Undang owner', row)"
            >Undang owner</UButton
          ><UButton
            v-if="row.owner && row.status === 'active'"
            variant="ghost"
            @click="edit('transfer-ownership', 'Alihkan kepemilikan', row)"
            >Alihkan owner</UButton
          ><UButton
            v-if="row.status === 'active'"
            variant="ghost"
            @click="edit('suspend', 'Tangguhkan tenant', row)"
            >Tangguhkan</UButton
          ><UButton
            v-if="row.status === 'suspended'"
            variant="ghost"
            @click="edit('reactivate', 'Aktifkan tenant', row)"
            >Aktifkan</UButton
          ><UButton color="error" variant="ghost" @click="edit('archive', 'Arsipkan tenant', row)"
            >Arsipkan</UButton
          ><template v-if="row.owner_invitation"
            ><UButton variant="outline" @click="edit('resend', 'Kirim ulang undangan', row)"
              >Kirim ulang</UButton
            ><UButton variant="ghost" color="error" @click="edit('revoke', 'Cabut undangan', row)"
              >Cabut</UButton
            ></template
          ><UButton v-if="row.status === 'active'" variant="outline" @click="emit('switch', row.slug)"
            >Buka</UButton
          ></template
        >
      </footer></template
    >
  </ModuleFrame>
  <ResourceDialog
    ref="dialog"
    :title="title"
    :subtitle="item?.name"
    :busy="busy"
    :ready="ready"
    :issue="
      issue && mode === 'subdomain'
        ? 'Gagal mengganti subdomain. Periksa izin dan pilih nama yang tersedia serta tidak dicadangkan.'
        : issue
    "
    wide
    :danger="mode === 'archive'"
    :submit-label="
      warnings[mode] ? title : mode === 'owner-invitations' || !item ? 'Kirim undangan' : 'Simpan'
    "
    @submit="save"
  >
    <template v-if="mode === 'subdomain'">
      <label
        >Subdomain baru<input
          v-model.trim="subdomain"
          required
          pattern="[a-z0-9]{3,63}"
          maxlength="63"
          name="subdomain"
          autocomplete="off"
          autocapitalize="none"
      /></label>
      <p>Gunakan 3–63 huruf kecil atau angka. Slug workspace tetap sama.</p>
      <p class="warn">
        Tautan lama tidak dialihkan. Setelah perubahan, bagikan alamat baru kepada tamu.
      </p>
    </template>
    <p v-if="warnings[mode]" class="warn">{{ warnings[mode] }} {{ item?.owner_invitation?.email }}</p>
    <template v-if="mode === 'form'"
      ><label>Nama<input v-model="form.name" name="name" required /></label
      ><label
        >Slug<input v-model="form.slug" name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" /></label
      ><label
        >Zona waktu<SelectField
          v-model="form.timezone"
          :options="zones.map(([value, label]) => ({ value, label }))"
          placeholder="Pilih zona waktu"
          name="timezone"
          required /></label
      ><label>Email kontak<input v-model="form.email" name="email" type="email" /></label
      ><label>Telepon<input v-model="form.phone" name="phone" /></label
    ></template>
    <label v-if="(mode === 'form' && !item) || mode === 'owner-invitations'"
      >Email owner<input v-model="form.owner_email" type="email" name="owner_email" required
    /></label>
    <template v-if="mode === 'form' && !item"
      ><label
        >Paket<SelectField v-model="form.plan" :options="planOptions" name="plan" required
      /></label>
      <p>Coba gratis {{ trialDays }} hari mulai saat owner menerima undangan.</p></template
    >
    <PlanFields
      v-if="mode === 'plan' && item?.plan"
      v-model="planDraft"
      :current="item.plan"
      :waiting="item.status === 'pending_activation'"
    />
    <label v-if="mode === 'transfer-ownership'"
      >Owner baru<SelectField
        v-model="form.new_owner_id"
        :options="
          options.map((option) => ({
            value: option.user.id,
            label: option.user.name + ' · ' + option.user.email,
          }))
        "
        placeholder="Pilih anggota aktif"
        name="new_owner_id"
        required
    /></label>
  </ResourceDialog>
</template>
