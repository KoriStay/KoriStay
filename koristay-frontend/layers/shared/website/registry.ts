import contract from '../../../../contracts/website/sections.json' with { type: 'json' }
import type { SectionContent } from './content'

export const sections = contract.sections
export type SectionKind = keyof SectionContent
export type WebsiteSection = {
  [K in SectionKind]: { id: string; type: K; visible: boolean; content: SectionContent[K] }
}[SectionKind]

export function defaultContent<K extends SectionKind>(kind: K): SectionContent[K] {
  const fields = sections[kind].fields
  return structuredClone(
    Object.fromEntries(Object.entries(fields).map(([key, field]) => [key, field.default])),
  ) as SectionContent[K]
}

export function defaultHome(): WebsiteSection[] {
  return contract.default_home.map(({ id, type, visible }) => {
    if (!Object.hasOwn(sections, type)) throw new Error('Unknown section ' + type)
    return { id, type, visible, content: defaultContent(type as SectionKind) } as WebsiteSection
  })
}
