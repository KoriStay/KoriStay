<script setup lang="ts">
import { useMarketingSession } from '~/features/account/composables/useMarketingUser'
import LanguageToggle from '~/features/localization/components/LanguageToggle.vue'
import type { LocalePaths } from '~/features/localization/types/locale'
import { ArrowUpRight, Menu, X } from '@lucide/vue'
const props = defineProps<{
  links: { label: string; id: string; href: string }[]
  home: boolean
  languagePaths?: LocalePaths
  en: boolean
}>()
const { consoleUrl } = useRuntimeConfig().public
const userName = useMarketingSession()
const route = useRoute()
const ready = ref(false)
const menu = ref(false)
const navigation = ref<HTMLElement>()
function dismissMenu(event: FocusEvent) {
  const next = event.relatedTarget
  if (next instanceof Node && next !== trigger.value && !navigation.value?.contains(next))
    menu.value = false
}
const trigger = ref<HTMLButtonElement>()
function closeMenu() {
  if (!menu.value) return
  menu.value = false
  trigger.value?.focus()
}
const scrolled = ref(false)
const activeSection = ref('beranda')
function updateNavigation() {
  if (menu.value && window.innerWidth > 860) menu.value = false
  if (!props.home) return
  scrolled.value = window.scrollY > 8
  const atBottom = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2
  const marker = Math.max(100, window.innerHeight * 0.32)
  const currentSection = props.links.findLast(({ id }) => {
    const section = document.getElementById(id)
    return section && section.getBoundingClientRect().top <= marker
  })
  activeSection.value = atBottom ? 'faq' : (currentSection?.id ?? '')
}
watch(
  () => route.path,
  () => {
    menu.value = false
    if (props.home) updateNavigation()
  },
  { flush: 'post' },
)
onMounted(() => {
  ready.value = true
  updateNavigation()
  window.addEventListener('scroll', updateNavigation, { passive: true })
  window.addEventListener('resize', updateNavigation)
})
onUnmounted(() => {
  window.removeEventListener('scroll', updateNavigation)
  window.removeEventListener('resize', updateNavigation)
})
</script>

<template>
  <header :class="{ scrolled: !home || scrolled }" @keydown.esc="closeMenu" @focusout="dismissMenu">
    <NuxtLink
      :to="home ? '#beranda' : en ? '/en' : '/'"
      class="mark"
      :aria-label="en ? 'KoriStay home' : 'Beranda KoriStay'"
      @click="menu = false"
    />
    <button
      v-if="ready"
      ref="trigger"
      type="button"
      class="menu"
      aria-controls="navigation"
      :aria-expanded="menu"
      aria-label="Menu"
      @click="menu = !menu"
    >
      <X v-if="menu" /><Menu v-else />
    </button>
    <a v-else class="menu" href="#quick-links" aria-label="Menu"><Menu /></a>
    <nav
      id="navigation"
      ref="navigation"
      :class="{ open: menu }"
      :aria-label="en ? 'Main navigation' : 'Navigasi utama'"
    >
      <NuxtLink
        v-for="link in links"
        :key="link.id"
        :to="link.href"
        :aria-current="
          home
            ? activeSection === link.id
              ? 'location'
              : undefined
            : route.path === link.href ||
                (link.id !== 'beranda' && route.path.startsWith(link.href + '/'))
              ? 'page'
              : undefined
        "
        @click="menu = false"
        >{{ link.label }}</NuxtLink
      >
    </nav>
    <div class="header-actions">
      <LanguageToggle v-if="languagePaths" :paths="languagePaths" :en="en" />
      <a class="login" :class="{ account: userName }" :href="consoleUrl" :title="userName || undefined">
        <template v-if="userName">
          <span class="avatar" aria-hidden="true">{{ Array.from(userName)[0]?.toUpperCase() }}</span>
          <span class="name" dir="auto">{{ userName }}</span>
        </template>
        <template v-else>{{ en ? 'Log in' : 'Masuk' }}</template>
        <ArrowUpRight :size="18" aria-hidden="true" />
      </a>
    </div>
  </header>
</template>

