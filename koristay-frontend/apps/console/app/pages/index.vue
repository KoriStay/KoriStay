<script setup lang="ts">
definePageMeta({ alias: ['/invitations/accept', '/admin'] })
type Account = {
  user: { name: string; email_verified: boolean; is_super_admin: boolean }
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
  warning.value = ''
  note.value = ''
  form.password = ''
  form.password_confirmation = ''
  form.token = ''
}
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
    if (action === 'logout') account.value = undefined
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
        <h1>{{ mode === 'login' ? 'Selamat datang' : label }}</h1>
        <p>
          {{
            mode === 'login'
              ? 'Masuk untuk mengelola villa Anda.'
              : 'Gunakan email yang terdaftar atau diundang.'
          }}
        </p>
        <label v-if="mode === 'register'"
          >Nama lengkap<input v-model="form.name" required autocomplete="name"
        /></label>
        <label
          >Email<input
            v-model="form.email"
            type="email"
            required
            autocomplete="email"
            placeholder="nama@villa.com"
        /></label>
        <label v-if="mode === 'register'"
          >Kode undangan<input v-model="invitation" required type="password" autocomplete="off"
        /></label>
        <label v-if="mode === 'reset-password'"
          >Kode pemulihan<input v-model="form.token" required autocomplete="one-time-code"
        /></label>
        <label v-if="mode !== 'forgot-password'"
          >Kata sandi<input
            v-model="form.password"
            required
            type="password"
            :minlength="mode === 'login' ? 8 : 12"
            :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
            :placeholder="mode === 'login' ? 'Kata sandi Anda' : 'Minimal 12 karakter'"
        /></label>
        <label v-if="['register', 'reset-password'].includes(mode)"
          >Konfirmasi kata sandi<input
            v-model="form.password_confirmation"
            type="password"
            autocomplete="new-password"
            required
        /></label>
        <p v-if="warning" role="alert">{{ warning }}</p>
        <p v-if="note" role="status">{{ note }}</p>
        <UButton type="submit" size="xl" block :loading="busy">{{ label }}</UButton>
        <div class="options">
          <template v-if="mode === 'login'">
            <button type="button" @click="changeMode('forgot-password')">Lupa kata sandi?</button>
            <button type="button" @click="changeMode('register')">Punya undangan?</button>
          </template>
          <button v-else type="button" @click="changeMode('login')">Kembali ke halaman masuk</button>
        </div>
      </form>
      <small>© KoriStay</small>
    </section>
    <aside>
      <img src="/images/coast.webp" alt="" width="1820" height="1180" /><strong
        >Satu pintu,<br />banyak villa.</strong
      >
    </aside>
  </main>
  <main v-else class="desk">
    <header>
      <KoriBrand /><UButton color="neutral" variant="solid" :loading="busy" @click="send('logout', {})"
        >Keluar</UButton
      >
    </header>
    <h1>Halo, {{ account.user.name }}</h1>
    <p v-if="note" role="status">{{ note }}</p>
    <p v-if="warning" role="alert">{{ warning }}</p>
    <div v-if="!account.user.email_verified">
      <p>Verifikasi email sebelum membuka workspace.</p>
      <UButton :loading="busy" @click="send('email/verification-notification', {})"
        >Kirim ulang verifikasi</UButton
      >
    </div>
    <template v-else>
      <details :open="!!invitation || (!account.workspaces.length && !account.user.is_super_admin)">
        <summary>Terima undangan</summary>
        <form @submit.prevent="send('invitations/accept', { token: invitation })">
          <label
            >Kode undangan<input v-model="invitation" required type="password" autocomplete="off"
          /></label>
          <UButton type="submit" :loading="busy">Terima undangan</UButton>
        </form>
      </details>
      <WorkspacePanel :spaces="account.workspaces" :admin="account.user.is_super_admin" />
    </template>
  </main>
</template>

<style scoped>
.wordmark,
header {
  background: #101714;
  padding: 22px 28px;
  border-radius: 16px;
}
.wordmark {
  width: 100%;
  display: flex;
  align-items: center;
}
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
  padding: 0 12% 20px 0;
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
  max-width: 435px;
  display: grid;
  gap: 17px;
}
h1 {
  font-size: clamp(26px, 2.6vw, 42px);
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
.desk {
  max-width: 1190px;
  margin: auto;
  padding: 28px 5vw;
}
header {
  margin-bottom: 48px;
}
details {
  margin: 20px 0;
}
summary {
  margin-bottom: 14px;
}
@media (max-width: 820px) {
  aside {
    display: none;
  }
  .login-page {
    display: block;
  }
  section {
    padding: 0 1%;
    min-height: 90svh;
  }
}
</style>
