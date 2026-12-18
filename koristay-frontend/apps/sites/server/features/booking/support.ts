import type { H3Event } from 'h3'
import type { GuestBooking } from '../../../shared/types/booking'

export interface PublicBooking {
  booking_code: string
  status: string
  check_in: string
  check_out: string
  total_price: number
  currency_code: string
  expires_at: string | null
  timezone: string
  bank_accounts: { bank_name: string; account_number: string; account_holder: string }[]
  transfer_proof?: {
    status: 'submitted' | 'accepted' | 'rejected'
    reject_reason: string | null
    reject_message: string | null
  } | null
}

/** What a guest's browser may see of their booking. Contact details stay on the server. */
export function guestBooking(data: PublicBooking): GuestBooking {
  return {
    code: data.booking_code,
    status: data.status,
    checkIn: data.check_in,
    checkOut: data.check_out,
    total: data.total_price,
    currency: data.currency_code,
    expiresAt: data.expires_at,
    timezone: data.timezone,
    accounts: data.bank_accounts.map((account) => ({
      bank: account.bank_name,
      number: account.account_number,
      holder: account.account_holder,
    })),
    proof: data.transfer_proof
      ? {
          status: data.transfer_proof.status,
          reason: data.transfer_proof.reject_reason,
          message: data.transfer_proof.reject_message,
        }
      : null,
  }
}

const maxFile = 5 * 1024 * 1024

export async function bookingSupport(event: H3Event, upload: boolean) {
  const config = useRuntimeConfig(event)
  const site = await resolveWebsite(event)
  if (String(config.public.manualPayments) !== 'true' || site.demo)
    throw createError({ statusCode: 404 })
  if (getHeader(event, 'origin') !== site.origin) throw createError({ statusCode: 403 })
  setResponseHeader(event, 'Cache-Control', 'private, no-store')

  const contentType = getHeader(event, 'content-type') || ''
  const length = Number(getHeader(event, 'content-length'))
  const limit = upload ? maxFile + 16384 : 4096
  if (!Number.isSafeInteger(length) || length < 1 || length > limit)
    throw createError({ statusCode: 413 })

  let credentials
  let body: Record<string, string> | FormData
  if (upload) {
    if (!contentType.startsWith('multipart/form-data;')) throw createError({ statusCode: 415 })
    const parts = await readMultipartFormData(event)
    const file = parts?.find((part) => part.name === 'file' && part.filename)
    if (!file || file.data.length < 1 || file.data.length > maxFile)
      throw createError({ statusCode: 422 })
    credentials = {
      booking_code: parts?.find((part) => part.name === 'booking_code')?.data.toString(),
      guest_email: parts?.find((part) => part.name === 'guest_email')?.data.toString(),
    }
    body = new FormData()
    body.set('file', new Blob([new Uint8Array(file.data)], { type: file.type }), file.filename)
  } else {
    if (!contentType.startsWith('application/json')) throw createError({ statusCode: 415 })
    credentials = (await readBody(event)) as { booking_code?: unknown; guest_email?: unknown }
    body = {}
  }

  const code = credentials?.booking_code
  const email = credentials?.guest_email
  if (
    typeof code !== 'string' ||
    !code.trim() ||
    code.length > 20 ||
    typeof email !== 'string' ||
    !email.trim() ||
    email.length > 255
  )
    throw createError({ statusCode: 422 })
  if (body instanceof FormData) {
    body.set('booking_code', code.trim())
    body.set('guest_email', email.trim())
  } else {
    body = { booking_code: code.trim(), guest_email: email.trim() }
  }

  try {
    const { data } = await $fetch<{ data: PublicBooking }>(
      upload ? '/public/bookings/transfer-proof' : '/public/bookings/lookup',
      {
        baseURL: config.apiBase,
        method: 'POST',
        body,
        headers: {
          'X-Tenant': site.tenant,
          'X-Forwarded-For': visitorAddress(event),
          Accept: 'application/json',
        },
        retry: 0,
        timeout: 20000,
        redirect: 'error',
      },
    )
    return guestBooking(data)
  } catch (error) {
    const status = (error as { statusCode?: number }).statusCode
    throw createError({
      statusCode: status && [404, 409, 413, 422, 429].includes(status) ? status : 502,
    })
  }
}
