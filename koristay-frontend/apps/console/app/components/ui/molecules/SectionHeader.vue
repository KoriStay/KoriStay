<script setup lang="ts">
defineProps<{ title: string; total?: number; hint: string }>()
</script>

<template>
  <div class="bar">
    <div>
      <h1>
        {{ title }} <span v-if="total != null">{{ total }}</span>
      </h1>
      <p>{{ hint }}</p>
    </div>
    <slot />
  </div>
</template>

<style scoped>
.bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  margin: 0 0 24px;
}
h1 {
  font-size: clamp(24px, 2.2vw, 34px);
  line-height: 1.25;
  font-weight: 600;
  letter-spacing: -0.045em;
  overflow-wrap: anywhere;
}
span {
  font-size: 14px;
  background: var(--soft);
  color: var(--accent);
  padding: 4px 10px;
  border-radius: 10px;
  letter-spacing: 0;
}
p {
  color: var(--sub);
  font-size: 13px;
  margin-top: 6px;
}
.bar :deep(button) {
  background: var(--accent);
  color: white;
  border-radius: 10px;
  padding: 11px 17px;
  font-size: 13px;
}
</style>
