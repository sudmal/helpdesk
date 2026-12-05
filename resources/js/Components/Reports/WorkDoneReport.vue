<template>
  <div class="space-y-3">
    <div class="flex flex-wrap items-center gap-3">
      <RangePicker :range="range" class="!mb-0" />
      <select v-model="serviceType" @change="range.refresh()"
              class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">
        <option :value="null">Все</option>
        <option v-for="st in data.service_types" :key="st.id" :value="st.id">{{ st.name }}</option>
      </select>
    </div>

    <p class="text-xs text-gray-400">
      Закрытые заявки за период по типам и бригадам. В скобках — сколько из них оформлено актом.
      У большинства строк цифра открывает список заявок, цифра в скобках — список актов.
      Строки «Подключение» и «Перекл. на PON» складывают обычные заявки и заявки на подключение —
      двух разных списков для одной ссылки нет, поэтому клик по ним открывает объединённый список
      прямо здесь. «Восстановление» объединяет заявки с заменой кабеля и без, клик по нему открывает
      оба типа сразу. Итоговая строка не кликается.
    </p>

    <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
      <div v-if="range.state.loading" class="text-center py-10 text-gray-400 text-sm">Загрузка…</div>
      <div v-else-if="!data.rows.length" class="text-center py-10 text-gray-400 text-sm">
        За выбранный период закрытых заявок нет
      </div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="bg-gray-50 text-xs text-gray-500 border-b border-gray-100 font-medium">
              <th class="text-left px-4 py-2.5 whitespace-nowrap">Тип работ</th>
              <th class="text-right px-4 py-2.5 whitespace-nowrap">Всего (с актами)</th>
              <th v-for="b in data.brigades" :key="b.key"
                  class="text-right px-4 py-2.5 whitespace-nowrap">{{ b.name }} (с актами)</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in data.rows" :key="r.key" class="border-b border-gray-50 hover:bg-gray-50">
              <td class="px-4 py-2 text-gray-800 whitespace-nowrap">{{ r.label }}</td>
              <td class="px-4 py-2 text-right font-semibold text-gray-800 whitespace-nowrap">
                <button v-if="r.source === 'merged'" @click="openMergedDetail(r, null)" class="text-blue-600 hover:underline">{{ fmt(r) }}</button>
                <Cell v-else :row="r" :cell="r" :period="data.period" :closed-status-id="data.closed_status_id" />
              </td>
              <td v-for="b in data.brigades" :key="b.key" class="px-4 py-2 text-right text-gray-600 whitespace-nowrap">
                <template v-if="r.by_brigade[b.key]">
                  <button v-if="r.source === 'merged'" @click="openMergedDetail(r, b.key)" class="text-blue-600 hover:underline">{{ fmt(r.by_brigade[b.key]) }}</button>
                  <Cell v-else :row="r" :cell="r.by_brigade[b.key]" :brigade-key="b.key"
                        :period="data.period" :closed-status-id="data.closed_status_id" />
                </template>
                <span v-else>—</span>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="bg-gray-50 border-t border-gray-200 font-semibold text-gray-800">
              <td class="px-4 py-2.5">Итого</td>
              <td class="px-4 py-2.5 text-right whitespace-nowrap">{{ fmt(data.total) }}</td>
              <td v-for="b in data.brigades" :key="b.key" class="px-4 py-2.5 text-right whitespace-nowrap">{{ fmt(b) }}</td>
            </tr>
            <!-- Соотношение работ с актами и без актов — столбик под каждой колонкой -->
            <tr class="border-t border-gray-100 bg-white font-normal">
              <td class="px-4 py-3 align-bottom text-xs text-gray-500">
                <div class="font-medium text-gray-600 mb-1">Соотношение</div>
                <div class="flex items-center gap-1"><span class="inline-block w-2.5 h-2.5 rounded-sm bg-green-500"></span> с актами</div>
                <div class="flex items-center gap-1"><span class="inline-block w-2.5 h-2.5 rounded-sm bg-orange-500"></span> без актов</div>
              </td>
              <td class="px-4 py-3 align-bottom">
                <RatioBar :all="data.total.all" :act="data.total.act" />
              </td>
              <td v-for="b in data.brigades" :key="b.key" class="px-4 py-3 align-bottom">
                <RatioBar :all="b.all" :act="b.act" />
              </td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>

    <!-- Объединённый список для строк "Подключение"/"Перекл. на PON" -- у
         суммы двух источников (заявки + заявки на подключение) нет единой
         страницы списка, поэтому показываем прямо тут (2026-09-29). -->
    <div v-if="mergedDetail.open" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @click.self="mergedDetail.open = false">
      <div class="bg-white rounded-2xl shadow-xl w-full max-w-3xl max-h-[85vh] overflow-y-auto p-5">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-sm font-semibold text-gray-800">{{ mergedDetail.title }}</h3>
          <button @click="mergedDetail.open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
        </div>
        <div v-if="mergedDetail.loading" class="text-center py-8 text-gray-400 text-sm">Загрузка…</div>
        <template v-else>
          <p v-if="mergedDetail.truncated" class="text-xs text-amber-600 mb-2">Показаны первые {{ mergedDetail.rows.length }} — сузьте период, чтобы увидеть все.</p>
          <table class="w-full text-xs">
            <thead class="text-gray-400 uppercase border-b border-gray-100">
              <tr>
                <th class="text-left py-1.5 pr-2">Тип</th>
                <th class="text-left py-1.5 px-2">Адрес</th>
                <th class="text-left py-1.5 px-2">Бригада</th>
                <th class="text-left py-1.5 px-2">Закрыто</th>
                <th class="text-left py-1.5 pl-2">Акт</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
              <tr v-for="row in mergedDetail.rows" :key="row.source + row.id">
                <td class="py-1.5 pr-2 whitespace-nowrap">
                  <Link v-if="row.source === 'ticket'" :href="route('tickets.show', row.id)" class="text-blue-600 hover:underline">{{ row.number }}</Link>
                  <Link v-else :href="route('connection-requests.index', { open: row.id })" class="text-blue-600 hover:underline">Заявка на подключение</Link>
                </td>
                <td class="py-1.5 px-2">{{ row.address || '—' }}</td>
                <td class="py-1.5 px-2 whitespace-nowrap">{{ row.brigade_name }}</td>
                <td class="py-1.5 px-2 whitespace-nowrap">{{ formatDetailDate(row.closed_at) }}</td>
                <td class="py-1.5 pl-2 whitespace-nowrap">
                  <Link v-if="row.act_id" :href="route('acts.show', row.act_id)" class="text-blue-600 hover:underline">{{ row.act_number }}</Link>
                  <span v-else class="text-gray-300">—</span>
                </td>
              </tr>
              <tr v-if="!mergedDetail.rows.length">
                <td colspan="5" class="text-center py-6 text-gray-400">Пусто</td>
              </tr>
            </tbody>
          </table>
        </template>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, defineComponent, h, onMounted, reactive, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import RangePicker from '@/Components/Reports/RangePicker.vue'
