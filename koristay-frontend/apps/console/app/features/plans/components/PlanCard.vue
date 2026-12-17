<script setup lang="ts">
import { PackageCheck } from '@lucide/vue'
import { usePlan } from '../composables/usePlan'
import { planLabels, planPeriod, planResources } from '../utils/plan'

const { plan, contact } = usePlan()
const rows = computed(() =>
  planResources.map(({ key, label }) => {
    const used = plan.value!.usage[key]
    const limit = plan.value!.limits[key]
    return {
      key,
      label: label[0]!.toUpperCase() + label.slice(1),
      used,
      limit,
      text:
        used === null
          ? limit === null
            ? 'Tanpa batas'
            : 'Maksimal ' + limit
          : limit === null
            ? used + ' · tanpa batas'
            : used + ' dari ' + limit,
      full: used !== null && limit !== null && used >= limit,
    }
  }),
)
</script>

<template>
  <section v-if="plan" class="plan-card" aria-labelledby="plan-card-title">
    <h2 id="plan-card-title"><PackageCheck :size="20" /> Paket {{ planLabels[plan.name] }}</h2>
    <p :class="{ ended: plan.ended }">{{ planPeriod(plan) }}</p>
    <dl>
      <div v-for="row in rows" :key="row.key">
        <dt>{{ row.label }}</dt>
        <dd>{{ row.text }}</dd>
        <span v-if="row.used !== null && row.limit !== null" class="track" aria-hidden="true">
          <i
            :class="{ full: row.full }"
            :style="{ width: Math.min(100, (row.used / row.limit) * 100) + '%' }"
          />
        </span>
      </div>
    </dl>
    <p>Undangan staf yang masih terbuka ikut dihitung. Hubungi {{ contact }} untuk mengganti paket.</p>
  </section>
</template>

<style scoped>
.plan-card,
dl {
  display: grid;
  gap: calc(2 * var(--ks-space));
}
h2 {
  display: flex;
  align-items: center;
  gap: var(--ks-space);
  color: var(--accent);
  font-size: 17px;
  font-weight: 600;
}
p,
dt {
  color: var(--sub);
  font-size: 13px;
}
.ended {
  color: var(--ui-error);
}
dl > div {
  display: grid;
  grid-template-columns: 1fr auto;
  gap: 6px;
}
dd {
  margin: 0;
  font-size: 13px;
  font-weight: 500;
  font-variant-numeric: tabular-nums;
}
.track {
  grid-column: 1/-1;
  height: 6px;
  border-radius: 6px;
  background: var(--soft);
  overflow: hidden;
}
.track i {
  display: block;
  height: 100%;
  border-radius: inherit;
  background: var(--accent);
}
.track .full {
  background: #c77d1e;
}
</style>
