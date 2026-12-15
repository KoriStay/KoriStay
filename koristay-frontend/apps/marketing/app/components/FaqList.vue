<script setup lang="ts">
import { Plus } from '@lucide/vue'
defineProps<{ questions: { question: string; answer: string }[] }>()
</script>
<template>
  <div class="questions">
    <details v-for="item in questions" :key="item.question">
      <summary>
        {{ item.question }}<span><Plus :size="18" aria-hidden="true" /></span>
      </summary>
      <p>{{ item.answer }}</p>
    </details>
  </div>
</template>
<style scoped>
.questions {
  border-top: 1px solid var(--ks-line);
}
details {
  border-bottom: 1px solid var(--ks-line);
}
summary {
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  list-style: none;
  padding: 20px 0;
  font-weight: 500;
  letter-spacing: -0.02em;
  font-size: clamp(15px, 1.25vw, 19px);
}
summary::-webkit-details-marker {
  display: none;
}
summary span {
  display: grid;
  place-items: center;
  border-radius: 50%;
  width: 32px;
  height: 32px;
  flex: none;
  background: var(--ks-sage);
  color: var(--green);
  transition:
    background var(--ks-motion),
    transform var(--ks-motion);
}
summary:hover span {
  background: var(--ks-lime);
}
details[open] summary {
  color: var(--green);
}
details[open] span {
  background: var(--green);
  color: white;
  transform: rotate(45deg);
}
p {
  color: var(--muted);
  line-height: 1.8;
  max-width: 70ch;
  font-size: var(--ks-body);
  padding: 0 46px 24px 0;
}
@media (max-width: 760px) {
  summary {
    gap: 12px;
    padding: 16px 0;
  }
  p {
    padding-right: 0;
    font-size: 14px;
  }
}
</style>
