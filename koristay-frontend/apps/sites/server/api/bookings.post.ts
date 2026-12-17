export default defineEventHandler(async (event) => {
  const site = resolveWebsite(event)
  if (
    site.demo ||
    getHeader(event, 'origin') !== site.origin ||
    !getHeader(event, 'content-type')?.startsWith('application/json')
  ) {
    throw createError({ statusCode: 403 })
  }
  const { unit_id, check_in, check_out, guest_name, guest_email, guest_phone, guests, locale } =
    await readBody(event)
  return $fetch<{ data: { booking_code: string; total_price: number } }>('/public/bookings', {
    baseURL: useRuntimeConfig(event).apiBase,
    method: 'POST',
    retry: 0,
    headers: {
      'X-Tenant': site.tenant,
      'X-Forwarded-For': visitorAddress(event),
      Accept: 'application/json',
    },
    body: { unit_id, check_in, check_out, guest_name, guest_email, guest_phone, guests, locale },
  })
    .then(({ data }) => ({ code: data.booking_code, total: data.total_price }))
    .catch((error) => {
      throw createError({
        statusCode: [409, 422, 429].includes(error.statusCode) ? error.statusCode : 502,
        statusMessage: 'Booking unavailable',
      })
    })
})
