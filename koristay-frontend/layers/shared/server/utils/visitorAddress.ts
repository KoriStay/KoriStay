import { isIP } from 'node:net'
import type { H3Event } from 'h3'

const plain = (address = '') => address.trim().replace(/^::ffff:/i, '')

/**
 * Visitor address that Laravel counts its rate limits by.
 * Each proxy appends the address it saw, so only the entries added by our own proxies are reliable.
 * Everything before them can be written by the visitor. A proxy on this machine counts without configuration.
 */
export function visitorAddress(event: H3Event) {
  const peer = plain(getRequestIP(event))
  const local = peer === '127.0.0.1' || peer === '::1'
  const hops = Number(useRuntimeConfig(event).proxyHops || (local ? 1 : 0))
  const chain = [...(getHeader(event, 'x-forwarded-for') || '').split(',').map(plain), peer]
  const address = chain.at(-1 - hops) || ''
  return isIP(address) ? address : peer
}
