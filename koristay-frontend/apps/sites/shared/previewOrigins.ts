// Keep the local site usable during a Nitro hot reload with the previous runtime config.
export function previewOrigins(config: { previewOrigin?: string; editorOrigin?: string }) {
  const preview =
    config.previewOrigin ||
    (import.meta.dev ? 'http://preview.localhost:3101' : 'https://preview.koristay.com')
  const editor =
    config.editorOrigin || (import.meta.dev ? 'http://localhost:3102' : 'https://app.koristay.com')
  return { preview: new URL(preview), editor: new URL(editor) }
}
