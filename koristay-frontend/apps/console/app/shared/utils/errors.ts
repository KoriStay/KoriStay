export function statusCode(error: unknown): number | undefined {
  if (typeof error !== 'object' || error === null) return undefined
  const status = 'statusCode' in error ? error.statusCode : 'status' in error ? error.status : undefined
  return typeof status === 'number' ? status : undefined
}

export function mutationMessage(error: unknown): string {
  return statusCode(error) === 403
    ? 'Perubahan di luar izin Anda.'
    : statusCode(error) === 402
      ? 'Paket workspace ini sudah penuh atau masa berlakunya berakhir.'
      : statusCode(error) === 409
        ? 'Data sudah berubah atau sedang digunakan.'
        : 'Perubahan gagal. Periksa semua isian dan hak akses Anda.'
}
