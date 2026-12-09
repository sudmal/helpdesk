<template>
  <Head :title="`Акт ${act.number}`" />
  <AppLayout :title="`Акт ${act.number}`" help-tab="overview" help-section="acts">

    <template #before-title>
      <button @click="goBack" class="btn-act-outline shrink-0">← К списку актов</button>
    </template>

    <!-- Все действия с актом — в самой верхней панели, рядом с заголовком и колокольчиком -->
    <template #actions>
      <div class="flex items-center gap-2 flex-wrap justify-end">
        <a v-if="act.status !== 'pending_foreman'" :href="route('acts.print', act.id)" target="_blank"
           class="btn-act-outline">Печать акта</a>

        <button v-if="can.acknowledge" @click="acknowledge" class="btn-act-primary">Принято</button>

        <template v-if="can.foremanReview && !editMode">
          <button @click="approve" :disabled="!canApprove" :title="approveDisabledReason"
                  class="btn-act-primary disabled:opacity-40 disabled:cursor-not-allowed">{{ approveLabel }}</button>
        </template>
        <button v-if="can.editMaterials && !editMode" @click="editMode = true" class="btn-act-outline">Редактировать состав</button>
        <button v-if="can.editMaterials && editMode" @click="finishEditing" class="btn-act-primary">Сохранить</button>

        <button v-if="can.processPeo" @click="post('acts.process-peo')" class="btn-act-primary">Отметить проведённым (ПЭО)</button>
        <button v-if="can.processLogistics" @click="post('acts.process-logistics')" class="btn-act-primary">Отметить проведённым (Логистика)</button>
        <button v-if="can.processSubscriberDept" @click="post('acts.process-subscriber-dept')" class="btn-act-primary">Отметить проведённым (Абонотдел)</button>
        <button v-if="can.complete" @click="post('acts.complete')" class="btn-act-primary">Отправить в архив</button>
        <button v-if="can.cancel" @click="cancelModal.show = true"
                class="btn-act-outline !text-red-600 !border-red-200 hover:!bg-red-50">Отменить акт</button>
      </div>
    </template>

    <!-- Отмена акта -->
    <Modal v-if="cancelModal.show" @close="cancelModal.show = false" size="md">
      <template #title>Отменить акт {{ act.number }}</template>
      <div class="space-y-3">
        <p class="text-xs text-gray-500">
          Акт перейдёт в статус «Отменён» и больше не будет обрабатываться
          отделами — данные о работах и материалах останутся в карточке.
          Это действие нельзя отменить обратно.
        </p>
        <div>
          <label class="field-label">Причина отмены</label>
          <textarea v-model="cancelModal.comment" rows="3" class="field-input w-full"
                    placeholder="Например: абонент отказался от оплаты и услуг после выполнения работ"></textarea>
        </div>
        <div v-if="cancelModal.error" class="text-sm text-red-600">{{ cancelModal.error }}</div>
        <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
          <button @click="cancelModal.show = false" class="btn-outline text-sm">Закрыть</button>
          <button @click="submitCancel" :disabled="!cancelModal.comment.trim() || cancelModal.submitting"
                  class="btn-primary text-sm !bg-red-600 hover:!bg-red-700 disabled:opacity-40">
            {{ cancelModal.submitting ? 'Отменяю...' : 'Отменить акт' }}
          </button>
        </div>
      </div>
    </Modal>

    <div class="max-w-3xl mx-auto space-y-3">

      <!-- Шапка: номер + бейджи типа/статуса -->
      <div class="bg-white rounded-xl border border-gray-200 p-3.5">
        <div class="flex items-start justify-between gap-3 flex-wrap">
          <div>
            <h2 class="text-lg font-semibold text-gray-800 font-mono">{{ act.number }}</h2>
            <button v-if="act.ticket" class="text-sm text-blue-600 hover:underline mt-0.5"
                    @click="router.get(route('tickets.show', act.ticket.id))">
              Заявка #{{ act.ticket.number }}
            </button>
            <button v-else-if="act.connection_request" class="text-sm text-blue-600 hover:underline mt-0.5"
                    @click="router.get(route('connection-requests.index') + '?open=' + act.connection_request.id)">
              Заявка на подключение — {{ act.connection_request.name }}
            </button>
          </div>
          <div class="flex items-center gap-2 flex-wrap justify-end">
            <span class="px-2 py-1 rounded-lg bg-indigo-100 text-indigo-700 text-xs font-medium">{{ typeLabel(act.type) }}</span>
            <span :class="statusClass(act.status)" class="px-2 py-1 rounded-lg text-xs font-medium">{{ statusLabels[act.status] || act.status }}</span>
            <span v-if="act.materials_corrected_at"
                  :title="`Исправлен ${fmtDateTime(act.materials_corrected_at)}`"
                  class="px-2 py-1 rounded-lg bg-amber-100 text-amber-700 text-xs font-medium">
              ✏️ Исправлено после утверждения
            </span>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-x-3 gap-y-1.5 mt-2.5 pt-2.5 border-t border-gray-100 text-sm">
          <p><span class="text-xs text-gray-400">Дата создания: </span><span class="font-medium text-gray-700">{{ fmtDateTime(act.created_at) }}</span></p>
          <p>
            <span class="text-xs text-gray-400">Территория / адрес: </span>
            <span class="font-medium text-gray-700">
              <template v-if="act.ticket">
                <span v-if="act.ticket.address?.territory">{{ act.ticket.address.territory.name }} — </span>{{ ticketFullAddress(act.ticket) }}
              </template>
              <template v-else-if="act.connection_request">
                <span v-if="act.connection_request.territory">{{ act.connection_request.territory.name }} — </span>{{ act.connection_request.address_string || '—' }}
              </template>
            </span>
          </p>
          <p><span class="text-xs text-gray-400">Монтажник (автор): </span><span class="font-medium text-gray-700">{{ act.creator?.name || '—' }}</span></p>
          <p v-if="act.ticket"><span class="text-xs text-gray-400">Тип заявки: </span><span class="font-medium text-gray-700">{{ act.ticket.type?.name || '—' }}</span></p>
        </div>
      </div>

      <div v-if="act.status === 'cancelled'" class="bg-red-50 border border-red-200 rounded-xl px-3.5 py-2.5 text-sm text-red-700 space-y-1">
        <p>✕ Акт отменён{{ act.canceller ? ', ' + act.canceller.name : '' }}{{ act.cancelled_at ? ' — ' + fmtDateTime(act.cancelled_at) : '' }}.</p>
        <p v-if="act.cancel_comment" class="text-red-600">Причина: {{ act.cancel_comment }}</p>
      </div>

      <div v-if="act.materials_changed_at" class="bg-red-50 border border-red-200 rounded-xl px-3.5 py-2.5 text-sm text-red-700 flex items-center justify-between gap-3">
        <span>⚠ Состав акта изменён — изменения отмечены красным ниже. Перепишите бумажный акт по факту изменений и переподпишите его у абонента, затем подтвердите.</span>
        <button v-if="can.acknowledge" @click="acknowledge" class="btn-act-primary shrink-0">Принято</button>
      </div>

      <!-- Прогресс по этапам -->
      <div class="bg-white rounded-xl border border-gray-200 p-3.5">
        <h3 class="font-medium text-sm text-gray-700 mb-2.5">Прогресс согласования</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
          <div class="rounded-xl border border-gray-100 p-3">
            <p class="text-xs text-gray-400 mb-1">Бригадир</p>
            <p class="text-sm font-medium" :class="act.foreman_reviewed_at ? 'text-green-600' : 'text-gray-400'">
              {{ act.foreman_reviewed_at ? 'Утверждён' : 'Ожидает' }}
            </p>
            <p v-if="act.foreman_reviewer" class="text-[11px] text-gray-400 mt-0.5">{{ act.foreman_reviewer.name }}</p>
          </div>
          <div class="rounded-xl border border-gray-100 p-3" :class="act.type !== 'regular' ? 'opacity-40' : ''">
            <p class="text-xs text-gray-400 mb-1">ПЭО</p>
            <p class="text-sm font-medium" :class="act.peo_processed_at ? 'text-green-600' : 'text-gray-400'">
              {{ act.type !== 'regular' ? 'Не требуется' : (act.peo_processed_at ? 'Проведён' : 'Ожидает') }}
            </p>
            <p v-if="act.peo_processor" class="text-[11px] text-gray-400 mt-0.5">{{ act.peo_processor.name }}</p>
          </div>
          <div class="rounded-xl border border-gray-100 p-3">
            <p class="text-xs text-gray-400 mb-1">Логистика</p>
            <p class="text-sm font-medium" :class="act.logistics_processed_at ? 'text-green-600' : 'text-gray-400'">
              {{ act.logistics_processed_at ? 'Проведён' : 'Ожидает' }}
            </p>
            <p v-if="act.logistics_processor" class="text-[11px] text-gray-400 mt-0.5">{{ act.logistics_processor.name }}</p>
          </div>
          <div class="rounded-xl border border-gray-100 p-3">
            <p class="text-xs text-gray-400 mb-1">Абонотдел</p>
            <p class="text-sm font-medium" :class="act.subscriber_dept_processed_at ? 'text-green-600' : 'text-gray-400'">
              {{ act.subscriber_dept_processed_at ? 'Проведён' : 'Ожидает' }}
            </p>
            <p v-if="act.subscriber_dept_processor" class="text-[11px] text-gray-400 mt-0.5">{{ act.subscriber_dept_processor.name }}</p>
          </div>
          <div class="rounded-xl border border-gray-100 p-3">
            <p class="text-xs text-gray-400 mb-1">Архив</p>
            <p class="text-sm font-medium" :class="act.subscriber_dept_completed_at ? 'text-green-600' : 'text-gray-400'">
              {{ act.subscriber_dept_completed_at ? 'Отправлен' : 'Ожидает' }}
            </p>
            <p v-if="act.subscriber_dept_completer" class="text-[11px] text-gray-400 mt-0.5">{{ act.subscriber_dept_completer.name }}</p>
          </div>
        </div>
      </div>

      <!-- Акция -->
      <div v-if="act.promotion_name || (can.editMaterials && editMode && promotionEligible)"
           class="bg-emerald-50 border border-emerald-200 rounded-xl px-3.5 py-2.5 space-y-2">
        <div class="flex items-center justify-between flex-wrap gap-2">
          <div class="text-sm text-emerald-800">
            <template v-if="act.promotion_name">🎁 Акция «<span class="font-medium">{{ act.promotion_name }}</span>»</template>
            <template v-else>Акция не выбрана</template>
          </div>
          <div v-if="act.promotion_name" class="text-sm text-emerald-800">
            Абонент платит: <span class="font-semibold">{{ Number(act.promotion_price).toFixed(2) }} ₽</span>
            <span class="text-emerald-600/70"> (материалы по факту — {{ totalMaterials }} ₽, идут в списание Логистике как есть)</span>
          </div>
        </div>
        <!-- Доступность считается по актуальному типу заявки/подключения
             (promotionEligible), не по тому, каким акт был создан -- см.
             память project-acts-type-promotion-editing-gap. Выбор акции
             сам переводит акт в "Обычный" (Act::booted() и так требует
             type=regular при наличии акции). -->
        <div v-if="can.editMaterials && editMode && promotionEligible" class="flex items-center gap-2">
          <select v-model="selectedPromotionId" @change="updatePromotion" class="field-input text-sm max-w-xs">
            <option value="">Без акции</option>
            <option v-for="p in promotions" :key="p.id" :value="p.id">{{ p.name }} — {{ p.price }} ₽</option>
          </select>
        </div>
      </div>

      <!-- Бесплатно для абонента -- независимая от акции ручная отметка -->
      <div v-if="act.free_for_subscriber || can.editMaterials"
           class="bg-sky-50 border border-sky-200 rounded-xl px-3.5 py-2.5 flex items-center justify-between flex-wrap gap-2">
        <div class="text-sm text-sky-800">
          <template v-if="act.free_for_subscriber">🆓 Бесплатно для абонента</template>
          <template v-else>Бесплатно для абонента: нет</template>
          <span v-if="act.free_for_subscriber" class="text-sky-600/70"> (материалы по факту — {{ totalMaterials }} ₽, идут в списание Логистике как есть)</span>
        </div>
        <label v-if="can.editMaterials" class="flex items-center gap-1.5 text-sm text-sky-800 cursor-pointer">
          <input type="checkbox" :checked="act.free_for_subscriber" @change="toggleFreeForSubscriber" />
          Отметить бесплатным
        </label>
      </div>

      <!-- Материалы -->
      <div v-if="act.materials?.length || removedPending.length || can.editMaterials"
           class="bg-white rounded-xl border border-gray-200 overflow-hidden">
        <div class="flex items-center justify-between px-3.5 py-2.5 border-b border-gray-100">
          <h3 class="font-medium text-sm text-gray-700">📦 Расходные материалы</h3>
          <span class="text-sm font-semibold text-blue-600">Итого: {{ totalMaterials }} ₽</span>
        </div>
        <table class="w-full text-xs">
          <thead class="bg-gray-50 text-[11px] text-gray-400 uppercase tracking-wide">
            <tr>
              <th v-if="can.foremanReview && act.materials?.length" class="px-2 py-2 text-center">
                <input type="checkbox" :checked="allChecked" @change="toggleAll" />
              </th>
              <th class="px-3 py-2 text-left">Код</th>
              <th class="px-4 py-2 text-left">Материал</th>
              <th class="px-3 py-2 text-right">Кол-во</th>
              <th class="px-3 py-2 text-right">Цена</th>
              <th class="px-3 py-2 text-right">Сумма</th>
              <th v-if="can.editMaterials && editMode" class="px-3 py-2 text-right">Действия</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="m in act.materials" :key="m.id" :class="isMaterialHighlighted(m.id) ? 'bg-red-50' : ''">
              <td v-if="can.foremanReview && act.materials?.length" class="px-2 py-2 text-center">
                <input type="checkbox" v-model="checkedMaterials[m.id]" />
              </td>
              <td class="px-3 py-2 text-center text-gray-400 font-mono text-xs">{{ m.material_code || '—' }}</td>
              <td class="px-4 py-2 text-gray-800">
                {{ m.material_name }}
                <span v-if="isMaterialHighlighted(m.id)" class="text-red-500 text-[10px] ml-1">изменено бригадиром</span>
              </td>
              <td class="px-3 py-2 text-right">
                <template v-if="can.editMaterials && editMode && editingId === m.id">
                  <input v-model.number="editQty" type="number" step="0.001" min="0.001"
                         class="w-20 border border-gray-200 rounded px-1 py-0.5 text-right" />
                </template>
                <template v-else>{{ m.quantity }} {{ m.material_unit }}</template>
              </td>
              <td class="px-3 py-2 text-right">{{ m.price_at_time }} ₽</td>
              <td class="px-3 py-2 text-right font-medium">{{ (m.price_at_time * m.quantity).toFixed(2) }} ₽</td>
              <td v-if="can.editMaterials && editMode" class="px-3 py-2 text-right whitespace-nowrap">
                <template v-if="editingId === m.id">
                  <button @click="saveEdit(m)" class="text-green-600 hover:text-green-800 mr-2">Сохранить</button>
                  <button @click="editingId = null" class="text-gray-400 hover:text-gray-600">Отмена</button>
                </template>
                <template v-else>
                  <button @click="startEdit(m)" class="text-blue-600 hover:text-blue-800 mr-2">Изменить</button>
                  <button @click="removeMaterialRow(m)" class="text-red-500 hover:text-red-700">Удалить</button>
                </template>
              </td>
            </tr>
            <tr v-for="h in removedPending" :key="'removed-' + h.id" class="bg-red-50 text-red-500">
              <td v-if="can.foremanReview && act.materials?.length"></td>
              <td class="px-3 py-2 text-center text-xs">—</td>
              <td class="px-4 py-2 line-through" colspan="3">Удалено бригадиром: {{ h.old_value }}</td>
              <td class="px-3 py-2 text-right text-xs">—</td>
              <td v-if="can.editMaterials && editMode"></td>
            </tr>
          </tbody>
        </table>

        <!-- Добавить материал (только бригадир, в режиме редактирования) -->
        <div v-if="can.editMaterials && editMode" class="flex flex-wrap gap-2 items-center px-4 py-3 border-t border-gray-100 bg-gray-50">
          <select v-model="newMaterialId" class="field-input text-sm flex-1 min-w-40">
            <option value="">— выбрать материал —</option>
            <option v-for="mc in materialsCatalog" :key="mc.id" :value="mc.id">
              {{ mc.code ? '[' + mc.code + '] ' : '' }}{{ mc.name }} — {{ mc.price }} ₽/{{ mc.unit }}
            </option>
          </select>
          <input v-model.number="newMaterialQty" type="number" step="0.001" min="0.001"
                 placeholder="Кол-во" class="field-input text-sm w-24" />
          <button @click="addMaterialRow" :disabled="!newMaterialId || !newMaterialQty"
                  class="btn-act-primary disabled:opacity-40">+ Добавить</button>
        </div>
      </div>

      <!-- Опрос абонента (для актов, подпадающих под настройки опросов) -->
      <ActSurveyBlock :act-id="act.id" />

      <!-- Комментарий, указанный при создании заявки (Ticket.description / ConnectionRequest.description) -->
      <div v-if="requestCreationComment" class="bg-white rounded-xl border border-gray-200 p-3.5">
        <h3 class="font-medium text-sm mb-2 text-gray-700">Комментарий при создании заявки</h3>
        <p class="text-sm text-gray-700 whitespace-pre-wrap bg-gray-50 rounded-lg px-3 py-2 border border-gray-100">{{ requestCreationComment }}</p>
      </div>

      <!-- История -->
      <div v-if="act.history?.length" class="bg-white rounded-xl border border-gray-200 p-3.5">
        <h3 class="font-medium text-sm text-gray-700 mb-2.5">История</h3>
        <div class="space-y-2.5">
          <div v-for="h in act.history" :key="h.id" class="text-xs"
               :class="isUnackedEntry(h) ? 'bg-red-50 rounded-lg px-2 py-1.5 -mx-2' : ''">
            <div class="flex flex-wrap items-baseline gap-x-2">
              <span class="text-gray-400 whitespace-nowrap font-mono">{{ fmtDateTime(h.created_at) }}</span>
              <span :class="isUnackedEntry(h) ? 'text-red-700 font-semibold' : 'text-gray-800 font-medium'">{{ h.user?.name || 'Система' }}</span>
              <span :class="isUnackedEntry(h) ? 'text-red-600' : 'text-gray-500'">— {{ actionLabel(h.action) }}</span>
            </div>
            <p v-if="h.new_value || (h.action === 'material_removed' && h.old_value)"
               class="mt-0.5 pl-1" :class="isUnackedEntry(h) ? 'text-red-500' : 'text-gray-400'">
              ↳ {{ h.action === 'material_removed' ? h.old_value : h.new_value }}
            </p>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import AppLayout from '@/Components/Layout/AppLayout.vue'
