<script setup lang="ts">
import { formatDate } from '~/shared/utils/format'
import type { StayNight } from '../types/unit'

const props = defineProps<{ nights: StayNight[]; total: number; currency?: string; label?: string }>()
const price = computed(
  () =>
    new Intl.NumberFormat('id-ID', {
      style: 'currency',
      currency: props.currency ?? 'IDR',
      maximumFractionDigits: 0,
    }),
)
</script>

<template>
  <details class="stay-price">
    <summary>
      {{ label ?? 'Total' }} <strong>{{ price.format(total) }}</strong> · {{ nights.length }} malam
    </summary>
    <ul aria-label="Harga per malam">
      <li v-for="night in nights" :key="night.date">
        <span>{{ formatDate(night.date) }}</span><span>{{ price.format(night.price) }}</span>
      </li>
    </ul>
  </details>
</template>

<style scoped>
.stay-price {
  font-size: 13px;
  summary {
    cursor: pointer;
  }
  ul {
    display: grid;
    gap: 4px;
    margin-top: 8px;
  }
  li {
    display: flex;
    justify-content: space-between;
    gap: 12px;
  }
}
</style>
