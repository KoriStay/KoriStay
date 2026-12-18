interface Quote {
  total_price: number
  currency_code: string
  nights: unknown[]
  min_nights: number
  meets_min_nights: boolean
}

// Laravel prices the stay with the same rules the booking uses. The browser only shows the result.
export default defineEventHandler(async (event) => {
  const site = await resolveWebsite(event)
  setResponseHeader(event, 'Cache-Control', 'private, no-store')
  if (site.demo) throw createError({ statusCode: 403 })
  const { unit, from, to } = getQuery(event)
  const date = /^\d{4}-\d{2}-\d{2}$/
  if (
    typeof unit !== 'string' ||
    !/^[1-9]\d*$/.test(unit) ||
    !Number.isSafeInteger(Number(unit)) ||
    typeof from !== 'string' ||
    typeof to !== 'string' ||
    !date.test(from) ||
    !date.test(to) ||
    from >= to
  )
    throw createError({ statusCode: 400 })

  try {
    const { data } = await $fetch<{ data: Quote }>('/public/units/' + unit + '/quote', {
      baseURL: useRuntimeConfig(event).apiBase,
      query: { check_in: from, check_out: to },
      headers: {
        'X-Tenant': site.tenant,
        'X-Forwarded-For': visitorAddress(event),
        Accept: 'application/json',
      },
      retry: 0,
      timeout: 10000,
      redirect: 'error',
    })
    return {
      total: data.total_price,
      currency: data.currency_code,
      nights: data.nights.length,
      minNights: data.min_nights,
      allowed: data.meets_min_nights,
    }
  } catch (error) {
    const status = (error as { statusCode?: number }).statusCode
    throw createError({ statusCode: status && [404, 422, 429].includes(status) ? status : 502 })
  }
})
