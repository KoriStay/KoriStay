import type { ConsoleApi } from '~/shared/api/client'
import { statusCode } from '~/shared/utils/errors'
import { unitsApi } from '../api/units.api'
import type { StayQuote } from '../types/unit'

/** Asks Laravel what a stay costs whenever the unit or dates change. Prices are never worked out in the browser. */
export function useStayQuote(
  api: ConsoleApi,
  stay: () => { unitId?: number; checkIn: string; checkOut: string; enabled: boolean },
  expired: () => void,
) {
  const quote = shallowRef<StayQuote>()
  const state = ref<'idle' | 'loading' | 'ready' | 'error'>('idle')

  watch(
    stay,
    async ({ unitId, checkIn, checkOut, enabled }, _, onCleanup) => {
      quote.value = undefined
      state.value = 'idle'
      if (!enabled || !unitId || !checkIn || checkOut <= checkIn) return
      const controller = new AbortController()
      const { signal } = controller
      onCleanup(() => controller.abort())
      state.value = 'loading'
      try {
        const { data } = await unitsApi(api).quote(unitId, checkIn, checkOut, signal)
        if (signal.aborted) return
        quote.value = data
        state.value = 'ready'
      } catch (error) {
        if (signal.aborted) return
        if (statusCode(error) === 401) expired()
        state.value = 'error'
      }
    },
    { deep: true },
  )

  return { quote, state }
}
