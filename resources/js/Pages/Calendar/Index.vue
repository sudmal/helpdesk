<template>
  <Head title="Календарь заявок" />
  <AppLayout title="Календарь заявок" help-tab="dispatcher" help-section="calendar">

    <!-- main card -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">

      <!-- filters: territory + serviceType + brigade -->
      <div class="px-4 py-2 border-b border-gray-100 flex flex-wrap items-center gap-3">
        <div v-if="territories.length" class="flex gap-1 flex-wrap">
          <button @click="selectedTerritory = null; onFilterChange()"
                  :class="['px-2.5 py-1 rounded-lg text-xs font-medium transition-colors',
                           !selectedTerritory ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100']">
            Все
          </button>
          <button v-for="t in territories" :key="t.id"
                  @click="selectedTerritory = t.id; onFilterChange()"
                  :class="['px-2.5 py-1 rounded-lg text-xs font-medium transition-colors',
                           selectedTerritory === t.id ? 'bg-blue-600 text-white' : 'text-gray-600 hover:bg-gray-100']">
            {{ t.name }}
          </button>
        </div>
        <div v-if="territories.length" class="h-4 border-l border-gray-200 hidden md:block"></div>
        <div class="flex items-center gap-1 bg-gray-100 rounded-xl p-0.5">
          <button @click="selectedServiceType = null; onFilterChange()"
                  :class="['px-3 py-1 rounded-lg text-xs font-medium transition-colors',
                           !selectedServiceType ? 'bg-white shadow-sm text-gray-800' : 'text-gray-500 hover:text-gray-700']">
            Все
          </button>
          <button v-for="st in serviceTypes" :key="st.id"
                  @click="selectedServiceType = st.id; onFilterChange()"
                  :class="['px-3 py-1 rounded-lg text-xs font-medium transition-colors',
                           selectedServiceType === st.id ? 'bg-white shadow-sm text-gray-800' : 'text-gray-500 hover:text-gray-700']">
            {{ serviceIcon(st.name) }} {{ st.name }}
          </button>
        </div>
        <select v-model="selectedBrigade" @change="onFilterChange()"
                class="border border-gray-200 rounded-xl px-3 py-1 text-sm bg-white
                       focus:outline-none focus:ring-2 focus:ring-blue-500/30">
          <option :value="null">Все бригады</option>
          <option v-for="b in brigades" :key="b.id" :value="b.id">{{ b.name }}</option>
        </select>
      </div>

      <!-- Обзор / Неделя / Месяц connected tabs -->
      <div class="bg-gray-50 border-b border-gray-200 flex items-end gap-0.5 px-3 pt-2">
        <button @click="view = 'overview'"
                :class="['px-4 py-2 rounded-t-xl text-sm font-medium transition-colors',
                         view === 'overview'
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          Обзор
        </button>
        <button @click="view = 'week'"
                :class="['px-4 py-2 rounded-t-xl text-sm font-medium transition-colors',
                         view === 'week'
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          Неделя
        </button>
        <button @click="view = 'month'"
                :class="['px-4 py-2 rounded-t-xl text-sm font-medium transition-colors',
                         view === 'month'
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          Месяц
        </button>
      </div>

            <template v-if="view === 'overview'">
        <div class="overflow-x-auto">
          <!-- Те же 3 колонки (Просроченные/Сегодня/Завтра) на flex-1 без
               min-width сжимались на телефоне до нечитаемой ширины -- общий
               min-width держит колонки header'а и тела грида одинаковыми и
               достаточно широкими, остальное скроллится вбок (.overflow-x-auto
               уже есть снаружи). -->
          <div class="min-w-[640px]">
          <!-- Sticky header -->
          <div class="flex sticky top-0 bg-white z-10 border-b border-gray-200">
            <div class="flex-shrink-0 border-r border-gray-100" style="width: 60px"></div>
            <div v-for="col in columns" :key="col.key"
                 class="flex-1 px-3 py-1.5 border-r border-gray-100 last:border-r-0"
                 :class="col.key === 'overdue' ? 'bg-red-50' : 'bg-gray-50'">
              <div class="flex items-baseline gap-1.5 flex-wrap"
                   :class="col.key === 'overdue' ? 'text-red-700' : 'text-gray-700'">
                <span class="text-sm font-semibold">{{ col.title }}</span>
                <span class="text-xs font-normal opacity-60">({{ (overviewEvents[col.key] ?? []).length }})</span>
                <span class="text-xs text-gray-400 font-normal">{{ col.subtitle }}</span>
              </div>
            </div>
          </div>

          <!-- Loading -->
          <div v-if="loading" class="py-10 text-center text-sm text-gray-400">Загрузка...</div>

          <!-- Grid body -->
          <div v-else class="flex items-start">

            <!-- Time labels -->
            <div class="flex-shrink-0 border-r border-gray-100" style="width: 60px">
              <div v-for="(slot, i) in timeSlots" :key="slot.minutes"
                   class="flex items-start justify-end pr-2 pt-0.5 border-b border-gray-100 text-xs text-gray-400"
                   :style="{ height: slotHeights[i] + 'px' }">
                <span v-if="slotHeights[i] > COLLAPSED_H">{{ slot.label }}</span>
              </div>
            </div>

            <!-- Overdue column — simple list -->
            <div class="flex-1 border-r border-gray-100 p-1.5 flex flex-col gap-0.5 self-stretch">
              <p v-if="!sortedOverdue.length" class="text-xs text-gray-400 px-2 py-2">Нет просроченных</p>
              <div v-for="ev in sortedOverdue" :key="ev.id"
                   :class="['rounded overflow-hidden cursor-pointer hover:opacity-80 transition-opacity select-none flex-shrink-0',
                            ev.extendedProps.isFinal ? 'opacity-55' : '']"
                   :style="{
                     height:          EVENT_H + 'px',
                     backgroundColor: ev.backgroundColor,
                     borderLeft:      '3px solid ' + ev.borderColor,
                   }"
                   @mouseenter="onEventEnter($event.currentTarget, ev.extendedProps)"
                   @mouseleave="tooltip.show = false"
                   @click="openPopup(ev.extendedProps)">
                <div class="px-1.5 flex items-center gap-1 overflow-hidden h-full">
                  <span v-if="ev.extendedProps.isCancelled" class="text-gray-400 font-bold flex-shrink-0 leading-none" style="font-size: 11px">✕</span>
                  <span v-else-if="ev.extendedProps.isFinal" class="text-green-600 font-bold flex-shrink-0 leading-none" style="font-size: 11px">✓</span>
                  <span v-if="titleParts(ev).icon" class="flex-shrink-0 leading-none">{{ titleParts(ev).icon }}</span>
                  <span class="truncate text-xs font-medium text-gray-800 min-w-0 flex-1"
                        :class="ev.extendedProps.isFinal ? 'line-through text-gray-400' : ''">{{ titleParts(ev).address }}</span>
                  <span v-if="deptAbbr(ev.extendedProps.creatorDeptSlug)" class="flex-shrink-0 font-bold" :style="deptStyle(ev.extendedProps.creatorDeptSlug)">{{ deptAbbr(ev.extendedProps.creatorDeptSlug) }}</span>
                  <span v-if="titleParts(ev).type" class="text-gray-400 font-normal lowercase whitespace-nowrap flex-shrink-0" style="font-size: 10px">{{ titleParts(ev).type }}</span>
                </div>
              </div>
            </div>

            <!-- Today column -->
            <div class="flex-1 relative border-r border-gray-100"
                 :style="{ height: totalGridH + 'px' }">
              <div v-for="(_, i) in timeSlots" :key="i"
                   class="absolute w-full border-b border-gray-100"
                   :style="{ top: slotTops[i] + 'px', height: slotHeights[i] + 'px' }"></div>
              <div v-for="ev in positionedEvents.today" :key="ev.id"
                   :class="['absolute rounded overflow-hidden cursor-pointer hover:opacity-80 transition-opacity select-none',
                            ev.extendedProps.isFinal ? 'opacity-55' : '']"
                   :style="{
                     top:             ev.top + 'px',
                     left:            '2px',
                     right:           '2px',
                     height:          EVENT_H + 'px',
                     backgroundColor: ev.backgroundColor,
                     borderLeft:      '3px solid ' + ev.borderColor,
                   }"
                   @mouseenter="onEventEnter($event.currentTarget, ev.extendedProps)"
                   @mouseleave="tooltip.show = false"
                   @click="openPopup(ev.extendedProps)">
                <div class="px-1.5 flex items-center gap-1 overflow-hidden h-full">
                  <span v-if="ev.extendedProps.isCancelled" class="text-gray-400 font-bold flex-shrink-0 leading-none" style="font-size: 11px">✕</span>
                  <span v-else-if="ev.extendedProps.isFinal" class="text-green-600 font-bold flex-shrink-0 leading-none" style="font-size: 11px">✓</span>
                  <span v-if="titleParts(ev).icon" class="flex-shrink-0 leading-none">{{ titleParts(ev).icon }}</span>
                  <span class="truncate text-xs font-medium text-gray-800 min-w-0 flex-1"
                        :class="ev.extendedProps.isFinal ? 'line-through text-gray-400' : ''">{{ titleParts(ev).address }}</span>
                  <span v-if="deptAbbr(ev.extendedProps.creatorDeptSlug)" class="flex-shrink-0 font-bold" :style="deptStyle(ev.extendedProps.creatorDeptSlug)">{{ deptAbbr(ev.extendedProps.creatorDeptSlug) }}</span>
                  <span v-if="titleParts(ev).type" class="text-gray-400 font-normal lowercase whitespace-nowrap flex-shrink-0" style="font-size: 10px">{{ titleParts(ev).type }}</span>
                </div>
              </div>
            </div>

            <!-- Tomorrow column -->
            <div class="flex-1 relative"
                 :style="{ height: totalGridH + 'px' }">
              <div v-for="(_, i) in timeSlots" :key="i"
                   class="absolute w-full border-b border-gray-100"
                   :style="{ top: slotTops[i] + 'px', height: slotHeights[i] + 'px' }"></div>
              <div v-for="ev in positionedEvents.tomorrow" :key="ev.id"
                   :class="['absolute rounded overflow-hidden cursor-pointer hover:opacity-80 transition-opacity select-none',
                            ev.extendedProps.isFinal ? 'opacity-55' : '']"
                   :style="{
                     top:             ev.top + 'px',
                     left:            '2px',
                     right:           '2px',
                     height:          EVENT_H + 'px',
                     backgroundColor: ev.backgroundColor,
                     borderLeft:      '3px solid ' + ev.borderColor,
                   }"
                   @mouseenter="onEventEnter($event.currentTarget, ev.extendedProps)"
                   @mouseleave="tooltip.show = false"
                   @click="openPopup(ev.extendedProps)">
                <div class="px-1.5 flex items-center gap-1 overflow-hidden h-full">
                  <span v-if="ev.extendedProps.isCancelled" class="text-gray-400 font-bold flex-shrink-0 leading-none" style="font-size: 11px">✕</span>
                  <span v-else-if="ev.extendedProps.isFinal" class="text-green-600 font-bold flex-shrink-0 leading-none" style="font-size: 11px">✓</span>
                  <span v-if="titleParts(ev).icon" class="flex-shrink-0 leading-none">{{ titleParts(ev).icon }}</span>
                  <span class="truncate text-xs font-medium text-gray-800 min-w-0 flex-1"
                        :class="ev.extendedProps.isFinal ? 'line-through text-gray-400' : ''">{{ titleParts(ev).address }}</span>
                  <span v-if="deptAbbr(ev.extendedProps.creatorDeptSlug)" class="flex-shrink-0 font-bold" :style="deptStyle(ev.extendedProps.creatorDeptSlug)">{{ deptAbbr(ev.extendedProps.creatorDeptSlug) }}</span>
                  <span v-if="titleParts(ev).type" class="text-gray-400 font-normal lowercase whitespace-nowrap flex-shrink-0" style="font-size: 10px">{{ titleParts(ev).type }}</span>
                </div>
              </div>
            </div>

          </div>
          </div>
        </div>
      </template>

      <!-- НЕДЕЛЯ / МЕСЯЦ -->
      <div v-if="view === 'week' || view === 'month'" class="relative overflow-x-auto">
      <!-- Оверлей загрузки -->
      <div v-if="monthLoading"
           class="absolute inset-0 bg-white/80 rounded-xl flex items-center justify-center z-20">
        <div class="flex flex-col items-center gap-3">
          <div class="w-10 h-10 rounded-full animate-spin"
               style="border: 3px solid #e5e7eb; border-top-color: #2563eb;"></div>
          <span class="text-sm text-gray-500">Загрузка событий…</span>
        </div>
      </div>
      <!-- FullCalendar сам ужимает колонки под ширину контейнера (table без
           min-width), поэтому на телефоне 7 колонок недели/месяца схлопываются
           в нечитаемую кашу вместо того, чтобы включить скролл обёртки выше
           (.overflow-x-auto и так уже есть, но сжатие побеждает её -- скроллить
           нечего). min-width заставляет колонки держать минимальную ширину. -->
      <div class="min-w-[700px]">
        <FullCalendar :key="calFullKey" ref="calRef" :options="calOptions" />
      </div>
      </div>

    </div><!-- end main card -->

    <!-- Tooltip при наведении -->
    <Teleport to="body">
      <div v-if="tooltip.show"
           :style="{ position: 'fixed', left: tooltip.x + 'px', top: tooltip.y + 'px', zIndex: 9999 }"
           class="bg-gray-900 text-white rounded-xl shadow-2xl p-3 max-w-xs pointer-events-none">
        <p class="font-mono text-xs text-gray-400 mb-1">{{ tooltip.number }}</p>
        <p class="font-semibold text-sm mb-1">{{ tooltip.address }}</p>
        <p class="text-xs text-gray-300 mb-1">🕐 {{ tooltip.scheduled }} · {{ tooltip.type }}</p>
        <p v-if="tooltip.daysOverdue" class="text-xs text-red-400 font-medium mb-1">⚠ Просрочена на {{ tooltip.daysOverdue }} дн.</p>
        <p v-if="tooltip.phone" class="text-xs text-gray-300 mb-1">📞 {{ tooltip.phone }}</p>
        <p v-if="tooltip.description" class="text-xs text-gray-400 border-t border-gray-700 pt-1 mt-1">
          {{ tooltip.description.slice(0, 100) }}{{ tooltip.description.length > 100 ? '…' : '' }}
        </p>
        <p v-if="tooltip.lastComment" class="text-xs text-amber-300 mt-1">
          💬 {{ tooltip.lastComment.slice(0, 100) }}{{ tooltip.lastComment.length > 100 ? '…' : '' }}
        </p>
      </div>
    </Teleport>

    <!-- Попап при клике -->
    <Teleport to="body">
      <div v-if="popup.show"
           class="fixed inset-0 z-50 flex items-center justify-center bg-black/40"
           @click.self="popup.show = false">
        <div class="bg-white rounded-xl shadow-2xl w-96 overflow-hidden">
          <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100">
            <div>
              <p class="text-xs text-gray-400 font-mono">{{ popup.number }}</p>
              <h3 class="font-semibold text-gray-800">{{ popup.address }}</h3>
            </div>
            <button @click="popup.show = false"
                    class="text-gray-400 hover:text-gray-600 text-xl leading-none">✕</button>
          </div>
          <div class="px-4 py-3 space-y-2 text-sm">
            <div class="flex gap-2 flex-wrap">
              <span class="px-2.5 py-1 rounded-full text-xs font-medium text-gray-800 border"
                    :style="{ backgroundColor: popup.statusColor + '25', borderColor: popup.statusColor + '50' }">
                ● {{ popup.status }}
              </span>
              <span class="px-2.5 py-1 rounded-full text-xs font-medium text-gray-800 border"
                    :style="{ backgroundColor: popup.typeColor + '25', borderColor: popup.typeColor + '50' }">
                {{ popup.type }}
              </span>
              <span v-if="popup.creatorDeptName"
                    class="px-2.5 py-1 rounded-full text-xs font-medium"
                    :class="deptBadgeClass(popup.creatorDeptSlug)">
                {{ popup.creatorDeptName }}
              </span>
            </div>
            <p class="text-gray-600">📅 {{ popup.scheduled }}</p>
            <p v-if="popup.phone" class="text-gray-600">📞 {{ popup.phone }}</p>
            <p class="text-gray-500">Бригада: {{ popup.brigade || '—' }}</p>
            <p v-if="popup.description"
               class="text-gray-500 text-xs bg-gray-50 rounded-lg p-2 leading-relaxed">
              {{ popup.description }}
            </p>
            <p v-if="popup.lastComment"
               class="text-amber-700 text-xs bg-amber-50 rounded-lg p-2 leading-relaxed">
              💬 {{ popup.lastComment }}
            </p>
          </div>
          <div class="px-4 pb-4">
            <a :href="popup.url"
               class="block w-full text-center bg-blue-600 hover:bg-blue-700 text-white
                      py-2.5 rounded-xl font-medium text-sm transition-colors">
              Открыть заявку →
            </a>
          </div>
        </div>
      </div>
    </Teleport>

  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, nextTick } from 'vue'
