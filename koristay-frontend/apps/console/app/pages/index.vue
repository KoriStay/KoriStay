<script setup lang="ts">
import { ArrowRight, Eye, EyeOff, Mail, LockKeyhole } from '@lucide/vue'
const reveal = ref(false)
const workspace = ref('')
const inviteDialog = ref<HTMLDialogElement>()
function expired() {
  account.value = undefined
  mode.value = 'login'
  reset()
  warning.value = 'Sesi berakhir. Silakan masuk kembali.'
}
definePageMeta({ alias: ['/invitations/accept', '/admin'] })
type Account = {
  user: { id: string; name: string; email_verified: boolean; is_super_admin: boolean }
  workspaces: { name: string; slug: string }[]
}
const account = ref<Account>()
const loading = ref(true)
const busy = ref(false)
const mode = ref<'login' | 'register' | 'forgot-password' | 'reset-password'>('login')
const label = computed(
  () =>
    ({
      login: 'Masuk',
      register: 'Daftar dengan undangan',
      'forgot-password': 'Kirim kode pemulihan',
      'reset-password': 'Simpan kata sandi',
    })[mode.value],
)
const form = reactive({ email: '', name: '', password: '', password_confirmation: '', token: '' })
const invitation = ref('')
const note = ref('')
const warning = ref('')
function changeMode(next: typeof mode.value) {
  reset()
  mode.value = next
}
function reset() {
  reveal.value = false
  warning.value = ''
  note.value = ''
  form.password = ''
  form.password_confirmation = ''
  form.token = ''
}
watch(account, (current) => {
  workspace.value = current?.user.is_super_admin ? '' : (current?.workspaces[0]?.slug ?? '')
  if (current?.user.email_verified && invitation.value) nextTick(() => inviteDialog.value?.showModal())
})
onMounted(async () => {
  invitation.value = new URLSearchParams(location.hash.slice(1)).get('token') || ''
  if (invitation.value) history.replaceState(null, '', location.pathname)
  try {
    account.value = await $fetch<Account>('/api/auth/me', { retry: 0 })
  } catch (err) {
    if ((err as { statusCode: number }).statusCode !== 401)
      warning.value = 'Layanan belum terhubung. Periksa koneksi API.'
  } finally {
    loading.value = false
  }
})
async function send(action: string, body: Record<string, unknown>) {
  if (busy.value) return
  busy.value = true
  warning.value = ''
  note.value = ''
  try {
    const result = await $fetch('/api/auth/' + action, { method: 'POST', body, retry: 0 })
    if (action === 'login') account.value = result as Account
    if (action === 'logout') {
      account.value = undefined
      invitation.value = ''
      mode.value = 'login'
    }
    if (action === 'invitations/accept') {
      inviteDialog.value?.close()
      invitation.value = ''
      account.value = await $fetch<Account>('/api/auth/me')
    }
    reset()
    if (action === 'register' || action === 'email/verification-notification') {
      mode.value = 'login'
      note.value = 'Periksa email untuk verifikasi. Setelah itu masuk kembali.'
    }
    if (action === 'forgot-password') {
      mode.value = 'reset-password'
      note.value = 'Jika alamat terdaftar, kode akan dikirim melalui email.'
    }
    if (action === 'reset-password') {
      mode.value = 'login'
      note.value = 'Kata sandi diperbarui. Silakan masuk.'
    }
  } catch (err) {
    if (action === 'logout') {
      account.value = undefined
      invitation.value = ''
      reset()
    }
    const status = (err as { statusCode: number }).statusCode
    warning.value =
      status === 429
        ? 'Terlalu banyak percobaan. Coba lagi sebentar.'
        : status === 502
          ? 'Layanan Laravel belum terhubung.'
          : action === 'login'
            ? 'Periksa email dan kata sandi Anda.'
            : 'Permintaan gagal. Periksa kembali data dan kode Anda.'
  } finally {
    busy.value = false
  }
}
function submit() {
  const { name, email, password, password_confirmation, token } = form
  const payload = {
    login: { email, password, device_name: 'KoriStay Web' },
    register: { name, email, password, password_confirmation, token: invitation.value },
    'forgot-password': { email },
    'reset-password': { email, password, password_confirmation, token },
  }
  return send(mode.value, payload[mode.value])
}
</script>

