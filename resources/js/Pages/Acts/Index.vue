<template>
  <Head title="Акты" />
  <AppLayout title="Акты" help-tab="overview" help-section="acts">

    <!-- Вкладки -->
    <div class="flex bg-gray-100 rounded-lg p-1 gap-0.5 w-fit mb-3">
      <button v-for="t in tabs" :key="t.id" @click="switchTab(t.id)"
              :class="['px-3 py-1 rounded-md text-sm font-medium transition-colors',
                       tab === t.id ? 'bg-white shadow text-gray-800' : 'text-gray-500 hover:text-gray-700']">
        {{ t.label }}
      </button>
      <!-- Отчёты по работам и материалам теперь в общем разделе Отчёты -->
      <Link v-if="canViewReports" :href="route('reports.index', { tab: 'materials' })"
            class="px-3 py-1 rounded-md text-sm font-medium text-gray-500 hover:text-gray-700 transition-colors">
        Отчёты →
      </Link>
      <button v-if="canBulkArchive" @click="openBulkArchive"
              class="ml-auto px-3 py-1 rounded-md text-sm font-medium text-gray-500 hover:text-gray-700 transition-colors">
        Массово в архив...
      </button>
    </div>

    <!-- Модалка массовой архивации — только superadmin (см. canBulkArchive) -->
    <Modal v-if="bulkArchive.show" @close="closeBulkArchive" size="md">
      <template #title>Массовая отправка в архив</template>
      <div class="space-y-3">
        <p class="text-xs text-gray-500">
          Отправляет в архив все акты за период, у которых есть все требуемые подписи
          (ПЭО/Логистика/Абонотдел — с учётом того, что отдел с выключенным правом
          обработки актов в Настройках → Роли в расчёт не берётся). Акты, которым
          реально не хватает чьей-то визы, не трогает.
        </p>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="field-label">С</label>
            <input v-model="bulkArchive.from" type="date" class="field-input w-full" />
          </div>
          <div>
            <label class="field-label">По</label>
            <input v-model="bulkArchive.to" type="date" class="field-input w-full" />
          </div>
        </div>

        <button @click="previewBulkArchive" :disabled="!bulkArchive.from || !bulkArchive.to || bulkArchive.loading"
                class="btn-outline text-sm w-full">
          {{ bulkArchive.loading ? 'Считаю...' : 'Посчитать' }}
        </button>

        <div v-if="bulkArchive.preview" class="bg-gray-50 rounded-xl p-3 text-sm space-y-1">
          <p class="font-medium text-gray-800">Готовы к архиву: {{ bulkArchive.preview.ready }}</p>
          <p v-if="blockedTotal" class="text-gray-500 text-xs">
            Не хватает подписи и останутся как есть:
            <span v-if="bulkArchive.preview.blocked.peo">ПЭО — {{ bulkArchive.preview.blocked.peo }}; </span>
            <span v-if="bulkArchive.preview.blocked.logistics">Логистика — {{ bulkArchive.preview.blocked.logistics }}; </span>
            <span v-if="bulkArchive.preview.blocked.subscriber_dept">Абонотдел — {{ bulkArchive.preview.blocked.subscriber_dept }}</span>
          </p>
        </div>

        <div v-if="bulkArchive.error" class="text-sm text-red-600">{{ bulkArchive.error }}</div>

        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
          <button @click="closeBulkArchive" class="btn-outline text-sm">Отмена</button>
          <button @click="confirmBulkArchive"
                  :disabled="!bulkArchive.preview || !bulkArchive.preview.ready || bulkArchive.submitting"
                  class="btn-primary text-sm">
            {{ bulkArchive.submitting ? 'Отправляю...' : `Отправить ${bulkArchive.preview?.ready ?? ''} в архив` }}
          </button>
        </div>
      </div>
    </Modal>

    <SurveyQueue v-if="tab === 'surveys'" />
    <SurveySettings v-else-if="tab === 'survey_settings'" />

    <template v-else>
      <!-- Фильтр, пришедший из отчёта "Выполнено работ" -->
      <div v-if="reportFilterLabel" class="mb-2">
        <span class="inline-flex items-center gap-1 bg-blue-100 border border-blue-200 text-blue-700 text-xs px-2 py-0.5 rounded-full">
          Из отчёта: {{ reportFilterLabel }}
          <button @click="clearReportFilter" class="hover:text-blue-900">✕</button>
        </span>
      </div>

      <!-- Фильтры -->
      <div class="bg-white rounded-xl border border-gray-200 p-3 mb-3 flex flex-wrap gap-2.5 items-end">
        <div class="flex-1 min-w-48">
          <label class="field-label">Поиск</label>
          <input v-model="f.search" @keydown.enter="apply"
                 placeholder="Номер акта, номер заявки, адрес..."
                 class="field-input w-full" />
        </div>
        <div v-if="tab === 'active'">
          <label class="field-label">Статус</label>
          <select v-model="f.status" @change="apply" class="field-input">
            <option value="">Все</option>
            <option v-for="(label, key) in activeStatusLabels" :key="key" :value="key">{{ label }}</option>
          </select>
        </div>
        <div>
          <label class="field-label">Дата</label>
          <input v-model="f.date" @change="apply" type="date" class="field-input" />
        </div>
        <div>
          <label class="field-label">Тип</label>
          <select v-model="f.type" @change="apply" class="field-input">
            <option value="">Все</option>
            <option value="regular">Обычный</option>
            <option value="repair">Ремонт/Восстановление</option>
          </select>
        </div>
        <div>
          <label class="field-label">Бригада</label>
          <select v-model="f.brigade" @change="apply" class="field-input">
            <option value="">Все</option>
            <option v-for="b in brigades" :key="b.id" :value="b.id">{{ b.name }}</option>
          </select>
        </div>
        <div v-if="tab === 'archive'">
          <label class="field-label">Сортировка</label>
          <select v-model="f.sort" @change="apply" class="field-input">
            <option value="completed_at">По дате завершения</option>
            <option value="created_at">По дате создания</option>
            <option value="number">По номеру</option>
          </select>
        </div>
        <div v-if="tab === 'archive'">
          <button @click="toggleSortDir" class="btn-outline text-sm" :title="f.sort_dir === 'asc' ? 'По возрастанию' : 'По убыванию'">
            {{ f.sort_dir === 'asc' ? '↑' : '↓' }}
          </button>
        </div>
        <div v-if="tab === 'archive'">
          <button @click="apply" class="btn-primary text-sm">Найти</button>
        </div>
      </div>

      <!-- Таблица -->
      <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-3.5 py-2 border-b border-gray-100">
          <span class="text-sm text-gray-500">Всего: {{ acts.total }}</span>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-xs">
            <thead class="bg-gray-50 text-[11px] text-gray-400 uppercase tracking-wide">
              <tr v-if="tab === 'active'">
                <th class="px-2 py-1 text-left whitespace-nowrap">Создан</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Номер</th>
                <th class="px-2 py-1 text-right whitespace-nowrap">Сумма</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Адрес</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Тип</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Статус</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Бригадир</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">ПЭО</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Логистика</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Абонотдел</th>
              </tr>
              <tr v-else>
                <th class="px-2 py-1 text-left whitespace-nowrap">Номер</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Заявка</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Тип</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Территория / адрес</th>
                <th class="px-2 py-1 text-right whitespace-nowrap">Материалы</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Статус</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Завершил / отменил</th>
                <th class="px-2 py-1 text-left whitespace-nowrap">Дата</th>
              </tr>
            </thead>

            <!-- Активные: группировка по территории/бригаде -->
            <tbody v-if="tab === 'active'" class="divide-y divide-gray-100">
              <template v-for="row in groupedRows" :key="row.key">
                <tr v-if="row.isGroup" class="bg-gray-100">
                  <td colspan="10" class="px-2 py-1.5 text-center text-xs font-bold text-gray-700">
                    {{ row.territoryName }} <span class="text-gray-500 font-semibold">· {{ row.brigadeName }}</span>
                  </td>
                </tr>
                <tr v-else class="hover:bg-gray-50 cursor-pointer" :class="needsAck(row.act) ? 'bg-red-50/70' : ''"
                    @click="openAct(row.act.id)">
                  <td class="px-2 py-1 whitespace-nowrap text-gray-400">{{ fmtDate(row.act.created_at) }}</td>
                  <td class="px-2 py-1 whitespace-nowrap font-mono font-medium text-gray-800">
                    {{ row.act.number }}
                    <span v-if="needsAck(row.act)" class="ml-1 text-red-600 font-bold"
                          title="Состав акта изменён — есть неподтверждённые изменения">(!)</span>
                  </td>
                  <td class="px-2 py-1 whitespace-nowrap text-right font-medium">{{ amountLabel(row.act) }}</td>
                  <td class="px-2 py-1 whitespace-nowrap text-gray-600 max-w-[220px] truncate" :title="requestAddress(row.act)">{{ requestAddress(row.act) }}</td>
                  <td class="px-2 py-1 whitespace-nowrap">
                    <span class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 font-medium">{{ typeLabel(row.act.type) }}</span>
                  </td>
                  <td class="px-2 py-1 whitespace-nowrap">
                    <span :class="statusClass(row.act.status)" class="px-1.5 py-0.5 rounded font-medium">{{ statusLabels[row.act.status] || row.act.status }}</span>
                  </td>
                  <td class="px-2 py-1 whitespace-nowrap">
                    <span v-if="row.act.foreman_reviewed_at" class="px-1.5 py-0.5 rounded bg-green-100 text-green-700 font-medium">✓</span>
                    <span v-else class="text-gray-400">—</span>
                  </td>
                  <td class="px-2 py-1 whitespace-nowrap">
                    <span v-if="row.act.type === 'regular' && row.act.peo_processed_at" class="px-1.5 py-0.5 rounded bg-green-100 text-green-700 font-medium">✓</span>
                    <span v-else class="text-gray-400">—</span>
                  </td>
                  <td class="px-2 py-1 whitespace-nowrap">
                    <span v-if="row.act.logistics_processed_at" class="px-1.5 py-0.5 rounded bg-green-100 text-green-700 font-medium">✓</span>
                    <span v-else class="text-gray-400">—</span>
                  </td>
                  <td class="px-2 py-1 whitespace-nowrap">
                    <span v-if="row.act.subscriber_dept_processed_at" class="px-1.5 py-0.5 rounded bg-green-100 text-green-700 font-medium">✓</span>
                    <span v-else class="text-gray-400">—</span>
                  </td>
                </tr>
              </template>
              <tr v-if="!acts.data.length">
                <td colspan="10" class="px-4 py-8 text-center text-gray-400">Нет актов</td>
              </tr>
            </tbody>

            <!-- Архив: плоский список, без группировки -->
            <tbody v-else class="divide-y divide-gray-100">
              <tr v-for="act in acts.data" :key="act.id"
                  class="hover:bg-gray-50 cursor-pointer" @click="openAct(act.id)">
                <td class="px-2 py-1 whitespace-nowrap font-mono font-medium text-gray-800">{{ act.number }}</td>
                <td class="px-2 py-1 whitespace-nowrap text-blue-600">{{ requestLabel(act) }}</td>
                <td class="px-2 py-1 whitespace-nowrap">
                  <span class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 font-medium">{{ typeLabel(act.type) }}</span>
                </td>
                <td class="px-2 py-1 whitespace-nowrap">
                  <span v-if="requestTerritoryName(act)">{{ requestTerritoryName(act) }} · </span>{{ requestAddress(act) }}
                </td>
                <td class="px-2 py-1 whitespace-nowrap text-right font-medium">{{ materialsTotal(act) }} ₽</td>
                <td class="px-2 py-1 whitespace-nowrap">
                  <span :class="statusClass(act.status)" class="px-1.5 py-0.5 rounded font-medium">{{ statusLabels[act.status] || act.status }}</span>
                </td>
                <td class="px-2 py-1 whitespace-nowrap">{{ (act.status === 'cancelled' ? act.canceller?.name : act.subscriber_dept_completer?.name) || '—' }}</td>
                <td class="px-2 py-1 whitespace-nowrap text-gray-400">{{ fmtDate(act.status === 'cancelled' ? act.cancelled_at : act.subscriber_dept_completed_at) }}</td>
              </tr>
              <tr v-if="!acts.data.length">
                <td colspan="8" class="px-4 py-8 text-center text-gray-400">Ничего не найдено</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Пагинация -->
        <div v-if="acts.last_page > 1"
             class="px-4 py-2 border-t border-gray-100 flex items-center gap-2">
          <button v-for="link in acts.links" :key="link.label"
                  :disabled="!link.url || link.active"
                  @click="link.url && router.get(link.url, {}, { preserveState: true })"
                  v-html="link.label"
                  :class="['px-3 py-0.5 rounded-lg text-sm transition-colors',
                           link.active ? 'bg-blue-600 text-white' : 'hover:bg-gray-100 text-gray-600 disabled:opacity-40 disabled:cursor-default']" />
        </div>
      </div>
    </template>
  </AppLayout>