import { useReportRange } from '@/Composables/useReportRange'

// Переключатель "Все / Интернет / КТВ / ..." — список участков приходит из
// самого ответа отчёта (data.service_types), чтобы не дублировать справочник
// на фронте; сам фильтр — обычный доп.параметр запроса (getExtraParams).
// По умолчанию "Интернет" — самый частый случай, не "Все"
const serviceType = ref(1)

const range = useReportRange(
  'reports.works-done',
  { rows: [], brigades: [], total: { all: 0, act: 0 }, period: null, closed_status_id: null, service_types: [] },
  () => (serviceType.value ? { service_type: serviceType.value } : {}),
)
const data = computed(() => range.state.data)

// "N (M)": N — все закрытые заявки, M — из них с актом
const fmt = (c) => `${c.all} (${c.act})`

// Объединённый список по клику на "Подключение"/"Перекл. на PON" — см.
// комментарий в шаблоне и ReportsController::worksDoneDetailData().
const mergedDetail = reactive({ open: false, loading: false, title: '', rows: [], truncated: false })

async function openMergedDetail(row, brigadeKey) {
  const brigade = data.value.brigades.find(b => b.key === brigadeKey)
  mergedDetail.title = row.label + (brigade ? ' — ' + brigade.name : '')
  mergedDetail.open = true
  mergedDetail.loading = true
  mergedDetail.rows = []
  try {
    const { data: res } = await axios.get(route('reports.works-done-detail'), {
      params: {
        type_id: row.type_id,
        kind: row.kind,
        closed_from: data.value.period.from,
        closed_to: data.value.period.to,
        service_type: serviceType.value,
        brigade: brigadeKey === 0 ? 'none' : brigadeKey,
      },
    })
    mergedDetail.rows = res.rows
    mergedDetail.truncated = res.truncated
  } finally {
    mergedDetail.loading = false
  }
}
function formatDetailDate(val) {
  if (!val) return '—'
  return new Date(val).toLocaleDateString('ru-RU') + ' ' + new Date(val).toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}

