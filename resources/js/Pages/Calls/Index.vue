<template>
  <Head :title="TAB_TITLES[activeTab]" />
  <AppLayout :title="TAB_TITLES[activeTab]" help-tab="dispatcher"
             :help-section="activeTab === 'calls' ? 'call-log' : 'call-queue'">

    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
      <div class="bg-gray-50 border-b border-gray-200 flex flex-wrap items-end gap-0.5 px-3 pt-2">
        <button @click="activeTab = 'calls'"
                :class="['px-4 py-2 rounded-t-xl text-sm font-medium transition-colors',
                         activeTab === 'calls'
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          Журнал звонков
        </button>
        <button @click="activeTab = 'techsupport'"
                :class="['px-4 py-2 rounded-t-xl text-sm font-medium transition-colors',
                         activeTab === 'techsupport'
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          Техподдержка
        </button>
        <button @click="activeTab = 'abonotdel'"
                :class="['px-4 py-2 rounded-t-xl text-sm font-medium transition-colors',
                         activeTab === 'abonotdel'
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          Абонотдел
        </button>
        <Link v-if="canViewReports" :href="route('reports.index', { tab: 'callcenter' })"
              class="px-4 py-2 rounded-t-xl text-sm font-medium text-gray-500 hover:text-gray-700 hover:bg-white/60 transition-colors ml-auto mb-1">
          Отчёты →
        </Link>
      </div>

    <div v-if="activeTab === 'calls'" class="call-log p-2 sm:p-3 space-y-2">

      <TrunkStatusWidget>
        <button v-if="canManageTelephonyGroups" type="button" class="btn-outline ml-auto text-sm whitespace-nowrap" @click="openGroups">
          Группы и номера
        </button>
      </TrunkStatusWidget>
      <Modal v-if="showGroups" title="Группы журнала звонков" size="lg" @close="showGroups = false">
        <form class="space-y-3" @submit.prevent="saveGroups">
          <div v-for="(group, index) in groupForm.groups" :key="group.id" class="space-y-2 rounded-lg border p-3">
            <div class="flex items-center gap-2">
              <input v-model.trim="group.name" required maxlength="80" class="field-input" aria-label="Название группы" placeholder="Название группы" />
              <button type="button" class="btn-outline text-sm whitespace-nowrap" @click="groupForm.groups.splice(index, 1)">Удалить группу</button>
            </div>
            <div v-for="(member, i) in group.members" :key="i" class="grid grid-cols-[7rem_1fr_auto] items-center gap-2">
              <input v-model.trim="member.extension" required inputmode="numeric" pattern="[0-9]{1,20}" class="field-input" aria-label="Добавочный" placeholder="Добавочный" />
              <input v-model.trim="member.name" maxlength="100" class="field-input" aria-label="Имя оператора" placeholder="Имя оператора" />
              <button type="button" class="btn-outline text-sm" aria-label="Удалить номер" @click="group.members.splice(i, 1)">×</button>
            </div>
            <button type="button" class="btn-outline text-sm" @click="group.members.push({ extension: '', name: '' })">Добавить номер</button>
          </div>
          <p v-for="(message, field) in groupForm.errors" :key="field" class="text-sm text-red-600">{{ message }}</p>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="btn-outline text-sm" @click="addGroup">Добавить группу</button>
            <button type="submit" class="btn-primary text-sm" :disabled="groupForm.processing">Сохранить</button>
          </div>
        </form>
      </Modal>

      <div class="bg-white rounded-xl border border-gray-200 call-filters px-2.5 py-2">
        <div class="min-w-0">
          <label class="block text-xs text-gray-500 mb-1">Телефон</label>
          <input v-model="f.phone" @keydown.enter="apply" class="field-input" placeholder="+7..." />
        </div>
        <div class="min-w-0">
          <label class="block text-xs text-gray-500 mb-1">Адрес (из биллинга)</label>
          <input v-model="f.address" @keydown.enter="apply" class="field-input" placeholder="Шахтерский 38 71" />
        </div>
        <div class="min-w-0 max-w-full">
          <label class="block text-xs text-gray-500 mb-1">Дата с</label>
          <input v-model="f.date_from" type="date" class="field-input" />
        </div>
        <div class="min-w-0 max-w-full">
          <label class="block text-xs text-gray-500 mb-1">Дата по</label>
          <input v-model="f.date_to" type="date" class="field-input" />
        </div>
        <div class="min-w-0 max-w-full">
          <label class="block text-xs text-gray-500 mb-1">Адрес сматчен</label>
          <select v-model="f.matched" class="field-input">
            <option value="">Все</option>
            <option value="yes">Да</option>
            <option value="no">Нет</option>
          </select>
        </div>
        <div class="min-w-0 max-w-full">
          <label class="block text-xs text-gray-500 mb-1">Статус</label>
          <select v-model="f.queue_status" class="field-input">
            <option value="">Все</option>
            <option value="answered">Принят</option>
            <option value="missed">Упущен</option>
          </select>
        </div>
        <div class="min-w-0 max-w-full">
          <label class="block text-xs text-gray-500 mb-1">IVR действие</label>
          <select v-model="f.ivr_action" class="field-input">
            <option value="">Все</option>
            <option v-for="(label, key) in actionLabels" :key="key" :value="key">{{ label }}</option>
          </select>
        </div>
        <div class="min-w-0">
          <label for="calls-telephony-group" class="block text-xs text-gray-500 mb-1">Группа</label>
          <select id="calls-telephony-group" v-model="f.telephony_group" class="field-input">
            <option value="">Все группы</option>
            <option v-for="group in telephonyGroups" :key="group.id" :value="group.id">{{ group.name }}</option>
          </select>
        </div>
        <div class="min-w-0">
          <label for="calls-extensions" class="block text-xs text-gray-500 mb-1">Добавочные</label>
          <input id="calls-extensions" title="Несколько добавочных через запятую" v-model="f.extensions" @keydown.enter="apply" class="field-input" placeholder="412, 413" />
        </div>
        <div class="min-w-0">
          <label for="calls-direction" class="block text-xs text-gray-500 mb-1">Направление</label>
          <select id="calls-direction" v-model="f.direction" class="field-input">
            <option value="">Все</option>
            <option v-for="(label, value) in directionLabels" :key="value" :value="value">{{ label }}</option>
          </select>
        </div>
        <div class="call-filter-actions flex gap-1.5">
          <button @click="apply" class="btn-primary text-sm">Найти</button>
          <button @click="reset" class="btn-outline text-sm">Сброс</button>
        </div>
      </div>
      <div v-if="stats" class="flex flex-wrap items-center gap-2">
        <div class="flex flex-wrap gap-1 bg-white border border-gray-200 rounded-xl p-1">
          <button v-for="p in [{k:'day',l:'Сегодня'},{k:'week',l:'Неделя'},{k:'month',l:'Месяц'}]"
                  :key="p.k" @click="applyPeriod(p.k)"
                  :class="['px-3 py-1 rounded-lg text-xs font-medium transition-colors',
                           activePeriod === p.k ? 'bg-blue-600 text-white' : 'text-gray-500 hover:bg-gray-100']">
            {{ p.l }}
          </button>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 px-3 py-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm flex-1 min-w-0 basis-64">
          <canvas ref="pieCanvas" width="32" height="32" class="shrink-0"></canvas>
          <Teleport to="body">
            <div v-if="pieTooltip.show" :style="{ position: 'fixed', left: pieTooltip.x + 'px', top: pieTooltip.y + 'px' }"
                 class="bg-gray-900 text-white rounded-lg shadow-xl px-2.5 py-1.5 text-xs pointer-events-none z-50 whitespace-nowrap">
              {{ pieTooltip.label }}: {{ pieTooltip.value }}
            </div>
          </Teleport>
          <div class="flex items-baseline gap-1.5">
            <span class="font-semibold text-gray-700">{{ stats.total }}</span>
            <span class="text-xs text-gray-400">всего</span>
          </div>
          <div class="w-px h-4 bg-gray-200"></div>
          <div class="flex items-baseline gap-1.5">
            <span class="font-semibold text-green-600">{{ stats.answered }}</span>
            <span class="text-xs text-gray-400">принято</span>
            <span v-if="stats.answered + stats.missed > 0" class="text-xs text-green-500">
              ({{ Math.round(stats.answered / (stats.answered + stats.missed) * 100) }}%)
            </span>
          </div>
          <div class="flex items-baseline gap-1.5">
            <span class="font-semibold text-red-500">{{ stats.missed }}</span>
            <span class="text-xs text-gray-400">упущено</span>
            <span v-if="stats.answered + stats.missed > 0" class="text-xs text-red-400">
              ({{ Math.round(stats.missed / (stats.answered + stats.missed) * 100) }}%)
            </span>
          </div>
          <div class="w-px h-4 bg-gray-200"></div>
          <div class="flex items-baseline gap-1.5">
            <span class="font-semibold text-gray-300">{{ stats.no_status }}</span>
            <span class="text-xs text-gray-300">без статуса</span>
          </div>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="px-3 py-1.5 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
          <span class="text-sm text-gray-500 shrink-0">Всего: {{ calls.total }}</span>
          <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <div v-for="item in BLOCK_LEGEND" :key="item.label" class="flex items-center gap-1">
              <span :class="item.dot" class="w-2.5 h-2.5 rounded-full border border-black/10 shrink-0"></span>
              <span class="text-xs text-gray-500 whitespace-nowrap">{{ item.label }}</span>
            </div>
          </div>
        </div>
        <div>
          <table class="call-table w-full text-sm" role="table" aria-label="Журнал звонков">
            <thead role="rowgroup" class="bg-gray-50 text-xs text-gray-500 uppercase">
              <tr role="row">
                <th role="columnheader" scope="col" style="width: 8%" class="px-2 py-2 text-left">Время</th>
                <th role="columnheader" scope="col" style="width: 7%" class="px-2 py-2 text-left">Заявки</th>
                <th role="columnheader" scope="col" style="width: 6%" class="px-2 py-2 text-left">Статус</th>
                <th role="columnheader" scope="col" style="width: 8%" class="px-2 py-2 text-left">Телефон</th>
                <th role="columnheader" scope="col" style="width: 11%" class="px-2 py-2 text-left">Абонент</th>
                <th role="columnheader" scope="col" style="width: 8%" class="px-2 py-2 text-left">Договор</th>
                <th role="columnheader" scope="col" style="width: 11%" class="px-2 py-2 text-left">IVR</th>
                <th role="columnheader" scope="col" style="width: 6%" class="px-2 py-2 text-right">Баланс</th>
                <th role="columnheader" scope="col" style="width: 6%" class="px-2 py-2 text-left">Ожидание</th>
                <th role="columnheader" scope="col" style="width: 5%" class="px-2 py-2 text-left">Оператор</th>
                <th role="columnheader" scope="col" style="width: 12%" class="px-2 py-2 text-left">Адрес</th>
              </tr>
            </thead>
            <tbody role="rowgroup" class="text-xs">
              <template v-for="(c, index) in calls.data" :key="c.id">
                <tr role="row" class="call-row" :class="{ 'call-row-striped': index % 2 === 1 }">
                  <td role="cell" class="px-2 py-0.5  text-gray-500">
                    <span class="call-field-label" aria-hidden="true">Время</span>
                    {{ formatDate(c.called_at) }}
                    <span class="block text-[11px] text-gray-500">{{ directionLabels[c.direction ?? 'unknown'] }}</span>
                    <span v-if="c.recording_path && !canAccessRecordings" class="ml-1 text-gray-400"
                          title="Запись доступна только из доверенной сети"
                          aria-label="Запись доступна только из доверенной сети">🔒</span>
                  </td>
                  <td role="cell" class="px-2 py-0.5">
                    <span class="call-field-label" aria-hidden="true">Заявки</span>
                    <a :href="createTicketUrl(c)" class="text-xs text-green-600 hover:underline">+ заявка</a>
                    <span v-if="c.address" class="text-gray-300">&nbsp;(</span>
                    <a v-if="c.address"
                       :href="route('tickets.index', { address_id: c.address.id, apartment: c.apartment })"
                       class="text-xs text-blue-500 hover:underline">все</a>
                    <span v-if="c.address" class="text-gray-300">)</span>
                  </td>
                  <td role="cell" class="px-2 py-0.5">
                    <span class="call-field-label" aria-hidden="true">Статус</span>
                    <span v-if="c.queue_status === 'answered'" class="inline-flex items-center px-1.5 py-px rounded-full text-xs font-medium bg-green-100 text-green-700">Принят</span>
                    <span v-else-if="c.queue_status === 'missed'" class="inline-flex items-center px-1.5 py-px rounded-full text-xs font-medium bg-red-100 text-red-600">Упущен</span>
                    <span v-else class="inline-flex items-center px-1.5 py-px rounded-full text-xs font-medium bg-gray-100 text-gray-400">Не в очереди</span>
                  </td>
                  <td role="cell" class="px-2 py-0.5 font-mono text-xs">
                    <span class="call-field-label" aria-hidden="true">Телефон</span>
                    {{ c.phone }}</td>
                  <td role="cell" class="px-2 py-0.5 text-gray-700">
                    <span class="call-field-label" aria-hidden="true">Абонент</span>
                    <a v-if="c.lanbilling_uid && (c.ivr_subscriber_name || c.lanbilling_name)"
                       :href="lanUserUrl(c.lanbilling_uid)" target="_blank" rel="noopener"
                       class="text-blue-600 hover:underline">{{ c.ivr_subscriber_name || c.lanbilling_name }}</a>
                    <span v-else>{{ c.ivr_subscriber_name || c.lanbilling_name || '—' }}</span>
                  </td>
                  <td role="cell" class="px-2 py-0.5 font-mono text-gray-500 text-xs">
                    <span class="call-field-label" aria-hidden="true">Договор</span>
                    <span class="inline-flex items-center gap-1.5">
                      <span :class="blockedDotClass(c.ivr_blocked ?? c.lanbilling_blocked)"
                            :title="blockedDotTitle(c.ivr_blocked ?? c.lanbilling_blocked)"
                            class="inline-block w-2 h-2 rounded-full shrink-0"></span>
                      <span v-if="showSessionIcon && sessState(c)" :class="SESS_CLS[sessState(c)]" :title="sessTitle(c)"
                            class="inline-flex items-center shrink-0">
                        <svg v-if="sessState(c) === 'off'" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="2" y1="2" x2="22" y2="22"/><path d="M8.5 16.5a5 5 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 4.17-2.65"/><path d="M10.66 5c4.01-.36 8.14.9 11.34 3.76"/><path d="M16.85 11.25a10 10 0 0 1 2.22 1.68"/><path d="M5 13a10 10 0 0 1 5.24-2.76"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>
                        <svg v-else class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13a10 10 0 0 1 14 0"/><path d="M8.5 16.5a5 5 0 0 1 7 0"/><path d="M2 8.82a15 15 0 0 1 20 0"/><line x1="12" y1="20" x2="12.01" y2="20"/></svg>
                      </span>
                      <span>{{ c.ivr_agreement_num ?? '—' }}</span>
                    </span>
                  </td>
                  <td role="cell" class="px-2 py-0.5">
                    <span class="call-field-label" aria-hidden="true">IVR</span>
                    <span v-if="c.ivr_action" :class="ivrActionBadge(c.ivr_action)"
                          class="inline-flex items-center px-1.5 py-px rounded-full text-xs font-medium">
                      {{ actionLabels[c.ivr_action] ?? c.ivr_action }}
                    </span>
                    <span v-else class="text-gray-300">—</span>
                  </td>
                  <td role="cell" class="px-2 py-0.5 text-right tabular-nums text-xs"
                      :class="(c.ivr_balance ?? 0) < 0 ? 'text-red-600' : 'text-gray-600'">
                    <span class="call-field-label" aria-hidden="true">Баланс</span>
                    <span v-if="c.ivr_balance !== null && c.ivr_balance !== undefined">{{ c.ivr_balance }}&nbsp;₽</span>
                    <span v-else class="text-gray-300">—</span>
                  </td>
                  <td role="cell" class="px-2 py-0.5 tabular-nums text-gray-500">
                    <span class="call-field-label" aria-hidden="true">Ожидание</span>
                    <span v-if="c.wait_seconds">{{ Math.floor(c.wait_seconds / 60) + ':' + String(c.wait_seconds % 60).padStart(2, '0') }}</span>
                    <span v-else class="text-gray-300">—</span>
                  </td>
                  <td role="cell" class="px-2 py-0.5 text-gray-600 font-mono text-xs">
                    <span class="call-field-label" aria-hidden="true">Оператор</span>
                    {{ c.operator_ext ?? '—' }}
                    <span v-if="operatorNames[c.operator_ext]" class="block text-[11px] text-gray-500">{{ operatorNames[c.operator_ext] }}</span></td>
                  <td role="cell" class="px-2 py-0.5 text-gray-700">
                    <div class="flex items-center justify-between gap-1">
                      <span class="min-w-0">
                        <span class="call-field-label" aria-hidden="true">Адрес</span>
                        {{ callAddressLabel(c) }}<span v-if="c.apartment" class="text-gray-500">, кв. {{ c.apartment }}</span>
                      </span>
                      <button v-if="c.recording_path && canAccessRecordings"
                              type="button"
                              class="inline-flex h-7 shrink-0 items-center justify-center gap-0.5 rounded-md px-1 text-blue-600 hover:bg-blue-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-600"
                              :title="expandedRecordings.has(c.id) ? 'Свернуть запись' : 'Развернуть запись'"
                              :aria-label="expandedRecordings.has(c.id) ? 'Свернуть запись' : 'Развернуть запись'"
                              :aria-expanded="expandedRecordings.has(c.id)"
                              @click="toggleRecording(c.id)">
                        <Volume2 class="h-3.5 w-3.5" aria-hidden="true" />
                        <ChevronRight class="h-4 w-4 transition-transform" :class="{ 'rotate-90': expandedRecordings.has(c.id) }" aria-hidden="true" />
                      </button>
                    </div>
                  </td>

                </tr>
                <tr v-if="c.recording_path && canAccessRecordings && expandedRecordings.has(c.id)" role="row" class="call-recording-row"
                    :class="{ 'call-row-striped': index % 2 === 1 }">
                  <td role="cell" colspan="11" aria-label="Запись звонка">

                    <span class="call-recording">
                      <audio controls preload="none" controlslist="nodownload noplaybackrate noremoteplayback"
                             class="call-audio" :aria-label="'Запись звонка ' + c.phone"
                             :src="route('calls.recording', c.id)"></audio>
                      <a :href="route('calls.recording.download', c.id)"
                         class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-blue-600 hover:bg-blue-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-600"
                         title="Скачать запись" aria-label="Скачать запись">
                        <Save class="h-4 w-4" aria-hidden="true" />
                      </a>
                    </span>
                  </td>
                </tr>
              </template>
              <tr role="row" v-if="!calls.data.length">
                <td role="cell" colspan="11" class="px-2 py-4 text-center text-gray-400">Нет записей</td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="calls.last_page > 1" class="px-4 py-3 border-t border-gray-100 flex flex-wrap items-center gap-2">
          <button v-for="link in calls.links" :key="link.label"
                  :disabled="!link.url || link.active"
                  @click="link.url && router.get(link.url, {}, { preserveState: true })"
                  v-html="link.label"
                  :class="['px-3 py-0.5 rounded-lg text-sm transition-colors',
                           link.active ? 'bg-blue-600 text-white' : 'hover:bg-gray-100 text-gray-600 disabled:opacity-40 disabled:cursor-default']" />
        </div>
      </div>
    </div>

    <QueueBoard v-if="activeTab === 'techsupport'" queue-key="techsupport"
                :show-session-icon="showSessionIcon" :blocked-labels="blockedLabels" />
    <QueueBoard v-if="activeTab === 'abonotdel'" queue-key="abonotdel"
                :show-session-icon="showSessionIcon" :blocked-labels="blockedLabels" />

    </div><!-- end main card -->

  </AppLayout>
