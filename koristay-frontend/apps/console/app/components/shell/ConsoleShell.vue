<script setup lang="ts">
import {
  Building2,
  Globe,
  Images,
  CalendarDays,
  CalendarRange,
  ChevronRight,
  DoorOpen,
  History,
  Settings,
  House,
  LayoutGrid,
  LogOut,
  MailPlus,
  Menu,
  PanelLeft,
  RefreshCw,
  ShieldCheck,
  Users,
  X,
  Mail,
} from '@lucide/vue'
import SelectField from '~/components/ui/atoms/SelectField.vue'
import type { SelectOption } from '~/shared/types/select'
const { marketingUrl } = useRuntimeConfig().public
const workspaceId = useId()
const props = defineProps<{
  spaces: { slug: string; name: string }[]
  workspace: string
  username: string
  role: string
  admin: boolean
  choices: { key: string; name: string }[]
  active: string
  loading: boolean
}>()
const emit = defineEmits<{
  switch: [value: string]
  go: [key: string]
  refresh: []
  invite: []
  logout: []
}>()
const icons: Record<string, typeof House> = {
  properties: House,
  units: DoorOpen,
  bookings: CalendarDays,
  calendar: CalendarRange,
  guests: Users,
  staff: Users,
  'staff/invitations': Mail,
  roles: ShieldCheck,
  'activity-logs': History,
  website: Globe,
  media: Images,
  settings: Settings,
  tenants: Building2,
}
const groups = computed(() => [
  {
    label: props.workspace ? 'Operasional' : 'Platform',
    items: props.choices.filter((i) =>
      ['properties', 'units', 'bookings', 'calendar', 'guests', 'tenants'].includes(i.key),
    ),
  },
  {
    label: 'Pengelolaan',
    items: props.choices.filter((i) =>
      ['website', 'media', 'staff', 'staff/invitations', 'roles', 'activity-logs', 'settings'].includes(
        i.key,
      ),
    ),
  },
])
const label = computed(() => props.choices.find((i) => i.key === props.active)?.name || 'Ringkasan')
const workspaceOptions = computed<SelectOption[]>(() => [
  ...(props.admin ? [{ value: '', label: 'Administrasi platform' }] : []),
  ...(props.workspace && !props.spaces.some((space) => space.slug === props.workspace)
    ? [{ value: props.workspace, label: props.workspace }]
    : []),
  ...props.spaces.map((space) => ({ value: space.slug, label: space.name })),
])
const initials = computed(() =>
  props.username
    .split(' ')
    .slice(0, 2)
    .map((n) => n[0])
    .join('')
    .toUpperCase(),
)
const main = ref<HTMLElement>()
watch(
  () => props.active,
  async () => {
    await nextTick()
    main.value?.focus({ preventScroll: true })
    window.scrollTo({ top: 0, behavior: 'instant' })
  },
)
const isMobile = ref(false)
const hidden = ref(false)
const opened = ref(false)
const toggle = ref<HTMLButtonElement>()
const close = ref<HTMLButtonElement>()
function hide() {
  if (opened.value) {
    opened.value = false
    nextTick(() => toggle.value?.focus())
  }
}
function navigate(key: string) {
  hide()
  emit('go', key)
}
function toggleNav() {
  if (!isMobile.value) {
    hidden.value = !hidden.value
    return
  }
  opened.value = true
  nextTick(() => close.value?.focus())
}
function cycle(event: KeyboardEvent) {
  if (!opened.value) return
  const controls = Array.from(
    (event.currentTarget as HTMLElement).querySelectorAll<HTMLElement>(
      'a[href],button:not(:disabled),select:not([tabindex="-1"])',
    ),
  ).filter((control) => control.getClientRects().length > 0)
  if (event.shiftKey && document.activeElement === controls[0]) {
    event.preventDefault()
    controls.at(-1)?.focus()
  } else if (!event.shiftKey && document.activeElement === controls.at(-1)) {
    event.preventDefault()
    controls[0]?.focus()
  }
}
const media = window.matchMedia('(max-width: 900px)')
function sync() {
  isMobile.value = media.matches
  opened.value = false
}
sync()
media.addEventListener('change', sync)
onUnmounted(() => media.removeEventListener('change', sync))
const date = ref(new Date())
const clock = setInterval(() => (date.value = new Date()), 60000)
onUnmounted(() => clearInterval(clock))
</script>
<template>
  <div class="desk" :class="{ folded: hidden && !isMobile, open: opened }" @keydown.esc="hide">
    <div v-if="opened" class="shade" @click="hide" />
    <aside :inert="isMobile ? !opened : hidden" @keydown.tab="cycle">
      <div class="brand">
        <KoriBrand /><button v-if="isMobile" ref="close" aria-label="Tutup menu" @click="hide">
          <X :size="20" />
        </button>
      </div>
      <div class="switch">
        <span class="building"><Building2 :size="19" /></span>
        <div class="workspace">
          <label :for="workspaceId">Workspace</label>
          <SelectField
            :id="workspaceId"
            :model-value="workspace"
            :options="workspaceOptions"
            :title="workspaceOptions.find((option) => option.value === workspace)?.label"
            aria-label="Workspace"
            @update:model-value="emit('switch', $event)"
          />
        </div>
      </div>
      <nav id="workspace-nav" aria-label="Menu utama">
        <button :aria-current="active === 'overview' ? 'page' : undefined" @click="navigate('overview')">
          <LayoutGrid />Ringkasan
        </button>
        <template v-for="group in groups" :key="group.label">
          <div v-if="group.items.length" class="group">{{ group.label }}</div>
          <button
            v-for="s in group.items"
            :key="s.key"
            :aria-current="active === s.key ? 'page' : undefined"
            @click="navigate(s.key)"
          >
            <component :is="icons[s.key]" />{{ s.name }}
          </button>
        </template>
      </nav>
      <button class="join" @click="emit('invite')"><MailPlus :size="18" />Terima undangan</button>
      <div class="profile">
        <span class="avatar">{{ initials }}</span>
        <div>
          <strong>{{ username }}</strong><small>{{ role }}</small>
        </div>
        <button title="Keluar" aria-label="Keluar" @click="emit('logout')"><LogOut :size="17" /></button>
      </div>
    </aside>
    <div class="frame" :inert="opened">
      <header>
        <button
          ref="toggle"
          :aria-expanded="isMobile ? opened : !hidden"
          aria-controls="workspace-nav"
          aria-label="Menu"
          @click="toggleNav"
        >
          <Menu v-if="isMobile" :size="20" /><PanelLeft v-else :size="18" />
        </button>
        <span class="trail">{{ workspace ? 'Workspace' : 'Platform' }} <ChevronRight :size="14" /></span>
        <strong>{{ label }}</strong>
        <a
          class="marketing-link"
          :href="marketingUrl"
          title="Website KoriStay"
          aria-label="Website KoriStay"
          ><Globe :size="16" /><span>Website KoriStay</span></a
        >
        <time
          ><CalendarDays :size="16" />{{
            date.toLocaleDateString('id-ID', {
              weekday: 'long',
              day: 'numeric',
              month: 'long',
              year: 'numeric',
            })
          }}</time
        >
        <button aria-label="Muat ulang" title="Muat ulang" :disabled="loading" @click="emit('refresh')">
          <RefreshCw :size="17" :class="{ 'animate-spin': loading }" />
        </button>
      </header>
      <main ref="main" tabindex="-1" :aria-label="label"><slot /></main>
    </div>
  </div>
