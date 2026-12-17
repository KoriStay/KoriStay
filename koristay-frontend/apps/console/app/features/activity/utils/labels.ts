const eventLabels: Record<string, string> = {
  'staff.removed': 'Staf dikeluarkan dari workspace',
  'block.created': 'Tanggal diblokir',
  'block.updated': 'Blok tanggal diperbarui',
  'block.deleted': 'Tanggal dibuka kembali',
}

export function activityLabel(event: string) {
  return eventLabels[event] ?? event
}