import ActSurveyBlock from '@/Components/Acts/ActSurveyBlock.vue'
import Modal from '@/Components/UI/Modal.vue'

const props = defineProps({
  act: Object,
  can: Object,
  materialsCatalog: { type: Array, default: () => [] },
  promotions: { type: Array, default: () => [] },
})

const statusLabels = {
  pending_foreman:          'Ждёт бригадира',
  approved:                 'Утверждён',
  processing:               'В обработке',
  pending_subscriber_dept:  'К Архивации',
  completed:                'Завершён',
  cancelled:                'Отменён',
}

const totalMaterials = computed(() =>
  (props.act.materials ?? []).reduce((s, m) => s + m.price_at_time * m.quantity, 0).toFixed(2)
)

// Именно комментарий из МОМЕНТА СОЗДАНИЯ заявки (description), а не лента
// последующих комментариев/переписки -- то, что диспетчер/абонент сказал
// изначально, одинаково для заявки (Ticket) и заявки на подключение
// (ConnectionRequest).
const requestCreationComment = computed(() =>
  props.act.ticket?.description || props.act.connection_request?.description || ''
)

function typeLabel(type) {
  return type === 'repair' ? '🛠️ Ремонт/Восстановление' : type === 'regular' ? '💰 Обычный' : '—'
}

