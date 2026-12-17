<script setup lang="ts">
import { Building2, LockKeyhole, Save } from '@lucide/vue'
import SectionHeader from '~/components/ui/molecules/SectionHeader.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { statusCode } from '~/shared/utils/errors'
import { settingsApi } from '../api/settings.api'
import type { SettingsInput, WorkspaceProfile } from '../types/settings'
import BankAccounts from './BankAccounts.vue'
import PlanCard from '~/features/plans/components/PlanCard.vue'

const props = defineProps<{ reloadIdentity: () => Promise<void> }>()
const context = useWorkspaceContext()
const api = settingsApi(context.api)
const editable = computed(
  () =>
    context.full() ||
    (context.can('settings.update') && context.access.value?.property_access === 'all'),
)
const profile = shallowRef<WorkspaceProfile>()
const bankAccounts = ref<InstanceType<typeof BankAccounts>>()
const draft = reactive({ name: '', email: '', phone: '' })
const inputs = [
  { key: 'name', label: 'Nama workspace', type: 'text', max: 255 },
  { key: 'email', label: 'Email', type: 'email', max: 255 },
  { key: 'phone', label: 'Telepon', type: 'tel', max: 30 },
] as const
const loading = ref(false)
const issue = ref('')
const notice = ref('')
const syncFailed = ref(false)
const feedback: Record<keyof SettingsInput, string> = {
  name: 'Isi nama tanpa alamat web, maksimal 255 karakter.',
  email: 'Isi alamat email yang valid, maksimal 255 karakter.',
  phone: 'Isi nomor telepon maksimal 30 karakter.',
}
type Errors = Partial<Record<keyof SettingsInput, string[]>>
const errors = ref<Errors>({})
const lifetime = new AbortController()
const signal = lifetime.signal
const changed = computed(() =>
  inputs.some(({ key }) => draft[key].trim() !== (profile.value?.[key] ?? '')),
)
function clearFeedback(key: keyof SettingsInput) {
  errors.value[key] = undefined
  notice.value = ''
  if (!Object.values(errors.value).some(Boolean)) issue.value = ''
}
function populate(data: WorkspaceProfile) {
  profile.value = data
  for (const { key } of inputs) draft[key] = data[key] ?? ''
}
async function syncName() {
  try {
    await props.reloadIdentity()
    syncFailed.value = false
  } catch {
    syncFailed.value = true
  }
}
async function request(save: boolean) {
  if (loading.value || (save && (!editable.value || !changed.value))) return
  loading.value = true
  issue.value = notice.value = ''
  errors.value = {}
  try {
    const previous = profile.value?.name
    // Only reads belong to this screen. A submitted rename must finish even after navigation.
    const { data } = save
      ? await api.update({
          name: draft.name.trim(),
          email: draft.email.trim() || null,
          phone: draft.phone.trim() || null,
        })
      : await api.read(signal)
    if (!save && signal.aborted) return
    if (syncFailed.value || (previous && previous !== data.name)) await syncName()
    if (signal.aborted) return
    populate(data)
    if (save) notice.value = 'Pengaturan workspace tersimpan.'
  } catch (error) {
    if (signal.aborted) return
    const status = statusCode(error)
    if (status === 401) return context.expired()
    if (status === 403) {
      if (!save) profile.value = undefined
      issue.value = save
        ? 'Anda tidak memiliki izin untuk mengubah pengaturan seluruh workspace.'
        : 'Anda tidak memiliki izin untuk melihat pengaturan workspace.'
    } else if (status === 422) {
      const body = (error as { data?: { data?: { errors?: Errors }; errors?: Errors } }).data
      errors.value = body?.data?.errors ?? body?.errors ?? {}
      issue.value = 'Periksa nama workspace, alamat email, dan nomor telepon.'
    } else
      issue.value = save
        ? 'Pengaturan gagal disimpan. Coba lagi.'
        : 'Pengaturan gagal dimuat. Coba lagi.'
  } finally {
    loading.value = false
  }
}
async function refresh() {
  if (loading.value) return
  if (profile.value && inputs.some(({ key }) => draft[key] !== (profile.value?.[key] ?? ''))) {
    notice.value = 'Isian belum disimpan. Muat ulang dibatalkan agar isian tetap ada.'
    if (syncFailed.value) await syncName()
    return
  }
  await Promise.all([request(false), bankAccounts.value?.refresh(), context.reloadPlan()])
}
onMounted(() => request(false))
onBeforeUnmount(() => lifetime.abort())
defineExpose({ refresh, loading })
</script>