import { Head } from '@inertiajs/vue3'
import FullCalendar from '@fullcalendar/vue3'
import dayGridPlugin from '@fullcalendar/daygrid'
import interactionPlugin from '@fullcalendar/interaction'
import ruLocale from '@fullcalendar/core/locales/ru'
import AppLayout from '@/Components/Layout/AppLayout.vue'

const props = defineProps({
  brigades:     { type: Array,  default: () => [] },
  territories:  { type: Array,  default: () => [] },
  serviceTypes: { type: Array,  default: () => [] },
  workSettings: { type: Object, default: () => ({ start: '09:00', end: '17:00', step: 30 }) },
})

const BASE_H  = 22
const EVENT_H = 20
const PAD       = 2
const COLLAPSED_H = 4

const view                = ref('overview')
const calKey              = ref(0)
// Неделя/Месяц используют один и тот же <FullCalendar>-компонент с разными
// initialView — смена initialView в живом инстансе не подхватывается
// (FullCalendar считает его одноразовым), поэтому при переключении между
// week/month форсируем полный remount через смену :key (см. calFullKey).
const calFullKey           = computed(() => view.value + '-' + calKey.value)
const calRef              = ref(null)
const selectedBrigade     = ref(null)
const selectedTerritory   = ref(null)
const selectedServiceType = ref(null)
const loading             = ref(false)
const monthLoading        = ref(false)
const overviewEvents      = ref({ overdue: [], today: [], tomorrow: [] })

