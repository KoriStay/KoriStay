<script setup lang="ts">
import type { AuthFlow } from '../composables/useAuthFlow'
const { marketingUrl } = useRuntimeConfig().public
const props = defineProps<{ flow: AuthFlow }>()
const { account, busy, note, warning, inviteDialog, send } = props.flow
</script>

<template>
  <main v-if="account" class="pending">
    <div class="wordmark">
      <a :href="marketingUrl" aria-label="Beranda KoriStay"><KoriBrand /></a>
    </div>
    <a class="back-home" :href="marketingUrl">← Kembali ke beranda</a>
    <h1>Halo, {{ account.user.name }}</h1>
    <template v-if="!account.user.email_verified">
      <p>Verifikasi email sebelum membuka workspace.</p>
      <UButton :loading="busy" @click="send('email/verification-notification', {})"
        >Kirim ulang verifikasi</UButton
      >
    </template>
    <template v-else>
      <p>Masukkan kode undangan untuk bergabung dengan workspace.</p>
      <UButton @click="inviteDialog?.showModal()">Terima undangan</UButton>
    </template>
    <p v-if="note" role="status">{{ note }}</p>
    <p v-if="warning && !inviteDialog?.open" role="alert">{{ warning }}</p>
    <UButton color="neutral" variant="outline" @click="send('logout', {})">Keluar</UButton>
  </main>
</template>
<style scoped>
.pending {
  max-width: 480px;
  margin: 12vh auto;
  display: grid;
  gap: 20px;
  padding: 28px;
}
.wordmark :deep(.ks-brand) {
  color: var(--ks-ink);
}
.wordmark :deep(img) {
  filter: brightness(0) saturate(100%) invert(30%) sepia(22%) saturate(1225%) hue-rotate(102deg);
}
h1 {
  font-size: 29px;
  font-weight: 600;
}
p {
  color: var(--muted);
  font-size: 14px;
}
p[role='alert'] {
  color: #9f2828;
}
.back-home {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  color: var(--green);
  font-size: 13px;
  font-weight: 500;
}
.back-home:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}
</style>
