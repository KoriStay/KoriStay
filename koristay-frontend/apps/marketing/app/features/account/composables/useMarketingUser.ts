export function useMarketingUser() {
  return useState<string | null>('marketing-user', () => null)
}

export function useMarketingSession() {
  const name = useMarketingUser()
  const { consoleUrl } = useRuntimeConfig().public
  let request: AbortController | undefined

  async function refresh() {
    if (document.hidden) return
    request?.abort()
    const controller = new AbortController()
    request = controller
    const result = await $fetch<{ name: string | null }>(
      new URL('/api/marketing-user', consoleUrl).href,
      {
        credentials: 'include',
        cache: 'no-store',
        signal: controller.signal,
        retry: 0,
        timeout: 5000,
      },
    ).catch(() => null)
    if (request === controller) name.value = result?.name ?? null
  }

  function restore(event: PageTransitionEvent) {
    if (event.persisted) void refresh()
  }

  onMounted(() => {
    void refresh()
    document.addEventListener('visibilitychange', refresh)
    window.addEventListener('pageshow', restore)
  })
  onUnmounted(() => {
    request?.abort()
    document.removeEventListener('visibilitychange', refresh)
    window.removeEventListener('pageshow', restore)
  })
  return name
}
