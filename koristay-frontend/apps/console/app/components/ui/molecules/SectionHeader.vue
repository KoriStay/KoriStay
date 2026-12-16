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
h1 {
  display: flex;
  align-items: center;
  gap: calc(1.5 * var(--ks-space));
}
span {
  font-size: 14px;
  background: var(--soft);
  color: var(--accent);
  padding: 4px 10px;
  border-radius: var(--ks-pill);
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
@media (max-width: 600px) {
  .bar {
    margin-bottom: calc(2 * var(--ks-space));
  }
  .bar :deep(button) {
    flex: 1 0 100%;
    justify-content: center;
    min-height: 44px;
  }
}
</style>
