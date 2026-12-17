import type { GuestBooking } from '../../../../shared/types/booking'
import type { PublishedSite, SiteUnit } from '../../../../shared/types/site'
import type { BookingForm, StayQuote } from '../types/booking'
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
    guest_phone: '',
    guests: 1,
  })
  const pending = ref(false)
  const message = ref('')
  const receipt = ref<GuestBooking>()
  const availability = ref<'idle' | 'checking' | 'free' | 'blocked' | 'short' | 'error'>('idle')
  const quote = ref<StayQuote>()
  const dateRevision = ref(0)
  const rangeValid = computed(() => !!form.check_in && form.check_out > form.check_in)
  const availabilityMessage = computed(
    () =>
      ({
        idle: '',
        checking: t('Memeriksa tanggal…', 'Checking dates…'),
        free: t('Tanggal tersedia.', 'Dates are available.'),
        blocked: t(
          'Tanggal sudah terisi. Pilih tanggal lain.',
          'Dates unavailable. Choose another stay.',
        ),
        short: t(
          'Minimal menginap ' + (quote.value?.minNights ?? 1) + ' malam untuk tanggal kedatangan ini.',
          'Stays arriving on this date are at least ' + (quote.value?.minNights ?? 1) + ' nights.',
        ),
        error: t('Ketersediaan belum dapat diperiksa.', 'Could not check availability.'),
      })[availability.value],
  )

  watch(
    [() => form.check_in, () => form.check_out, dateRevision],
    async ([from, to], _, onCleanup) => {
      message.value = ''
      availability.value = 'idle'
      quote.value = undefined
      if (!unit || site.demo || !rangeValid.value) return
      const controller = new AbortController()
      const { signal } = controller
      onCleanup(() => controller.abort())
      availability.value = 'checking'
      try {
        const query = { unit: unit.id, from, to }
        const [{ unavailable }, price] = await Promise.all([
          $fetch<{ unavailable: { start_date: string; end_date: string }[] }>('/api/availability', {
            query,
            signal,
            retry: 0,
          }),
          $fetch<StayQuote>('/api/quote', { query, signal, retry: 0 }),
        ])
        if (!signal.aborted) {
          quote.value = price
          availability.value = unavailable.some(
            (range) => range.start_date < to && range.end_date > from,
          )
            ? 'blocked'
            : price.allowed
              ? 'free'
              : 'short'
        }
      } catch {
        if (!signal.aborted) availability.value = 'error'
      }
    },
    { flush: 'sync' },
  )

  async function book() {
    if (!unit || site.demo || pending.value || availability.value !== 'free') return
    pending.value = true
    message.value = ''
    try {
      receipt.value = await $fetch<GuestBooking>('/api/bookings', {
        method: 'POST',
        body: { ...form, guest_phone: form.guest_phone.trim(), unit_id: unit.id, locale: t('id', 'en') },
        retry: 0,
      })
    } catch (err) {
      const status = (err as { statusCode: number }).statusCode
      if (status === 409) availability.value = 'blocked'
      else
        message.value = t(
          'Periksa tanggal dan data tamu, lalu coba lagi.',
          'Check your dates and guest details before retrying.',
        )
    } finally {
      pending.value = false
    }
  }

  return {
    form,
    pending,
    message,
    receipt,
    quote,
    book,
    availability,
    availabilityMessage,
    retryDates: () => dateRevision.value++,
  }
}
