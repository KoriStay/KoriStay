import type { WebsiteTheme } from '../../../../../layers/shared/website/content'

// Only fixed CSS values cross the public API and preview boundary.
export function themeStyle(theme?: WebsiteTheme | null) {
  if (!theme) return
  const style: Record<string, string> = {}
  switch (theme.heading_font) {
    case 'sans':
      style['--display'] = 'var(--ks-font)'
      break
    case 'serif':
      style['--display'] = 'Georgia, serif'
      break
  }
  switch (theme.heading_weight) {
    case 'regular':
      style['--weight'] = '500'
      break
    case 'bold':
      style['--weight'] = '700'
      break
  }
  switch (theme.corners) {
    case 'square':
      style['--corners'] = '0px'
      break
    case 'soft':
      style['--corners'] = '12px'
      break
    case 'round':
      style['--corners'] = '24px'
      break
  }
  switch (theme.photo_shape) {
    case 'plain':
      style['--shape'] = 'var(--corners)'
      break
    case 'arch':
      style['--shape'] = '50% 50% 0 0'
      break
  }
  return style
}
