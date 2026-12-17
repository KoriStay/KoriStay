<script setup lang="ts">
import { usePlan } from '../composables/usePlan'
import type { PlanResource } from '../types/plan'

const props = defineProps<{ resource: PlanResource | 'bookings' }>()
const emit = defineEmits<{ click: [] }>()
const { obstacle, contact } = usePlan()
const reason = computed(() => obstacle(props.resource))
const reasonId = useId()
</script>

<template>
  <div class="plan-button">
    <UButton
      :disabled="!!reason"
      :aria-describedby="reason ? reasonId : undefined"
      @click="emit('click')"
      ><slot
    /></UButton>
    <p v-if="reason" :id="reasonId">{{ reason }} Hubungi {{ contact }}.</p>
  </div>
</template>

<style scoped>
.plan-button {
  display: grid;
  justify-items: end;
  gap: 6px;
  max-width: 340px;
}
p {
  color: var(--sub);
  font-size: 12px;
  text-align: right;
}
@media (max-width: 600px) {
  .plan-button {
    flex: 1 0 100%;
    max-width: none;
    justify-items: stretch;
  }
  p {
    text-align: left;
  }
}
</style>
