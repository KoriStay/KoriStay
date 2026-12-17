const eventLabels: Record<string, string> = {
  'staff.removed': 'Staf dikeluarkan dari workspace',
  'booking.updated': 'Reservasi diperbarui',
  'payment.recorded': 'Pembayaran dicatat',
  'payment.refunded': 'Pengembalian dana dicatat',
  'proof.submitted': 'Bukti transfer diunggah',
  'proof.accepted': 'Bukti transfer diterima',
  'proof.rejected': 'Bukti transfer ditolak',
  'block.created': 'Tanggal diblokir',
  'block.updated': 'Blok tanggal diperbarui',
  'block.deleted': 'Tanggal dibuka kembali',
}

export function activityLabel(event: string) {
  return eventLabels[event] ?? event
}