</template>

<script setup>
import { reactive, computed, watch } from 'vue'
import { Head, Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import AppLayout from '@/Components/Layout/AppLayout.vue'
import Modal from '@/Components/UI/Modal.vue'
import SurveyQueue from '@/Components/Acts/SurveyQueue.vue'
import SurveySettings from '@/Components/Acts/SurveySettings.vue'

const props = defineProps({
  tab:             { type: String, default: 'active' },
  acts:            { type: Object, default: null },
  filters:         { type: Object, default: () => ({}) },
  authUserId:      { type: Number, default: null },
  canViewReports:  { type: Boolean, default: false },
  canBulkArchive:  { type: Boolean, default: false },
  brigades:        { type: Array, default: () => [] },
  reportFilterLabel: { type: String, default: null },
  surveyAccess:    { type: Object, default: () => ({ conduct: false, manage: false }) },
})

// Массовая архивация за период — см. canBulkArchive (только superadmin)
const bulkArchive = reactive({
  show: false, from: '', to: '', loading: false, submitting: false, preview: null, error: '',
})
const blockedTotal = computed(() => {
  const b = bulkArchive.preview?.blocked
  return b ? (b.peo + b.logistics + b.subscriber_dept) : 0
})
function openBulkArchive() {
  const now = new Date()
  const first = new Date(now.getFullYear(), now.getMonth(), 1).toISOString().slice(0, 10)
  const today = now.toISOString().slice(0, 10)
  Object.assign(bulkArchive, { show: true, from: first, to: today, preview: null, error: '' })
}
function closeBulkArchive() {
  bulkArchive.show = false
}
async function previewBulkArchive() {
  bulkArchive.loading = true
  bulkArchive.error = ''
  bulkArchive.preview = null
  try {
    const { data } = await axios.get(route('acts.bulk-archive.preview'), { params: { from: bulkArchive.from, to: bulkArchive.to } })
    bulkArchive.preview = data
  } catch (e) {
    bulkArchive.error = e.response?.data?.message ?? 'Ошибка при расчёте'
  } finally {
    bulkArchive.loading = false
  }
}
function confirmBulkArchive() {
  if (!confirm(`Отправить ${bulkArchive.preview.ready} акт(ов) в архив за период ${bulkArchive.from} — ${bulkArchive.to}?`)) return
  bulkArchive.submitting = true
  router.post(route('acts.bulk-archive'), { from: bulkArchive.from, to: bulkArchive.to }, {
    preserveScroll: true,
    onSuccess: () => { closeBulkArchive(); router.reload() },
    onError: () => { bulkArchive.error = 'Ошибка при отправке в архив' },
    onFinish: () => { bulkArchive.submitting = false },
  })
}

// "(!)" виден только тому, кто создал акт (обычно монтажник) — это к нему
// относятся неподтверждённые правки бригадира в составе акта.
function needsAck(act) {
  return !!act.materials_changed_at && act.created_by === props.authUserId
}

const tabs = computed(() => [
  { id: 'active',  label: 'Активные' },
  { id: 'archive', label: 'Архив' },
  ...(props.surveyAccess.conduct ? [{ id: 'surveys', label: 'Опросы' }] : []),
  ...(props.surveyAccess.manage ? [{ id: 'survey_settings', label: 'Настройки опроса' }] : []),
])

const statusLabels = {
  pending_foreman:          'Ждёт бригадира',
  approved:                 'Утверждён',
  processing:               'В обработке',
  pending_subscriber_dept:  'К Архивации',
  completed:                'Завершён',
  cancelled:                'Отменён',
}

// В "Активных" завершённые/отменённые не показываются вовсе (они в Архиве) —
// эти статусы в фильтре этой вкладки не нужны.
const activeStatusLabels = Object.fromEntries(
  Object.entries(statusLabels).filter(([key]) => key !== 'completed' && key !== 'cancelled')
)

const f = reactive({
  status:   props.filters?.status   || '',
  type:     props.filters?.type     || '',
  brigade:  props.filters?.brigade  || '',
  search:   props.filters?.search   || '',
  sort:      props.filters?.sort      || 'completed_at',
  sort_dir:  props.filters?.sort_dir  || 'desc',
  date:      props.filters?.date      || '',
  ticket_type: props.filters?.ticket_type || '',
  kind:        props.filters?.kind        || '',
  closed_from: props.filters?.closed_from || '',
  closed_to:   props.filters?.closed_to   || '',
})

function apply() {
  router.get(route('acts.index'), { tab: props.tab, ...f }, { preserveState: true, replace: true })
}

// Живой поиск (2026-09-14) — запрос уходит через паузу после последнего
// нажатия, а не по Enter/blur. Debounce, а не watch по каждому символу
// напрямую, чтобы не слать запрос на каждую букву. replace:true в apply()
// и так не плодит историю браузера при каждом срабатывании.
let searchDebounce = null
watch(() => f.search, () => {
  clearTimeout(searchDebounce)
  searchDebounce = setTimeout(apply, 350)
})

function clearReportFilter() {
  router.get(route('acts.index'), { tab: 'active' }, { preserveState: false })
}

function switchTab(id) {
  router.get(route('acts.index'), { tab: id }, { preserveState: false })
}

// Передаём текущий адрес списка (вкладка/фильтры/страница) актом через query —
// кнопка "Назад" на карточке акта возвращает именно сюда, а не на дефолтный
// /acts. Надёжнее, чем полагаться на history back — не зависит от того,
// сколько раз до этого меняли фильтры (replace/push вперемешку).
function openAct(id) {
  router.get(route('acts.show', id), { from: window.location.href })
}

function toggleSortDir() {
  f.sort_dir = f.sort_dir === 'asc' ? 'desc' : 'asc'
  apply()
}

// Строки таблицы + вставленные заголовки групп по территории/бригаде (только для "Активных").
// Список уже отсортирован бэкендом (territory.sort_order, territory.name, brigade.name) —
// здесь только расставляем разделители при смене группы.
const groupedRows = computed(() => {
  if (!props.acts) return []
  const result = []
  let lastKey = null
  for (const act of props.acts.data) {
    const territoryName = requestTerritoryName(act) || 'Без территории'
    const brigadeName = act.ticket?.brigade?.name || act.connection_request?.brigade?.name || 'Без бригады'
    const key = territoryName + '|' + brigadeName
    if (key !== lastKey) {
      result.push({ isGroup: true, key: 'g-' + key, territoryName, brigadeName })
      lastKey = key
    }
    result.push({ isGroup: false, key: 'a-' + act.id, act })
  }
  return result
})

function materialsTotal(act) {
  return (act.materials ?? []).reduce((s, m) => s + m.price_at_time * m.quantity, 0).toFixed(2)
}

// Сумма для вкладки "Активные" (2026-09-12, заменила противоречивую колонку
// "Заявка" -- та у актов заявок на подключение показывала имя абонента
// вместо номера, т.к. у заявок на подключение своего номера нет). Реальная
// сумма материалов показывается всегда; если на акте акция -- абонент по
// факту платит фиксированную акционную цену, а не сумму материалов (см.
// ActController::show(), $amountDue = $act->promotion_price ?? $materialsTotal),
// поэтому она дописывается в скобках как дополнительная информация.
function amountLabel(act) {
  const total = materialsTotal(act)
  if (act.free_for_subscriber) {
    return `${total} ₽ (бесплатно для абонента)`
  }
  if (act.promotion_price != null) {
    return `${total} ₽ (акция: ${Number(act.promotion_price).toFixed(2)} ₽)`
  }
  return `${total} ₽`
}

// Акт теперь бывает от заявки (ticket) ИЛИ от заявки на подключение
// (connection_request) — эти три хелпера достают общее поле из того
// источника, который реально заполнен у конкретного акта.
function requestLabel(act) {
  if (act.ticket) return '#' + act.ticket.number
  if (act.connection_request) return act.connection_request.name
  return '—'
}

function requestTerritoryName(act) {
  return act.ticket?.address?.territory?.name || act.connection_request?.territory?.name || ''
}

function requestAddress(act) {
  if (act.ticket) {
    const a = act.ticket.address
    const apartment = act.ticket.apartment || a?.apartment
    const parts = [a?.city, a?.street, a?.building, apartment ? ('кв. ' + apartment) : null].filter(Boolean)
    return parts.join(', ') || '—'
  }
  return act.connection_request?.address_string || '—'
}

function typeLabel(type) {
  return type === 'repair' ? '🛠️ Ремонт' : type === 'regular' ? '💰 Обычный' : '—'
}

function statusClass(status) {
  return {
    pending_foreman:         'bg-amber-100 text-amber-700',
    approved:                'bg-indigo-100 text-indigo-700',
    processing:              'bg-indigo-100 text-indigo-700',
    pending_subscriber_dept: 'bg-indigo-100 text-indigo-700',
    completed:               'bg-green-100 text-green-700',
    cancelled:               'bg-red-100 text-red-700',
  }[status] || 'bg-gray-100 text-gray-600'
}

function fmtDate(d) {
  return d ? new Date(d).toLocaleDateString('ru-RU') : '—'
}

</script>
