<script setup lang="ts">
import { thumbnail } from '../thumbnail'
import { Check } from '@lucide/vue'
import { templateGroups, type VillaTemplate } from '../../../../../../layers/shared/templates'
const selected = defineModel<VillaTemplate>({ required: true })
</script>
<template>
  <div v-for="group in templateGroups" :key="group.id" class="group">
    <h3>{{ group.id }}</h3>
    <div class="tiles">
      <button
        v-for="theme in group.themes"
        :key="theme"
        type="button"
        :aria-pressed="selected === theme"
        @click="selected = theme"
      >
        <img :src="thumbnail(theme)" width="480" height="244" loading="lazy" alt="" />
        <span>{{ theme }}<Check v-if="selected === theme" :size="16" /></span>
      </button>
    </div>
  </div>
</template>
<style scoped>
.group + .group {
  margin-top: 24px;
}
h3 {
  font-weight: 500;
  margin-bottom: 10px;
  font-size: 14px;
}
.tiles {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 12px;
}
button {
  overflow: hidden;
  border-radius: 12px;
  border: 1px solid var(--line);
  text-align: left;
  font-weight: 500;
  font-size: 13px;
}
button:hover,
button[aria-pressed='true'] {
  border-color: var(--accent);
  color: var(--accent);
  background: var(--soft);
}
button[aria-pressed='true'] {
  box-shadow: 0 0 0 1px var(--accent);
}
span {
  display: flex;
  padding: 10px 12px;
  align-items: center;
  justify-content: space-between;
  text-transform: capitalize;
}
img {
  width: 100%;
  height: auto;
}
@container editor (max-width:520px) {
  .tiles {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
