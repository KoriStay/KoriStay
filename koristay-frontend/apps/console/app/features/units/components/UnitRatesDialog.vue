<script setup lang="ts">
import ResourceDialog from '~/components/ui/molecules/ResourceDialog.vue'
import { useWorkspaceContext } from '~/features/workspace/context'
import type { DialogHandle } from '~/shared/composables/useResourceDialog'
import { statusCode } from '~/shared/utils/errors'
import { day, money } from '~/shared/utils/format'
import { unitsApi } from '../api/units.api'
import type { RateKind, Unit, UnitRate } from '../types/unit'

const props = defineProps<{ writable: boolean }>()
const context = useWorkspaceContext()
const api = unitsApi(context.api)
const dialog = ref<DialogHandle>()
const unit = shallowRef<Unit>()
const rates = shallowRef<UnitRate[]>([])
const mode = ref<'form' | 'remove'>()
const kind = ref<RateKind>('season')
const editing = shallowRef<UnitRate>()
const form = reactive({
  name: '',
  start_date: '',
  end_date: '',
  price: 0,
  weekend_price: '',
  min_nights: '',
})
const busy = ref(false)
const ready = ref(false)
const issue = ref('')
const kindLabels: Record<RateKind, string> = { season: 'Musim', special: 'Tanggal khusus' }
let controller: AbortController | undefined

function handle(error: unknown, fallback: string) {
  if (statusCode(error) === 401) context.expired()
  issue.value =
    statusCode(error) === 409
      ? 'Tanggal ini bentrok dengan ' +
        (kind.value === 'season' ? 'musim' : 'tanggal khusus') +
        ' lain pada unit yang sama.'
      : statusCode(error) === 403
        ? 'Perubahan di luar izin Anda.'
        : fallback
}

async function load(signal: AbortSignal) {
  const { data } = await api.rates(unit.value!.id, signal)
  if (!signal.aborted) rates.value = data
}

async function open(row: Unit) {
  controller?.abort()
  controller = new AbortController()
  const { signal } = controller
  unit.value = row
  rates.value = []
  mode.value = undefined
  issue.value = ''
  ready.value = false
  busy.value = true
  dialog.value?.showModal()
  try {
    await load(signal)
    if (!signal.aborted) ready.value = true
  } catch (error) {
    if (!signal.aborted) handle(error, 'Harga unit gagal dimuat.')
  } finally {
    if (!signal.aborted) busy.value = false
  }
}

function start(next: RateKind, rate?: UnitRate) {
  kind.value = rate?.kind ?? next
  editing.value = rate
  Object.assign(form, {
    name: rate?.name ?? '',
    start_date: rate?.start_date ?? '',
    end_date: rate?.end_date ?? '',
    price: rate?.price ?? unit.value?.base_price ?? 0,
    weekend_price: rate?.weekend_price ?? '',
    min_nights: rate?.min_nights ?? '',
  })
  issue.value = ''
  mode.value = 'form'
}

function remove(rate: UnitRate) {
  kind.value = rate.kind
  editing.value = rate
  issue.value = ''
  mode.value = 'remove'
}

async function submit() {
  const signal = controller?.signal
  if (!props.writable || !mode.value || busy.value || !signal || !unit.value) return
  busy.value = true
  issue.value = ''
  try {
    if (mode.value === 'remove') await api.removeRate(editing.value!.id, signal)
    else {
      const body = {
        name: form.name.trim(),
        start_date: form.start_date,
        end_date: form.end_date,
        price: Number(form.price),
        weekend_price: form.weekend_price === '' ? null : Number(form.weekend_price),
        min_nights: form.min_nights === '' ? null : Number(form.min_nights),
      }
      if (editing.value) await api.updateRate(editing.value.id, body, signal)
      else await api.addRate(unit.value.id, kind.value, body, signal)
    }
    if (signal.aborted) return
    mode.value = undefined
    await load(signal)
  } catch (error) {
    if (!signal.aborted) handle(error, 'Tarif tidak tersimpan. Periksa tanggal dan harga.')
  } finally {
    if (!signal.aborted) busy.value = false
  }
}
onBeforeUnmount(() => controller?.abort())
defineExpose({ open })
</script>

