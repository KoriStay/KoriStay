<script setup lang="ts">
import { Check, ArrowUpRight } from '@lucide/vue'

import { plans, pricingPaths, paidMonths, rupiah, trialDays } from '~/features/pricing/data/pricing'
const { detail = false, en = false } = defineProps<{ detail?: boolean; en?: boolean }>()
const annual = ref(false)
</script>

<template>
  <section class="pricing" :class="{ detail }" aria-labelledby="pricing-title">
    <div class="ks-eyebrow">{{ en ? 'Pricing preview' : 'Pratinjau harga' }}</div>
    <h1 v-if="detail" id="pricing-title">
      {{ en ? 'KoriStay plans and pricing' : 'Paket dan harga KoriStay' }}
    </h1>
    <h2 v-else id="pricing-title" class="ks-title">Harga tetap per paket.</h2>
    <p v-if="detail">
      {{
        en
          ? 'One flat rate per plan. Choose based on your properties, bookable units and staff accounts.'
          : 'Harga tetap per paket. Pilih sesuai jumlah properti, unit yang disewakan, dan akun staf.'
      }}
    </p>
    <p v-else>Kelola villa tanpa biaya tambahan per unit selama masih dalam batas paket.</p>
    <p class="trial">
      {{
        en ? `Try any plan free for ${trialDays} days.` : `Coba gratis ${trialDays} hari di semua paket.`
      }}
    </p>
    <div class="period" role="group" :aria-label="en ? 'Billing period' : 'Periode langganan'">
      <button type="button" :aria-pressed="!annual" @click="annual = false">
        {{ en ? 'Monthly' : 'Bulanan' }}
      </button>
      <button type="button" :aria-pressed="annual" @click="annual = true">
        {{ en ? 'Annual' : 'Tahunan' }}
        <span>{{ en ? 'Save' : 'Hemat' }} {{ 12 - paidMonths }} {{ en ? 'months' : 'bulan' }}</span>
      </button>
    </div>
    <div class="plans" aria-live="polite">
      <article v-for="plan in plans" :key="plan.name" :class="{ featured: plan.recommended }">
        <div class="heading">
          <component :is="detail ? 'h2' : 'h3'">{{ plan.name }}</component>
          <span v-if="plan.recommended">{{ en ? 'Recommended' : 'Rekomendasi' }}</span>
        </div>
        <div class="amount">
          <strong>{{ rupiah(plan.monthly * (annual ? paidMonths : 1)) }}</strong>
          <span>/ {{ annual ? (en ? 'year' : 'tahun') : en ? 'month' : 'bulan' }}</span>
        </div>
        <ul>
          <li>
            <Check :size="17" />{{ plan.properties }}
            {{ en ? (plan.properties === 1 ? 'property' : 'properties') : 'properti' }}
          </li>
          <li><Check :size="17" />{{ plan.units }} {{ en ? 'total units' : 'unit total' }}</li>
          <li>
            <Check :size="17" />{{
              plan.staff
                ? plan.staff + (en ? ' staff accounts' : ' akun staf')
                : en
                  ? 'Unlimited staff accounts'
                  : 'Akun staf tanpa batas'
            }}
          </li>
        </ul>
      </article>
    </div>
    <div class="included">
      <div>
        <h3>{{ en ? 'Included in every plan' : 'Di semua paket' }}</h3>
        <p>
          {{
            en
              ? 'A villa website, reservation management and 0% KoriStay commission on direct bookings.'
              : 'Website villa, manajemen reservasi, dan 0% komisi KoriStay untuk pemesanan langsung.'
          }}
        </p>
        <small>{{
          en
            ? 'Payment provider fees are separate. Access is currently by invitation.'
            : 'Biaya penyedia pembayaran berlaku terpisah. Akses saat ini melalui undangan.'
        }}</small>
      </div>
      <div class="actions">
        <NuxtLink :to="detail ? '#comparison' : pricingPaths.id"
          >{{ en ? 'Compare plans' : 'Bandingkan paket' }} <ArrowUpRight :size="17"
        /></NuxtLink>
        <a v-if="!detail" href="#template">Lihat template <ArrowUpRight :size="17" /></a>
      </div>
    </div>
  </section>
</template>

<style scoped>
.pricing {
  padding: var(--ks-section) 4% 0;
  text-align: center;
}
.pricing.detail {
  padding: clamp(28px, 3vw, 48px) 0 0;
}
h1 {
  font-size: clamp(36px, 4.6vw, 70px);
  font-weight: 600;
  letter-spacing: -0.055em;
  line-height: 1.12;
  margin: calc(2 * var(--ks-space)) 0;
  text-wrap: balance;
}
.detail > p {
  text-wrap: balance;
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
.trial {
  margin-top: 12px;
  color: var(--green);
  font-weight: 500;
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
.heading :is(h2, h3) {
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
.actions {
  display: grid;
  gap: calc(1.5 * var(--ks-space));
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