</template>

<script setup>
import { ChevronRight, Save, Volume2 } from 'lucide-vue-next'
import { ref, reactive, computed, watch, onMounted, onUnmounted, nextTick } from 'vue'
import { router, Head, Link, useForm } from '@inertiajs/vue3'
import Chart from 'chart.js/auto'
import AppLayout from '@/Components/Layout/AppLayout.vue'
import Modal from '@/Components/UI/Modal.vue'
import QueueBoard from '@/Components/Calls/QueueBoard.vue'
import TrunkStatusWidget from '@/Components/Calls/TrunkStatusWidget.vue'

const props = defineProps({
  calls:         Object,
  telephonyGroups: { type: Array, default: () => [] },
  canManageTelephonyGroups: Boolean,
  filters:       Object,
  stats:         Object,
  actionLabels:  { type: Object, default: () => ({}) },
  blockedLabels: { type: Object, default: () => ({}) },
  showSessionIcon: { type: Boolean, default: true },
  canViewReports:  { type: Boolean, default: false },
  canAccessRecordings: { type: Boolean, default: false },
})

const TAB_TITLES = { calls: 'Журнал звонков', techsupport: 'Техподдержка', abonotdel: 'Абонотдел' }
const activeTab = ref('calls')
const expandedRecordings = reactive(new Set())