<template>
  <ResourceDialog
    ref="dialog"
    title="Harga unit"
    :subtitle="unit?.name"
    :busy="busy"
    :ready="ready"
    :issue="issue"
    wide
    :disabled="!writable || !mode"
    :danger="mode === 'remove'"
    :submit-label="mode === 'remove' ? 'Hapus tarif' : 'Simpan tarif'"
    @submit="submit"
    @closed="controller?.abort()"
  >
    <template v-if="unit && !mode">
      <dl class="col-span-full grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        <div>
          <dt>Harga dasar</dt>
          <dd>{{ money.format(unit.base_price) }}</dd>
        </div>
        <div>
          <dt>Akhir pekan</dt>
          <dd>
            {{
              unit.weekend_price === null ? 'Sama dengan harga dasar' : money.format(unit.weekend_price)
            }}
          </dd>
        </div>
        <div>
          <dt>Minimal menginap</dt>
          <dd>{{ unit.min_nights }} malam</dd>
        </div>
      </dl>
      <p class="col-span-full">
        Akhir pekan berarti malam Jumat dan Sabtu. Tanggal khusus mengalahkan musim, dan musim
        mengalahkan harga dasar. Harga baru hanya berlaku untuk reservasi baru.
      </p>
      <p v-if="!rates.length" class="col-span-full">Belum ada musim atau tanggal khusus.</p>
      <ul v-else class="col-span-full grid gap-2" aria-label="Musim dan tanggal khusus">
        <li v-for="rate in rates" :key="rate.id" class="rounded-lg border border-default p-3 text-sm">
          <strong>{{ rate.name }}</strong>
          <span class="ml-2 text-muted">{{ kindLabels[rate.kind] }}</span>
          <p>{{ day(rate.start_date) }} – {{ day(rate.end_date) }}</p>
          <p>
            {{ money.format(rate.price) }} / malam<template v-if="rate.weekend_price !== null">
              · akhir pekan {{ money.format(rate.weekend_price) }}</template
            ><template v-if="rate.min_nights"> · minimal {{ rate.min_nights }} malam</template>
          </p>
          <div v-if="writable" class="mt-2 flex flex-wrap gap-2">
            <UButton type="button" variant="outline" :disabled="busy" @click="start(rate.kind, rate)"
              >Ubah</UButton
            >
            <UButton type="button" variant="ghost" color="error" :disabled="busy" @click="remove(rate)"
              >Hapus</UButton
            >
          </div>
        </li>
      </ul>
      <div v-if="writable" class="col-span-full flex flex-wrap gap-2">
        <UButton type="button" variant="outline" :disabled="busy" @click="start('season')"
          >Tambah musim</UButton
        >
        <UButton type="button" variant="outline" :disabled="busy" @click="start('special')"
          >Tambah tanggal khusus</UButton
        >
      </div>
    </template>
    <template v-else-if="mode === 'remove'">
      <p class="warn">
        {{ kindLabels[kind] }} “{{ editing?.name }}” akan dihapus. Reservasi yang sudah ada tidak
        berubah.
      </p>
      <UButton type="button" variant="ghost" :disabled="busy" @click="mode = undefined">Batal</UButton>
    </template>
    <template v-else-if="mode === 'form'">
      <label class="col-span-full"
        >Nama {{ kind === 'season' ? 'musim' : 'tanggal khusus'
        }}<input v-model="form.name" name="name" maxlength="100" required
      /></label>
      <label
        >Malam pertama<input v-model="form.start_date" name="start_date" type="date" required
      /></label>
      <label
        >Malam terakhir<input
          v-model="form.end_date"
          name="end_date"
          type="date"
          :min="form.start_date || undefined"
          required
      /></label>
      <label
        >Harga per malam (Rp)<input
          v-model="form.price"
          name="price"
          type="number"
          min="0"
          max="999999999999"
          required
      /></label>
      <label
        >Harga akhir pekan (Rp, opsional)<input
          v-model="form.weekend_price"
          name="weekend_price"
          type="number"
          min="0"
          max="999999999999"
      /></label>
      <label
        >Minimal menginap (malam, opsional)<input
          v-model="form.min_nights"
          name="min_nights"
          type="number"
          min="1"
          max="365"
      /></label>
      <p>
        Kedua tanggal ikut memakai harga ini. Minimal menginap berlaku bagi tamu yang datang pada tanggal
        tersebut.
      </p>
      <UButton type="button" variant="ghost" :disabled="busy" @click="mode = undefined">Batal</UButton>
    </template>
  </ResourceDialog>
</template>

<style scoped>
dt {
  color: var(--sub);
}
dd {
  font-weight: 500;
}
</style>
