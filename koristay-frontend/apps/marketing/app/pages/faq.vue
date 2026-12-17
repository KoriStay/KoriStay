<script setup lang="ts">
import FaqList from '~/features/faq/components/FaqList.vue'
import { ArrowRight, BookOpen, Users, Globe2, Wallet, Search, X } from '@lucide/vue'
import { faqPaths } from '~/features/faq/data/faqPaths'
import { faqGroups } from '~/features/faq/data/faq'
definePageMeta({ alias: '/en/faq', key: (route) => route.path })
const en = useRoute().path.startsWith('/en/')
const lang = en ? 'en' : 'id'
const crumbs = [
  { name: en ? 'Home' : 'Beranda', item: '/' },
  { name: 'FAQ', item: faqPaths[lang] },
]
const title = en ? 'Frequently asked questions for villa owners' : 'Pertanyaan Umum untuk Pemilik Villa'
const description = en
  ? 'Find answers about KoriStay invitations, staff permissions, villa websites, reservations, subscription plans and direct booking fees.'
  : 'Temukan jawaban tentang undangan KoriStay, akses staf, website villa, reservasi, harga paket, dan biaya pemesanan langsung.'
const groups = faqGroups(lang)
const icons = [BookOpen, Users, Globe2, Wallet]
const questions = groups.flatMap((group) => group.items)
const query = ref('')
const search = ref<HTMLInputElement>()
const ready = ref(false)
onMounted(() => (ready.value = true))
const term = computed(() => query.value.trim().toLowerCase())
const results = computed(() =>
  groups
    .map((group, index) => ({
      ...group,
      icon: icons[index],
      items: group.items.filter((item) =>
        [group.title, item.question, item.answer].some((value) =>
          value.toLowerCase().includes(term.value),
        ),
      ),
    }))
    .filter((group) => group.items.length),
)
const count = computed(() => results.value.reduce((sum, g) => sum + g.items.length, 0))
const feedback = computed(() => {
  if (!term.value) return ''
  if (!count.value)
    return en ? 'No results. Try another keyword.' : 'Tidak ada hasil. Coba kata kunci lain.'
  return en ? count.value + (count.value === 1 ? ' result' : ' results') : count.value + ' hasil'
})
function clearSearch() {
  query.value = ''
  search.value?.focus()
}
</script>
<template>
  <div class="help">
    <MarketingPageTools
      :lang="lang"
      :paths="faqPaths"
      :title="title"
      :description="description"
      :crumbs="crumbs"
      photo="terrace"
      :faq="questions"
    />
    <div class="intro">
      <div class="ks-eyebrow">FAQ</div>
      <h1>{{ en ? 'Frequently asked questions' : 'Pertanyaan umum' }}</h1>
      <div v-if="ready" class="search" role="search">
        <Search :size="21" aria-hidden="true" />
        <input
          ref="search"
          v-model="query"
          type="search"
          :aria-label="en ? 'Search questions and answers' : 'Cari pertanyaan dan jawaban'"
          :placeholder="en ? 'Search by topic or keyword' : 'Cari topik atau kata kunci'"
          @keydown.esc="clearSearch"
        />
        <button
          v-if="query"
          type="button"
          :aria-label="en ? 'Clear search' : 'Hapus pencarian'"
          @click="clearSearch"
        >
          <X :size="19" />
        </button>
      </div>
      <p v-else class="fallback">
        {{
          en
            ? 'Choose a topic or expand a question below.'
            : 'Pilih topik atau buka pertanyaan di bawah ini.'
        }}
      </p>
    </div>
    <div class="content">
      <nav :aria-label="en ? 'Topics' : 'Topik'">
        <div class="ks-eyebrow">{{ en ? 'Topics' : 'Topik' }}</div>
        <a v-for="group in results" :key="group.id" :href="'#' + group.id"
          ><component :is="group.icon" :size="19" aria-hidden="true" />{{ group.title }}</a
        >
        <button v-if="term" type="button" @click="clearSearch">
          {{ en ? 'Show all topics' : 'Lihat semua topik' }}
        </button>
      </nav>
      <div>
        <p role="status" :class="{ feedback: term }">
          {{ feedback }}
        </p>
        <section v-for="group in results" :id="group.id" :key="group.id">
          <h2>{{ group.title }}</h2>
          <FaqList :questions="group.items" />
          <NuxtLink class="more" :to="group.href">{{ group.link }} <ArrowRight :size="17" /></NuxtLink>
        </section>
      </div>
    </div>
  </div>
