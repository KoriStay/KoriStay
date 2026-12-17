<script setup lang="ts">
import PricingPlans from '~/features/pricing/components/PricingPlans.vue'
import { ArrowRight } from '@lucide/vue'
import { pricingPaths, plans, paidMonths, rupiah } from '~/features/pricing/data/pricing'
import { guidePaths } from '~/features/guide/data/guide'
import { featurePath } from '~/features/product-features/data/features'

definePageMeta({ alias: '/en/pricing', key: (route) => route.path })
const en = useRoute().path.startsWith('/en/')
const lang = en ? 'en' : 'id'
const crumbs = [
  { name: en ? 'Home' : 'Beranda', item: '/' },
  { name: en ? 'Pricing' : 'Harga', item: pricingPaths[lang] },
]
const title = en ? 'Villa management plans and pricing' : 'Harga Paket Pengelolaan Villa'
const description = en
  ? 'Compare KoriStay Starter, Professional and Business plans by monthly and annual cost, property limits, total units and staff accounts.'
  : 'Bandingkan harga bulanan dan tahunan paket Starter, Professional, dan Business KoriStay beserta batas properti, total unit, dan akun staf.'
const rows = [
  { label: en ? 'Monthly price' : 'Harga per bulan', values: plans.map((p) => rupiah(p.monthly)) },
  {
    label: en ? 'Annual price' : 'Harga per tahun',
    values: plans.map((p) => rupiah(p.monthly * paidMonths)),
  },
  {
    label: en ? 'Annual savings' : 'Hemat per tahun',
    values: plans.map((p) => rupiah(p.monthly * (12 - paidMonths))),
  },
  { label: en ? 'Properties' : 'Properti', values: plans.map((p) => p.properties) },
  { label: en ? 'Total units' : 'Total unit', values: plans.map((p) => p.units) },
  {
    label: en ? 'Staff accounts' : 'Akun staf',
    values: plans.map((p) => p.staff ?? (en ? 'Unlimited' : 'Tanpa batas')),
  },
]
</script>
<template>
  <div class="prices">
    <MarketingPageTools
      :lang="lang"
      :paths="pricingPaths"
      :title="title"
      :description="description"
      photo="pool"
      :crumbs="crumbs"
    />
    <PricingPlans detail :en="en" />
    <section id="comparison">
      <h2 class="ks-title">{{ en ? 'Compare plans' : 'Bandingkan paket' }}</h2>
      <p>
        {{
          en
            ? 'The annual price covers 12 months for the cost of ' + paidMonths + ' monthly payments.'
            : 'Paket tahunan berlaku 12 bulan dengan biaya setara ' + paidMonths + ' bulan.'
        }}
      </p>
      <table>
        <caption class="sr-only">
          {{
            en ? 'Plan prices and limits' : 'Harga dan batas tiap paket'
          }}
        </caption>
        <thead>
          <tr>
            <th scope="col">{{ en ? 'Plan details' : 'Rincian paket' }}</th>
            <th v-for="plan in plans" :key="plan.name" scope="col">{{ plan.name }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row.label">
            <th scope="row">{{ row.label }}</th>
            <td v-for="(value, index) in row.values" :key="index">{{ value }}</td>
          </tr>
        </tbody>
      </table>
      <p class="note">
        {{
          en
            ? 'These prices, savings and limits are preliminary and may change before launch.'
            : 'Harga, penghematan, dan batas paket masih berupa pratinjau dan dapat berubah sebelum peluncuran.'
        }}
      </p>
    </section>
    <section class="example">
      <div>
        <h2>{{ en ? 'How do I count units?' : 'Bagaimana menghitung unit?' }}</h2>
        <p>
          {{
            en
              ? 'Count each place guests can book separately. A single location with three individually bookable villas counts as one property and three units.'
              : 'Hitung setiap tempat menginap yang bisa dipesan terpisah. Satu lokasi dengan tiga villa yang masing-masing disewakan terpisah dihitung sebagai satu properti dan tiga unit.'
          }}
        </p>
      </div>
      <div class="actions">
        <NuxtLink :to="featurePath(lang)"
          >{{ en ? 'Explore features' : 'Jelajahi fitur' }}<ArrowRight :size="17"
        /></NuxtLink>
        <NuxtLink :to="guidePaths[lang]"
          >{{ en ? 'How it works' : 'Cara kerja' }}<ArrowRight :size="17"
        /></NuxtLink>
      </div>
    </section>
  </div>
</template>
<style scoped>
.prices {
  width: min(88%, 1340px);
  margin: auto;
  padding-bottom: var(--ks-section);
}
#comparison {
  margin-top: var(--ks-section);
  scroll-margin-top: calc(var(--nav-height) + 3 * var(--ks-space));
}
.ks-title {
  margin-bottom: var(--ks-space);
}
p {
  font-size: var(--ks-body);
  line-height: 1.7;
  color: var(--muted);
}
table {
  width: 100%;
  margin: calc(3 * var(--ks-space)) 0 calc(2 * var(--ks-space));
  border-spacing: 0;
  border-collapse: separate;
  table-layout: fixed;
  font-size: clamp(14px, 1.1vw, 17px);
  text-align: center;
}
th,
td {
  padding: calc(2 * var(--ks-space)) var(--ks-space);
  border-bottom: 1px solid var(--ks-line);
}
th {
  font-weight: 500;
}
thead th {
  background: var(--ks-ink);
  color: white;
}
thead th:first-child {
  border-top-left-radius: var(--ks-radius);
}
thead th:last-child {
  border-top-right-radius: var(--ks-radius);
}
th:first-child {
  text-align: left;
  padding-left: calc(2 * var(--ks-space));
}
tbody tr:nth-child(3) {
  color: var(--green);
  background: var(--ks-sage);
  font-weight: 500;
}
.note {
  font-size: 13px;
}
.example {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: calc(4 * var(--ks-space));
  margin-top: calc(var(--ks-section) * 0.6);
  background: var(--ks-sage);
  border-radius: var(--ks-radius);
  padding: clamp(22px, 3.5vw, 56px);
}
.example h2 {
  font-weight: 500;
  font-size: clamp(22px, 2vw, 32px);
  letter-spacing: -0.035em;
  margin-bottom: var(--ks-space);
}
.example p {
  max-width: 65ch;
}
.actions {
  display: grid;
  gap: calc(2 * var(--ks-space));
}
a {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: calc(3 * var(--ks-space));
  color: var(--green);
  white-space: nowrap;
  font-size: 14px;
  font-weight: 500;
}
a:hover {
  text-decoration: underline;
}
@media (max-width: 760px) {
  .example {
    align-items: start;
    flex-direction: column;
  }
  table {
    font-size: clamp(11px, 3.2vw, 14px);
  }
  tr {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
  thead th:first-child {
    display: none;
  }
  thead th:nth-child(2) {
    border-top-left-radius: var(--ks-radius);
  }
  tbody th:first-child {
    grid-column: 1/-1;
    text-align: center;
    border: 0;
    padding: calc(1.5 * var(--ks-space)) 0 0;
    font-size: 13px;
    color: var(--muted);
  }
  th,
  td {
    padding-inline: 0;
  }
  td {
    padding-top: var(--ks-space);
  }
}
</style>
