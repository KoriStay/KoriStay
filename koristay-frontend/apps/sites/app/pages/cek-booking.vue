<script setup lang="ts">
import { usePublishedSite } from '~/features/site/composables/usePublishedSite'
const { data: site, error } = await usePublishedSite()
if (!site.value) throw createError({ statusCode: error.value?.statusCode || 502 })
if (site.value.demo || String(useRuntimeConfig().public.manualPayments) !== 'true')
  throw createError({ statusCode: 404 })

const { locale } = useI18n()
const t = (id: string, en: string) => (locale.value === 'en' ? en : id)
const home = computed(() => (locale.value === 'en' ? '/en' : '/'))
useSeoMeta({ title: () => t('Cek booking', 'Check booking'), robots: 'noindex, nofollow' })
const form = reactive({ booking_code: '', guest_email: '' })
const result = shallowRef<BookingResult>()
const verified = shallowRef<typeof form>()
const pending = ref(false)
const issue = ref('')
const file = shallowRef<File>()
interface BookingResult {
  code: string
  status: string
  checkIn: string
  checkOut: string
  total: number
  currency: string
  expiresAt: string | null
  proof: {
    status: 'submitted' | 'accepted' | 'rejected'
    reason: string | null
    message: string | null
  } | null
}
const messages = computed<Record<string, string>>(() => ({
  funds_not_received: t('Dana belum diterima.', 'The transfer has not arrived.'),
  amount_mismatch: t('Nominal transfer tidak sesuai.', 'The transfer amount does not match.'),
  unreadable: t('Bukti transfer kurang jelas.', 'The receipt is unreadable.'),
  other: t('Bukti perlu diperbaiki.', 'The receipt needs correction.'),
}))
const canUpload = computed(
  () =>
    result.value?.status === 'pending' &&
    (!result.value.proof || result.value.proof.status === 'rejected') &&
    (!result.value.expiresAt || Date.parse(result.value.expiresAt) > Date.now()),
)
const bookingStatus = computed(
  () =>
    ({
      pending: t('Menunggu konfirmasi', 'Pending confirmation'),
      confirmed: t('Dikonfirmasi', 'Confirmed'),
      checked_in: t('Sudah check-in', 'Checked in'),
      completed: t('Selesai', 'Completed'),
      cancelled: t('Dibatalkan', 'Cancelled'),
    })[result.value?.status ?? ''],
)

async function lookup() {
  if (pending.value) return
  pending.value = true
  file.value = undefined
  result.value = undefined
  verified.value = undefined
  issue.value = ''
  const credentials = { ...form }
  try {
    result.value = await $fetch<BookingResult>('/api/booking-status', {
      method: 'POST',
      body: credentials,
      retry: 0,
    })
    verified.value = credentials
  } catch (error) {
    const status = (error as { statusCode?: number }).statusCode
    issue.value =
      status === 404
        ? t(
            'Booking tidak ditemukan. Periksa kode dan email.',
            'Booking not found. Check your code and email.',
          )
        : t('Booking belum dapat dicek. Coba lagi.', 'We could not check your booking. Try again.')
  } finally {
    pending.value = false
  }
}
function selectFile(event: Event) {
  const input = event.target as HTMLInputElement
  file.value = input.files?.[0]
  issue.value = ''
  if (file.value && file.value.size > 5 * 1024 * 1024) {
    file.value = undefined
    input.value = ''
    issue.value = t('Pilih file maksimal 5 MB.', 'Choose a file up to 5 MB.')
  }
}
async function upload() {
  if (!file.value || !verified.value || !canUpload.value || pending.value) return
  const body = new FormData()
  body.set('booking_code', verified.value.booking_code)
  body.set('guest_email', verified.value.guest_email)
  body.set('file', file.value)
  pending.value = true
  issue.value = ''
  try {
    result.value = await $fetch<BookingResult>('/api/transfer-proof', { method: 'POST', body, retry: 0 })
    file.value = undefined
  } catch (error) {
    issue.value =
      (error as { statusCode?: number }).statusCode === 409
        ? t(
            'Status booking berubah. Cek booking kembali.',
            'The booking changed. Check its status again.',
          )
        : t(
            'Bukti gagal diunggah. Periksa file dan coba lagi.',
            'Could not upload the receipt. Check the file and try again.',
          )
  } finally {
    pending.value = false
  }
}
</script>

