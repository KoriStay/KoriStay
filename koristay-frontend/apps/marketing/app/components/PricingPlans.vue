<script setup lang="ts">
import { Check, ArrowUpRight } from '@lucide/vue'

const annual = ref(false)
const format = new Intl.NumberFormat('id-ID')
const plans = [
  { name: 'Starter', monthly: 149000, properties: 1, units: 3, staff: 3 },
  { name: 'Professional', monthly: 299000, properties: 5, units: 15, staff: 15, recommended: true },
  { name: 'Business', monthly: 599000, properties: 15, units: 50, staff: null },
]
</script>

<template>
  <section class="pricing" aria-labelledby="pricing-title">
    <div class="ks-eyebrow">Harga</div>
    <h2 id="pricing-title" class="ks-title">Harga tetap per paket.</h2>
    <p>Kelola villa tanpa biaya tambahan per unit selama masih dalam batas paket.</p>
    <div class="period" role="group" aria-label="Periode langganan">
      <button type="button" :aria-pressed="!annual" @click="annual = false">Bulanan</button>
      <button type="button" :aria-pressed="annual" @click="annual = true">
        Tahunan <span>Hemat 2 bulan</span>
      </button>
    </div>
    <div class="plans" aria-live="polite">
      <article v-for="plan in plans" :key="plan.name" :class="{ featured: plan.recommended }">
        <div class="heading">
          <h3>{{ plan.name }}</h3>
          <span v-if="plan.recommended">Rekomendasi</span>
        </div>
        <div class="amount">
          <strong>Rp{{ format.format(plan.monthly * (annual ? 10 : 1)) }}</strong>
          <span>/ {{ annual ? 'tahun' : 'bulan' }}</span>
        </div>
        <ul>
          <li><Check :size="17" />{{ plan.properties }} properti</li>
          <li><Check :size="17" />{{ plan.units }} unit total</li>
          <li>
            <Check :size="17" />{{ plan.staff ? plan.staff + ' akun staf' : 'Akun staf tanpa batas' }}
          </li>
        </ul>
      </article>
    </div>
    <div class="included">
      <div>
        <h3>Di semua paket</h3>
        <p>Website villa, manajemen reservasi, dan 0% komisi KoriStay untuk pemesanan langsung.</p>
        <small>Biaya penyedia pembayaran berlaku terpisah. Akses saat ini melalui undangan.</small>
      </div>
      <a href="#template">Lihat template <ArrowUpRight :size="17" /></a>
    </div>
  </section>
</template>

<style scoped>
.pricing {
  padding: var(--ks-section) 4% 0;
  text-align: center;
}
.ks-eyebrow,
.period,
.period button,
.heading,
.amount,
li,
.included,
a {
  display: flex;
  align-items: center;
}
.ks-eyebrow {
  justify-content: center;
}
.ks-eyebrow::after {
  content: '';
  width: 34px;
  height: 2px;
  background: currentColor;
}
.ks-title {
  margin-bottom: 12px;
}
p,
small {
  color: var(--muted);
  line-height: 1.7;
}
p {
  font-size: var(--ks-body);
}
.period {
  width: fit-content;
  margin: 28px auto 36px;
  padding: 5px;
  background: var(--ks-sage);
  border-radius: var(--ks-pill);
}
button {
  gap: 10px;
  border-radius: var(--ks-pill);
  padding: 12px 20px;
  font-weight: 500;
  font-size: 14px;
  transition: background var(--ks-motion);
}
button:hover {
  background: #d9e8d4;
}
button[aria-pressed='true'] {
  color: white;
  background: var(--green);
}
button span,
.heading span {
  background: var(--ks-lime);
  color: #16381e;
  font-size: 11px;
  font-weight: 500;
  padding: 4px 9px;
  border-radius: var(--ks-pill);
}
.plans {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: clamp(12px, 1.6vw, 28px);
  text-align: left;
}
article {
  background: white;
  border: 1px solid var(--ks-line);
  border-radius: var(--ks-radius);
  padding: clamp(20px, 2.4vw, 40px);
}
.heading,
.included {
  justify-content: space-between;
  gap: 10px;
}
.heading {
  flex-wrap: wrap;
}
h3 {
  font-size: clamp(18px, 1.55vw, 24px);
  font-weight: 500;
  letter-spacing: -0.035em;
}
.amount {
  margin: 24px 0;
  align-items: baseline;
  gap: 6px;
  flex-wrap: wrap;
}
.amount strong {
  font-size: clamp(22px, 2.5vw, 42px);
  letter-spacing: -0.055em;
  line-height: 1.15;
  font-weight: 600;
}
.amount span {
  font-size: 13px;
  color: var(--muted);
}
ul {
  border-top: 1px solid var(--ks-line);
  padding-top: 20px;
}
li {
  gap: 10px;
  font-size: 14px;
}
li + li {
  margin-top: 12px;
}
li svg {
  color: var(--green);
}
.featured {
  background: #143d2b;
  color: white;
  border-color: #143d2b;
}
.featured .amount span {
  color: #d7e9db;
}
.featured ul {
  border-color: #ffffff40;
}
.featured svg {
  color: var(--ks-lime);
}
.included {
  text-align: left;
  margin-top: 22px;
  background: var(--ks-sage);
  padding: 24px 3%;
  border-radius: var(--ks-radius);
  gap: 22px;
}
.included h3 {
  font-size: 17px;
}
.included p {
  margin: 5px 0;
  font-size: 14px;
}
small {
  display: block;
  font-size: 12px;
}
a {
  gap: 8px;
  font-size: 14px;
  font-weight: 500;
  color: var(--green);
  white-space: nowrap;
}
a:hover {
  text-decoration: underline;
}
@media (min-width: 761px) and (max-width: 1150px) {
  .heading {
    position: relative;
  }
  .heading span {
    position: absolute;
    top: calc(-1 * clamp(20px, 2.4vw, 40px) - 12px);
    right: 0;
  }
  .amount {
    flex-direction: column;
  }
}
@media (max-width: 760px) {
  .pricing {
    padding-inline: 3%;
  }
  .plans {
    grid-template-columns: 1fr;
  }
  .amount {
    margin: 16px 0;
  }
  .amount strong {
    font-size: 28px;
  }
  .period {
    margin: 20px auto 24px;
  }
  button {
    padding: 10px 12px;
    font-size: 13px;
    gap: 6px;
  }
  .heading span,
  button span {
    font-size: 10px;
    padding: 4px 7px;
  }
  .included {
    flex-direction: column;
    align-items: start;
    padding: 20px;
  }
  .ks-eyebrow::after {
    width: 18px;
  }
  p {
    font-size: 14px;
  }
}
</style>
