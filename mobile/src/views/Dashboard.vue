<template>
  <div class="h-screen flex flex-col" style="background:#121212">
    <!-- Шапка -->
    <div class="shrink-0 px-4 pt-3 pb-2.5 flex items-center gap-2" style="background:#1D4ED8">
      <div class="flex-1 min-w-0">
        <div class="text-white text-lg font-bold leading-tight">HelpDesk</div>
        <div class="text-white/80 text-xs leading-tight">{{ todayLabel }}</div>
        <div class="text-white/55 text-[10px] leading-tight">{{ lastSyncLabel }}</div>
      </div>

      <button @click="menuOpen = !menuOpen" class="text-white shrink-0 w-8 h-8 flex items-center justify-center">
        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 20 20">
          <path d="M10 6a2 2 0 100-4 2 2 0 000 4zM10 12a2 2 0 100-4 2 2 0 000 4zM10 18a2 2 0 100-4 2 2 0 000 4z"/>
        </svg>
      </button>
    </div>

    <!-- Фильтры: участок (тип услуги) + территория -- вынесены из шапки в
         отдельную строку (2026-08-04, вместе с добавлением territory в
         API), чтобы не тесниться с заголовком/синком на узких экранах.
         Оба клиентские -- список заявок и так весь целиком грузится одним
         запросом /tickets, отдельного round-trip на сервер не нужно (в
         отличие от Подключений, где фильтр по территории серверный из-за
         пагинации). -->
    <div class="shrink-0 px-2 py-1.5 flex gap-2" style="background:#1D4ED8;border-top:1px solid rgba(255,255,255,0.1)">
      <select v-model="settings.serviceTypeFilter"
              class="flex-1 min-w-0 bg-[#1E1E1E] text-white text-sm rounded-lg px-2 py-1.5 border-none">
        <option value="">Все участки</option>
        <option v-for="st in serviceTypes" :key="st" :value="st">{{ st }}</option>
      </select>
      <select v-model="settings.territoryFilter"
              class="flex-1 min-w-0 bg-[#1E1E1E] text-white text-sm rounded-lg px-2 py-1.5 border-none">
        <option value="">Все территории</option>
        <option v-for="t in territories" :key="t.id" :value="t.id">{{ t.name }}</option>
      </select>
    </div>

    <!-- Выпадающее меню -->
    <div v-if="menuOpen" class="shrink-0 bg-[#1E1E1E] border-b border-white/10">
      <button @click="cycleSortOrder"
              class="w-full text-left px-4 py-3 text-white text-sm active:bg-white/5">
        Сортировка: {{ sortLabel }}
      </button>
      <button v-if="commentQueue.state.items.length" @click="menuOpen = false; $router.push({ name: 'settings' })"
              class="w-full text-left px-4 py-3 text-[#FBBF24] text-sm active:bg-white/5">
        ⏳ Не отправлено комментариев: {{ commentQueue.state.items.length }}
      </button>
      <button @click="menuOpen = false; $router.push({ name: 'schedule' })"
              class="w-full text-left px-4 py-3 text-white text-sm active:bg-white/5">
        📅 Расписание выходов
      </button>
      <button @click="menuOpen = false; $router.push({ name: 'acts' })"
              class="w-full text-left px-4 py-3 text-white text-sm active:bg-white/5 flex items-center justify-between">
        <span>📋 Акты</span>
        <span v-if="actsPendingCount > 0" class="bg-[#DC2626] text-white text-xs rounded-full px-2 py-0.5 min-w-[20px] text-center">{{ actsPendingCount }}</span>
      </button>
      <button @click="menuOpen = false; $router.push({ name: 'profile' })"
              class="w-full text-left px-4 py-3 text-white text-sm active:bg-white/5">
        👤 Профиль
      </button>
      <button @click="menuOpen = false; $router.push({ name: 'settings' })"
              class="w-full text-left px-4 py-3 text-white text-sm active:bg-white/5">
        ⚙️ Настройки
      </button>
      <button @click="doLogout" class="w-full text-left px-4 py-3 text-[#F87171] text-sm active:bg-white/5">
        Выйти
      </button>
    </div>

    <!-- Вкладки -->
    <div class="shrink-0 flex" style="background:#1D4ED8">
      <button v-for="tab in tabs" :key="tab.key" @click="activeTab = tab.key"
              class="flex-1 py-2.5 text-sm font-medium border-b-2 transition-colors"
              :class="activeTab === tab.key ? 'text-white border-white' : 'text-[#AACCFF] border-transparent'">
        {{ tab.label }}
        <span v-if="tab.count" class="ml-1">({{ tab.count }})</span>
      </button>
      <button @click="$router.push({ name: 'connections' })"
              class="flex-1 py-2.5 text-sm font-medium border-b-2 border-transparent text-[#AACCFF]">
        Подключения
      </button>
    </div>

    <!-- Список -->
    <div class="flex-1 min-h-0">
      <PullToRefresh @refresh="load">
        <div class="p-2">
          <div v-if="loading && !hasLoadedOnce" class="flex justify-center py-10">
            <svg class="w-6 h-6 text-[#3B82F6] animate-spin" viewBox="0 0 24 24" fill="none">
              <path d="M21 12a9 9 0 11-2.64-6.36" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
            </svg>
          </div>

          <div v-else-if="currentList.length === 0" class="flex flex-col items-center justify-center py-16 text-[#888888]">
            <svg class="w-14 h-14 mb-3 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            <span class="text-sm">Нет заявок</span>
          </div>

          <template v-for="item in currentList" :key="(item.__kind === 'connection' ? 'c-' : 't-') + item.id">
            <!-- Заявка на подключение, назначенная на этот день -- слита в общий
                 список вместе с обычными заявками (2026-09-08, по образцу веб-
                 дашборда), а не только в отдельном экране "Подключения", см.
                 API_MOBILE.md. -->
            <ConnectionCard v-if="item.__kind === 'connection'" :request="item"
                            @open="$router.push({ name: 'connection-detail', params: { id: item.id } })" />
            <TicketCard v-else :ticket="item" :group="activeTab === 'overdue' ? 'overdue' : activeTab"
                        :is-new="newIds.has(item.id)"
                        @open="$router.push({ name: 'ticket-detail', params: { id: item.id } })"
                        @open-act="$router.push({ name: 'act-detail', params: { id: $event } })"
                        @swipe-close="$router.push({ name: 'ticket-detail', params: { id: item.id }, query: { action: 'close' } })"
                        @swipe-reschedule="$router.push({ name: 'ticket-detail', params: { id: item.id }, query: { action: 'reschedule' } })" />
          </template>
        </div>
      </PullToRefresh>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import api from '../api'
