import type { Component } from 'vue'

export function lazyModule<T extends Component>(loader: () => Promise<{ default: T }>) {
  return defineAsyncComponent<T>({
    loader,
    suspensible: false,
    loadingComponent: () => h('p', { role: 'status' }, 'Memuat modul…'),
    errorComponent: () =>
      h('div', { role: 'alert' }, [
        'Modul gagal dimuat. Periksa koneksi Anda. ',
        h('button', { type: 'button', onClick: () => window.location.reload() }, 'Muat ulang halaman'),
      ]),
  })
}