</template>
<style scoped>
.help {
  width: min(88%, 1340px);
  margin: auto;
  padding-bottom: var(--ks-section);
  --offset: calc(var(--nav-height) + 3 * var(--ks-space));
}
.intro {
  margin: calc(3 * var(--ks-space)) 0 clamp(36px, 4vw, 64px);
  text-align: center;
  background: var(--ks-sage);
  border-radius: var(--ks-radius);
  padding: clamp(28px, 3.5vw, 58px) 5%;
}
.intro .ks-eyebrow {
  justify-content: center;
}
.intro .ks-eyebrow:after {
  content: '';
  width: 34px;
  height: 2px;
  background: currentColor;
}
h1 {
  font-weight: 600;
  font-size: clamp(36px, 4.5vw, 70px);
  line-height: 1.1;
  letter-spacing: -0.055em;
  text-wrap: balance;
  margin: calc(2 * var(--ks-space)) 0 calc(3 * var(--ks-space));
}
.search,
.fallback {
  max-width: 600px;
  margin: auto;
  display: flex;
  align-items: center;
  height: 56px;
  color: var(--muted);
}
.fallback {
  justify-content: center;
}
.search {
  background: white;
  border: 1px solid var(--ks-line);
  border-radius: var(--ks-pill);
  padding-inline: calc(2.5 * var(--ks-space));
  gap: calc(1.5 * var(--ks-space));
}
.search:focus-within {
  outline: 2px solid var(--green);
}
input {
  outline: none;
  min-width: 0;
  flex: 1;
  color: var(--ks-ink);
  font-size: 16px;
}
input::placeholder {
  color: var(--muted);
}
input::-webkit-search-cancel-button {
  display: none;
}
.content {
  display: grid;
  grid-template-columns: 30% 1fr;
  gap: 7%;
  align-items: start;
  margin-inline: 4%;
}
nav {
  position: sticky;
  top: var(--offset);
}
nav .ks-eyebrow {
  margin-bottom: calc(2 * var(--ks-space));
}
nav a,
.more {
  display: flex;
  align-items: center;
  gap: calc(1.5 * var(--ks-space));
  font-weight: 500;
  font-size: 14px;
}
nav a {
  padding-block: calc(2 * var(--ks-space));
  border-bottom: 1px solid var(--ks-line);
}
nav svg {
  flex: none;
  color: var(--green);
}
.more,
nav button,
.feedback {
  margin-top: calc(2 * var(--ks-space));
  color: var(--green);
  font-size: 14px;
  font-weight: 500;
  width: fit-content;
}
a:hover,
nav button:hover {
  text-decoration: underline;
  text-underline-offset: 4px;
}
.feedback {
  margin: 0 0 calc(2 * var(--ks-space));
}
section {
  scroll-margin-top: var(--offset);
}
section + section {
  margin-top: clamp(40px, 4vw, 64px);
}
h2 {
  font-weight: 500;
  font-size: clamp(24px, 2vw, 32px);
  letter-spacing: -0.04em;
  line-height: 1.25;
  margin-bottom: calc(2 * var(--ks-space));
}
@media (max-width: 900px) {
  .content {
    margin: 0;
    gap: 4%;
  }
}
@media (max-width: 760px) {
  .content {
    display: block;
  }
  nav {
    position: static;
    display: flex;
    flex-wrap: wrap;
    gap: var(--ks-space);
    margin-bottom: calc(4 * var(--ks-space));
  }
  nav .ks-eyebrow {
    width: 100%;
    margin-bottom: var(--ks-space);
  }
  nav a {
    font-size: 13px;
    border: 0;
    border-radius: var(--ks-pill);
    background: var(--ks-sage);
    padding: calc(1.5 * var(--ks-space));
    gap: var(--ks-space);
  }
  nav button {
    margin: 0;
    padding: var(--ks-space);
  }
  .search {
    gap: var(--ks-space);
    padding-inline: calc(1.5 * var(--ks-space));
  }
  input::placeholder {
    font-size: 13px;
  }
}
</style>