<template>
  <main class="booking-support">
    <a :href="home">{{ site?.name }}</a>
    <h1>{{ t('Cek booking', 'Check booking') }}</h1>
    <form @submit.prevent="lookup">
      <label
        >{{ t('Kode booking', 'Booking code')
        }}<input v-model.trim="form.booking_code" maxlength="20" required
      /></label>
      <label
        >Email<input
          v-model.trim="form.guest_email"
          type="email"
          autocomplete="email"
          maxlength="255"
          required
      /></label>
      <button :disabled="pending">{{ t('Cek status', 'Check status') }}</button>
    </form>
    <p v-if="issue" role="alert">{{ issue }}</p>
    <section
      v-if="
        result &&
        verified?.booking_code === form.booking_code &&
        verified?.guest_email === form.guest_email
      "
    >
      <h2>{{ result.code }}</h2>
      <p role="status">{{ bookingStatus }} · {{ result.checkIn }} – {{ result.checkOut }}</p>
      <p>
        {{
          new Intl.NumberFormat(locale, {
            style: 'currency',
            currency: result.currency || 'IDR',
            maximumFractionDigits: 0,
          }).format(result.total)
        }}
      </p>
      <p v-if="result.proof?.status === 'submitted'">
        {{ t('Bukti transfer menunggu verifikasi.', 'Your transfer receipt is awaiting review.') }}
      </p>
      <p v-else-if="result.proof?.status === 'accepted'">
        {{ t('Bukti transfer diterima.', 'Your transfer receipt was accepted.') }}
      </p>
      <template v-else-if="result.proof?.status === 'rejected'">
        <p>
          {{ t('Bukti transfer ditolak.', 'Your transfer receipt was rejected.') }}
          {{ messages[result.proof.reason || 'other'] }}
        </p>
        <p v-if="result.proof.message">{{ result.proof.message }}</p>
      </template>
      <form v-if="canUpload" class="upload" @submit.prevent="upload">
        <label>
          {{ t('Bukti transfer', 'Transfer receipt') }}
          <input
            type="file"
            accept="image/jpeg,image/png,image/webp,application/pdf"
            required
            @change="selectFile"
          />
        </label>
        <p>{{ t('JPG, PNG, WebP atau PDF. Maksimal 5 MB.', 'JPG, PNG, WebP or PDF. Up to 5 MB.') }}</p>
        <button :disabled="pending || !file">{{ t('Unggah bukti', 'Upload receipt') }}</button>
      </form>
    </section>
  </main>
</template>

<style scoped>
.booking-support {
  width: min(100% - 2rem, 36rem);
  margin: 3rem auto;
  color: var(--ks-ink);
  display: grid;
  gap: 1rem;
}
h1 {
  font-size: clamp(2rem, 6vw, 3rem);
  font-weight: 600;
}
h2 {
  font-size: 1.25rem;
  font-weight: 600;
}
form,
label,
section {
  display: grid;
  gap: 0.75rem;
}
form,
section {
  border: 1px solid var(--ks-line);
  padding: 1.25rem;
  border-radius: var(--ks-radius);
}
.upload {
  border: 0;
  padding: 0;
}
input {
  border: 1px solid var(--ks-line);
  border-radius: 0.5rem;
  padding: 0.6rem;
  min-width: 0;
}
button {
  background: var(--green);
  color: white;
  border-radius: 2rem;
  padding: 0.65rem;
}
button:disabled {
  opacity: 0.55;
}
[role='alert'] {
  color: #9f2828;
}
</style>
