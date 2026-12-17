import { statusCode } from '~/shared/utils/errors'
import { storeToRefs } from 'pinia'
import { useAuthStore } from '../stores/auth.store'
import { authApi } from '../api/auth.api'
import type { Account, AuthAction, AuthMode } from '../types/auth'
import { useWorkspaceStore } from '../../workspace/stores/workspace.store'
import type { DialogHandle } from '~/shared/composables/useResourceDialog'

export function useAuthFlow() {
  const reveal = ref(false)
  const auth = useAuthStore()
  const workspaceStore = useWorkspaceStore()
  const { activeSlug: workspace } = storeToRefs(workspaceStore)
  const { account } = storeToRefs(auth)
  const inviteDialog = ref<DialogHandle>()
  function expired() {
    auth.clear()
    mode.value = 'login'
    reset()
    warning.value = 'Sesi berakhir. Silakan masuk kembali.'
  }
  const loading = ref(true)
  const busy = ref(false)
  const mode = ref<AuthMode>('login')
  const label = computed(
    () =>
      ({
        login: 'Masuk',
        register: 'Daftar dengan undangan',
        'forgot-password': 'Kirim kode pemulihan',
        'reset-password': 'Simpan kata sandi',
      })[mode.value],
  )
  const form = reactive({
    email: '',
    name: '',
    password: '',
    password_confirmation: '',
    token: '',
    remember: false,
  })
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
    form.remember = false
  }
  watch(account, (current) => {
    if (current?.user.email_verified && invitation.value) nextTick(() => inviteDialog.value?.showModal())
  })
  // This flag contains no identity, workspace or credential. Only Nitro can clear the HttpOnly cookie.
  const logoutKey = 'ks.logout.pending'
  const logoutPending = ref(false)
  function pendingOnDevice() {
    try {
      return (
        localStorage.getItem(logoutKey) === '1' || document.cookie.split('; ').includes(logoutKey + '=1')
      )
    } catch {
      return document.cookie.split('; ').includes(logoutKey + '=1')
    }
  }
  function markLogout(pending: boolean) {
    try {
      if (pending) localStorage.setItem(logoutKey, '1')
      else localStorage.removeItem(logoutKey)
    } catch {
      // A non-sensitive fallback for browsers that block localStorage.
      if (pending) document.cookie = logoutKey + '=1; Path=/; SameSite=Strict; Max-Age=2592000'
    }
    if (!pending) document.cookie = logoutKey + '=; Path=/; SameSite=Strict; Max-Age=0'
  }
  function lock() {
    auth.clear()
    mode.value = 'login'
    invitation.value = form.email = form.name = ''
    reset()
    logoutPending.value = true
  }
  async function logout() {
    if (busy.value) return
    markLogout(true)
    lock()
    busy.value = true
    try {
      await authApi.send('logout', {})
    } catch (error) {
      // A missing or expired session is already signed out.
      if (statusCode(error) !== 401) return
    } finally {
      busy.value = false
    }
    markLogout(false)
    logoutPending.value = false
  }
  function retryLogout() {
    if (logoutPending.value) void logout()
  }
  function syncLogout(event: StorageEvent) {
    if (event.key !== logoutKey) return
    if (event.newValue === '1') lock()
    else logoutPending.value = false
  }
  onBeforeUnmount(() => {
    window.removeEventListener('online', retryLogout)
    window.removeEventListener('storage', syncLogout)
  })
  onMounted(async () => {
    window.addEventListener('online', retryLogout)
    window.addEventListener('storage', syncLogout)
    if (pendingOnDevice()) {
      loading.value = false
      await logout()
      return
    }
    invitation.value = new URLSearchParams(location.hash.slice(1)).get('token') || ''
    if (invitation.value) history.replaceState(null, '', location.pathname)
    try {
      await auth.restore()
    } catch (err) {
      if ((err as { statusCode: number }).statusCode !== 401)
        warning.value = 'Layanan belum terhubung. Periksa koneksi API.'
    } finally {
      loading.value = false
    }
  })
  async function send(action: AuthAction, body: Record<string, unknown>) {
    if (action === 'logout') return logout()
    if (busy.value || logoutPending.value) return
    busy.value = true
    warning.value = ''
    note.value = ''
    try {
      const result = await authApi.send(action, body)
      if (action === 'login') auth.setAccount(result as Account)
      if (action === 'invitations/accept') {
        inviteDialog.value?.close()
        invitation.value = ''
        await auth.restore()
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
      const status = (err as { statusCode: number }).statusCode
      warning.value =
        status === 429
          ? 'Terlalu banyak percobaan. Coba lagi sebentar.'
          : status === 502
            ? 'Layanan Laravel belum terhubung.'
            : status === 402
              ? 'Tim workspace ini sudah penuh atau paketnya berakhir. Hubungi pengundang Anda.'
              : action === 'login'
                ? 'Periksa email dan kata sandi Anda.'
                : 'Permintaan gagal. Periksa kembali data dan kode Anda.'
    } finally {
      busy.value = false
    }
  }
  function submit() {
    const { name, email, password, password_confirmation, token, remember } = form
    const payload = {
      login: { email, password, device_name: 'KoriStay Web', remember },
      register: { name, email, password, password_confirmation, token: invitation.value },
      'forgot-password': { email },
      'reset-password': { email, password, password_confirmation, token },
    }
    return send(mode.value, payload[mode.value])
  }

  return {
    logoutPending,
    retryLogout,
    reveal,
    workspace,
    inviteDialog,
    account,
    loading,
    busy,
    mode,
    label,
    form,
    invitation,
    note,
    warning,
    changeMode,
    send,
    submit,
    expired,
  }
}
export type AuthFlow = ReturnType<typeof useAuthFlow>