function statusClass(status) {
  return {
    pending_foreman:         'bg-amber-100 text-amber-700',
    approved:                'bg-indigo-100 text-indigo-700',
    processing:              'bg-indigo-100 text-indigo-700',
    pending_subscriber_dept: 'bg-indigo-100 text-indigo-700',
    completed:                'bg-green-100 text-green-700',
    cancelled:                'bg-red-100 text-red-700',
  }[status] || 'bg-gray-100 text-gray-600'
}

function actionLabel(action) {
  return {
    created:              'Акт создан',
    approved:             'Утверждён бригадиром',
    peo_processed:        'Проведён ПЭО',
    logistics_processed:  'Проведён Логистикой',
    subscriber_dept_processed: 'Проведён Абонотделом',
    completed:            'Отправлен в архив Абонотделом',
    material_added:       'Бригадир добавил материал',
    material_changed:     'Бригадир изменил количество',
    material_removed:     'Бригадир удалил материал',
    acknowledged:         'Изменения подтверждены монтажником',
    cancelled:             'Акт отменён',
    type_corrected:       'Тип акта исправлен администратором',
  }[action] || action
}

function fmtDateTime(d) {
  return d ? new Date(d).toLocaleString('ru-RU') : '—'
}

// Квартира -- сначала из самой заявки (ticket.apartment), и только потом из
// адреса (ticket.address.apartment) -- тот же fallback, что на Tickets/Show.vue
// и в Ticket::getFullAddressAttribute() на бэкенде. Заявка может ссылаться на
// адрес уровня дома (там apartment=NULL -- нет отдельной именной записи на
// каждую квартиру), а номер квартиры при этом введён прямо в саму заявку --
// раньше в этом случае он молча пропадал из акта.
function ticketFullAddress(ticket) {
  const a = ticket?.address
  const apartment = ticket?.apartment || a?.apartment
  const parts = [a?.city, a?.street, a?.building, apartment ? ('кв. ' + apartment) : null].filter(Boolean)
  return parts.join(', ') || '—'
}

