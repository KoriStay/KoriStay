<script setup lang="ts">
import { statusLabels } from '~/shared/utils/format'
defineProps<{ status: string }>()
</script>

<template>
  <span class="pill" :data-status="status">{{ statusLabels[status] || status }}</span>
</template>

<style scoped>
.pill {
  display: inline-flex;
  align-items: center;
  background: #eef1ef;
  color: #52675a;
  border-radius: 22px;
  padding: 5px 10px;
  font-size: 11px;
  font-weight: 500;
  width: fit-content;
}
:is(
  [data-status='active'],
  [data-status='confirmed'],
  [data-status='published'],
  [data-status='completed']
) {
  background: #e7f6ea;
  color: #196340;
}
:is([data-status='pending'], [data-status='pending_activation']) {
  background: #fff3da;
  color: #865611;
}
:is([data-status='cancelled'], [data-status='suspended'], [data-status='expired']) {
  background: #ffefee;
  color: #aa4131;
}
</style>
