import type { Account, AuthAction } from '../types/auth'

export const authApi = {
  me: (signal?: AbortSignal) => $fetch<Account>('/api/auth/me', { retry: 0, signal }),
  send: <T = unknown>(action: AuthAction, body: Record<string, unknown>) =>
    $fetch<T>('/api/auth/' + action, {
      method: 'POST',
      body,
      retry: 0,
      ...(action === 'logout' && { timeout: 15000 }),
    }),
}