function post(routeName) {
  router.post(route(routeName, props.act.id), {}, { preserveScroll: true })
}

const cancelModal = reactive({ show: false, comment: '', submitting: false, error: '' })

function submitCancel() {
  cancelModal.submitting = true
  cancelModal.error = ''
  router.post(route('acts.cancel', props.act.id), { comment: cancelModal.comment }, {
    preserveScroll: true,
    onSuccess: () => { cancelModal.show = false; cancelModal.comment = '' },
    onError:   (errors) => { cancelModal.error = Object.values(errors)[0] ?? 'Не удалось отменить акт' },
    onFinish:  () => { cancelModal.submitting = false },
  })
}

// Возврат к списку актов — именно к той вкладке/фильтру/странице, откуда
// сюда пришли (Acts/Index.vue передаёт свой текущий адрес через ?from=),
// а не всегда на дефолтную /acts. Если открыли карточку напрямую по ссылке
// (from нет) — обычный переход на список.
function goBack() {
  const from = new URLSearchParams(window.location.search).get('from')
  if (from) {
    router.get(from)
  } else {
    router.get(route('acts.index'))
  }
}

function approve() {
  post('acts.approve')
}

function acknowledge() {
  post('acts.acknowledge')
}

// ── Режим редактирования состава — окно определяется can.editMaterials с
// бэкенда (2026-08-04: бригадир — до первого подтверждения ПЭО/Логистики/
// Абонотдела, admin — до архива, см. ActPolicy::editMaterials()) ──
const editMode = ref(false)

