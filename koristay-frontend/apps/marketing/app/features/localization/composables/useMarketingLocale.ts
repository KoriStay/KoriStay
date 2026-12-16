export function useMarketingLocale() {
  const route = useRoute()
  const en = computed(() => route.path === '/en' || route.path.startsWith('/en/'))
  const lang = computed(() => (en.value ? ('en' as const) : ('id' as const)))
  const t = (indonesian: string, english: string) => (en.value ? english : indonesian)
  return { en, lang, t }
}