<template>
  <SectionHeader
    title="Pengaturan workspace"
    hint="Profil bisnis ini berlaku untuk seluruh properti di workspace."
  />
  <p v-if="issue" role="alert">
    {{ issue }} <button v-if="!profile" @click="refresh">Coba lagi</button>
  </p>
  <p v-if="loading && !profile" role="status">Memuat pengaturan…</p>
  <div v-if="profile" class="settings">
    <form :aria-busy="loading" @submit.prevent="request(true)">
      <h2><Building2 :size="20" /> Profil bisnis</h2>
      <p v-if="!editable">
        Hanya baca. Perubahan memerlukan izin mengubah pengaturan dan akses ke semua properti.
      </p>
      <label v-for="field in inputs" :key="field.key">
        <span>{{ field.label }} <small v-if="field.key !== 'name'">Opsional</small></span>
        <input
          v-model="draft[field.key]"
          :name="field.key"
          :type="field.type"
          :maxlength="field.max"
          :readonly="!editable || loading"
          :required="field.key === 'name'"
          :aria-label="field.label"
          :aria-invalid="!!errors[field.key]"
          :aria-describedby="errors[field.key] ? field.key + '-error' : undefined"
          @input="clearFeedback(field.key)"
        />
        <span v-if="errors[field.key]" :id="field.key + '-error'" class="error">{{
          feedback[field.key]
        }}</span>
      </label>
      <footer v-if="editable">
        <UButton type="submit" :disabled="!changed || loading" :loading="loading"
          ><Save :size="16" /> Simpan perubahan</UButton
        >
        <p v-if="notice" role="status">{{ notice }}</p>
      </footer>
      <p v-if="syncFailed" role="alert">
        Nama di menu belum diperbarui. <button type="button" @click="refresh">Muat ulang</button>
      </p>
    </form>
    <section>
      <h2><LockKeyhole :size="19" /> Informasi workspace</h2>
      <dl>
        <dt>Slug</dt>
        <dd>{{ profile.slug }}</dd>
        <dt>Mata uang</dt>
        <dd>{{ profile.currency_code }}</dd>
        <dt>Zona waktu</dt>
        <dd>{{ profile.timezone }}</dd>
        <dt>Negara</dt>
        <dd>{{ profile.country_code ?? 'Belum diisi' }}</dd>
        <dt>Bahasa dan wilayah</dt>
        <dd>{{ profile.locale }}</dd>
      </dl>
      <p>Hubungi admin platform untuk mengubah informasi ini.</p>
    </section>
    <BankAccounts ref="bankAccounts" />
    <PlanCard />
  </div>
</template>

<style scoped>
.settings,
form,
section,
label {
  display: grid;
  gap: calc(2 * var(--ks-space));
}
.settings {
  align-items: start;
  grid-template-columns: minmax(0, 1.6fr) minmax(260px, 1fr);
}
form,
section {
  min-width: 0;
  border: 1px solid var(--line);
  border-radius: var(--ks-radius);
  padding: clamp(16px, 2vw, 28px);
  background: white;
}
h2,
footer {
  display: flex;
  gap: var(--ks-space);
  align-items: center;
  flex-wrap: wrap;
}
h2 {
  color: var(--accent);
  font-size: 17px;
  font-weight: 600;
}
label {
  gap: var(--ks-space);
  font-weight: 500;
  font-size: 13px;
}
input {
  width: 100%;
  min-width: 0;
  min-height: 44px;
  padding-inline: calc(1.5 * var(--ks-space));
  border: 1px solid var(--ks-line);
  border-radius: 10px;
  font-weight: 400;
}
input:focus-visible {
  outline: 2px solid var(--accent);
}
input:read-only {
  background: var(--ks-paper);
}
p,
small,
dt {
  color: var(--sub);
  font-size: 13px;
  font-weight: 400;
}
small {
  margin-left: var(--ks-space);
  font-size: 12px;
}
dd {
  margin: 0;
  overflow-wrap: anywhere;
  font-weight: 500;
}
dd + dt {
  margin-top: calc(2 * var(--ks-space));
}
footer,
section p {
  border-top: 1px solid var(--line);
  padding-top: calc(2 * var(--ks-space));
}
footer button {
  background: var(--accent);
  color: white;
  min-height: 44px;
  padding-inline: calc(2 * var(--ks-space));
  border-radius: 10px;
}
[role='alert'],
.error {
  color: var(--ui-error);
}
[role='alert'] {
  margin-bottom: var(--ks-space);
}
[role='alert'] button {
  text-decoration: underline;
}
[role='status'] {
  color: var(--accent);
}
@media (max-width: 760px) {
  .settings {
    grid-template-columns: 1fr;
  }
  footer button {
    width: 100%;
    justify-content: center;
  }
}
</style>