function toggleRecording(id) {
  if (expandedRecordings.has(id)) {
    expandedRecordings.delete(id)
  } else {
    expandedRecordings.add(id)
  }
}

const directionLabels = { incoming: 'Входящий', outgoing: 'Исходящий', unknown: 'Не определено' }
const operatorNames = computed(() => Object.fromEntries(
  props.telephonyGroups.flatMap(group => group.members.map(member => [member.extension, member.name]))
))
const showGroups = ref(false)
const groupForm = useForm({ groups: [] })
function openGroups() {
  groupForm.groups = props.telephonyGroups.map(group => ({ ...group, members: group.members.map(member => ({ ...member })) }))
  groupForm.clearErrors()
  showGroups.value = true
}
function addGroup() {
  groupForm.groups.push({ id: crypto.randomUUID(), name: '', members: [] })
}
function saveGroups() {
  groupForm.put(route('calls.telephony-groups.update'), {
    preserveScroll: true,
    onSuccess: () => { showGroups.value = false },
  })
}
const f = ref({
  telephony_group: props.filters?.telephony_group ?? '',
  extensions: props.filters?.extensions ?? '',
  direction: props.filters?.direction ?? '',
  phone:        props.filters?.phone        ?? '',
  address:      props.filters?.address      ?? '',
  date_from:    props.filters?.date_from    ?? '',
  date_to:      props.filters?.date_to      ?? '',
  matched:      props.filters?.matched      ?? '',
  queue_status: props.filters?.queue_status ?? '',
  ivr_action:   props.filters?.ivr_action   ?? '',
})
function ivrActionBadge(action) {
  const map = {
    balance_check:       'bg-yellow-100 text-yellow-800',
    pp_offered:          'bg-orange-100 text-orange-700',
    pp_activated:        'bg-green-100 text-green-700',
    pp_declined:         'bg-red-100 text-red-700',
    transfer_to_support: 'bg-blue-100 text-blue-700',
    transfer_to_abon_dept: 'bg-indigo-100 text-indigo-700',
    not_found:           'bg-gray-100 text-gray-500',
    api_error:           'bg-red-200 text-red-800',
  }
  return map[action] ?? 'bg-gray-100 text-gray-500'
}

