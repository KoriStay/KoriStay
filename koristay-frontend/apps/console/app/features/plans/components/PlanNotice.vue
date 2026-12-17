<script setup lang="ts">
import { CircleAlert, Clock3 } from '@lucide/vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import { day } from '~/shared/utils/format'
import { usePlan } from '../composables/usePlan'
import { daysLeft } from '../utils/plan'

const context = useWorkspaceContext()
const { plan, contact } = usePlan()
const remaining = computed(() =>
  plan.value?.ends_on && !plan.value.ended
    ? daysLeft(plan.value.ends_on, context.access.value!.timezone)
    : undefined,
)
// Only the owner can arrange more time, so staff hear about it once something really closes.
const soon = computed(() => context.full() && remaining.value !== undefined && remaining.value <= 7)
const subject = computed(() => (plan.value?.is_trial ? 'Masa coba gratis' : 'Paket'))
</script>

<template>
  <div v-if="plan?.ended" class="plan-notice ended" role="status">
    <CircleAlert :size="20" aria-hidden="true" />
    <div>
      <strong>{{ subject }} berakhir {{ day(plan.ends_on) }}</strong>
      <p>
        Website villa tidak menerima pemesanan dan data baru tidak dapat ditambahkan. Reservasi yang
        sudah ada tetap dapat dikerjakan. Hubungi {{ contact }} untuk melanjutkan.
      </p>
    </div>
  </div>
  <div v-else-if="soon" class="plan-notice" role="status">
    <Clock3 :size="20" aria-hidden="true" />
    <div>
      <strong
        >{{ subject }} berakhir
        {{
          remaining === 0 ? 'hari ini' : remaining === 1 ? 'besok' : 'dalam ' + remaining + ' hari'
        }}</strong
      >
      <p>
        Setelah {{ day(plan!.ends_on) }}, website villa berhenti menerima pemesanan. Data Anda tetap
        tersimpan. Hubungi {{ contact }} untuk melanjutkan.
      </p>
    </div>
  </div>
</template>

<style scoped>
.plan-notice {
  display: flex;
  align-items: start;
  gap: calc(1.5 * var(--ks-space));
  padding: calc(2 * var(--ks-space));
  margin-bottom: calc(2 * var(--ks-space));
  border-radius: 14px;
  background: #fff4db;
  color: #794710;
  font-size: 13px;
}
.ended {
  background: #fdeceb;
  color: #8a2626;
}
svg {
  flex: none;
}
strong {
  font-size: 14px;
  font-weight: 600;
}
p {
  margin-top: 4px;
}
</style>