function finishEditing() {
  editingId.value = null
  editMode.value = false
}

// ── Чеклист подтверждения позиций бригадиром (гейт для "Утвердить") ──
const checkedMaterials = reactive({})
watch(() => props.act.materials, (mats) => {
  Object.keys(checkedMaterials).forEach(k => delete checkedMaterials[k])
  ;(mats ?? []).forEach(m => { checkedMaterials[m.id] = false })
}, { immediate: true })

const allChecked = computed(() => {
  const mats = props.act.materials ?? []
  return mats.length === 0 || mats.every(m => checkedMaterials[m.id])
})

// Блокируем "Утвердить", пока не отмечены все позиции ИЛИ пока монтажник не
// подтвердил последние правки бригадира (materials_changed_at всё ещё висит).
const canApprove = computed(() => allChecked.value && !props.act.materials_changed_at)

const approveDisabledReason = computed(() => {
  if (props.act.materials_changed_at) return 'Дождитесь, пока монтажник подтвердит изменения состава'
  if (!allChecked.value) return 'Подтвердите все позиции материалов ниже'
  return ''
})

// После цикла "правка → Ознакомлен" кнопка меняет подпись, чтобы отличать
// первичное утверждение от возврата в активное состояние после правок.
const approveLabel = computed(() =>
  (props.act.history ?? []).some(h => h.action === 'acknowledged')
    ? 'Утвердить в активное состояние'
    : 'Утвердить'
)