function apply() {
  router.get(route('calls.index'), f.value, { preserveState: true })
}
function reset() {
  f.value = { phone: '', address: '', date_from: '', date_to: '', matched: '', queue_status: '', ivr_action: '', telephony_group: '', extensions: '', direction: '' }
  activePeriod.value = null
  apply()
}
function applyPeriod(key) {
  activePeriod.value = key
  const fmt = fmtD
  const today = new Date()
  f.value.date_to = fmt(today)
  if (key === 'day')   { const s = new Date(); s.setHours(0,0,0,0);      f.value.date_from = fmt(s) }
  if (key === 'week')  { const s = new Date(); s.setDate(s.getDate()-7);  f.value.date_from = fmt(s) }
  if (key === 'month') { const s = new Date(); s.setDate(s.getDate()-30); f.value.date_from = fmt(s) }
  apply()
}
function createTicketUrl(c) {
  const params = { phone: c.phone }
  if (c.address) {
    params.address_id = c.address.id
    if (c.apartment) params.apartment = c.apartment
  }
  return route('tickets.create', params)
}
function formatDate(val) {
  if (!val) return '—'
  const d = new Date(val)
  return d.toLocaleDateString('ru-RU') + ' ' + d.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}
function lanUserUrl(uid) {
  return uid ? `https://lan.sputnik-tele.com/#users/${uid}` : null
}
const BLOCK_DOT = {
  0:  'bg-green-400',
  1:  'bg-red-400',
  2:  'bg-amber-400',
  3:  'bg-purple-400',
  4:  'bg-red-400',
  5:  'bg-orange-400',
  10: 'bg-gray-400',
}
function blockedDotClass(code) {
  if (code === null || code === undefined) return 'bg-white border border-gray-300'
  return BLOCK_DOT[code] ?? 'bg-gray-400'
}
function blockedDotTitle(code) {
  if (code === null || code === undefined) return 'Нет данных'
  return props.blockedLabels[code] ?? `Код ${code}`
}
function sessRead(o) {
  return {
    uid:      o?.lanbilling_uid     ?? o?.caller_uid              ?? null,
    online:   o?.session_online     ?? o?.caller_session_online   ?? null,
    redirect: o?.session_redirect   ?? o?.caller_session_redirect ?? null,
    ip:       o?.session_ip         ?? o?.caller_session_ip       ?? null,
  }
}
function sessState(o) {
  const { uid, online, redirect } = sessRead(o)
  if (!uid || online === null || online === undefined) return null
  if (!online) return 'off'
  return redirect ? 'redir' : 'on'
}
function sessTitle(o) {
  const st = sessState(o)
  if (!st) return ''
  if (st === 'off') return 'Оффлайн — активной интернет-сессии нет'
  const { ip } = sessRead(o)
  return `Онлайн${ip ? ' · ' + ip : ''}` + (st === 'redir' ? ' · в редиректе (портал блокировки)' : ' · сессия активна')
}
const SESS_CLS = { on: 'text-green-500', redir: 'text-amber-500', off: 'text-gray-300' }
const BLOCK_LEGEND = [
  { label: 'Нет данных',                 dot: 'bg-white border border-gray-300' },
  { label: 'Активна',                    dot: 'bg-green-400' },
  { label: 'Блок.: баланс',              dot: 'bg-red-400' },
  { label: 'Блок.: абонентом',           dot: 'bg-amber-400' },
  { label: 'Блок.: администратором',     dot: 'bg-purple-400' },
  { label: 'Блок.: лимит трафика',       dot: 'bg-orange-400' },
  { label: 'Отключена',                  dot: 'bg-gray-400' },
]
function callAddressLabel(c) {
  if (c.address) {
    const parts = [c.address.city, c.address.street, c.address.building].filter(Boolean)
    if (parts.length) return parts.join(', ')
  }
  return c.ivr_address || c.address_string || '—'
}

