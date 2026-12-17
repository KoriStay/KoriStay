<script setup lang="ts">
import { Landmark, Plus } from '@lucide/vue'
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { useResourceDialog } from '~/shared/composables/useResourceDialog'
import { statusCode } from '~/shared/utils/errors'
import { bankAccountsApi } from '../api/bankAccounts.api'
import type { BankAccount, BankAccountInput } from '../types/settings'

const limit = 5
const banks = ['BCA', 'BNI', 'BRI', 'BSI', 'BTN', 'CIMB Niaga', 'Danamon', 'Mandiri', 'Permata']
const context = useWorkspaceContext()
const api = bankAccountsApi(context.api)
// Laravel refuses everyone else, platform administrators included.
const owner = computed(() => !!context.access.value?.is_owner)
const accounts = shallowRef<BankAccount[]>()
const failed = ref(false)
const headingId = useId()
const banksId = useId()
const lifetime = new AbortController()

async function load() {
  failed.value = false
  try {
    const { data } = await api.list(lifetime.signal)
    if (!lifetime.signal.aborted) accounts.value = data
  } catch (error) {
    if (lifetime.signal.aborted) return
    if (statusCode(error) === 401) return context.expired()
    failed.value = true
  }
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
  save,
} = useResourceDialog<BankAccount>(load, context.expired)
const form = reactive<BankAccountInput>({ bank_name: '', account_number: '', account_holder: '' })

const grouped = (number: string) => number.replace(/(\d{4})(?=\d)/g, '$1 ')

function edit(account?: BankAccount) {
  Object.assign(form, {
    bank_name: account?.bank_name ?? '',
    account_number: grouped(account?.account_number ?? ''),
    account_holder: account?.account_holder ?? '',
  })
  return begin('form', account ? 'Ubah rekening' : 'Tambah rekening', account)
}

async function submit() {
  let message = ''
  await save(async (signal) => {
    try {
      if (mode.value === 'remove' && item.value) await api.remove(item.value.id, signal)
      else if (item.value) await api.update(item.value.id, form, signal)
      else await api.create(form, signal)
    } catch (error) {
      const status = statusCode(error)
      if (status === 409) message = 'Maksimal ' + limit + ' rekening. Hapus salah satu dulu.'
      if (status === 422)
        message = 'Periksa nama bank, nomor rekening (6 sampai 20 angka) dan nama pemiliknya.'
      throw error
    }
  })
  if (message) issue.value = message
}
onMounted(load)
onBeforeUnmount(() => lifetime.abort())
defineExpose({ refresh: load })
</script>

<template>
  <section class="bank-accounts" :aria-labelledby="headingId">
    <h2 :id="headingId"><Landmark :size="20" /> Rekening transfer</h2>
    <p>
      Ditampilkan kepada tamu website yang belum membayar, di halaman booking dan di email.
      <template v-if="!owner">Hanya owner yang dapat mengubahnya.</template>
    </p>
    <p v-if="failed" role="alert">
      Rekening gagal dimuat. <button type="button" @click="load">Coba lagi</button>
    </p>
    <p v-else-if="!accounts" role="status">Memuat rekening…</p>
    <p v-else-if="!accounts.length" class="empty">
      Belum ada rekening. Tamu website belum tahu harus transfer ke mana.
    </p>
    <ul v-if="accounts?.length" aria-label="Daftar rekening">
      <li v-for="account in accounts" :key="account.id">
        <div>
          <small>{{ account.bank_name }}</small>
          <strong>{{ grouped(account.account_number) }}</strong>
          <span>a.n. {{ account.account_holder }}</span>
        </div>
        <div v-if="owner" class="actions">
          <UButton type="button" variant="outline" @click="edit(account)">Ubah</UButton>
          <UButton
            type="button"
            variant="ghost"
            color="error"
            @click="begin('remove', 'Hapus rekening', account)"
            >Hapus</UButton
          >
        </div>
      </li>
    </ul>
    <UButton
      v-if="owner && accounts && accounts.length < limit"
      type="button"
      variant="outline"
      class="add"
      @click="edit()"
      ><Plus :size="16" />Tambah rekening</UButton
    >
    <ResourceDialog
      ref="dialog"
      :title="title"
      :subtitle="item && item.bank_name + ' · ' + grouped(item.account_number)"
      :busy="busy"
      :ready="ready"
      :issue="issue"
      :danger="mode === 'remove'"
      :submit-label="mode === 'remove' ? title : 'Simpan rekening'"
      @submit="submit"
    >
      <p v-if="mode === 'remove'" class="warn">
        Tamu tidak lagi melihat rekening ini. Email yang sudah terkirim tetap memuatnya.
      </p>
      <template v-else>
        <label
          >Nama bank<input
            v-model.trim="form.bank_name"
            name="bank_name"
            :list="banksId"
            maxlength="100"
            autocomplete="off"
            required
        /></label>
        <datalist :id="banksId">
          <option v-for="bank in banks" :key="bank" :value="bank" />
        </datalist>
        <label
          >Nomor rekening<input
            v-model.trim="form.account_number"
            name="account_number"
            inputmode="numeric"
            pattern="[0-9][0-9 .\-]{5,29}"
            title="6 sampai 20 angka"
            maxlength="30"
            autocomplete="off"
            required
        /></label>
        <label
          >Nama pemilik rekening<input
            v-model.trim="form.account_holder"
            name="account_holder"
            maxlength="100"
            autocomplete="off"
            required
        /></label>
        <p v-if="item">
          Tamu yang belum membayar langsung melihat perubahan ini. Email yang sudah terkirim tetap memuat
          rekening lama.
        </p>
      </template>
    </ResourceDialog>
  </section>
</template>

<style scoped>
.bank-accounts {
  display: grid;
  gap: calc(2 * var(--ks-space));
}
h2 {
  display: flex;
  align-items: center;
  gap: var(--ks-space);
  color: var(--accent);
  font-size: 17px;
  font-weight: 600;
}
p,
small,
span {
  color: var(--sub);
  font-size: 13px;
}
ul {
  display: grid;
  gap: calc(1.5 * var(--ks-space));
}
li {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: calc(1.5 * var(--ks-space));
  border: 1px solid var(--line);
  border-radius: 12px;
  padding: calc(2 * var(--ks-space));
}
li > div:first-child {
  display: grid;
  gap: 2px;
  min-width: 0;
  overflow-wrap: anywhere;
}
strong {
  font-size: 16px;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}
.actions {
  display: flex;
  gap: var(--ks-space);
}
.add {
  justify-self: start;
}
.add,
.actions button {
  --ui-primary: var(--accent);
  --ui-error: #a32929;
  min-height: 40px;
}
.empty {
  padding: calc(1.5 * var(--ks-space)) calc(2 * var(--ks-space));
  border-radius: 10px;
  background: #fff4db;
  color: #794710;
}
[role='alert'] {
  color: var(--ui-error);
}
[role='alert'] button {
  text-decoration: underline;
}
</style>
