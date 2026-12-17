<script setup lang="ts">
import { MapPin, Users, ArrowUpRight, ArrowLeft, ChevronDown, ArrowDown } from '@lucide/vue'
import { usePublishedSite } from '../composables/usePublishedSite'
import { useVillaMetadata } from '../composables/useVillaMetadata'
import { useVillaBooking } from '../../booking/composables/useVillaBooking'
import TransferDetails from '../../booking/components/TransferDetails.vue'
const props = defineProps<{ slug?: string }>()
const { data, error } = await usePublishedSite()
if (!data.value)
  throw createError({ statusCode: error.value?.statusCode || 502, statusMessage: 'Site unavailable' })
const site = data.value
const unit = site.units.find((unit) => unit.slug === props.slug)
// Search engines keep the pages of a site that says it is only closed for now.
if (site.closed) {
  const event = useRequestEvent()
  if (event) setResponseStatus(event, 503)
} else if (props.slug && !unit) throw createError({ statusCode: 404, statusMessage: 'Unit not found' })
const { en, t, path, english, home, name, photo } = useVillaMetadata(site, unit)
const manualPayments = String(useRuntimeConfig().public.manualPayments) === 'true' && !site.demo
const bookingStatusPath = computed(() => (en.value ? '/en' : '') + '/cek-booking')
const guests = ref(1)
const matches = computed(() => site.units.filter((unit) => unit.capacity >= guests.value))
const price = (value: number, currency = 'IDR') =>
  new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency,
    maximumFractionDigits: 0,
  }).format(value)
const { form, pending, message, receipt, quote, book, availability, availabilityMessage, retryDates } =
  useVillaBooking(site, unit, t)
</script>