const fmtD = d => {
  const pad = n => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`
}
function initPeriod() {
  const today = fmtD(new Date())
  const df = props.filters?.date_from
  const dt = props.filters?.date_to
  if (df === today && dt === today) return 'day'
  const weekAgo = new Date(); weekAgo.setDate(weekAgo.getDate() - 7)
  const monthAgo = new Date(); monthAgo.setDate(monthAgo.getDate() - 30)
  if (dt === today && df === fmtD(weekAgo))  return 'week'
  if (dt === today && df === fmtD(monthAgo)) return 'month'
  return null
}
const activePeriod = ref(initPeriod())
const pieCanvas = ref(null)
let pieChart = null
let callsRefreshTimer = null

// Стандартный тултип Chart.js рисуется НА САМОМ canvas -- у этого графика
// он крошечный (44×44, декоративный значок рядом со статистикой), поэтому
// подсказка обрезалась по границе canvas, не помещаясь текстом (замечено
// пользователем 2026-09-28). "external"-тултип вместо canvas-рисования --
// обычный HTML-элемент через Teleport, как и остальные тултипы в проекте
// (см. EntityTooltip.vue/useHoverTooltip) -- не ограничен размером canvas.
const pieTooltip = reactive({ show: false, x: 0, y: 0, label: '', value: 0 })

function renderPie() {
  if (!pieCanvas.value || !props.stats) return
  if (pieChart) { pieChart.destroy(); pieChart = null }
  const { answered, missed, no_status } = props.stats
  if (answered + missed + no_status === 0) return
  pieChart = new Chart(pieCanvas.value, {
    type: 'doughnut',
    data: {
      labels: ['Принято', 'Упущено', 'Не в очереди'],
      datasets: [{ data: [answered, missed, no_status], backgroundColor: ['#22c55e', '#ef4444', '#d1d5db'], borderWidth: 0 }],
    },
    options: {
      responsive: false,
      cutout: '65%',
      plugins: {
        legend: { display: false },
        tooltip: {
          enabled: false,
          external(context) {
            const tt = context.tooltip
            if (!tt || tt.opacity === 0 || !tt.dataPoints?.length) { pieTooltip.show = false; return }
            const rect = context.chart.canvas.getBoundingClientRect()
            pieTooltip.label = tt.dataPoints[0].label
            pieTooltip.value = tt.dataPoints[0].parsed
            pieTooltip.x = rect.left + tt.caretX + 10
            pieTooltip.y = rect.top + tt.caretY - 10
            pieTooltip.show = true
          },
        },
      },
    },
  })
}

watch(() => props.stats, async () => { await nextTick(); renderPie() }, { deep: true })
onMounted(() => {
  nextTick().then(renderPie)
  callsRefreshTimer = setInterval(() => {
    if (activeTab.value === 'calls') router.reload({ only: ['calls'], preserveState: true })
  }, 10000)
})
onUnmounted(() => {
  clearInterval(callsRefreshTimer)
  if (pieChart) pieChart.destroy()
})
</script>

<style scoped>
.call-log {
  container-type: inline-size;
}

.call-filters {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 0.5rem;
}

.call-filters > div {
  flex: 1 1 7.5rem;
}

.call-filters > .call-filter-actions {
  flex: 0 0 auto;
}

.call-filters .field-input {
  width: 100%;
  min-width: 0;
}

.call-table {
  table-layout: fixed;
  overflow-wrap: anywhere;
}

.call-row-striped {
  background-color: #f1f5f9;
}

.call-row {
  border-top: 1px solid #e5e7eb;
}

.call-table td {
  padding-block: 0.1875rem;
}

.call-recording-row td {
  padding: 0.125rem 0.5rem 0.3125rem;
}

.call-field-label {
  display: none;
}

.call-recording {
  display: flex;
  align-items: center;
  gap: 0.375rem;
}

.call-audio {
  width: 100%;
  min-width: 0;
  height: 2rem;
}

.call-audio::-webkit-media-controls-enclosure,
.call-audio::-webkit-media-controls-panel {
  background-color: transparent;
}

@container (max-width: 62rem) {
  .call-table,
  .call-table tbody {
    display: block;
  }

  .call-table thead {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
  }

  .call-table tr {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 0.125rem 0.5rem;
    padding: 0.3125rem 0.5rem;
  }

  .call-table td {
    min-width: 0;
    padding: 0;
    text-align: left;
  }

  .call-table .call-recording-row {
    display: block;
    padding: 0 0.5rem 0.3125rem;
  }

  .call-table .call-recording-row td {
    display: block;
    padding: 0;
  }

  .call-table td[colspan] {
    grid-column: 1 / -1;
    text-align: center;
  }

  .call-field-label {
    display: inline;
    margin-inline-end: 0.25rem;
    color: #64748b;
    font: 500 0.6875rem/1rem ui-sans-serif, system-ui, sans-serif;
  }
}

@container (max-width: 54rem) {
  .call-table tr {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@container (max-width: 34rem) {
  .call-table tr {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .call-row td:last-child {
    grid-column: 1 / -1;
  }
}
</style>
