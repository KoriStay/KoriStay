<script setup lang="ts">
import { ArrowRight, ArrowUpRight, MailOpen, Users, KeyRound } from '@lucide/vue'
import { guidePaths } from '~/features/guide/data/guide'
import { featurePath, features } from '~/features/product-features/data/features'

definePageMeta({ alias: '/en/how-it-works', key: (route) => route.path })
const en = useRoute().path.startsWith('/en/')
const lang = en ? 'en' : 'id'
const { consoleUrl } = useRuntimeConfig().public
const name = en ? 'How it works' : 'Cara kerja'
const crumbs = [
  { name: en ? 'Home' : 'Beranda', item: '/' },
  { name, item: guidePaths[lang] },
]
const description = en
  ? 'Follow the villa owner’s guide to accepting a KoriStay invitation, assigning staff to properties and checking in your first guests.'
  : 'Panduan pemilik villa untuk menerima undangan KoriStay, mengatur akses staf di setiap properti, dan mencatat check-in tamu pertama.'
const steps = [
  {
    icon: MailOpen,
    id: en ? 'invitation' : 'undangan',
    title: en ? 'Accept your invitation' : 'Terima undangan',
    text: en
      ? 'The KoriStay team creates a workspace for your business and emails an invitation to the owner. Open the link and sign in with the email address that received it.'
      : 'Tim KoriStay membuat workspace untuk bisnis Anda dan mengirim undangan ke email pemilik. Buka tautan undangan lalu masuk dengan alamat email yang menerima undangan.',
    tip: en
      ? 'If you manage more than one business, select the workspace named in the invitation before adding a property.'
      : 'Jika Anda mengelola beberapa bisnis, pilih workspace yang namanya sesuai dengan undangan sebelum menambahkan properti.',
  },
  {
    icon: Users,
    id: en ? 'team' : 'tim',
    title: en ? 'Set up your villa and team' : 'Siapkan villa dan tim',
    text: en
      ? 'Add your villa under Properties. Under Units, select an unassigned unit and check the property name before confirming. The link is permanent.'
      : 'Buka menu Properti dan pilih Tambah properti. Di menu Unit, pilih unit yang belum terhubung. Periksa kembali nama properti sebelum menyimpan karena kaitan ini bersifat permanen.',
    tip: en
      ? 'Create a role with the permissions needed for each job. Invite staff by email and assign them to the properties where they work.'
      : 'Buat peran sesuai tugas staf. Misalnya, beri resepsionis izin melihat reservasi dan mencatat check-in. Undang staf lewat email dan batasi aksesnya ke villa tempat ia bekerja.',
    feature: 'team',
    link: en ? 'Explore team access' : 'Pelajari akses tim',
  },
  {
    icon: KeyRound,
    id: 'check-in',
    title: en ? 'Welcome your guests' : 'Sambut tamu',
    text: en
      ? 'Open Reservations and check the guest name, stay dates and unit against the booking. Confirm pending bookings once the details match.'
      : 'Buka menu Reservasi. Cocokkan nama tamu, tanggal menginap, dan unit dengan pesanan. Jika statusnya masih menunggu dan data sudah sesuai, konfirmasi reservasi.',
    tip: en
      ? 'When guests arrive, check them in on the confirmed reservation. After they check out, mark the stay as complete.'
      : 'Saat tamu tiba, pilih Check-in pada reservasi yang sudah dikonfirmasi. Setelah tamu check-out, pilih Selesai untuk menutup reservasi.',
    feature: 'calendar',
    link: en ? 'Explore reservations' : 'Pelajari reservasi',
  },
]
</script>
<template>
  <div class="guide">
    <MarketingPageTools
      :lang="lang"
      :paths="guidePaths"
      :title="en ? 'How KoriStay works for villa owners' : 'Cara Kerja KoriStay untuk Pemilik Villa'"
      :description="description"
      photo="ocean"
      :crumbs="crumbs"
    />
    <section class="cover">
      <img
        src="/images/ocean.webp"
        srcset="/images/ocean-sm.webp 820w, /images/ocean.webp 1820w"
        sizes="(max-width: 1523px) 88vw, 1340px"
        width="1820"
        height="1180"
        :alt="en ? 'Villa bedroom overlooking the ocean' : 'Kamar villa dengan teras menghadap laut'"
        fetchpriority="high"
      />
      <div class="ks-eyebrow">{{ en ? 'How KoriStay works' : 'Cara kerja KoriStay' }}</div>
      <h1>{{ en ? 'From invitation to check-in.' : 'Dari undangan sampai check-in.' }}</h1>
      <p>
        {{
          en
            ? 'Three steps to set up your villa, bring your team on board and welcome your first guests.'
            : 'Tiga langkah untuk menyiapkan villa, mengatur akses tim, dan menyambut tamu pertama Anda.'
        }}
      </p>
    </section>
    <div class="body">
      <nav :aria-label="en ? 'Guide contents' : 'Daftar isi'">
        <div class="ks-eyebrow">{{ en ? 'Owner guide' : 'Panduan pemilik' }}</div>
        <a v-for="(step, i) in steps" :key="step.id" :href="'#' + step.id"
          ><span>0{{ i + 1 }}</span
          >{{ step.title }}</a
        >
      </nav>
      <div>
        <section v-for="step in steps" :id="step.id" :key="step.id" class="step">
          <h2>
            <span><component :is="step.icon" :size="24" :stroke-width="1.7" /></span>{{ step.title }}
          </h2>
          <p>{{ step.text }}</p>
          <p>{{ step.tip }}</p>
          <NuxtLink
            v-if="step.feature"
            :to="
              featurePath(
                lang,
                features.find((f) => f.key === step.feature),
              )
            "
            >{{ step.link }} <ArrowRight :size="17"
          /></NuxtLink>
        </section>
        <div class="start">
          <h2>{{ en ? 'Already invited?' : 'Sudah dapat undangan?' }}</h2>
          <a class="ks-button" :href="consoleUrl"
            >{{ en ? 'Open workspace' : 'Masuk ke workspace' }} <ArrowUpRight :size="18"
          /></a>
        </div>
      </div>
    </div>
  </div>