function toggleAll(e) {
  const val = e.target.checked
  ;(props.act.materials ?? []).forEach(m => { checkedMaterials[m.id] = val })
}

// ── Подсветка правок бригадира, ждущих "Принято" от монтажника ──
const unacknowledgedHistory = computed(() =>
  (props.act.history ?? []).filter(h =>
    !h.acknowledged_at && ['material_added', 'material_changed', 'material_removed'].includes(h.action)
  )
)

const removedPending = computed(() =>
  unacknowledgedHistory.value.filter(h => h.action === 'material_removed')
)

function isMaterialHighlighted(materialId) {
  return unacknowledgedHistory.value.some(h => h.related_material_id === materialId)
}

function isUnackedEntry(h) {
  return !h.acknowledged_at && ['material_added', 'material_changed', 'material_removed'].includes(h.action)
}

// ── Правки состава внутри режима редактирования ──
const editingId = ref(null)
const editQty = ref(0)

function startEdit(m) {
  editingId.value = m.id
  editQty.value = m.quantity
}

function saveEdit(m) {
  router.put(route('acts.materials.update', [props.act.id, m.id]), { quantity: editQty.value }, {
    preserveScroll: true,
    onSuccess: () => { editingId.value = null },
  })
}

function removeMaterialRow(m) {
  if (!confirm(`Удалить материал "${m.material_name}" из акта?`)) return
  router.delete(route('acts.materials.destroy', [props.act.id, m.id]), { preserveScroll: true })
}