<template>
  <main :class="site.template">
    <section class="view" :class="{ small: unit }">
      <picture>
        <source media="(max-width:650px)" :srcset="photo + '-sm.webp'" />
        <img :src="photo + '.webp'" :alt="name" fetchpriority="high" width="1820" height="1180" />
      </picture>
      <header>
        <a :href="home" class="brand"
          ><img src="/mark.svg" width="29" height="32" alt="" />{{ site.name }}</a
        >
        <a :href="en ? path : english" :hreflang="en ? 'id' : 'en'" class="lang">{{
          en ? 'ID' : 'EN'
        }}</a>
        <a v-if="!site.closed" class="pill" :href="home + '#units'"
          >{{ t('Pilihan villa', 'Our stays') }} <ArrowDown :size="16"
        /></a>
      </header>
      <div class="headline">
        <span><MapPin :size="16" /> {{ site.location }}</span>
        <h1>{{ name }}</h1>
        <p v-if="site.closed">
          {{ t('Pemesanan online sedang ditutup.', 'Online booking is currently closed.') }}
        </p>
        <p v-else-if="!unit">
          {{
            t(
              'Pilih villa dan pesan langsung dengan tim kami.',
              'Choose your villa and book directly with our team.',
            )
          }}
        </p>
        <p v-else>{{ t('Mulai', 'From') }} {{ price(unit.price) }} / {{ t('malam', 'night') }}</p>
      </div>
    </section>
    <section v-if="site.closed" class="body closed">
      <template v-if="manualPayments">
        <h2>{{ t('Sudah punya booking?', 'Already have a booking?') }}</h2>
        <p>
          {{
            t(
              'Lihat status booking dan kirim bukti transfer.',
              'See your booking status and send your transfer receipt.',
            )
          }}
        </p>
        <a :href="bookingStatusPath">{{ t('Cek booking', 'Check booking') }}</a>
      </template>
    </section>
    <section v-else-if="!unit" id="units" class="body">
      <a v-if="manualPayments" :href="bookingStatusPath">{{ t('Cek booking', 'Check booking') }}</a>
      <div class="line">
        <h2>{{ t('Pilihan menginap', 'Our stays') }}</h2>
        <label
          ><Users :size="18" /><select v-model="guests" :aria-label="t('Jumlah tamu', 'Guests')">
            <option v-for="n in Math.max(1, ...site.units.map((u) => u.capacity))" :key="n" :value="n">
              {{ n }} {{ t('tamu', n === 1 ? 'guest' : 'guests') }}
            </option></select
          ><ChevronDown :size="16"
        /></label>
      </div>
      <p v-if="site.demo" class="note">
        {{
          t(
            'Situs contoh · Foto dan harga ilustrasi. Pemesanan dinonaktifkan.',
            'Demo site · Sample photos and rates. Booking is disabled.',
          )
        }}
      </p>
      <div class="rooms">
        <a
          v-for="room in matches"
          :key="room.slug"
          :href="(en ? '/en' : '') + '/unit/' + encodeURIComponent(room.slug)"
        >
          <img
            :src="'/images/' + room.image + '-sm.webp'"
            :alt="t(room.name, room.en)"
            width="820"
            height="640"
            loading="lazy"
          />
          <h3>{{ t(room.name, room.en) }} <ArrowUpRight :size="21" /></h3>
          <p>
            {{ room.capacity }} {{ t('tamu', 'guests') }} · {{ price(room.price) }} /
            {{ t('malam', 'night') }}
          </p>
        </a>
      </div>
      <p v-if="!matches.length">{{ t('Belum ada unit yang sesuai.', 'No matching stays.') }}</p>
    </section>
    <section v-else class="body detail">
      <div>
        <a :href="home + '#units'"><ArrowLeft :size="17" />{{ t('Semua villa', 'All stays') }}</a>
        <h2>{{ name }}</h2>
        <p>{{ t('Kapasitas hingga', 'Up to') }} {{ unit.capacity }} {{ t('tamu', 'guests') }}</p>
        <p v-if="unit.minNights > 1">
          {{ t('Minimal menginap', 'Minimum stay') }} {{ unit.minNights }} {{ t('malam', 'nights') }}
        </p>
        <p v-if="unit.description" lang="id">{{ unit.description }}</p>
        <p>{{ unit.amenities.map((x: string) => x.replaceAll('_', ' ')).join(' · ') }}</p>
      </div>
      <p v-if="site.demo" class="notice">
        {{
          t(
            'Anda sedang melihat contoh website villa. Pemesanan dinonaktifkan.',
            'This is a preview site. Booking is disabled.',
          )
        }}
      </p>
      <div v-else-if="receipt" class="notice receipt">
        <p role="status">
          {{ t('Pemesanan menunggu konfirmasi. Simpan kode ini', 'Booking pending. Save this code') }}
          <strong>{{ receipt.code }}</strong><template v-if="!manualPayments">
            · {{ price(receipt.total, receipt.currency) }}</template
          >
        </p>
        <template v-if="manualPayments">
          <TransferDetails :booking="receipt" />
          <a class="send-proof" :href="bookingStatusPath">{{
            t('Cek booking dan unggah bukti', 'Check booking and upload receipt')
          }}</a>
        </template>
      </div>
      <form v-else @submit.prevent="book">
        <fieldset :disabled="pending" class="booking-fields">
          <h3>{{ t('Pesan langsung', 'Book directly') }}</h3>
          <label>Check-in<input v-model="form.check_in" required type="date" /></label>
          <label
            >Check-out<input v-model="form.check_out" required type="date" :min="form.check_in"
          /></label>
          <label
            >{{ t('Jumlah tamu', 'Guests')
            }}<input v-model="form.guests" type="number" required min="1" :max="unit.capacity"
          /></label>
          <label
            >{{ t('Nama lengkap', 'Full name')
            }}<input v-model="form.guest_name" autocomplete="name" required
          /></label>
          <label
            >Email<input v-model="form.guest_email" autocomplete="email" type="email" required
          /></label>
          <p v-if="message" role="alert">{{ message }}</p>
          <label>
            {{ t('Nomor HP', 'Phone number') }}
            <input
              v-model.trim="form.guest_phone"
              type="tel"
              autocomplete="tel"
              minlength="6"
              maxlength="30"
              required
            />
          </label>
          <p v-if="form.check_out && form.check_out <= form.check_in" role="alert">
            {{ t('Check-out harus setelah check-in.', 'Check-out must be after check-in.') }}
          </p>
          <p v-if="availabilityMessage" class="notice" role="status">{{ availabilityMessage }}</p>
          <p v-if="quote && availability !== 'blocked'" class="notice total">
            {{ t('Total', 'Total') }} <strong>{{ price(quote.total, quote.currency) }}</strong> ·
            {{ quote.nights }} {{ t('malam', quote.nights === 1 ? 'night' : 'nights') }}
          </p>
          <button v-if="availability === 'error'" type="button" @click="retryDates">
            {{ t('Periksa ulang tanggal', 'Check dates again') }}
          </button>
          <button :disabled="pending || availability !== 'free'">
            {{ t('Kirim pemesanan', 'Submit booking') }}
          </button>
        </fieldset>
      </form>
    </section>
    <footer>{{ site.name }} · {{ site.location }}</footer>
  </main>
