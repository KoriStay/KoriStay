<script setup lang="ts">
import { useWorkspaceContext } from '~/features/workspace/context'
import { statusCode } from '~/shared/utils/errors'
import { day } from '~/shared/utils/format'
import { paymentsApi } from '../api/payments.api'
import { paymentLabels, rejectionLabels } from '../types/payment'

const props = defineProps<{ bookingId: number; bookingStatus: string }>()
const emit = defineEmits<{ changed: [] }>()
const context = useWorkspaceContext()
const api = paymentsApi(context.api, props.bookingId)
const controller = new AbortController()
const { signal } = controller
const ledger = shallowRef<Awaited<ReturnType<typeof api.ledger>>>()
const proofs = shallowRef<Awaited<ReturnType<typeof api.proofs>>['data']>([])
const mode = ref<'payments' | 'refunds' | 'accept' | 'reject'>()
const proofId = ref('')
const amount = ref<number>()
const method = ref<'cash' | 'bank_transfer'>('bank_transfer')
const note = ref('')
const reason = ref<keyof typeof rejectionLabels>()
const loading = ref(true)
const busy = ref(false)
const issue = ref('')
const limit = computed(() => {
  const summary = ledger.value?.summary
  if (!summary) return 0
  return mode.value === 'refunds' ? summary.paid - summary.refunded : summary.balance_due
})
const canReview = computed(() => context.can('payments.record') && context.can('bookings.update'))
const canSave = computed(() =>
  mode.value === 'reject'
    ? !!reason.value
    : Number.isSafeInteger(amount.value) &&
      amount.value! > 0 &&
      amount.value! <= limit.value &&
      (mode.value !== 'refunds' || !!note.value.trim()),
)
const methodLabels = { cash: 'Tunai', bank_transfer: 'Transfer bank', gateway: 'Payment gateway' }
const proofLabels = { submitted: 'Menunggu verifikasi', accepted: 'Diterima', rejected: 'Ditolak' }

function money(value: number, currency = ledger.value?.summary.currency_code ?? 'IDR') {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency,
    maximumFractionDigits: 0,
  }).format(value)
}

function handle(error: unknown, fallback: string) {
  if (signal.aborted) return
  if (statusCode(error) === 401) context.expired()
  issue.value =
    statusCode(error) === 409 ? 'Data pembayaran sudah berubah. Muat ulang pembayaran.' : fallback
}

async function load() {
  loading.value = true
  issue.value = ''
  try {
    const [entries, { data }] = await Promise.all([api.ledger(signal), api.proofs(signal)])
    if (signal.aborted) return
    ledger.value = entries
    proofs.value = data
  } catch (error) {
    handle(error, 'Pembayaran gagal dimuat.')
  } finally {
    if (!signal.aborted) loading.value = false
  }
}

function start(action: NonNullable<typeof mode.value>, id = '') {
  mode.value = action
  proofId.value = id
  amount.value = action === 'accept' ? limit.value : undefined
  note.value = ''
  reason.value = undefined
  issue.value = ''
}

async function submit() {
  const action = mode.value
  if (!action || !canSave.value || busy.value) return
  busy.value = true
  issue.value = ''
  try {
    if (action === 'accept') await api.review(proofId.value, action, { amount: amount.value }, signal)
    else if (action === 'reject')
      await api.review(
        proofId.value,
        action,
        { reason: reason.value, message: note.value.trim() || null },
        signal,
      )
    else
      await api.record(
        action,
        { amount: amount.value, method: method.value, note: note.value.trim() || null },
        signal,
      )
    if (signal.aborted) return
    mode.value = undefined
    emit('changed')
    await load()
  } catch (error) {
    handle(error, 'Pembayaran tidak tersimpan. Periksa nominal dan izin Anda.')
  } finally {
    if (!signal.aborted) busy.value = false
  }
}

const extensions: Record<string, string> = {
  'image/jpeg': 'jpg',
  'image/png': 'png',
  'image/webp': 'webp',
  'application/pdf': 'pdf',
}

async function download(id: string, mime: string) {
  busy.value = true
  issue.value = ''
  try {
    const file = await api.file(id, signal)
    if (signal.aborted) return
    const url = URL.createObjectURL(file)
    const link = document.createElement('a')
    link.href = url
    link.download = 'bukti-transfer-' + id + '.' + (extensions[mime] ?? 'bin')
    link.click()
    setTimeout(() => URL.revokeObjectURL(url), 1000)
  } catch (error) {
    handle(error, 'File bukti transfer gagal diunduh.')
  } finally {
    if (!signal.aborted) busy.value = false
  }
}
onMounted(load)
onBeforeUnmount(() => controller.abort())
</script>