const tooltip = reactive({
  show: false, x: 0, y: 0,
  number: '', address: '', scheduled: '', type: '', phone: '', description: '', daysOverdue: null,
  lastComment: '',
})

const popup = reactive({
  show: false, number: '', address: '',
  status: '', statusColor: '', type: '', typeColor: '',
  brigade: '', scheduled: '', phone: '', description: '', url: '',
  lastComment: '', creatorDeptSlug: '', creatorDeptName: '',
})

const DEPT_COLOR_POPUP = {
  tp: 'bg-blue-100 text-blue-700',
  montage: 'bg-green-100 text-green-700',
  subscriber_dept: 'bg-amber-100 text-amber-700',
  peo: 'bg-purple-100 text-purple-700',
  logistics: 'bg-orange-100 text-orange-700',
}
function deptBadgeClass(slug) {
  return DEPT_COLOR_POPUP[slug] ?? 'bg-gray-100 text-gray-600'
}

const DEPT_SHORT = {
  tp: 'ТП',
  montage: 'Мон',
  subscriber_dept: 'АО',
  peo: 'ПЭО',
  logistics: 'Лог',
}
const DEPT_COLOR_HEX = {
  tp: { bg: '#DBEAFE', text: '#1D4ED8' },
  montage: { bg: '#D1FAE5', text: '#047857' },
  subscriber_dept: { bg: '#FEF3C7', text: '#B45309' },
  peo: { bg: '#EDE9FE', text: '#6D28D9' },
  logistics: { bg: '#FFEDD5', text: '#C2410C' },
}
function deptAbbr(slug) {
  return slug ? (DEPT_SHORT[slug] ?? slug) : null
}
function deptStyle(slug) {
  const c = DEPT_COLOR_HEX[slug] ?? { bg: '#F3F4F6', text: '#6B7280' }
  return { fontSize: '9px', color: c.text, backgroundColor: c.bg, borderRadius: '3px', padding: '0 3px', lineHeight: '12px' }
}

