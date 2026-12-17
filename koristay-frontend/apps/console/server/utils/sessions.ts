import { createCipheriv, createDecipheriv, createHash, randomBytes } from 'node:crypto'

interface StoredSession {
  expires: number
  sealed: string
}

// The cookie is the only key. Storage keeps a hash of it and an encrypted token, so a copied disk opens nothing.
const derive = (purpose: string, id: string) => createHash('sha256').update(purpose + ':' + id)
const storage = () => useStorage<StoredSession>('sessions')

export async function createSession(token: string, expires: number) {
  const id = randomBytes(32).toString('hex')
  const iv = randomBytes(12)
  const cipher = createCipheriv('aes-256-gcm', derive('token', id).digest(), iv)
  const data = Buffer.concat([cipher.update(token, 'utf8'), cipher.final()])
  const sealed = Buffer.concat([iv, cipher.getAuthTag(), data]).toString('base64')
  await storage().setItem(derive('name', id).digest('hex'), { expires, sealed })
  return id
}

export async function readSession(id: string | undefined) {
  if (!id || !/^[a-f0-9]{64}$/.test(id)) return null
  const session = await storage().getItem(derive('name', id).digest('hex'))
  if (!session) return null
  try {
    const sealed = Buffer.from(session.sealed, 'base64')
    const decipher = createDecipheriv(
      'aes-256-gcm',
      derive('token', id).digest(),
      sealed.subarray(0, 12),
    )
    decipher.setAuthTag(sealed.subarray(12, 28))
    const token = Buffer.concat([decipher.update(sealed.subarray(28)), decipher.final()]).toString(
      'utf8',
    )
    return { token, expires: session.expires }
  } catch {
    return null
  }
}

export function dropSession(id: string) {
  return storage().removeItem(derive('name', id).digest('hex'))
}

export async function sweepSessions() {
  for (const name of await storage().getKeys()) {
    const session = await storage().getItem(name)
    if (!session || session.expires <= Date.now()) await storage().removeItem(name)
  }
}
