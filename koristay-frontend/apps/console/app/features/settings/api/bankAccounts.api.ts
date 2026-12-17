import type { ConsoleApi } from '~/shared/api/client'
import type { ApiResponse } from '~/shared/types/api'
import type { BankAccount, BankAccountInput } from '../types/settings'

export function bankAccountsApi(api: ConsoleApi) {
  const path = 'erp/bank-accounts'
  return {
    list: (signal: AbortSignal) => api.request<ApiResponse<BankAccount[]>>(path, { signal }),
    create: (body: BankAccountInput, signal: AbortSignal) =>
      api.request(path, { method: 'POST', body: { ...body }, signal }),
    update: (id: string, body: BankAccountInput, signal: AbortSignal) =>
      api.request(path + '/' + id, { method: 'PATCH', body: { ...body }, signal }),
    remove: (id: string, signal: AbortSignal) =>
      api.request(path + '/' + id, { method: 'DELETE', body: {}, signal }),
  }
}
