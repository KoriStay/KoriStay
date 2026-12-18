import type { Localized } from '../../../../../layers/shared/website/content'
export interface Media {
  id: string
  property_id: string | null
  is_public: boolean
  width: number | null
  height: number | null
  bytes: number | null
  created_at: string
  alt: Localized
  status: 'ready' | 'processing' | 'failed'
  variants: { width: number; url: string }[] | null
}