import { auth } from '../store/auth'
import { settings } from '../store/settings'
import { commentQueue } from '../store/commentQueue'
import { useRouter } from 'vue-router'
import PullToRefresh from '../components/PullToRefresh.vue'
import TicketCard from '../components/TicketCard.vue'
import ConnectionCard from '../components/ConnectionCard.vue'

const router = useRouter()

const raw = ref({
  overdue: [], today: [], new_today: [], tomorrow: [],
  overdue_connections: [], today_connections: [], tomorrow_connections: [],
})
const loading = ref(false)
const hasLoadedOnce = ref(false)
const lastSyncLabel = ref('Ещё не синхронизировано')
const activeTab = ref('today')
const menuOpen = ref(false)
const actsPendingCount = ref(0)

const todayLabel = new Date().toLocaleDateString('ru-RU', { day: 'numeric', month: 'long', weekday: 'short' })

const sortLabels = { time: 'по времени', address: 'по адресу', service: 'по участку', status: 'по статусу' }
const sortLabel = computed(() => sortLabels[settings.sortOrder] || 'по времени')
const sortCycle = ['time', 'address', 'service', 'status']
function cycleSortOrder() {
  const idx = sortCycle.indexOf(settings.sortOrder)
  settings.sortOrder = sortCycle[(idx + 1) % sortCycle.length]
}

const newIds = computed(() => new Set(raw.value.new_today.map((t) => t.id)))

// Заявки на подключение (status=scheduled) подмешиваются в каждый бакет дня
// рядом с обычными заявками -- помечены `__kind: 'connection'`, чтобы шаблон
// мог отрисовать их через ConnectionCard вместо TicketCard. Те же 3 бакета,
// что и у тикетов (overdue/today/tomorrow), приходят с сервера уже отдельными
// полями (см. Api/TicketController::index()) -- дата "сегодня/завтра/просрочено"
// должна совпадать 1:1 с тем, что видно на вкладке "Подключения" и на вебе.
function tagConnections(list) {
  return list.map((c) => ({ ...c, __kind: 'connection' }))
}

const todayMerged = computed(() => {
  const map = new Map()
  ;[...raw.value.today, ...raw.value.new_today].forEach((t) => map.set(t.id, t))
  return [...map.values(), ...tagConnections(raw.value.today_connections)]
})

const overdueMerged = computed(() => [...raw.value.overdue, ...tagConnections(raw.value.overdue_connections)])
const tomorrowMerged = computed(() => [...raw.value.tomorrow, ...tagConnections(raw.value.tomorrow_connections)])

