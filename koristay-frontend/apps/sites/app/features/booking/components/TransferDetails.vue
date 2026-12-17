<script setup lang="ts">
import type { GuestBooking } from '../../../../shared/types/booking'

const props = defineProps<{ booking: GuestBooking }>()
const { locale } = useI18n()
const t = (id: string, en: string) => (locale.value === 'en' ? en : id)
const language = computed(() => (locale.value === 'en' ? 'en-GB' : 'id-ID'))
const total = computed(() =>
  new Intl.NumberFormat(language.value, {
    style: 'currency',
    currency: props.booking.currency,
    maximumFractionDigits: 0,
  }).format(props.booking.total),
)
// In the villa's time zone, like the deadline in the email.
const deadline = computed(() =>
  props.booking.expiresAt
    ? new Intl.DateTimeFormat(language.value, {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        timeZone: props.booking.timezone,
        timeZoneName: 'short',
      }).format(new Date(props.booking.expiresAt))
    : '',
)
const rejected = computed(() => props.booking.proof?.status === 'rejected')
const grouped = (number: string) => number.replace(/(\d{4})(?=\d)/g, '$1 ')

// Browsers only offer the clipboard on secure pages. Elsewhere the number can still be selected.
const canCopy = ref(false)
const copied = ref('')
onMounted(() => {
  canCopy.value = 'clipboard' in navigator
})
async function copy(number: string) {
  try {
    await navigator.clipboard.writeText(number)
    copied.value = number
  } catch {
    copied.value = ''
  }
}
</script>

<template>
  <div class="transfer" role="region" :aria-label="t('Detail transfer', 'Transfer details')">
    <!-- A refused proof can be a blurry photo of a real payment, so never ask for the full amount again. -->
    <p v-if="rejected && deadline">
      {{ t('Kirim bukti baru sebelum', 'Send a new receipt before') }} <strong>{{ deadline }}</strong>.
      {{
        t('Setelah itu booking batal otomatis.', 'After that, the booking is cancelled automatically.')
      }}
    </p>
    <p v-else-if="rejected">{{ t('Unggah bukti baru.', 'Upload a new receipt.') }}</p>
    <p v-else-if="booking.accounts.length && deadline" class="payment">
      Transfer <strong class="amount">{{ total }}</strong> {{ t('sebelum', 'before') }}
      <strong>{{ deadline }}</strong>{{
        t(
          ', lalu unggah buktinya. Tanpa bukti sampai waktu itu, booking batal otomatis.',
          ', then upload the receipt. Without a receipt by then, the booking is cancelled automatically.',
        )
      }}
    </p>
    <p v-else-if="booking.accounts.length" class="payment">
      Transfer <strong class="amount">{{ total }}</strong>
      {{ t('lalu unggah buktinya.', 'then upload the receipt.') }}
    </p>
    <template v-else>
      <p class="payment">
        Total <strong class="amount">{{ total }}</strong>
        <template v-if="deadline"
          >{{ t('Booking berlaku sampai', 'Booking expires on') }}
          <strong>{{ deadline }}</strong>.</template
        >
      </p>
      <p>
        {{
          t(
            'Villa belum mencantumkan rekening transfer. Perubahan status booking dikirim ke email Anda.',
            'The villa has not listed a bank account yet. Booking updates are sent to your email.',
          )
        }}
      </p></template
    >
    <template v-if="booking.accounts.length">
      <p v-if="rejected">
        {{
          t(
            'Rekening villa, bila Anda masih perlu transfer:',
            'Villa accounts, in case you still need to transfer:',
          )
        }}
      </p>
      <ul :aria-label="t('Rekening tujuan', 'Accounts to transfer to')">
        <li v-for="account in booking.accounts" :key="account.bank + account.number">
          <div>
            <span>{{ account.bank }}</span>
            <strong class="number">{{ grouped(account.number) }}</strong>
            <span>{{ t('a.n.', 'in the name of') }} {{ account.holder }}</span>
          </div>
          <button v-if="canCopy" type="button" @click="copy(account.number)">
            {{ copied === account.number ? t('Disalin', 'Copied') : t('Salin', 'Copy')
            }}<span class="sr-only">
              {{ t('nomor rekening', 'account number') }} {{ account.bank }}</span
            >
          </button>
        </li>
      </ul>
      <p class="sr-only" aria-live="polite">
        {{ copied ? t('Nomor rekening disalin.', 'Account number copied.') : '' }}
      </p>
      <p>
        {{ t('Cantumkan kode booking', 'Put booking code') }}
        <strong class="code">{{ booking.code }}</strong>
        {{ t('di berita transfer.', 'in the transfer note.') }}
      </p>
    </template>
  </div>
</template>

<style scoped>
.transfer {
  display: grid;
  gap: 12px;
  font-size: 14px;
  line-height: 1.6;
}
.payment {
  margin: 0;
  padding: 16px;
  background: var(--ks-sage);
  border-radius: 12px;
  color: var(--ks-ink);
}
.amount {
  display: block;
  font-size: clamp(20px, 4vw, 26px);
  line-height: 1.35;
  margin: 2px 0 8px;
  letter-spacing: -0.03em;
  overflow-wrap: anywhere;
}
ul {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}
li {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 14px;
  border: 1px solid var(--ks-line);
  border-radius: 12px;
}
li > div {
  display: grid;
  flex: 1;
  min-width: 0;
  overflow-wrap: anywhere;
}
li > div > span {
  color: var(--muted);
  font-size: 13px;
}
.number {
  font-size: 18px;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  user-select: all;
}
.code {
  white-space: nowrap;
}
button {
  min-height: 40px;
  padding: 8px 12px;
  border: 1px solid var(--green);
  border-radius: var(--ks-pill);
  background: white;
  color: var(--green);
  font-weight: 500;
}
</style>
