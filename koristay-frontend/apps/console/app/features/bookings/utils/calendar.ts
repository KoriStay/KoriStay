export function workspaceDate(timezone: string) {
  return new Intl.DateTimeFormat('sv-SE', { timeZone: timezone }).format(new Date())
}

export function isoDate(date: Date) {
  return date.toISOString().slice(0, 10)
}

export function monthStart(date: string, offset = 0) {
  const first = new Date(date.slice(0, 7) + '-01')
  first.setUTCMonth(first.getUTCMonth() + offset)
  return isoDate(first)
}
