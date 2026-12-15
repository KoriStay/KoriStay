<script setup lang="ts">
const emit = defineEmits<{ done: [] }>()
const { invitation, api, refresh } = useConsole()
const busy = ref(false)
const issue = ref('')
async function accept() {
  busy.value = true
  issue.value = ''
  try {
    await api('auth/invitations/accept', { method: 'POST', body: { token: invitation.value } })
    invitation.value = ''
    await refresh()
    emit('done')
  } catch (err) {
    issue.value =
      (err as { statusCode?: number }).statusCode === 429
        ? 'Terlalu banyak percobaan. Coba lagi sebentar.'
        : 'Undangan tidak dapat diterima. Periksa kode dan email akun Anda.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form class="grid gap-4" @submit.prevent="accept">
    <UFormField label="Kode undangan" :error="issue || undefined">
      <UInput
        v-model="invitation"
        type="password"
        autocomplete="off"
        required
        class="w-full"
        size="lg"
      />
    </UFormField>
    <UButton type="submit" block size="lg" :loading="busy">Terima undangan</UButton>
  </form>
</template>