// Split event title into { icon, type, address } for styled rendering
function titleParts(ev) {
  const type   = ev.extendedProps?.type ?? ''
  const dotIdx = ev.title.indexOf(' · ')
  if (!type || dotIdx === -1) return { icon: '', type: '', address: ev.title }
  const iconType = ev.title.slice(0, dotIdx).trim()
  const address  = ev.title.slice(dotIdx + 3)
  const icon     = iconType.replace(type, '').trim()
  return { icon, type, address }
}

const timeSlots = computed(() => {
  const [sh, sm] = props.workSettings.start.split(':').map(Number)
  const [eh, em] = props.workSettings.end.split(':').map(Number)
  const startM = sh * 60 + sm
  const endM   = eh * 60 + em
  const step   = props.workSettings.step
  const slots  = []
  for (let m = startM; m < endM; m += step) {
    slots.push({
      minutes: m,
      label:   `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`,
    })
  }
  return slots
})

function getSlotIdx(startStr) {
  const timePart = (startStr || '').split('T')[1] || '00:00:00'
  const [h, m]   = timePart.split(':').map(Number)
  const [sh, sm] = props.workSettings.start.split(':').map(Number)
  return Math.floor(((h * 60 + m) - (sh * 60 + sm)) / props.workSettings.step)
}

