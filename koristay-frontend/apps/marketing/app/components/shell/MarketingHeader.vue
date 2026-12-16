<script setup lang="ts">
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
const activeSection = ref('')
function updateNavigation() {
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
    <a
      :href="home ? '#beranda' : en ? '/en' : '/'"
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
      <a
        v-for="link in links"
        :key="link.id"
        :href="link.href"
        :aria-current="
          home
            ? activeSection === link.id
              ? 'location'
              : undefined
            : route.path === link.href || route.path.startsWith(link.href + '/')
              ? 'page'
              : undefined
        "
        @click="menu = false"
        >{{ link.label }}</a
      >
    </nav>
    <div class="header-actions">
      <LanguageToggle v-if="languagePaths" :paths="languagePaths" :en="en" />
      <a class="login" :href="consoleUrl">{{ en ? 'Log in' : 'Masuk' }} <ArrowUpRight :size="18" /></a>
    </div>
  </header>
</template>

<style scoped>
header,
nav,
a,
button {
  display: flex;
  align-items: center;
}
header {
  justify-content: space-between;
  gap: 20px;
}
header {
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
nav a[aria-current] {
  color: var(--green);
}
@media (prefers-reduced-motion: reduce) {
  header::before {
    transition: none;
  }
}
nav {
  gap: clamp(18px, 3vw, 44px);
  margin-inline: auto;
}
a,
button {
  font-size: 14px;
  font-weight: 500;
  gap: 10px;
}
nav a {
  white-space: nowrap;
}
nav a:hover {
  text-decoration: underline;
  text-underline-offset: 5px;
}
.login {
  border-radius: 40px;
  padding: 13px 23px;
}
.login {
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
.scrolled .login:hover {
  background: black;
  color: white;
}
.login:hover {
  background: var(--ks-lime);
}
.menu {
  display: none;
}
@media (min-width: 761px) and (max-width: 900px) {
  nav {
    gap: calc(2 * var(--ks-space));
  }
  .login {
    padding-inline: calc(2 * var(--ks-space));
    gap: calc(1.5 * var(--ks-space));
  }
}
@media (max-width: 760px) {
  header {
    gap: 12px;
  }
  .mark {
    width: 30px;
    height: 33px;
  }
  .menu {
    order: 1;
    justify-content: center;
    width: 40px;
    height: 44px;
    display: flex;
  }
  .login {
    margin-left: auto;
    font-size: 13px;
    padding: 10px 15px;
    gap: 7px;
  }
  nav {
    display: none;
    position: absolute;
    left: 50%;
    transform: translateX(-50%);
  }
  nav.open {
    display: flex;
    flex-direction: column;
    align-items: stretch;
    top: 70px;
    max-height: calc(100dvh - 80px);
    overflow-y: auto;
    background: #fafbf7;
    color: black;
    width: 92%;
    padding: 12px 22px;
    border-radius: 14px;
    justify-content: space-around;
    gap: 10px;
    box-shadow: 0 8px 18px #0001;
  }
  nav.open a {
    min-height: 40px;
  }
}
@media (max-width: 380px) {
  nav a {
    font-size: 12px;
  }
  nav.open {
    gap: 6px;
  }
  .login svg {
    display: none;
  }
  .login {
    padding: 9px 11px;
  }
}
@media (scripting: none) {
  header {
    position: absolute;
  }
}

.header-actions {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-left: auto;
  flex-shrink: 0;
}
.login {
  white-space: nowrap;
}
@media (max-width: 1050px) and (min-width: 761px) {
  header {
    padding-inline: 4%;
    gap: 16px;
  }
  nav {
    gap: 16px;
  }
  .login {
    padding: 11px 16px;
  }
}
@media (max-width: 760px) {
  .header-actions {
    gap: 10px;
  }
  .login {
    margin-left: 0;
  }
}
@media (max-width: 380px) {
  header {
    gap: 8px;
  }
  .header-actions {
    gap: 6px;
  }
  .login {
    font-size: 12px;
    padding: 9px;
  }
  .header-actions :deep(.language-toggle a) {
    min-width: 29px;
    padding-inline: 5px;
  }
}
</style>
