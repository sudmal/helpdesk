<template>
  <div class="space-y-3">
    <div class="flex flex-wrap items-start justify-between gap-2">
      <RangePicker :range="range" :modes="['day', 'week', 'month', 'quarter', 'period']" />
      <a href="https://speed.vega8.ru" target="_blank" rel="noopener"
         class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-medium bg-blue-600 hover:bg-blue-700 text-white transition-colors">
        Открыть speedtest
        <span aria-hidden="true">↗</span>
      </a>
    </div>

    <p class="text-xs text-gray-400">
      Результаты внутреннего speedtest (speed.vega8.ru) за период. Скорость — Мбит/с. Адрес — IP, с которого абонент
      открыл тест (для абонентов за NAT это общий внешний адрес). В таблице — до 2000 последних результатов периода.
    </p>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 text-center">
        <div class="text-2xl font-bold text-gray-800">{{ data.summary.n }}</div>
        <div class="text-xs text-gray-500 mt-1">Тестов <span v-if="data.summary.ips">· {{ data.summary.ips }} IP</span></div>
      </div>
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 text-center">
        <div class="text-2xl font-bold text-blue-600">{{ fmt(data.summary.dl_avg, 0) }}</div>
        <div class="text-xs text-gray-500 mt-1">Вниз, среднее · медиана {{ fmt(data.summary.dl_median, 0) }}</div>
      </div>
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 text-center">
        <div class="text-2xl font-bold text-emerald-600">{{ fmt(data.summary.ul_avg, 0) }}</div>
        <div class="text-xs text-gray-500 mt-1">Вверх, среднее · медиана {{ fmt(data.summary.ul_median, 0) }}</div>
      </div>
      <div class="bg-white rounded-xl border border-gray-200 p-3.5 text-center">
        <div class="text-2xl font-bold text-gray-800">{{ fmt(data.summary.ping_avg, 1) }} <span class="text-sm font-normal text-gray-400">мс</span></div>
        <div class="text-xs text-gray-500 mt-1">Пинг · джиттер {{ fmt(data.summary.jitter_avg, 1) }} мс</div>
      </div>
    </div>

    <div v-show="data.daily.length > 1" class="bg-white rounded-xl border border-gray-200 p-3">
      <div class="text-xs text-gray-500 mb-2">Средняя скорость по дням, Мбит/с</div>
      <div style="height: 220px"><canvas ref="chartEl"></canvas></div>
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <input v-model="search" type="text" placeholder="Поиск по номеру, IP или браузеру…"
             class="border border-gray-300 rounded-lg px-3 py-1.5 text-sm w-64 focus:outline-none focus:ring-2 focus:ring-blue-500" />
      <label class="text-sm text-gray-500">вниз от</label>
      <input v-model.number="minDl" type="number" min="0" placeholder="0"
             class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm w-20 focus:outline-none focus:ring-2 focus:ring-blue-500" />
      <label class="text-sm text-gray-500">до</label>
      <input v-model.number="maxDl" type="number" min="0" placeholder="∞"
             class="border border-gray-300 rounded-lg px-2 py-1.5 text-sm w-20 focus:outline-none focus:ring-2 focus:ring-blue-500" />
      <button @click="reset" class="text-sm text-gray-500 hover:text-gray-700 px-2">Сбросить</button>
      <div class="flex-1"></div>
      <span class="text-xs text-gray-400">Показано {{ filtered.length }} из {{ data.rows.length }}</span>
      <button @click="exportCsv" :disabled="!filtered.length"
              class="px-3 py-1.5 rounded-lg text-sm font-medium bg-gray-100 hover:bg-gray-200 text-gray-700 disabled:opacity-40">Экспорт CSV</button>
    </div>

    <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
      <div v-if="range.state.loading" class="text-center py-10 text-gray-400 text-sm">Загрузка…</div>
      <div v-else-if="!filtered.length" class="text-center py-10 text-gray-400 text-sm">Результатов нет</div>
      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="bg-gray-50 text-xs text-gray-500 border-b border-gray-100 font-medium">
              <th class="text-left px-4 py-2.5 whitespace-nowrap cursor-pointer select-none" @click="sortBy('id')">№{{ arrow('id') }}</th>
              <th class="text-left px-3 py-2.5 whitespace-nowrap cursor-pointer select-none" @click="sortBy('created_at')">Время{{ arrow('created_at') }}</th>
              <th class="text-left px-3 py-2.5 whitespace-nowrap cursor-pointer select-none" @click="sortBy('client_ip')">IP{{ arrow('client_ip') }}</th>
              <th class="text-right px-3 py-2.5 whitespace-nowrap cursor-pointer select-none" @click="sortBy('download_mbps')">Вниз{{ arrow('download_mbps') }}</th>
              <th class="text-right px-3 py-2.5 whitespace-nowrap cursor-pointer select-none" @click="sortBy('upload_mbps')">Вверх{{ arrow('upload_mbps') }}</th>
              <th class="text-right px-3 py-2.5 whitespace-nowrap cursor-pointer select-none" @click="sortBy('ping_ms')">Пинг, мс{{ arrow('ping_ms') }}</th>
              <th class="text-right px-3 py-2.5 whitespace-nowrap hidden md:table-cell">Джиттер, мс</th>
              <th class="text-left px-3 py-2.5 hidden lg:table-cell">Браузер</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in filtered" :key="r.id" class="border-b border-gray-50 hover:bg-gray-50">
              <td class="px-4 py-2 font-semibold text-gray-900 whitespace-nowrap tabular-nums">{{ r.id }}</td>
              <td class="px-3 py-2 text-gray-600 whitespace-nowrap tabular-nums">{{ r.created_at }}</td>
              <td class="px-3 py-2 font-mono text-gray-800 whitespace-nowrap">{{ r.client_ip }}</td>
              <td class="px-3 py-2 text-right font-semibold tabular-nums text-blue-700">{{ fmt(r.download_mbps, 1) }}</td>
              <td class="px-3 py-2 text-right font-semibold tabular-nums text-emerald-700">{{ fmt(r.upload_mbps, 1) }}</td>
              <td class="px-3 py-2 text-right tabular-nums text-gray-600">{{ fmt(r.ping_ms, 0) }}</td>
              <td class="px-3 py-2 text-right tabular-nums text-gray-500 hidden md:table-cell">{{ fmt(r.jitter_ms, 1) }}</td>
              <td class="px-3 py-2 text-xs text-gray-400 hidden lg:table-cell max-w-xs truncate" :title="r.user_agent">{{ shortUa(r.user_agent) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import Chart from 'chart.js/auto'
import RangePicker from '@/Components/Reports/RangePicker.vue'
import { useReportRange } from '@/Composables/useReportRange'

const range = useReportRange('reports.speedtest', {
  summary: { n: 0, ips: 0, dl_avg: null, dl_median: null, ul_avg: null, ul_median: null, ping_avg: null, jitter_avg: null },
  daily: [],
  rows: [],
})
const data = computed(() => range.state.data)

const search = ref('')
const minDl  = ref(null)
const maxDl  = ref(null)
const sort   = ref({ key: 'created_at', dir: 'desc' })

const filtered = computed(() => {
  const q = search.value.trim().toLowerCase()
  let rows = data.value.rows.filter(r => {
    if (q && !(String(r.id) === q.replace(/^№\s*/, '') || r.client_ip.toLowerCase().includes(q) || (r.user_agent || '').toLowerCase().includes(q))) return false
    if (minDl.value != null && minDl.value !== '' && r.download_mbps < minDl.value) return false
    if (maxDl.value != null && maxDl.value !== '' && r.download_mbps > maxDl.value) return false
    return true
  })
  const { key, dir } = sort.value
  const k = dir === 'asc' ? 1 : -1
  return [...rows].sort((a, b) => {
    const x = a[key], y = b[key]
    if (x == null && y == null) return 0
    if (x == null) return 1
    if (y == null) return -1
    return (x > y ? 1 : x < y ? -1 : 0) * k
  })
})

function sortBy(key) {
  sort.value = sort.value.key === key
    ? { key, dir: sort.value.dir === 'asc' ? 'desc' : 'asc' }
    : { key, dir: key === 'client_ip' ? 'asc' : 'desc' }
}
const arrow = (key) => sort.value.key === key ? (sort.value.dir === 'asc' ? ' ▲' : ' ▼') : ''
function reset() { search.value = ''; minDl.value = null; maxDl.value = null }

const fmt = (v, d = 1) => v == null ? '—' : Number(v).toFixed(d)

function shortUa(ua) {
  if (!ua) return '—'
  const m = ua.match(/(Edg|OPR|YaBrowser|Firefox|Chrome|Safari)\/[\d.]+/)
  const os = /Windows/.test(ua) ? 'Windows' : /Android/.test(ua) ? 'Android' : /iPhone|iPad/.test(ua) ? 'iOS' : /Mac OS/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : ''
  return [m ? m[0].replace('/', ' ') : ua.slice(0, 40), os].filter(Boolean).join(' · ')
}

function exportCsv() {
  const head = ['№', 'Время', 'IP', 'Вниз Мбит/с', 'Вверх Мбит/с', 'Пинг мс', 'Джиттер мс', 'Браузер']
  const esc = (s) => '"' + String(s ?? '').replace(/"/g, '""') + '"'
  const lines = [head.map(esc).join(';')]
  for (const r of filtered.value) {
    lines.push([r.id, r.created_at, r.client_ip, r.download_mbps, r.upload_mbps, r.ping_ms, r.jitter_ms, r.user_agent].map(esc).join(';'))
  }
  const blob = new Blob(['﻿' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8' })
  const a = document.createElement('a')
  a.href = URL.createObjectURL(blob)
  a.download = 'speedtest_' + new Date().toISOString().slice(0, 10) + '.csv'
  a.click()
  URL.revokeObjectURL(a.href)
}

// ── график: средняя скорость по дням ──
const chartEl = ref(null)
let chart = null
function buildChart() {
  if (!chartEl.value) return
  if (chart) { chart.destroy(); chart = null }
  const d = data.value.daily
  if (d.length < 2) return
  chart = new Chart(chartEl.value, {
    type: 'line',
    data: {
      labels: d.map(x => x.day),
      datasets: [
        { label: 'Вниз', data: d.map(x => x.dl), borderColor: '#2563eb', backgroundColor: '#2563eb22', tension: 0.25, fill: true },
        { label: 'Вверх', data: d.map(x => x.ul), borderColor: '#059669', backgroundColor: '#05966922', tension: 0.25, fill: true },
      ],
    },
    options: { responsive: true, maintainAspectRatio: false, scales: { y: { beginAtZero: true } } },
  })
}
watch(() => data.value.daily, () => nextTick(buildChart))

onMounted(() => {
  range.state.periodMode = 'month'
  range.ensureLoaded()
})
onBeforeUnmount(() => { if (chart) chart.destroy() })
</script>
