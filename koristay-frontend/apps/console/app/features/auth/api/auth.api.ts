import type { Account, AuthAction } from '../types/auth'

export const authApi = {
  me: () => $fetch<Account>('/api/auth/me', { retry: 0 }),
  send: <T = unknown>(action: AuthAction, body: Record<string, unknown>) =>
    $fetch<T>('/api/auth/' + action, { method: 'POST', body, retry: 0 }),
}