const slotHeights = computed(() => {
  const heights = timeSlots.value.map(() => COLLAPSED_H)
  for (const col of ['today', 'tomorrow']) {
    const bySlot = {}
    for (const ev of (overviewEvents.value[col] ?? [])) {
      const si = Math.max(0, Math.min(getSlotIdx(ev.start), timeSlots.value.length - 1))
      bySlot[si] = (bySlot[si] ?? 0) + 1
    }
    for (const [si, count] of Object.entries(bySlot)) {
      heights[Number(si)] = Math.max(heights[Number(si)], count * EVENT_H + PAD * 2)
    }
  }
  return heights
})

const slotTops = computed(() => {
  const tops = []
  let acc = 0
  for (const h of slotHeights.value) { tops.push(acc); acc += h }
  return tops
})

const totalGridH = computed(() =>
  slotTops.value.length
    ? slotTops.value[slotTops.value.length - 1] + slotHeights.value[slotHeights.value.length - 1]
    : BASE_H
)

const sortedOverdue = computed(() =>
  [...(overviewEvents.value.overdue ?? [])].sort((a, b) => b.start.localeCompare(a.start))
)

const positionedEvents = computed(() => {
  const result = {}
  for (const col of ['today', 'tomorrow']) {
    const bySlot = {}
    for (const ev of (overviewEvents.value[col] ?? [])) {
      const si = Math.max(0, Math.min(getSlotIdx(ev.start), timeSlots.value.length - 1))
      if (!bySlot[si]) bySlot[si] = []
      bySlot[si].push(ev)
    }
    const positioned = []
    for (const [siStr, slotEvs] of Object.entries(bySlot)) {
      const si  = Number(siStr)
      const top = slotTops.value[si]
      slotEvs.forEach((ev, i) => positioned.push({ ...ev, top: top + PAD + i * EVENT_H }))
    }
    result[col] = positioned
  }
  return result
})