</template>

<style scoped>
main {
  background: #f9f8f2;
  color: #253b2a;
}
.view {
  position: relative;
  isolation: isolate;
  color: white;
  min-height: clamp(485px, 70svh, 850px);
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  background: #25432e;
}
.small {
  min-height: 48svh;
}
picture,
picture img,
.view:after {
  position: absolute;
  inset: 0;
  height: 100%;
  width: 100%;
  object-fit: cover;
  z-index: -2;
}
.view:after {
  content: '';
  z-index: -1;
  background: linear-gradient(#041b14aa, transparent 38%, #051d17c9);
}
header,
.headline,
.body,
footer {
  width: min(88%, 1340px);
  margin: auto;
}
header,
.line,
a,
h3,
span,
.line label {
  display: flex;
  gap: 12px;
  align-items: center;
}
header {
  margin-block: 0;
  padding: 28px 0;
  border-bottom: 1px solid #ffffff52;
}
.brand {
  font-size: 21px;
  font-weight: 500;
  letter-spacing: -0.7px;
}
.lang {
  margin-left: auto;
  padding: 12px;
}
.pill,
.line label,
button {
  border-radius: 36px;
  background: #fffdf5;
  color: #223d29;
  padding: 13px 22px;
  font-size: 14px;
  font-weight: 500;
}
.headline {
  margin-block: 0;
  padding: 80px 0 64px;
}
span {
  font-size: 13px;
  text-transform: uppercase;
  letter-spacing: 2px;
}
h1,
h2 {
  font-weight: 500;
  letter-spacing: -0.05em;
  line-height: 1.09;
}
h1 {
  font-size: clamp(41px, 6.2vw, 104px);
  margin: 18px 0;
}
.body {
  padding: 64px 0 90px;
}
.closed {
  display: grid;
  justify-items: start;
  gap: 14px;
}
.closed a {
  text-decoration: underline;
}
.line,
h3 {
  justify-content: space-between;
}
.line label {
  border: 1px solid #deded5;
  position: relative;
}
select {
  appearance: none;
  cursor: pointer;
  padding-right: 26px;
}
label svg:last-child {
  position: absolute;
  right: 20px;
  pointer-events: none;
}
h2 {
  font-size: clamp(30px, 3.3vw, 52px);
}
.rooms {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 28px;
  margin-top: 34px;
}
.rooms a {
  display: block;
}
.rooms img {
  border-radius: 15px;
  width: 100%;
  aspect-ratio: 1.4;
  object-fit: cover;
}
h3 {
  font-size: 19px;
  font-weight: 500;
  margin: 18px 0 7px;
}
.body p,
footer {
  color: #566657;
  font-size: 14px;
  line-height: 1.8;
}
.note {
  margin-top: 14px;
}
footer {
  border-top: 1px solid #ddd;
  padding: 32px 0;
}
.detail {
  display: grid;
  grid-template-columns: 1.3fr 1fr;
  align-items: start;
  gap: 40px;
}
.detail h2,
.detail p {
  margin-top: 22px;
}
form,
.notice {
  padding: 28px;
  border-radius: 18px;
  background: #fff;
  display: grid;
  gap: 14px;
  border: 1px solid #e0e5de;
}
.receipt p {
  margin: 0;
}
.receipt > p strong {
  display: block;
  color: var(--ks-ink);
  font-size: 18px;
  letter-spacing: 0.04em;
}
.send-proof {
  justify-content: center;
  border-radius: 36px;
  background: #205638;
  color: white;
  padding: 13px 22px;
  font-size: 14px;
  font-weight: 500;
}
.booking-fields {
  display: grid;
  gap: 14px;
  padding: 0;
  margin: 0;
  border: 0;
  min-width: 0;
}
.booking-fields .notice {
  padding: 0;
  margin: 0;
  border: 0;
}
.booking-fields .total {
  display: block;
  padding: 12px 16px;
  border-radius: 12px;
  background: var(--ks-sage);
  color: var(--ks-ink);
}
.booking-fields .total strong {
  font-size: 18px;
}
.booking-fields button:disabled {
  background: var(--muted);
  cursor: not-allowed;
}
form label {
  display: grid;
  gap: 6px;
  font-size: 14px;
}
input {
  border: 1px solid #cdd7cd;
  border-radius: 8px;
  padding: 10px;
  min-width: 0;
}
button {
  background: #205638;
  color: white;
}
@media (max-width: 720px) {
  .receipt {
    padding: 16px;
  }
  .rooms,
  .detail {
    grid-template-columns: 1fr;
  }
  .line {
    align-items: start;
    flex-direction: column;
  }
  .brand {
    font-size: 17px;
  }
  .pill {
    display: none;
  }
  .headline {
    padding-bottom: 40px;
  }
  .body {
    padding: 42px 0;
  }
  .view {
    min-height: 570px;
  }
  .small {
    min-height: 400px;
  }
}

.pesisir {
  background: #f6fafb;
  color: #103e4c;
}
.pesisir .view:after {
  background: linear-gradient(#001c33a6, #042f4094, #042f4099);
}
.pesisir .headline {
  text-align: center;
  margin-block: auto;
}
.pesisir .headline span {
  justify-content: center;
}
.pesisir h1,
.pesisir h2,
.pesisir .brand,
.laras h1,
.laras h2,
.laras .brand {
  font-family: Georgia, serif;
  letter-spacing: -0.035em;
}
.pesisir h1 {
  font-style: italic;
  font-size: clamp(48px, 8vw, 132px);
}
.pesisir .brand,
.laras .brand {
  font-size: clamp(19px, 2vw, 32px);
}
.pesisir .pill {
  color: #103e4c;
}
.pesisir .rooms img {
  border-radius: 0;
}
.laras {
  background: #fffcf6;
  color: #482c20;
}
.laras .view {
  background: #efe4d3;
  color: #482c20;
}
.laras .view:after {
  display: none;
}
.laras picture {
  left: auto;
  width: 50%;
}
.laras header {
  border: none;
}
.laras .brand img {
  filter: brightness(0.25);
}
.laras .lang {
  background: white;
  border-radius: 50%;
  font-size: 14px;
}
.laras .pill {
  background: #482c20;
  color: white;
  border-radius: 4px;
}
.laras .headline {
  margin-block: auto;
  padding-right: 43%;
}
.laras h1 {
  font-size: clamp(42px, 5.8vw, 96px);
}
.laras .rooms img {
  border-radius: 4px;
}
@media (max-width: 720px) {
  .laras .view {
    min-height: 0;
  }
  .laras picture {
    position: relative;
    width: 88%;
    height: 32svh;
    margin-inline: auto;
  }
  .laras header {
    order: -1;
    padding: 16px 0;
  }
  .laras .headline {
    padding: 30px 0 42px;
  }
  .laras h1 {
    font-size: 36px;
  }
  .pesisir h1,
  .laras h1 {
    overflow-wrap: anywhere;
  }
}
</style>
