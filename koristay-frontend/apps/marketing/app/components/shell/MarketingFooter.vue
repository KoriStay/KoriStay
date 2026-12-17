<script setup lang="ts">
import { MapPin, ArrowUpRight, Landmark, CreditCard } from '@lucide/vue'
import whatsapp from 'bootstrap-icons/icons/whatsapp.svg?url'
import instagram from 'bootstrap-icons/icons/instagram.svg?url'
import tiktok from 'bootstrap-icons/icons/tiktok.svg?url'
import threads from 'bootstrap-icons/icons/threads.svg?url'
import email from 'bootstrap-icons/icons/envelope.svg?url'

const props = defineProps<{ links: { label: string; id: string; href: string }[]; en: boolean }>()
const config = useRuntimeConfig().public
const demoUrl = computed(() => (props.en ? new URL('/en', config.villaUrl).href : config.villaUrl))
const year = new Date().getFullYear()
const contacts = [
  { label: 'WhatsApp', icon: whatsapp, url: config.whatsapp },
  { label: 'Instagram', icon: instagram, url: config.instagram },
  { label: 'TikTok', icon: tiktok, url: config.tiktok },
  { label: 'Threads', icon: threads, url: config.threads },
  { label: 'Email', icon: email, url: config.email ? 'mailto:' + config.email : '' },
]
const payments = [
  { name: 'GoPay', logo: '/payments/gopay.png' },
  { name: 'Virtual Account', icon: Landmark },
  { name: 'QRIS', logo: '/payments/qris.png' },
  { name: 'Credit Card', icon: CreditCard },
  { name: 'BNI', logo: '/payments/bni.png' },
  { name: 'BRI', logo: '/payments/bri.png' },
  { name: 'Mandiri', logo: '/payments/mandiri.png' },
  { name: 'Permata', logo: '/payments/permata.png' },
]
</script>

<template>
  <footer>
    <div class="columns">
      <div class="brand">
        <NuxtLink :to="en ? '/en' : '/'" aria-label="KoriStay"><KoriBrand /></NuxtLink>
        <p>
          {{
            en
              ? 'Manage villas across Indonesia in one place.'
              : 'Kelola villa Anda di seluruh Indonesia dari satu tempat.'
          }}
        </p>
        <ul class="contacts" :aria-label="en ? 'Contact and social media' : 'Kontak dan media sosial'">
          <li v-for="contact in contacts" :key="contact.label">
            <component
              :is="contact.url ? 'a' : 'span'"
              :href="contact.url || undefined"
              :title="contact.label"
            >
              <img :src="contact.icon" width="19" height="19" :alt="contact.label" />
            </component>
          </li>
        </ul>
      </div>
      <nav id="quick-links" tabindex="-1" aria-label="Quick Links">
        <h2>Quick Links</h2>
        <NuxtLink v-for="link in links" :key="link.id" :to="link.href">{{ link.label }}</NuxtLink>
        <a :href="demoUrl">{{ en ? 'Demo website' : 'Contoh website' }} <ArrowUpRight :size="15" /></a>
      </nav>
      <section>
        <h2>{{ en ? 'Payment methods' : 'Metode pembayaran' }}</h2>
        <ul class="payments">
          <li v-for="payment in payments" :key="payment.name">
            <img
              v-if="payment.logo"
              :src="payment.logo"
              :alt="payment.name"
              width="100"
              height="24"
              loading="lazy"
            />
            <template v-else>
              <component :is="payment.icon" :size="17" aria-hidden="true" />
              {{ payment.name }}
            </template>
          </li>
        </ul>
      </section>
    </div>
    <div class="bottom">
      <small>© {{ year }} KoriStay. {{ en ? 'All rights reserved.' : 'Hak cipta dilindungi.' }}</small>
      <span><MapPin :size="15" /> Indonesia</span>
    </div>
  </footer>
</template>

<style scoped>
footer {
  background: #101e19;
  color: #c2d0c9;
  padding: 0 max(6%, (100% - 1480px) / 2);
  font-size: 14px;
}
.columns {
  display: grid;
  grid-template-columns: 1fr 0.65fr 1.65fr;
  gap: 5vw;
  padding: 64px 0 54px;
}
h2 {
  color: white;
  font-weight: 600;
  font-size: 16px;
  margin: 4px 0 20px;
}
a,
.bottom,
.bottom span,
.contacts,
.payments li {
  display: flex;
  align-items: center;
  gap: 6px;
}
a {
  width: fit-content;
}
a:hover {
  color: #e0f6b8;
}
p {
  line-height: 1.75;
  max-width: 265px;
  margin: 18px 0 22px;
}
.contacts {
  gap: 10px;
}
.contacts :is(a, span) {
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  border: 1px solid #ffffff38;
  border-radius: 50%;
}
.contacts img {
  filter: invert(1);
}
.contacts a:hover {
  background: #216a3c;
}
nav a + a {
  margin-top: 12px;
}
.payments {
  display: grid;
  grid-template-columns: 1fr 1.35fr 1.25fr 1.15fr;
  gap: 8px;
}
.payments li {
  justify-content: center;
  background: white;
  border: 1px solid #ffffff26;
  border-radius: 8px;
  min-height: 44px;
  font-weight: 500;
  color: #102f2a;
  padding: 6px;
  font-size: clamp(11px, 1vw, 13px);
}
.payments img {
  object-fit: contain;
  width: 100%;
  max-width: 94px;
  height: 22px;
}
.payments img[alt='QRIS'] {
  max-width: 120px;
}
.payments img[alt='BRI'] {
  height: 20px;
}
.payments svg {
  color: #165b48;
}
.bottom {
  border-top: 1px solid #ffffff24;
  justify-content: space-between;
  padding: 24px 0;
  font-size: 13px;
}
small {
  font-size: inherit;
}
@media (max-width: 1120px) {
  .columns {
    grid-template-columns: 1fr 0.65fr 1.2fr;
    gap: 4vw;
  }
  .payments {
    grid-template-columns: 1fr 1.35fr;
  }
}
@media (max-width: 820px) {
  .columns {
    grid-template-columns: 1fr 0.65fr;
    gap: 32px;
    padding: 44px 0 36px;
  }
  section {
    grid-column: 1 / -1;
  }
  .payments {
    grid-template-columns: 1fr 1.35fr 1.25fr 1.15fr;
  }
}
@media (max-width: 560px) {
  .columns {
    grid-template-columns: 1fr;
  }
  .payments {
    grid-template-columns: 1fr 1.35fr;
  }
  nav {
    display: grid;
    grid-template-columns: 1fr 1.35fr;
    gap: 12px 8px;
  }
  nav h2 {
    grid-column: 1 / -1;
    margin-bottom: 4px;
  }
  nav a + a {
    margin: 0;
  }
  .bottom {
    flex-wrap: wrap;
    font-size: 11px;
    gap: 12px;
  }
}
</style>
