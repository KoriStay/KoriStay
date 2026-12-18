const eventLabels: Record<string, string> = {
  'media.deleted': 'Foto dihapus',
  'unit.photos_updated': 'Foto unit diperbarui',
  'website.template_changed': 'Template website diganti',
  'website.published': 'Website diterbitkan',
  'website.draft_discarded': 'Draf website dibuang',
  'website.version_restored': 'Versi website disalin ke draf',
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
  'rate.created': 'Tarif unit ditambahkan',
  'rate.updated': 'Tarif unit diubah',
  'rate.deleted': 'Tarif unit dihapus',
  'bank_account.created': 'Rekening transfer ditambahkan',
  'bank_account.updated': 'Rekening transfer diubah',
  'bank_account.deleted': 'Rekening transfer dihapus',
  'tenant.subdomain_changed': 'Subdomain website diubah',
  'tenant.plan_changed': 'Paket workspace diubah',
}

export function activityLabel(event: string) {
  return eventLabels[event] ?? event
}