<template>
  <main v-if="!account" class="login-page">
    <section>
      <div class="wordmark"><KoriBrand /></div>
      <div v-if="loading" role="status">Membuka workspace…</div>
      <form v-else @submit.prevent="submit">
        <h1>{{ mode === 'login' ? 'Selamat datang kembali' : label }}</h1>
        <p>
          {{
            mode === 'login'
              ? 'Masuk ke workspace KoriStay Anda.'
              : 'Gunakan email yang terdaftar atau diundang.'
          }}
        </p>
        <label v-if="mode === 'register'"
          >Nama lengkap<input v-model="form.name" required autocomplete="name"
        /></label>
        <label
          >Email<span class="field"
            ><Mail :size="18" /><input
              v-model="form.email"
              type="email"
              required
              autocomplete="email"
              placeholder="nama@villa.com" /></span
        ></label>
        <label v-if="mode === 'register'"
          >Kode undangan<input v-model="invitation" required type="password" autocomplete="off"
        /></label>
        <label v-if="mode === 'reset-password'"
          >Kode pemulihan<input v-model="form.token" required autocomplete="one-time-code"
        /></label>
        <div v-if="mode !== 'forgot-password'" class="password">
          <label for="account-password">Kata sandi</label
          ><span class="field"
            ><LockKeyhole :size="18" /><input
              id="account-password"
              v-model="form.password"
              required
              :type="reveal ? 'text' : 'password'"
              :minlength="mode === 'login' ? 8 : 12"
              :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
              :placeholder="mode === 'login' ? 'Kata sandi Anda' : 'Minimal 12 karakter'" /><button
              type="button"
              :aria-label="reveal ? 'Sembunyikan sandi' : 'Tampilkan sandi'"
              @click="reveal = !reveal"
            >
              <EyeOff v-if="reveal" :size="18" /><Eye v-else :size="18" /></button
          ></span>
        </div>
        <label v-if="['register', 'reset-password'].includes(mode)"
          >Konfirmasi kata sandi<input
            v-model="form.password_confirmation"
            type="password"
            autocomplete="new-password"
            required
        /></label>
        <p v-if="warning" role="alert">{{ warning }}</p>
        <p v-if="note" role="status">{{ note }}</p>
        <UButton type="submit" size="xl" block :loading="busy"
          >{{ label }}<ArrowRight :size="17"
        /></UButton>
        <div class="options">
          <template v-if="mode === 'login'">
            <button type="button" @click="changeMode('forgot-password')">Lupa kata sandi?</button>
            <button type="button" @click="changeMode('register')">Punya undangan?</button>
          </template>
          <button v-else type="button" @click="changeMode('login')">Kembali ke halaman masuk</button>
        </div>
      </form>
      <small>© {{ new Date().getFullYear() }} KoriStay</small>
    </section>
    <aside>
      <img src="/images/terrace.webp" alt="" width="1820" height="1180" /><strong
        >Satu pintu,<br />banyak villa.</strong
      >
    </aside>
  </main>

  <div v-else>
    <WorkspacePanel
      v-if="account.user.email_verified && (account.user.is_super_admin || account.workspaces.length)"
      :key="workspace"
      :workspace="workspace"
      :spaces="account.workspaces"
      :admin="account.user.is_super_admin"
      :username="account.user.name"
      :user-id="account.user.id"
      @switch="workspace = $event"
      @logout="send('logout', {})"
      @invite="inviteDialog?.showModal()"
      @expired="expired"
    />
    <main v-else class="pending">
      <div class="wordmark"><KoriBrand /></div>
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
    <dialog
      v-if="account.user.email_verified"
      ref="inviteDialog"
      aria-labelledby="invite-title"
      @close="warning = ''"
    >
      <form @submit.prevent="send('invitations/accept', { token: invitation })">
        <h2 id="invite-title">Gabung workspace</h2>
        <label
          >Kode undangan<input v-model="invitation" required type="password" autocomplete="off"
        /></label>
        <p v-if="warning" role="alert">{{ warning }}</p>
        <UButton type="submit" :loading="busy">Terima undangan</UButton>
        <button type="button" :disabled="busy" @click="inviteDialog?.close()">Tutup</button>
      </form>
    </dialog>
  </div>
