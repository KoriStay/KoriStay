<script setup lang="ts">
definePageMeta({ alias: ['/invitations/accept', '/admin'] })
const { account, slug, view, invitation, notice, api, enter, signOut } = useConsole()
const loading = ref(true)
const busy = ref(false)
const sent = ref(false)
const gate = computed(() => {
  const user = account.value?.user
  if (!user) return ''
  if (!user.email_verified) return 'verify'
  return user.is_super_admin || account.value!.workspaces.length ? '' : 'invite'
})
onMounted(async () => {
  invitation.value = new URLSearchParams(location.hash.slice(1)).get('token') || ''
  if (invitation.value) history.replaceState(null, '', location.pathname + location.search)
  try {
    enter(await $fetch<Account>('/api/auth/me', { retry: 0 }))
  } catch (err) {
    if ((err as { statusCode: number }).statusCode !== 401)
      notice.value = 'Layanan belum terhubung. Periksa koneksi API.'
  } finally {
    loading.value = false
  }
})
async function resend() {
  busy.value = true
  try {
    await api('auth/email/verification-notification', { method: 'POST', body: {} })
    sent.value = true
  } catch {
    sent.value = false
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AuthScreen v-if="!account" :loading="loading" />
  <main v-else-if="gate" class="min-h-svh grid place-items-center bg-muted p-4">
    <UCard class="w-full max-w-md">
      <template #header>
        <h1 class="text-lg font-semibold text-highlighted">Halo, {{ account.user.name }}</h1>
        <p class="text-sm text-muted">
          {{
            gate === 'verify'
              ? 'Verifikasi email sebelum membuka workspace.'
              : 'Akun Anda belum bergabung dengan workspace. Masukkan kode undangan.'
          }}
        </p>
      </template>
      <div v-if="gate === 'verify'" class="grid gap-3">
        <p v-if="sent" role="status" class="text-sm text-muted">
          Email verifikasi dikirim. Buka tautannya lalu masuk kembali.
        </p>
        <UButton block size="lg" :loading="busy" @click="resend">Kirim ulang verifikasi</UButton>
      </div>
      <InvitationForm v-else />
      <template #footer>
        <UButton color="neutral" variant="ghost" icon="i-lucide-log-out" block @click="signOut"
          >Keluar</UButton
        >
      </template>
    </UCard>
  </main>
  <NuxtLayout v-else name="dashboard">
    <WorkspaceSummary v-if="view === 'summary'" :key="'s:' + slug" />
    <PropertiesModule v-else-if="view === 'properties'" :key="'r:' + slug" />
    <BookingsModule v-else-if="view === 'bookings'" :key="'b:' + slug" />
    <StaffModule v-else-if="view === 'staff'" :key="'t:' + slug" />
    <InvitationsModule v-else-if="view === 'staff/invitations'" :key="'i:' + slug" />
    <RolesModule v-else-if="view === 'roles'" :key="'o:' + slug" />
    <UnitsModule v-else-if="view === 'units'" :key="'u:' + slug" />
    <ActivityModule v-else-if="view === 'activity-logs'" :key="'a:' + slug" />
    <TenantsModule v-else-if="view === 'tenants'" key="tenants" />
  </NuxtLayout>
</template>