// Ячейка "N (M)": N → список заявок (или заявок на подключение), M → список актов.
// brigadeKey не задан — колонка "Всего" по строке (без фильтра по бригаде);
// brigadeKey === 0 — "Без бригады". row.type_id может быть строкой со
// списком id через запятую ("3,8") — у слитых однотипных строк (см.
// ReportsController::worksDoneData); Tickets/Acts controllers понимают это
// как IN(...) наравне с одиночным id.
const Cell = defineComponent({
  props: {
    row:            { type: Object, required: true },
    cell:           { type: Object, required: true },
    brigadeKey:     { type: [Number, String], default: undefined },
    period:         { type: Object, default: null },
    closedStatusId: { type: Number, default: null },
  },
  setup(props) {
    const linkCls = 'text-blue-600 hover:underline'

    const base = () => {
      const q = {}
      if (props.brigadeKey !== undefined) q.brigade = props.brigadeKey === 0 ? 'none' : props.brigadeKey
      if (props.period) { q.closed_from = props.period.from; q.closed_to = props.period.to }
      return q
    }

    const allUrl = () => props.row.source === 'ticket'
      ? route('tickets.index', { ...base(), status: props.closedStatusId, type: props.row.type_id })
      : route('connection-requests.index', { ...base(), status: 'closed', kind: props.row.kind })

    const actUrl = () => route('acts.index', {
      ...base(), tab: 'all',
      ...(props.row.source === 'ticket' ? { ticket_type: props.row.type_id } : { kind: props.row.kind }),
    })

    return () => h('span', [
      h(Link, { href: allUrl(), class: linkCls }, () => String(props.cell.all)),
      ' (',
      props.cell.act > 0
        ? h(Link, { href: actUrl(), class: linkCls }, () => String(props.cell.act))
        : '0',
      ')',
    ])
  },
})

// Столбик 100%: снизу зелёная часть — работы с актом, сверху оранжевая — без акта.
// Подписи: число работ в сегменте (если сегмент достаточно высок) и % с актами под столбиком.
const RatioBar = defineComponent({
  props: { all: { type: Number, required: true }, act: { type: Number, required: true } },
  setup(props) {
    return () => {
      const without = props.all - props.act
      const pctAct = props.all ? (props.act / props.all) * 100 : 0
      const pctNo  = props.all ? 100 - pctAct : 0
      const seg = (cls, pct, n) => pct > 0
        ? h('div', { class: `${cls} flex items-center justify-center text-[11px] font-semibold text-white`, style: { height: pct + '%' } }, pct >= 12 ? String(n) : '')
        : null
      return h('div', { class: 'flex flex-col items-end gap-1', title: `С актами: ${props.act} · без актов: ${without} · всего: ${props.all}` }, [
        h('div', { class: 'w-14 h-40 rounded-md overflow-hidden bg-gray-100 flex flex-col-reverse' }, [
          seg('bg-green-500', pctAct, props.act),
          seg('bg-orange-500', pctNo, without),
        ]),
        h('div', { class: 'text-xs text-gray-500 font-medium' }, props.all ? `${Math.round(pctAct)}% с актами` : '—'),
      ])
    }
  },
})

onMounted(() => {
  range.state.periodMode = 'month'
  range.ensureLoaded()
})

</script>