<style scoped>
nav,
a,
button {
  display: flex;
  align-items: center;
}
header {
  display: grid;
  align-items: center;
  grid-template-columns: 1fr auto 1fr;
  gap: 20px;
  height: var(--nav-height);
  position: fixed;
  inset: 0 0 auto;
  z-index: 10;
  padding-inline: 6%;
  color: white;
  transition: color 180ms ease;
}
header::before {
  content: '';
  position: absolute;
  inset: 0;
  z-index: -1;
  background: white;
  box-shadow: 0 1px 12px #10261a12;
  transform: translateY(-105%);
  transition: transform 240ms ease;
}
header.scrolled::before {
  transform: translateY(0);
}
header.scrolled {
  --language-active-bg: var(--green);
  --language-active-text: white;
  color: black;
}
.mark {
  width: 37px;
  height: 40px;
  background: currentColor;
  mask: url('/mark.svg') center / contain no-repeat;
  transition: color 180ms ease;
}
.scrolled .mark,
.scrolled nav a[aria-current],
nav.open a[aria-current] {
  color: var(--green);
}
@media (prefers-reduced-motion: reduce) {
  header::before,
  nav a::after {
    transition: none;
  }
}
nav {
  gap: clamp(20px, 2.4vw, 40px);
}
a,
button {
  font-size: 14px;
  font-weight: 500;
  gap: 10px;
}
nav a {
  white-space: nowrap;
  position: relative;
  min-height: 44px;
}
nav a::after {
  content: '';
  position: absolute;
  inset: auto 0 5px;
  height: 2px;
  border-radius: var(--ks-pill);
  background: currentColor;
  transform: scaleX(0);
  transition: transform 180ms ease;
}
nav a:is(:hover, [aria-current])::after {
  transform: scaleX(1);
}
.header-actions {
  display: flex;
  align-items: center;
  justify-self: end;
  gap: 16px;
}
.login {
  white-space: nowrap;
  border-radius: var(--ks-pill);
  padding: 11px 21px;
  background: white;
  color: #172d22;
  gap: 17px;
  border: 1px solid transparent;
  transition:
    border-color 200ms,
    background 200ms,
    color 200ms;
}
.scrolled .login {
  border-color: black;
  color: black;
}
.scrolled .login:is(:hover, :focus-visible) {
  background: var(--green);
  border-color: var(--green);
  color: white;
}
.scrolled .login:is(:hover, :focus-visible) .avatar {
  background: white;
  color: var(--green);
}
.login:hover {
  background: var(--ks-lime);
}
.menu {
  display: none;
}
@media (max-width: 1099px) {
  header {
    padding-inline: 4%;
    grid-template-columns: auto 1fr auto;
  }
  nav {
    justify-content: center;
    gap: 2vw;
  }
  .login {
    padding: 10px 16px;
    gap: 8px;
  }
}
@media (max-width: 860px) {
  header {
    gap: 10px;
  }
  .mark {
    width: 30px;
    height: 33px;
  }
  .header-actions {
    gap: 10px;
  }
  .menu {
    order: 1;
    justify-content: center;
    width: 40px;
    height: 44px;
    display: flex;
  }
  .login {
    font-size: 13px;
    padding: 10px 15px;
  }
  nav {
    display: none;
    position: absolute;
    inset: calc(100% - 4px) 4% auto;
    max-height: calc(100dvh - var(--nav-height) - 12px);
    overflow-y: auto;
    background: white;
    color: var(--ks-ink);
    padding: 10px;
    border-radius: 16px;
    box-shadow: 0 12px 32px #10261a26;
  }
  nav.open {
    display: grid;
    gap: 2px;
    justify-content: stretch;
  }
  nav a {
    padding-inline: 16px;
    border-radius: 10px;
  }
  nav a::after {
    display: none;
  }
  nav a:is(:hover, [aria-current]) {
    background: var(--ks-sage);
  }
}
@media (max-width: 380px) {
  header,
  .header-actions {
    gap: 6px;
  }
  .login svg {
    display: none;
  }
  .login {
    padding: 10px 12px;
  }
}
.login.account {
  gap: 8px;
  padding: 6px 14px 6px 6px;
}
.avatar {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border-radius: 50%;
  background: var(--green);
  color: white;
  font-weight: 600;
}
.name {
  max-width: clamp(62px, calc(46vw - 405px), 142px);
  overflow: hidden;
  text-overflow: ellipsis;
}
@media (max-width: 860px) {
  .name {
    max-width: clamp(50px, calc(92vw - 270px), 142px);
  }
}
@media (scripting: none) {
  header {
    position: absolute;
  }
}
</style>
