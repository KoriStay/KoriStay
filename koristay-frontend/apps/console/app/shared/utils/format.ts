export const money = new Intl.NumberFormat('id-ID', {
  style: 'currency',
  currency: 'IDR',
  maximumFractionDigits: 0,
})

export function day(value?: string | null): string {
  return value
    ? new Date(value.length === 10 ? value + 'T00:00:00' : value).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
      })
    : '—'
}

export function clock(value?: string | null): string {
  return value ? new Date(value).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : ''
}

export function formatDate(value?: string): string {
  return value
    ? new Date(value + 'T00:00:00').toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })
    : ''
}

export const statusLabels: Record<string, string> = {
  archived: 'Diarsipkan',
  pending_activation: 'Menunggu aktivasi',
  suspended: 'Ditangguhkan',
  published: 'Tayang',
  hidden: 'Tidak tayang',
  active: 'Aktif',
  inactive: 'Nonaktif',
  draft: 'Draf',
  confirmed: 'Dikonfirmasi',
  pending: 'Menunggu',
  checked_in: 'Check-in',
  completed: 'Selesai',
  cancelled: 'Dibatalkan',
  canceled: 'Dibatalkan',
  expired: 'Kedaluwarsa',
}