<template>
  <section class="grid gap-3 border-t border-default pt-3" aria-label="Pembayaran">
    <h3 class="font-semibold">Pembayaran</h3>
    <p v-if="loading" role="status">Memuat pembayaran…</p>
    <p v-if="issue" role="alert">{{ issue }}</p>
    <UButton v-if="issue && !loading && !busy" type="button" variant="link" @click="load"
      >Muat ulang pembayaran</UButton
    >
    <template v-if="ledger">
      <div class="grid grid-cols-2 gap-3 text-sm">
        <div>
          <p>Status</p>
          <strong>{{ paymentLabels[ledger.summary.status] }}</strong>
        </div>
        <div>
          <p>Sisa tagihan</p>
          <strong>{{ money(ledger.summary.balance_due) }}</strong>
        </div>
        <div>
          <p>Total dibayar</p>
          <strong>{{ money(ledger.summary.paid) }}</strong>
        </div>
        <div>
          <p>Dana dikembalikan</p>
          <strong>{{ money(ledger.summary.refunded) }}</strong>
        </div>
      </div>
      <div class="flex flex-wrap gap-2">
        <UButton
          v-if="
            context.can('payments.record') &&
            ledger.summary.balance_due > 0 &&
            bookingStatus !== 'cancelled'
          "
          type="button"
          variant="outline"
          :disabled="busy"
          @click="start('payments')"
          >Catat pembayaran</UButton
        >
        <UButton
          v-if="context.can('payments.refund') && ledger.summary.paid > ledger.summary.refunded"
          type="button"
          variant="outline"
          :disabled="busy"
          @click="start('refunds')"
          >Catat pengembalian dana</UButton
        >
      </div>
      <div v-if="mode" class="grid gap-2 rounded-lg border border-default p-3">
        <strong>{{
          {
            payments: 'Catat pembayaran',
            refunds: 'Catat pengembalian dana',
            accept: 'Terima bukti',
            reject: 'Tolak bukti',
          }[mode]
        }}</strong>
        <label v-if="mode !== 'reject'" class="grid gap-1">
          Nominal<input v-model.number="amount" type="number" inputmode="numeric" min="1" :max="limit" />
        </label>
        <label v-if="mode === 'payments' || mode === 'refunds'" class="grid gap-1">
          Metode<select v-model="method">
            <option value="bank_transfer">Transfer bank</option>
            <option value="cash">Tunai</option>
          </select>
        </label>
        <label v-if="mode === 'reject'" class="grid gap-1">
          Alasan<select v-model="reason">
            <option :value="undefined" disabled>Pilih alasan</option>
            <option v-for="(label, key) in rejectionLabels" :key="key" :value="key">{{ label }}</option>
          </select>
        </label>
        <label v-if="mode !== 'accept'" class="grid gap-1">
          {{
            mode === 'refunds'
              ? 'Alasan pengembalian dana'
              : mode === 'reject'
                ? 'Pesan untuk tamu (opsional)'
                : 'Catatan (opsional)'
          }}
          <textarea v-model.trim="note" maxlength="500" rows="2" />
        </label>
        <div class="flex gap-2">
          <UButton type="button" :disabled="busy || !canSave" @click="submit">{{
            mode === 'accept'
              ? 'Konfirmasi bukti'
              : mode === 'reject'
                ? 'Kirim penolakan'
                : 'Simpan transaksi'
          }}</UButton>
          <UButton type="button" variant="ghost" :disabled="busy" @click="mode = undefined"
            >Batal</UButton
          >
        </div>
      </div>
      <h4 class="font-medium">Bukti transfer</h4>
      <p v-if="!proofs.length">Belum ada bukti transfer.</p>
      <ul v-else class="grid gap-2">
        <li v-for="proof in proofs" :key="proof.id" class="rounded-lg border border-default p-3">
          <strong>{{ proofLabels[proof.status] }}</strong>
          <p>
            {{ day(proof.submitted_at)
            }}<span v-if="proof.overdue && proof.status === 'submitted'"> · Perlu ditinjau</span>
          </p>
          <p v-if="proof.reject_reason">{{ rejectionLabels[proof.reject_reason] }}</p>
          <p v-if="proof.reject_message">{{ proof.reject_message }}</p>
          <div class="mt-2 flex flex-wrap gap-2">
            <UButton
              type="button"
              variant="outline"
              :disabled="busy"
              @click="download(proof.id, proof.mime)"
              >Unduh bukti</UButton
            >
            <template v-if="canReview && bookingStatus === 'pending' && proof.status === 'submitted'">
              <UButton
                type="button"
                :disabled="busy || !ledger.summary.balance_due"
                @click="start('accept', proof.id)"
                >Terima</UButton
              >
              <UButton
                type="button"
                variant="outline"
                color="error"
                :disabled="busy"
                @click="start('reject', proof.id)"
                >Tolak</UButton
              >
            </template>
          </div>
        </li>
      </ul>
      <h4 class="font-medium">Riwayat pembayaran</h4>
      <p v-if="!ledger.data.length">Belum ada transaksi.</p>
      <ul v-else class="grid gap-2">
        <li
          v-for="entry in ledger.data"
          :key="entry.id"
          class="rounded-lg border border-default p-3 text-sm"
        >
          <strong
            >{{ entry.kind === 'refund' ? 'Pengembalian dana' : 'Pembayaran' }} ·
            {{ money(entry.amount, entry.currency_code) }}</strong
          >
          <p>
            {{ methodLabels[entry.method]
            }}<template v-if="entry.paid_at"> · {{ day(entry.paid_at) }}</template>
          </p>
          <p v-if="entry.note">{{ entry.note }}</p>
        </li>
      </ul>
    </template>
  </section>
</template>
