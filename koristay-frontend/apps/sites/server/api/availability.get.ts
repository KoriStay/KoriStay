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
    const { data } = await $fetch<{ data: { unavailable: { start_date: string; end_date: string }[] } }>(
      '/public/units/' + unit + '/availability',
      {
        baseURL: useRuntimeConfig(event).apiBase,
        query: { from, to },
        headers: {
          'X-Tenant': site.tenant,
          'X-Forwarded-For': visitorAddress(event),
          Accept: 'application/json',
        },
        retry: 0,
        timeout: 10000,
        redirect: 'error',
      },
    )
    return {
      unavailable: data.unavailable.map(({ start_date, end_date }) => ({ start_date, end_date })),
    }
  } catch (error) {
    const status = (error as { statusCode?: number }).statusCode
    throw createError({ statusCode: status && [404, 422, 429].includes(status) ? status : 502 })
  }
})
