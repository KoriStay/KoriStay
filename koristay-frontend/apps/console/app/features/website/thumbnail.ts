import type { VillaTemplate } from '../../../../../layers/shared/templates'

const files = import.meta.glob<string>('./thumbnails/*.webp', {
  query: '?url',
  import: 'default',
  eager: true,
})

export function thumbnail(id: VillaTemplate) {
  return files['./thumbnails/' + id + '.webp']
}