</template>
<style scoped>
.login-page {
  display: grid;
  grid-template-columns: 48% 52%;
  min-height: 100svh;
  padding: 20px;
}
section {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  justify-content: space-between;
  padding: 5% 10% 3%;
  gap: 45px;
}
aside {
  position: relative;
  display: flex;
  align-items: end;
  padding: 8%;
  background: #163324;
  overflow: hidden;
  border-radius: 24px;
}
aside img,
aside:after {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
}
aside:after {
  content: '';
  background: linear-gradient(transparent 28%, #051e19cb);
}
strong {
  font-size: clamp(40px, 5vw, 82px);
  color: white;
  letter-spacing: -0.05em;
  line-height: 1.08;
  font-weight: 600;
  z-index: 1;
}
section form,
section small {
  align-self: center;
}
form {
  width: 100%;
  max-width: 392px;
  display: grid;
  gap: 17px;
}
h1 {
  font-size: clamp(26px, 2.2vw, 32px);
  font-weight: 600;
  line-height: 1.18;
  letter-spacing: -0.045em;
}
p,
small {
  color: #54635a;
  font-size: 14px;
}
p {
  margin-bottom: 10px;
}
p[role='alert'] {
  color: #9f2828;
}
label {
  display: grid;
  gap: 8px;
  font-size: 14px;
  font-weight: 500;
}
input {
  background: white;
  border: 1px solid #cfd8cf;
  border-radius: 11px;
  padding: 14px;
  font-weight: 400;
  width: 100%;
}
.options,
header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
  flex-wrap: wrap;
}
.options button,
summary {
  font-size: 13px;
  font-weight: 500;
  color: #216a3c;
  cursor: pointer;
}
button[type='submit'] {
  background: #216a3c;
  color: white;
  min-height: 48px;
  border-radius: 12px;
  justify-content: center;
}
@media (max-width: 820px) {
  aside {
    display: none;
  }
  .login-page {
    display: block;
  }
  section {
    padding: 6% 3%;
    min-height: 90svh;
  }
}

.login-page {
  background: white;
}
.wordmark :deep(.ks-brand) {
  color: var(--ks-ink);
}
.wordmark :deep(img) {
  filter: brightness(0) saturate(100%) invert(30%) sepia(22%) saturate(1225%) hue-rotate(102deg);
}
.password {
  display: grid;
  gap: 8px;
  font-size: 14px;
}
.field {
  position: relative;
  display: flex;
  align-items: center;
  color: var(--muted);
}
.field > svg {
  position: absolute;
  left: 15px;
}
.field input {
  padding-inline: 43px;
  color: var(--ks-ink);
}
.field button {
  position: absolute;
  right: 0;
  padding: 14px;
}
.pending {
  max-width: 480px;
  margin: 12vh auto;
  display: grid;
  gap: 20px;
  padding: 28px;
}
dialog {
  margin: auto;
  padding: 30px;
  border-radius: 18px;
  width: min(420px, 92vw);
  color: var(--ks-ink);
}
dialog::backdrop {
  background: #102a2066;
}
h2 {
  font-size: 21px;
  font-weight: 600;
}
@media (max-width: 400px) {
  .options {
    flex-direction: column;
  }
}
</style>