</template>
<style scoped>
.desk {
  --rail: 250px;
  --line: #e2e8e4;
  --accent: #176442;
  --soft: #e9f4eb;
  --sub: var(--muted);
  --ink: #172f25;
  color: var(--ink);
  background: #f6f8f6;
  min-height: 100dvh;
  font-size: 14px;
  letter-spacing: -0.012em;
}
aside,
header,
.switch,
.profile,
.brand,
.join,
nav button,
header button,
time,
.trail,
.avatar,
.building {
  display: flex;
  align-items: center;
}
aside {
  position: fixed;
  inset: 0 auto 0 0;
  width: var(--rail);
  background: white;
  z-index: 20;
  flex-direction: column;
  align-items: stretch;
  overflow-y: auto;
  border-right: 1px solid var(--line);
  padding: 0 16px;
  transition: transform 0.2s;
}
.folded aside {
  transform: translateX(-100%);
}
.frame {
  margin-left: var(--rail);
  transition: margin 0.2s;
}
.folded .frame {
  margin-left: 0;
}
.brand {
  justify-content: space-between;
  padding: 24px 10px;
}
.brand :deep(.ks-brand) {
  color: var(--ink);
  font-size: 23px;
  gap: 9px;
}
.brand :deep(img) {
  width: 26px;
  filter: brightness(0) saturate(100%) invert(30%) sepia(22%) saturate(1225%) hue-rotate(102deg);
}
.switch,
.profile {
  position: relative;
  gap: 10px;
  font-size: 13px;
}
.switch {
  padding: var(--ks-space);
  gap: var(--ks-space);
  border-radius: 13px;
  border: 1px solid var(--line);
  margin-bottom: 25px;
  box-shadow: 0 2px 3px #19381e04;
}
.switch:focus-within {
  outline: 2px solid var(--accent);
}
.switch:hover {
  border-color: var(--accent);
}
.workspace,
.profile div {
  min-width: 0;
  flex: 1;
}
strong {
  display: block;
  white-space: nowrap;
  text-overflow: ellipsis;
  overflow: hidden;
  font-weight: 500;
}
small {
  display: block;
  color: var(--sub);
  font-size: 11px;
}
.avatar,
.building {
  height: 36px;
  width: 36px;
  justify-content: center;
  font-weight: 600;
  border-radius: 10px;
  color: var(--accent);
  background: var(--soft);
}
.building {
  width: calc(4 * var(--ks-space));
  height: calc(4 * var(--ks-space));
  flex-shrink: 0;
}
.avatar {
  border-radius: 50%;
  background: #e1eddf;
}
nav button,
.join {
  font-size: 14px;
  text-align: left;
  gap: 13px;
  color: #506058;
  padding: 12px 14px;
  width: 100%;
  border-radius: 10px;
  font-weight: 500;
  margin-bottom: 3px;
}
nav :deep(svg) {
  width: 18px;
  height: 18px;
  stroke-width: 1.8;
}
button:hover {
  background: #f3f6f3;
  color: var(--accent);
}
button[aria-current] {
  color: white;
  background: var(--accent);
}
.group {
  color: var(--sub);
  font-size: 11px;
  letter-spacing: 0.12em;
  font-weight: 600;
  text-transform: uppercase;
  margin: 25px 14px 10px;
}
nav {
  margin-bottom: 25px;
}
.join {
  margin-top: auto;
}
.profile {
  padding: 18px 6px;
  border-top: 1px solid var(--line);
  margin-top: 12px;
}
.profile button,
.brand button,
header button {
  padding: 9px;
  border-radius: 9px;
  color: var(--sub);
}
header {
  background: #fff;
  border-bottom: 1px solid var(--line);
  padding: 0 clamp(16px, 3vw, 50px);
  height: 70px;
  gap: 14px;
  font-size: 13px;
  position: sticky;
  top: 0;
  z-index: 5;
}
header button:first-child {
  margin-left: -9px;
}
.trail,
time {
  color: var(--sub);
  gap: 12px;
}
time {
  gap: 8px;
  font-size: 12px;
}
header button:last-child {
  border: 1px solid var(--line);
}
main {
  outline: none;
  padding: clamp(22px, 2.6vw, 42px) clamp(20px, 3vw, 50px) 50px;
  max-width: 1650px;
  margin: auto;
}
main :deep(:focus-visible) {
  scroll-margin-block: 90px;
}
@media (prefers-reduced-motion: reduce) {
  aside,
  .frame {
    transition: none;
  }
}
@media (max-width: 1100px) {
  .desk {
    --rail: 220px;
  }
  aside {
    padding: 0 10px;
  }
}
@media (max-width: 900px) {
  .desk {
    --rail: min(285px, 88vw);
  }
  aside {
    transform: translateX(-100%);
  }
  .open aside {
    transform: none;
  }
  .shade {
    position: fixed;
    inset: 0;
    z-index: 18;
    background: #10251e66;
  }
  .frame {
    margin: 0;
  }
  .open {
    height: 100dvh;
    overflow: hidden;
  }
  header {
    height: 60px;
  }
}
@media (max-width: 600px) {
  time,
  .trail {
    display: none;
  }
  header {
    gap: var(--ks-space);
  }
  header button,
  .marketing-link {
    min-width: 40px;
    min-height: 40px;
    justify-content: center;
  }
  main {
    padding: 18px 15px 38px;
  }
}

.workspace label {
  display: block;
  font-size: 11px;
  color: var(--sub);
  margin-bottom: 2px;
}
.workspace :deep(.ks-select) {
  min-height: 28px;
  padding: 2px 24px 2px 0;
  border: none;
  border-radius: 5px;
  background: transparent;
  font-size: 13px;
}
.workspace :deep(.ks-select > [data-slot='trailing']) {
  padding-inline-end: 0;
}
.workspace :deep(.ks-select-chevron) {
  width: 16px;
  height: 16px;
}
.workspace :deep(.ks-select:focus-visible),
.workspace :deep(.ks-select[data-state='open']) {
  box-shadow: none;
}
.marketing-link {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  margin-left: auto;
  border: 1px solid var(--line);
  padding: 8px 11px;
  border-radius: 9px;
  color: var(--accent);
  white-space: nowrap;
}
.marketing-link:hover {
  background: var(--soft);
}
.marketing-link + time {
  margin-left: 0;
}
@media (max-width: 650px) {
  .marketing-link span {
    display: none;
  }
  .marketing-link {
    margin-left: auto;
  }
}
</style>