// ── Акция на акте -- доступность живая, по текущему ticket.type/
// connection_request, не по значению на момент создания акта ──
const promotionEligible = computed(() =>
  !!props.act.connection_request || !!props.act.ticket?.type?.allows_promotion
)
const selectedPromotionId = ref(props.act.promotion_id ?? '')
watch(() => props.act.promotion_id, (id) => { selectedPromotionId.value = id ?? '' })

function updatePromotion() {
  router.put(route('acts.promotion.update', props.act.id), {
    promotion_id: selectedPromotionId.value || null,
  }, { preserveScroll: true })
}

// ── Бесплатно для абонента -- независимо от акции, обнуляет К ОПЛАТЕ целиком ──
function toggleFreeForSubscriber(e) {
  router.put(route('acts.free.update', props.act.id), {
    free_for_subscriber: e.target.checked,
  }, { preserveScroll: true })
}

const newMaterialId = ref('')
const newMaterialQty = ref(1)

function addMaterialRow() {
  if (!newMaterialId.value || !newMaterialQty.value) return
  router.post(route('acts.materials.store', props.act.id), {
    material_id: newMaterialId.value,
    quantity: newMaterialQty.value,
  }, {
    preserveScroll: true,
    onSuccess: () => { newMaterialId.value = ''; newMaterialQty.value = 1 },
  })
}
</script>
