<script setup lang="ts">
import SelectField from '~/components/ui/atoms/SelectField.vue'
import { planLimits } from '../../../../../../layers/shared/plans'
import { exceeded, planLabels, planNames, trialDays } from '../utils/plan'
import type { PlanName, WorkspacePlan } from '../types/plan'

const props = defineProps<{ current: WorkspacePlan; waiting: boolean }>()
const draft = defineModel<{ plan: PlanName; is_trial: boolean; ends_on: string }>({ required: true })
const kind = computed({
  get: () => (draft.value.is_trial ? 'trial' : 'paid'),
  set: (value) => (draft.value.is_trial = value === 'trial'),
})
const over = computed(() => exceeded(props.current.usage, planLimits[draft.value.plan]))
</script>

<template>
  <label
    >Paket<SelectField
      v-model="draft.plan"
      :options="planNames.map((value) => ({ value, label: planLabels[value] }))"
      name="plan"
      required
  /></label>
  <label
    >Status<SelectField
      v-model="kind"
      :options="[
        { value: 'paid', label: 'Berlangganan' },
        { value: 'trial', label: 'Coba gratis' },
      ]"
      name="kind"
      required
  /></label>
  <label
    >Berlaku sampai<input
      v-model="draft.ends_on"
      name="ends_on"
      type="date"
      :required="draft.is_trial && !waiting"
  /></label>
  <p>
    {{
      draft.is_trial && waiting
        ? `Kosongkan agar ${trialDays} hari dihitung sejak owner bergabung.`
        : draft.is_trial
          ? 'Hari terakhir masa coba, menurut zona waktu villa.'
          : 'Hari terakhir paket, menurut zona waktu villa. Kosongkan bila belum ada batas.'
    }}
  </p>
  <p v-if="over.length" class="warn">
    Workspace ini sudah memakai
    {{ over.map((row) => `${row.used} ${row.label} (batas ${row.limit})`).join(', ') }}. Semua data tetap
    ada, tetapi penambahan ditutup sampai jumlahnya turun.
  </p>
</template>