function applyFilter(list) {
  let out = list
  if (settings.serviceTypeFilter) {
    out = out.filter((t) => t.service_type?.name === settings.serviceTypeFilter)
  }
  if (settings.territoryFilter) {
    out = out.filter((t) => t.territory?.id === settings.territoryFilter)
  }
  return out
}

function applyFilterSort(list) {
  let out = [...applyFilter(list)]
  if (settings.sortOrder === 'address') {
    out.sort((a, b) => (a.address?.full || a.address_string || '').localeCompare(b.address?.full || b.address_string || ''))
  } else if (settings.sortOrder === 'service') {
    out.sort((a, b) => (a.service_type?.name || '').localeCompare(b.service_type?.name || ''))
  } else if (settings.sortOrder === 'status') {
    // Группами по status.sort_order -- открытые статусы сверху, закрытые
    // (обычно sort_order=5) в центре, отменённые (обычно sort_order=6,
    // максимум) снизу; внутри группы -- по времени. Тот же принцип, что и
    // в Android (по продуктовому решению -- чисто локальная настройка
    // устройства, не синхронизируется с сервером, см. API_MOBILE.md).
    out.sort((a, b) => {
      const tierDiff = (a.status?.sort_order ?? 0) - (b.status?.sort_order ?? 0)
      if (tierDiff) return tierDiff
      return new Date(a.scheduled_at || 0) - new Date(b.scheduled_at || 0)
    })
  } else {
    out.sort((a, b) => new Date(a.scheduled_at || 0) - new Date(b.scheduled_at || 0))
  }
  return out
}

const tabs = computed(() => [
  { key: 'overdue', label: 'Просрочено', count: applyFilter(overdueMerged.value).length },
  { key: 'today', label: 'Сегодня', count: applyFilter(todayMerged.value).length },
  { key: 'tomorrow', label: 'Завтра', count: applyFilter(tomorrowMerged.value).length },
])

const currentList = computed(() => {
  const list = activeTab.value === 'today' ? todayMerged.value
             : activeTab.value === 'tomorrow' ? tomorrowMerged.value
             : overdueMerged.value
  return applyFilterSort(list)
})

const allTickets = computed(() => [
  ...raw.value.overdue, ...raw.value.today, ...raw.value.new_today, ...raw.value.tomorrow,
  ...raw.value.overdue_connections, ...raw.value.today_connections, ...raw.value.tomorrow_connections,
])

const serviceTypes = computed(() =>
  [...new Set([settings.serviceTypeFilter, ...allTickets.value.map((t) => t.service_type?.name)].filter(Boolean))].sort()
)

// Список территорий для фильтра -- считается на клиенте из уже загруженных
// заявок (свой territory есть у каждой заявки, см. API_MOBILE.md), а не
// отдельным запросом -- тот же подход, что и у serviceTypes выше.
const territories = computed(() => {
  const map = new Map()
  allTickets.value.forEach((t) => { if (t.territory) map.set(t.territory.id, t.territory) })
  return [...map.values()].sort((a, b) => a.name.localeCompare(b.name))
})

async function load() {
  loading.value = true
  try {
    const { data } = await api.get('/tickets')
    raw.value = data
    lastSyncLabel.value = 'Обновлено в ' + new Date().toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
  } catch {
    lastSyncLabel.value = 'Нет соединения, показаны кешированные данные'
  } finally {
    loading.value = false
    hasLoadedOnce.value = true
  }
  loadActsBadge()
}

// Отдельный, не блокирующий основную загрузку запрос -- бейдж на пункте
// меню "Акты" (акты, ожидающие утверждения именно текущим пользователем).
async function loadActsBadge() {
  try {
    const { data } = await api.get('/acts')
    actsPendingCount.value = data.data.filter((a) => a.status === 'pending_foreman' && a.can.foreman_review).length
  } catch { /* тихо -- это не критичный запрос */ }
}

function doLogout() {
  menuOpen.value = false
  auth.logout()
  router.replace({ name: 'login' })
}

let autoRefreshTimer = null
function scheduleAutoRefresh() {
  if (autoRefreshTimer) clearInterval(autoRefreshTimer)
  autoRefreshTimer = setInterval(() => {
    load()
    commentQueue.flush()
  }, settings.syncIntervalMinutes * 60 * 1000)
}
watch(() => settings.syncIntervalMinutes, scheduleAutoRefresh)

onMounted(() => {
  load()
  commentQueue.flush()
  scheduleAutoRefresh()
})
onUnmounted(() => clearInterval(autoRefreshTimer))
</script>
