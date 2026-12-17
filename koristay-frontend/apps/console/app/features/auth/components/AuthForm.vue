<script setup lang="ts">
import { ArrowRight, Eye, EyeOff, Mail, LockKeyhole } from '@lucide/vue'
import type { AuthFlow } from '../composables/useAuthFlow'
const { marketingUrl } = useRuntimeConfig().public
const props = defineProps<{ flow: AuthFlow }>()
const {
  logoutPending,
  retryLogout,
  reveal,
  loading,
  mode,
  label,
  form,
  invitation,
  warning,
  note,
  busy,
  changeMode,
  submit,
} = props.flow
</script>

<template>
  <main class="login-page">
    <section>
      <div class="login-nav">
        <div class="wordmark">
          <a :href="marketingUrl" aria-label="Beranda KoriStay"><KoriBrand /></a>
        </div>
        <a class="back-home" :href="marketingUrl">← Kembali ke beranda</a>
      </div>
      <div v-if="loading" role="status">Membuka workspace…</div>
      <form v-else-if="logoutPending" @submit.prevent="retryLogout">
        <h1>{{ busy ? 'Sedang keluar…' : 'Belum berhasil keluar' }}</h1>
        <p v-if="!busy" role="alert">
          Sesi mungkin masih aktif. Periksa koneksi dan coba lagi sebelum meninggalkan perangkat ini.
        </p>
        <UButton type="submit" :loading="busy">Coba keluar lagi</UButton>
      </form>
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
        <label v-if="mode === 'login'" class="remember"
          ><input v-model="form.remember" type="checkbox" /><span
            >Ingat saya selama 30 hari<small>Jangan dicentang di perangkat bersama.</small></span
          ></label
        >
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
.remember {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  cursor: pointer;
}
.remember input {
  flex: none;
  width: 18px;
  height: 18px;
  margin-top: 2px;
  padding: 0;
  accent-color: var(--green);
}
.remember small {
  display: block;
  font-size: 13px;
  font-weight: 400;
}
dialog::backdrop {
  background: #102a2066;
}
@media (max-width: 400px) {
  .options {
    flex-direction: column;
  }
}
.back-home {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  color: var(--green);
  font-size: 13px;
  font-weight: 500;
}
.login-nav {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  width: 100%;
}
.back-home:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}
</style>