</template>
<style scoped>
.guide {
  width: min(88%, 1340px);
  margin: auto;
  padding-bottom: var(--ks-section);
  --pad: clamp(24px, 4.5vw, 72px);
}
.cover {
  position: relative;
  isolation: isolate;
  overflow: hidden;
  border-radius: var(--ks-radius);
  color: white;
  padding: var(--pad);
  margin: calc(3 * var(--ks-space)) 0 var(--pad);
  background: var(--ks-ink);
}
.cover img,
.cover::after {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  z-index: -2;
}
.cover::after {
  content: '';
  z-index: -1;
  background: linear-gradient(95deg, rgb(8 30 22 / 93%), rgb(8 30 22 / 65%) 57%, transparent 95%);
}
.cover .ks-eyebrow {
  color: var(--ks-lime);
}
h1 {
  font-size: clamp(36px, 5.1vw, 78px);
  font-weight: 600;
  line-height: 1.08;
  letter-spacing: -0.057em;
  max-width: 16ch;
  margin: calc(3 * var(--ks-space)) 0;
  text-wrap: balance;
}
p {
  line-height: 1.75;
  text-wrap: pretty;
  font-size: clamp(15px, 1.14vw, 18px);
}
.cover p {
  max-width: 49ch;
}
.body {
  display: grid;
  grid-template-columns: 30% 1fr;
  gap: 7%;
  align-items: start;
  margin-inline: 4%;
  --top: calc(var(--nav-height) + 3 * var(--ks-space));
}
nav {
  position: sticky;
  top: var(--top);
  background: var(--ks-sage);
  padding: clamp(20px, 2.4vw, 40px);
  border-radius: var(--ks-radius);
}
nav .ks-eyebrow {
  margin-bottom: calc(2 * var(--ks-space));
}
a,
h2 {
  display: flex;
  align-items: center;
  gap: calc(2 * var(--ks-space));
  font-weight: 500;
}
nav a {
  padding: calc(2 * var(--ks-space)) 0;
  font-size: clamp(14px, 1.05vw, 17px);
}
nav a + a {
  border-top: 1px solid var(--ks-line);
}
nav span,
.step a {
  color: var(--green);
}
nav a:hover,
.step a:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}
.step {
  scroll-margin-top: var(--top);
  padding-bottom: calc(4 * var(--ks-space));
}
.step + .step {
  border-top: 1px solid var(--ks-line);
  padding-top: calc(4 * var(--ks-space));
}
h2 {
  font-size: clamp(24px, 2.35vw, 38px);
  letter-spacing: -0.045em;
  line-height: 1.2;
}
h2 span {
  border-radius: 50%;
  background: var(--ks-sage);
  color: var(--green);
  padding: calc(1.5 * var(--ks-space));
}
.step p,
.step a {
  margin-top: calc(2 * var(--ks-space));
}
.step p {
  color: var(--muted);
}
.step a {
  width: fit-content;
  font-size: 14px;
}
.start {
  background: var(--ks-ink);
  color: white;
  padding: calc(4 * var(--ks-space));
  border-radius: var(--ks-radius);
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: calc(2 * var(--ks-space));
  flex-wrap: wrap;
}
.start h2 {
  font-size: clamp(21px, 1.6vw, 26px);
}
@media (max-width: 1050px) {
  .body {
    margin: 0;
    gap: 4%;
    grid-template-columns: 34% 1fr;
  }
}
@media (max-width: 760px) {
  .body {
    display: block;
  }
  nav {
    position: static;
    margin-bottom: var(--pad);
  }
  .cover::after {
    background: linear-gradient(15deg, rgb(8 30 22 / 94%), rgb(8 30 22 / 53%));
  }
  .cover {
    padding-top: calc(9 * var(--ks-space));
  }
  .start {
    padding: var(--pad);
  }
}
</style>
