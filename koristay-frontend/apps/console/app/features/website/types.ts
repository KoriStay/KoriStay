import type { WebsiteGroups, PageFields, Localized } from '../../../../../layers/shared/website/content'
import type { WebsiteSection } from '../../../../../layers/shared/website/registry'
import type { VillaTemplate } from '../../../../../layers/shared/templates'
export interface Draft extends Omit<WebsiteGroups, 'property_texts'> {
  schema_version: 1
  template: VillaTemplate
  theme: null
  properties: ({ id: string } & WebsiteGroups['property_texts'])[]
  unit_order: number[]
  pages: (PageFields & { id: string; sections: WebsiteSection[] })[]
}
export interface Media {
  id: string
  alt: Localized
  status: 'ready' | 'processing' | 'failed'
  variants: { width: number; url: string }[] | null
}
export interface Version {
  id: string
  number: number
  published_by: { name: string } | null
  published_at: string
  restored_from: number | null
}
export interface Website {
  revision: number
  draft: Draft
  media: Media[]
  restored_from: number | null
  published: Version | null
  updated_by: { name: string } | null
  updated_at: string | null
  unpublished_changes: number | null
}
export type Action = 'publish' | 'discard' | 'restore'
export type Errors = Record<string, string[]>
