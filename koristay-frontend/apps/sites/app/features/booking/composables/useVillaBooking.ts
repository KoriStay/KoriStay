import type { PublishedSite, SiteUnit } from '../../../../shared/types/site'
import type { BookingForm, BookingReceipt } from '../types/booking'
export function useVillaBooking(
  site: PublishedSite,
  unit: SiteUnit | undefined,
  t: (id: string, english: string) => string,
) {
  const form = reactive<BookingForm>({
    check_in: '',
    check_out: '',
    guest_email: '',
    guest_name: '',
    guests: 1,
  })
  const pending = ref(false)
  const message = ref('')
  const receipt = ref<BookingReceipt>()
  async function book() {
    if (!unit || site.demo || pending.value) return
    pending.value = true
    message.value = ''
    try {
      receipt.value = await $fetch<BookingReceipt>('/api/bookings', {
        method: 'POST',
        body: { ...form, unit_id: unit.id, locale: t('id', 'en') },
        retry: 0,
      })
    } catch (err) {
      const status = (err as { statusCode: number }).statusCode
      message.value =
        status === 409
          ? t('Tanggal sudah terisi. Pilih tanggal lain.', 'Dates unavailable. Choose another stay.')
          : t(
              'Periksa tanggal dan data tamu, lalu coba lagi.',
              'Check your dates and guest details before retrying.',
            )
    } finally {
      pending.value = false
    }
  }

  return { form, pending, message, receipt, book }
}