function fmtDate(d) {
  return `${String(d.getDate()).padStart(2, '0')}.${String(d.getMonth() + 1).padStart(2, '0')}`
}

const columns = computed(() => {
  const today    = new Date()
  const tomorrow = new Date(today)
  tomorrow.setDate(today.getDate() + 1)
  return [
    { key: 'overdue',  title: 'Просроченные', subtitle: `до ${fmtDate(today)}` },
    { key: 'today',    title: 'Сегодня',       subtitle: fmtDate(today) },
    { key: 'tomorrow', title: 'Завтра',         subtitle: fmtDate(tomorrow) },
  ]
})

function isoDate(d) {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function fetchJson(params) {
  return fetch(`/calendar/events?${new URLSearchParams(params)}`, {
    headers: {
      'X-Requested-With': 'XMLHttpRequest',
      'Accept':           'application/json',
      'X-CSRF-TOKEN':     document.querySelector('meta[name="csrf-token"]')?.content ?? '',
    },
  }).then(r => r.ok ? r.json() : Promise.reject(r.status))
}

async function fetchOverview() {
  loading.value = true
  const now  = new Date()
  now.setHours(0, 0, 0, 0)
  const tom  = new Date(now)
  tom.setDate(tom.getDate() + 1)
  const todayStart = isoDate(now) + 'T00:00:00'
  const todayEnd   = isoDate(now) + 'T23:59:59'
  const tomStart   = isoDate(tom) + 'T00:00:00'
  const tomEnd     = isoDate(tom) + 'T23:59:59'
  const common = {
    brigade_id:      selectedBrigade.value     ?? '',
    territory_id:    selectedTerritory.value   ?? '',
    service_type_id: selectedServiceType.value ?? '',
  }
  try {
    const [overdue, today, tomorrow] = await Promise.all([
      fetchJson({ ...common, start: '2000-01-01T00:00:00', end: todayStart, overdue: '1' }),
      fetchJson({ ...common, start: todayStart, end: todayEnd }),
      fetchJson({ ...common, start: tomStart,   end: tomEnd }),
    ])
    overviewEvents.value = { overdue, today, tomorrow }
  } catch (e) {
    console.error('Overview fetch failed:', e)
  } finally {
    loading.value = false
  }
}

function onFilterChange() {
  if (view.value === 'overview') fetchOverview()
  else calKey.value++
}

watch(view, v => { if (v === 'overview') fetchOverview() })
onMounted(fetchOverview)

function onEventEnter(el, p) {
  const rect = el.getBoundingClientRect()
  Object.assign(tooltip, {
    show:        true,
    x:           Math.min(rect.right + 8, window.innerWidth - 320),
    y:           Math.max(rect.top, 8),
    number:      p.ticketNumber,
    address:     p.address,
    scheduled:   p.scheduled,
    type:        p.type,
    phone:       p.phone,
    description: p.description,
    daysOverdue: p.daysOverdue,
    lastComment: p.lastComment,
  })
}

function openPopup(p) {
  Object.assign(popup, {
    show:        true,
    number:      p.ticketNumber,
    address:     p.address,
    status:      p.status,
    statusColor: p.statusColor,
    type:        p.type,
    typeColor:   p.typeColor,
    brigade:     p.brigade,
    scheduled:   p.scheduled,
    phone:       p.phone,
    description: p.description,
    lastComment: p.lastComment,
    url:         p.url,
    creatorDeptSlug: p.creatorDeptSlug,
    creatorDeptName: p.creatorDeptName,
  })
}

const SERVICE_ICONS = { 'интернет': '🌐', 'inet': '🌐', 'ктв': '📺', 'ctv': '📺', 'волс': '🔆', 'подключ': '🟢' }
function serviceIcon(name) {
  if (!name) return '📋'
  const k = name.toLowerCase()
  for (const [key, icon] of Object.entries(SERVICE_ICONS)) {
    if (k.includes(key)) return icon
  }
  return '📋'
}

const calOptions = computed(() => {
  const isWeek = view.value === 'week'
  return {
  plugins:       [dayGridPlugin, interactionPlugin],
  locale:        ruLocale,
  initialView:   isWeek ? 'rollingWeek' : 'dayGridMonth',
  // "Неделя" — не календарная (пн-вс), а плавающие 7 дней от текущей даты:
  // dateAlignment:'day' убирает автопривязку к началу недели, которую
  // FullCalendar иначе делает сам для 7-дневной длительности. dayGrid
  // (не timeGrid) — при плотном расписании timeGrid сжимает одновременные
  // заявки в узкие нечитаемые колонки, а dayGrid просто список плашек
  // друг под другом (как уже проверенно работает в Месяце).
  views: {
    rollingWeek: {
      type:          'dayGrid',
      duration:      { days: 7 },
      dateAlignment: 'day',
      buttonText:    'Неделя',
    },
  },
  timeZone:      'local',
  contentHeight: 'auto',
  dayMaxEvents:   false,
  fixedWeekCount: false,
  headerToolbar: {
    left:   'prev,next today',
    center: 'title',
    right:  '',
  },
  displayEventTime: true,
  eventTimeFormat:  { hour: '2-digit', minute: '2-digit', hour12: false },

  events(fetchInfo, successCallback, failureCallback) {
    const params = new URLSearchParams({
      start:           fetchInfo.startStr,
      end:             fetchInfo.endStr,
      brigade_id:      selectedBrigade.value     ?? '',
      territory_id:    selectedTerritory.value   ?? '',
      service_type_id: selectedServiceType.value ?? '',
    })
    fetch(`/calendar/events?${params}`, {
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'Accept':           'application/json',
        'X-CSRF-TOKEN':     document.querySelector('meta[name="csrf-token"]')?.content ?? '',
      },
    })
      .then(r => r.ok ? r.json() : Promise.reject(r.status))
      .then(successCallback)
      .catch(e => { console.error('Calendar load failed:', e); failureCallback(e) })
  },

  loading(isLoading) {
    monthLoading.value = isLoading
    if (!isLoading) {
      nextTick(() => {
        const todayEl = document.querySelector('.fc-day-today')
        if (todayEl) todayEl.scrollIntoView({ behavior: 'smooth', block: 'center' })
      })
    }
  },

  eventClick(info) {
    info.jsEvent.preventDefault()
    openPopup(info.event.extendedProps)
  },

  eventMouseEnter(info) {
    onEventEnter(info.el, info.event.extendedProps)
  },

  eventMouseLeave() {
    tooltip.show = false
  },

  eventContent(arg) {
    const p      = arg.event.extendedProps
    const time   = arg.timeText
    const type   = p.type || ''
    const dotIdx = arg.event.title.indexOf(' · ')
    let left
    if (type && dotIdx !== -1) {
      const iconType = arg.event.title.slice(0, dotIdx).trim()
      const address  = arg.event.title.slice(dotIdx + 3)
      const icon     = iconType.replace(type, '').trim()
      left = `${icon} ${address}`
    } else {
      left = arg.event.title
    }
    const dept     = deptAbbr(p.creatorDeptSlug)
    const deptStyleObj = deptStyle(p.creatorDeptSlug)
    const deptCss  = `font-weight:700;white-space:nowrap;flex-shrink:0;margin-left:4px;font-size:${deptStyleObj.fontSize};color:${deptStyleObj.color};background:${deptStyleObj.backgroundColor};border-radius:${deptStyleObj.borderRadius};padding:${deptStyleObj.padding};line-height:${deptStyleObj.lineHeight}`
    const deptHtml = dept ? `<span style="${deptCss}">${dept}</span>` : ''
    const typeHtml = type
      ? `<span style="font-size:10px;font-weight:400;color:#9ca3af;text-transform:lowercase;white-space:nowrap;flex-shrink:0;margin-left:4px">${type}</span>`
      : ''
    const isFinal = p.isFinal
    const overdueHtml = p.daysOverdue
      ? `<span style="background:#dc2626;color:#fff;font-size:9px;font-weight:600;padding:0 4px;border-radius:6px;white-space:nowrap;flex-shrink:0;margin-left:3px">+${p.daysOverdue}д</span>`
      : ''
    return {
      html: `<div style="display:flex;align-items:center;padding:1px 4px;font-size:0.75rem;cursor:pointer;min-width:0;opacity:${isFinal ? '0.5' : '1'}"><b style="flex-shrink:0;margin-right:2px">${time}</b><span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;min-width:0;text-decoration:${isFinal ? 'line-through' : 'none'}">${left}</span>${overdueHtml}${deptHtml}${typeHtml}</div>`,
    }
  },
  }
})
</script>

<style>
.fc-day-sat .fc-daygrid-day-frame { background-color: rgba(59, 130, 246, 0.06); }
.fc-day-sun .fc-daygrid-day-frame { background-color: rgba(239, 68, 68, 0.06); }
.fc-day-sat.fc-day-today .fc-daygrid-day-frame { background-color: rgba(59, 130, 246, 0.12); }
.fc-day-sun.fc-day-today .fc-daygrid-day-frame { background-color: rgba(239, 68, 68, 0.12); }
.fc-col-header-cell.fc-day-sat { background-color: rgba(59, 130, 246, 0.12); }
.fc-col-header-cell.fc-day-sun { background-color: rgba(239, 68, 68, 0.12); }
.fc-col-header-cell.fc-day-sat a { color: #1d4ed8 !important; }
.fc-col-header-cell.fc-day-sun a { color: #b91c1c !important; }
</style>
