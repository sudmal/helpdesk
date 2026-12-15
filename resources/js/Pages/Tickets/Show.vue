<template>
  <Head :title="`Заявка ${ticket.number}`" />
  <AppLayout :title="ticket.number" help-tab="dispatcher" help-section="ticket-card" tour-key="ticket">
    <template #actions>
      <div data-tour="tour-ticket-actions" class="flex items-center gap-2 flex-wrap">
        <button v-if="canEdit && !ticket.status.is_final"
                @click="$inertia.get(route('tickets.edit', ticket.id))"
                class="btn-outline text-sm" title="Изменить">✏️</button>

        <button v-if="canStart && ticket.status.slug === 'new'"
                @click="doAction('start')"
                class="btn-sm bg-amber-500 hover:bg-amber-600 text-white" title="В работу">▶</button>

        <button v-if="canPause && ticket.status.slug === 'in_progress'"
                @click="doAction('pause')"
                class="btn-sm bg-gray-500 hover:bg-gray-600 text-white" title="Пауза">⏸</button>

        <button v-if="canPostpone && !ticket.status.is_final"
                @click="showPostponeModal = true"
                class="btn-outline text-sm" title="Перенести">📅</button>

        <button v-if="canTransferToPon && !ponSwitch" type="button" class="btn-outline text-sm"
                :disabled="transferForm.processing" @click="transferToPon">Перевести на PON</button>
        <a v-if="ponSwitch" :href="route('connection-requests.index', { open: ponSwitch.id })"
           class="btn-outline text-sm">Переключение {{ ponSwitch.number }}</a>
        <span v-if="transferForm.errors.transfer" class="text-sm text-red-600">{{ transferForm.errors.transfer }}</span>

        <button v-if="canClose && !ticket.status.is_final"
                @click="showCloseModal = true"
                class="btn-sm bg-green-600 hover:bg-green-700 text-white" title="Закрыть">✓</button>

        <button v-if="canCancel && !ticket.status.is_final"
                @click="showCancelModal = true"
                class="btn-sm bg-gray-400 hover:bg-gray-500 text-white" title="Отменить заявку">✕</button>

        <button v-if="canEdit && ticket.status.is_final"
                @click="doAction('reopen')"
                class="btn-outline text-sm" title="Переоткрыть">↩</button>

        <button v-if="canEdit && ticket.status.is_final"
                @click="typeForm.type_id = ticket.type_id; showTypeModal = true"
                class="btn-outline text-sm" title="Изменить тип">🏷️</button>

        <button v-if="canDelete"
                @click="confirmDelete"
                class="btn-sm bg-red-600 hover:bg-red-700 text-white" title="Удалить заявку">🗑</button>
      </div>
    </template>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-2.5">

      <!-- ── Основная информация ── -->
      <div class="xl:col-span-2 space-y-2.5">

        <!-- Карточка -->
        <div class="bg-white rounded-xl border border-gray-200 p-3.5">
          <!-- Шапка карточки: адрес слева, время справа, бейджи под адресом -->
          <div data-tour="tour-ticket-header" class="flex items-start justify-between gap-3 mb-2.5">
            <!-- Левая часть: номер + адрес + бейджи -->
            <div class="flex-1 min-w-0">
              <span class="text-xs text-gray-400 font-mono">{{ ticket.number }}</span>
              <h2 class="text-base md:text-lg font-semibold mt-0.5 leading-snug">
                {{ ticket.address
                ? [
                    ticket.address.city,
                    ticket.address.street,
                    ticket.address.building  ? 'д.'  + ticket.address.building  : null,
                    (ticket.apartment || ticket.address?.apartment) ? 'кв.' + (ticket.apartment || ticket.address?.apartment) : null,
                    ticket.address.entrance  ? 'под.' + ticket.address.entrance : null,
                  ].filter(Boolean).join(', ')
                : 'Адрес не указан' }}
              </h2>
              <div class="flex flex-wrap gap-1.5 mt-1.5">
              <Badge v-if="ticket.type"         small :color="ticket.type.color"         :label="ticket.type.name" />
              <Badge v-if="ticket.service_type" small :color="ticket.service_type.color" :label="ticket.service_type.name" />
              <Badge v-if="ticket.status"       small :color="ticket.status.color"       :label="ticket.status.name" />
              <Badge small :color="priorityColor" :label="priorityLabel" />
              <Badge v-if="ticket.days_overdue" small color="#dc2626" :label="`Просрочена на ${ticket.days_overdue} дн.`" />
              </div>
            </div>
            <!-- Правая часть: время выезда -->
            <div v-if="ticket.scheduled_at" class="shrink-0 text-right">
              <p class="font-bold text-2xl leading-none tabular-nums"
                 :class="isOverdue ? 'text-red-600' : 'text-green-600'">
                {{ formatTime(ticket.scheduled_at) }}
              </p>
              <p class="text-sm mt-0.5 text-gray-400">
                {{ formatDay(ticket.scheduled_at) }}
              </p>
              <p v-if="isOverdue"
                 class="text-xs text-red-500 font-medium mt-0.5 animate-pulse">
                ⚠ Просрочена
              </p>
            </div>
          </div>

          <!-- Поля — сетка адаптивная, лейбл в строку со значением -->
          <div class="grid grid-cols-2 md:grid-cols-3 gap-x-3 gap-y-1.5 text-sm mb-2.5">
            <p><span class="text-xs text-gray-400">Телефон: </span><span class="font-medium text-gray-700 break-words">{{ ticket.phone ?? ticket.address?.phone ?? '—' }}</span></p>
            <p><span class="text-xs text-gray-400">Договор: </span><span class="font-medium text-gray-700 break-words">{{ ticket.contract_no ?? ticket.address?.contract_no ?? '—' }}</span></p>
            <p><span class="text-xs text-gray-400">Территория: </span><span class="font-medium text-gray-700 break-words">{{ ticket.address?.territory?.name ?? '—' }}</span></p>
            <p><span class="text-xs text-gray-400">Бригада: </span><span class="font-medium text-gray-700 break-words">{{ ticket.brigade?.name ?? 'Не назначена' ?? '—' }}</span></p>
            <p><span class="text-xs text-gray-400">Создал: </span><span class="font-medium text-gray-700 break-words">{{ ticket.creator?.name ?? '—' }}</span></p>
            <p><span class="text-xs text-gray-400">Создана: </span><span class="font-medium text-gray-700 break-words">{{ formatDate(ticket.created_at) ?? '—' }}</span></p>
            <p><span class="text-xs text-gray-400">Запланирован: </span><span class="font-medium text-gray-700 break-words">{{ ticket.scheduled_at ? formatDateTime(ticket.scheduled_at) : '—' ?? '—' }}</span></p>
            <p v-if="ticket.closed_at"><span class="text-xs text-gray-400">Закрыта: </span><span class="font-medium text-gray-700 break-words">{{ formatDate(ticket.closed_at) ?? '—' }}</span></p>
          </div>

          <div data-tour="tour-ticket-description" class="mt-2.5 bg-gray-50 rounded-lg px-3 py-2 border border-gray-100">
            <p class="text-xs text-gray-400 mb-1 font-medium uppercase tracking-wide">Описание</p>
            <p class="text-sm text-gray-800 whitespace-pre-wrap leading-relaxed font-medium">
              {{ ticket.description || '—' }}
            </p>
          </div>

          <div v-if="ticket.close_notes || ticket.closed_at"
               class="mt-2.5 rounded-lg p-2.5"
               :class="ticket.status?.slug === 'cancelled' ? 'bg-gray-100' : 'bg-green-50'">
            <div class="flex items-center justify-between mb-1">
              <p class="text-xs font-medium"
                 :class="ticket.status?.slug === 'cancelled' ? 'text-gray-500' : 'text-green-600'">
                {{ ticket.status?.slug === 'postponed' ? 'Причина переноса'
                   : ticket.status?.slug === 'cancelled' ? 'Причина отмены' : 'Итог закрытия' }}
              </p>
              <p class="text-xs" :class="ticket.status?.slug === 'cancelled' ? 'text-gray-400' : 'text-green-500'">
                <span v-if="ticket.closed_by">{{ ticket.closed_by.name }}</span><span v-if="ticket.closed_by && ticket.closed_at"> &middot; </span><span v-if="ticket.closed_at">{{ formatDateTime(ticket.closed_at) }}</span>
              </p>
            </div>
            <p v-if="ticket.close_notes" class="text-sm"
               :class="ticket.status?.slug === 'cancelled' ? 'text-gray-700' : 'text-green-800'">{{ ticket.close_notes }}</p>
          </div>
        </div>

        <!-- Назначение бригады -->
        <div v-if="canAssign && !ticket.status.is_final"
             class="bg-white rounded-xl border border-gray-200 p-3.5">
          <h3 class="font-medium text-sm mb-2 text-gray-700">Назначить бригаду</h3>
          <form @submit.prevent="submitAssign" class="flex gap-2 flex-wrap">
            <select v-model="assignForm.brigade_id"
                    class="field-input flex-1 min-w-[160px]">
              <option value="">— Бригада —</option>
              <option v-for="b in brigades" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
            <button class="btn-sm bg-blue-600 hover:bg-blue-700 text-white px-4">Назначить</button>
          </form>
        </div>

        <!-- Вложения -->
        <div v-if="ticket.attachments?.length"
             class="bg-white rounded-xl border border-gray-200 p-3.5">
          <h3 class="font-medium text-sm mb-2 text-gray-700">Вложения</h3>
          <AttachmentList :attachments="ticket.attachments" />
        </div>

        <!-- Расходные материалы (просмотр) -- сам акт (номер+статус) показан
             тут же в заголовке; блок виден, даже если позиций материалов нет,
             иначе при пустом акте информация об акте пропадала бы совсем
             (строку "Акт:" из верхней сетки убрали 2026-10-29, перенесли сюда
             по просьбе пользователя). -->
        <div v-if="ticket.act"
             class="bg-white rounded-xl border border-gray-200 overflow-hidden mb-3">
          <div class="flex items-center justify-between px-3 py-2 border-b border-gray-100">
            <h3 class="font-medium text-sm text-gray-700 flex items-center gap-2">
              📦 Расходные материалы
              <button type="button" class="text-xs font-mono text-blue-600 hover:underline"
                      @click="router.get(route('acts.show', ticket.act.id))">
                {{ ticket.act.number }}
              </button>
              <span v-if="ticket.act.status !== 'completed'" :class="actStatusClass(ticket.act.status)"
                    class="px-1.5 py-0.5 rounded text-[11px] font-medium">
                {{ actStatusLabel(ticket.act.status) }}
              </span>
            </h3>
            <span class="text-sm font-semibold text-blue-600">
              Итого: {{ totalMaterials }} ₽
            </span>
          </div>
          <div class="overflow-x-auto">
          <table class="w-full text-xs">
            <thead>
              <tr class="bg-gray-50 border-b border-gray-100 text-gray-500">
                <th class="text-center px-3 py-1.5 w-16">Код</th>
                <th class="text-left px-4 py-1.5">Наименование</th>
                <th class="text-center px-3 py-1.5 w-24">Кол-во</th>
                <th class="text-right px-3 py-1.5 w-24">Цена/ед</th>
                <th class="text-right px-4 py-1.5 w-24">Сумма</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-for="m in ticket.act.materials" :key="m.id"
                  class="hover:bg-gray-50">
                <td class="px-3 py-1.5 text-center text-gray-400 font-mono text-xs">{{ m.material_code || '—' }}</td>
                <td class="px-4 py-1.5 text-gray-800">{{ m.material_name }}</td>
                <td class="px-3 py-1.5 text-center text-gray-600">
                  {{ m.quantity }} {{ m.material_unit }}
                </td>
                <td class="px-3 py-1.5 text-right text-gray-500 tabular-nums">
                  {{ m.price_at_time }} ₽
                </td>
                <td class="px-4 py-1.5 text-right font-medium tabular-nums">
                  {{ (m.price_at_time * m.quantity).toFixed(2) }} ₽
                </td>
              </tr>
            </tbody>
          </table>
          </div>
        </div>

        <!-- Комментарии -->
        <div data-tour="tour-ticket-comments" class="bg-white rounded-xl border border-gray-200 p-3.5">
          <h3 class="font-medium text-sm mb-2 text-gray-700">
            Комментарии <span class="text-gray-400">({{ ticket.comments?.length ?? 0 }})</span>
          </h3>

          <div class="space-y-2 mb-2.5">
            <div v-for="c in ticket.comments" :key="c.id"
                 :class="['rounded-lg p-2.5', c.is_internal ? 'bg-amber-50 border border-amber-100' : 'bg-gray-50']">
              <div class="flex items-center gap-2 mb-1.5 flex-wrap">
                <div class="w-6 h-6 rounded-full bg-blue-100 text-blue-700 flex items-center justify-center text-xs font-bold shrink-0">
                  {{ c.author?.name?.[0] }}
                </div>
                <span class="text-sm font-medium">{{ c.author?.name }}</span>
                <span class="text-xs text-gray-400 ml-auto">{{ formatDate(c.created_at) }}</span>
                <span v-if="c.is_internal" class="text-xs text-amber-600 font-medium">Внутренний</span>
              </div>
              <p class="text-sm text-gray-700 whitespace-pre-wrap">{{ c.body }}</p>
              <AttachmentList v-if="c.attachments?.length" :attachments="c.attachments" class="mt-2" />
            </div>
            <p v-if="!ticket.comments?.length" class="text-sm text-gray-400 text-center py-4">
              Комментариев пока нет
            </p>
          </div>

          <!-- Форма комментария -->
          <form v-if="canComment" @submit.prevent="submitComment"
                class="border-t border-gray-100 pt-2.5 space-y-2">
            <textarea v-model="commentBody" rows="3"
                      placeholder="Добавить комментарий..."
                      class="field-input resize-none"></textarea>
            <div class="flex items-center gap-2 flex-wrap">
              <label class="flex items-center gap-1.5 text-sm text-gray-600 cursor-pointer">
                <input type="checkbox" v-model="commentInternal" class="rounded" />
                Внутренний
              </label>
              <AttachmentUpload v-model="commentFiles" class="flex-1 min-w-[140px]" />
              <button :disabled="!commentBody.trim()"
                      class="btn-sm bg-blue-600 hover:bg-blue-700 text-white disabled:opacity-40">
                Отправить
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- ── Правая колонка ── -->
      <div class="space-y-2.5">

        <!-- Карта -->
        <div v-if="mapAddress" class="bg-white rounded-xl border border-gray-200 overflow-hidden">
          <div class="flex items-center justify-between px-3.5 py-1.5 border-b border-gray-100">
            <h3 class="font-medium text-sm text-gray-700">На карте</h3>
            <a :href="mapUrl" target="_blank" rel="noopener"
               class="text-xs text-blue-600 hover:text-blue-700 flex items-center gap-1">
              Открыть навигацию
              <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
              </svg>
            </a>
          </div>
          <div ref="ymapEl" style="height:220px"></div>
        </div>

        <!-- Звонки абонента -->
        <div v-if="recentCalls?.length" class="bg-white rounded-xl border border-gray-200 p-3.5">
          <a :href="route('calls.index', { phone: ticket.phone })"
             class="font-medium text-sm mb-2 text-gray-700 hover:text-blue-600 hover:underline inline-block">
            Звонки абонента
          </a>
          <div class="space-y-1.5">
            <div v-for="c in recentCalls" :key="c.id"
                 class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-gray-50">
              <div class="min-w-0 flex-1">
                <p class="text-sm font-medium text-gray-700">{{ formatDate(c.called_at) }}</p>
                <p class="text-xs text-gray-400 font-mono truncate">
                  {{ c.phone }}<span v-if="c.queue_status === 'answered' && c.operator_ext"> · принял доб. {{ c.operator_ext }}</span>
                </p>
                <span v-if="c.recording_path && canAccessRecordings" class="flex items-center gap-1 mt-1 w-full">
                  <audio controls preload="none" controlslist="nodownload noplaybackrate noremoteplayback"
                         style="height: 26px" class="flex-1 min-w-0"
                         :src="route('calls.recording', c.id)"></audio>
                  <a :href="route('calls.recording.download', c.id)"
                     class="text-xs text-blue-500 hover:underline shrink-0" title="Скачать запись">⬇</a>
                </span>
                <span v-else-if="c.recording_path" class="text-xs text-gray-300" title="Доступно только из доверенной сети">🔒 запись</span>
              </div>
              <Badge small :color="callStatusColor(c.lanbilling_blocked)" :label="callStatusLabel(c.lanbilling_blocked)" />
            </div>
          </div>
        </div>

        <!-- История по адресу -->
        <div v-if="addressHistory?.length" data-tour="tour-ticket-history-address"
             class="bg-white rounded-xl border border-gray-200 p-3.5">
          <h3 class="font-medium text-sm mb-2 text-gray-700">Предыдущие заявки</h3>
          <div class="space-y-1.5">
            <a v-for="h in addressHistory" :key="h.id"
               :href="route('tickets.show', h.id)"
               class="block px-3 py-1.5 hover:bg-amber-50 rounded-lg transition-colors">
              <div class="flex items-start justify-between gap-2 mb-0.5">
                <div>
                  <span class="text-xs font-mono text-blue-600 font-medium">{{ h.number }}</span>
                  <span class="text-xs text-gray-400 ml-1.5">{{ formatDateTime(h.created_at) }}</span>
                </div>
                <Badge v-if="h.status" :color="h.status.color" :label="h.status.name" small />
              </div>
              <p class="text-xs text-gray-500">{{ h.type?.name }}</p>
              <p v-if="h.description" class="text-xs text-gray-500 mt-0.5" :title="h.description">
                {{ h.description.slice(0, 70) }}{{ h.description.length > 70 ? '…' : '' }}
              </p>
              <div v-if="h.close_notes || h.act?.number"
                   class="mt-1 rounded px-2 py-1"
                   :class="h.status?.slug === 'cancelled' ? 'bg-gray-100' : 'bg-green-50'">
                <p v-if="h.act?.number" class="text-xs font-medium"
                   :class="h.status?.slug === 'cancelled' ? 'text-gray-500' : 'text-green-600'">Акт: {{ h.act.number }}</p>
                <p v-if="h.close_notes" class="text-xs"
                   :class="h.status?.slug === 'cancelled' ? 'text-gray-600' : 'text-green-700'">
                  {{ h.close_notes.slice(0, 60) }}{{ h.close_notes.length > 60 ? '…' : '' }}
                </p>
              </div>
            </a>
          </div>
        </div>

        <!-- История изменений -->
        <div data-tour="tour-ticket-history-log" class="bg-white rounded-xl border border-gray-200 p-3.5">
          <h3 class="font-medium text-sm mb-2 text-gray-700">История</h3>
          <div class="space-y-2.5 max-h-80 overflow-y-auto">
            <div v-for="h in ticket.history" :key="h.id" class="text-xs border-l-2 border-gray-100 pl-2">
              <div class="text-gray-400 mb-0.5">
                <span class="font-medium text-gray-600">{{ h.user?.name ?? 'Система' }}</span>
                · {{ formatDate(h.created_at) }}
              </div>
              <p class="text-gray-600">{{ actionLabel(h) }}</p>
            </div>
            <p v-if="!ticket.history?.length" class="text-xs text-gray-400">Нет записей</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Модалка закрытия -->
    <Modal v-if="showCloseModal" title="Закрыть заявку" size="lg" @close="showCloseModal = false">
      <form @submit.prevent="submitClose" class="space-y-2">
        <div v-if="$page.props.closeReasons?.length" class="field-row">
          <label class="field-label">Причина</label>
          <select @change="e => { closeComment = e.target.value; e.target.selectedIndex = 0 }"
                  class="field-input">
            <option value="">— выбрать из шаблонов —</option>
            <option v-for="r in $page.props.closeReasons" :key="r" :value="r">{{ r }}</option>
          </select>
        </div>
        <div>
          <label class="field-label">Комментарий</label>
          <textarea v-model="closeComment" rows="3" class="field-input resize-none"
                    placeholder="Если производился ремонт укажите причину поломки и что сделано - важно для истории!"></textarea>
        </div>
        <AttachmentUpload v-model="closeFiles" label="Прикрепить фото/документы" />

        <!-- Расходные материалы -- у заявки уже может быть акт с прошлого
             закрытия (переоткрыли и закрывают снова: acts.ticket_id уникален,
             второй акт создать нельзя, сервер и так отклонит с 422). Раньше
             форма всё равно предлагала "создать акт" и материалы, приводя к
             гарантированному отказу -- теперь сразу видно, что акт уже есть,
             с прямой ссылкой на него вместо тупика. -->
        <div class="border-t border-gray-100 pt-2.5">
          <div v-if="ticket.act" class="text-sm text-gray-500">
            По заявке уже есть акт
            <a :href="route('acts.show', ticket.act.id)" class="text-blue-600 hover:underline font-medium">№{{ ticket.act.number }}</a>
            — материалы редактируются на его странице, повторно создать акт нельзя.
          </div>
          <template v-else>
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" v-model="useMaterials"
                     class="rounded w-4 h-4 text-blue-600" />
              <span class="text-sm text-gray-700">📦 Использовались расходные материалы (создать акт)</span>
            </label>
            <div v-if="useMaterials" class="mt-2 space-y-2">
            <div class="field-row">
              <label class="field-label">Тип акта *</label>
              <select v-model="closeActType" required class="field-input">
                <option value="">— выбрать тип —</option>
                <option value="regular">Обычный (Оплата абонентом)</option>
                <option value="repair">Ремонт/Восстановление (Без оплаты - Нулевой)</option>
              </select>
            </div>
            <MaterialsForm :materials="materialsCatalog" v-model="materialItems" />
            <div v-if="closeActType === 'regular' && ticket.type?.allows_promotion">
              <label class="field-label font-medium">Акция</label>
              <select v-model="closePromotionId" class="field-input w-full text-xs">
                <option :value="null">— без акции, по реальной стоимости материалов —</option>
                <option v-for="p in promotions" :key="p.id" :value="p.id">{{ p.name }} — {{ p.price }} ₽</option>
              </select>
              <p v-if="selectedPromotion" class="text-xs text-gray-500 mt-1">
                Абонент платит <span class="font-semibold text-emerald-600">{{ selectedPromotion.price }} ₽</span>
                вместо {{ closeMaterialsTotal.toFixed(2) }} ₽ по факту материалов — реальная стоимость всё равно уйдёт в списание Логистике.
              </p>
            </div>
          </div>
          </template>
        </div>

        <div v-if="Object.keys(closeForm.errors).length"
             class="bg-red-50 border border-red-200 rounded-xl px-3 py-2 text-sm text-red-700">
          <p v-for="(err, field) in closeForm.errors" :key="field">{{ err }}</p>
        </div>

        <div class="flex justify-end gap-2 pt-1">
          <button type="button" @click="showCloseModal = false" class="btn-outline text-sm">Отмена</button>
          <button :disabled="closeForm.processing"
                  class="btn-sm bg-green-600 hover:bg-green-700 text-white disabled:opacity-50">
            {{ closeForm.processing ? 'Закрываю…' : 'Закрыть заявку' }}
          </button>
        </div>
      </form>
    </Modal>

    <!-- Модалка отмены -->
    <Modal v-if="showCancelModal" title="Отменить заявку" @close="showCancelModal = false">
      <form @submit.prevent="submitCancel" class="space-y-2">
        <div>
          <label class="field-label">Причина отмены *</label>
          <textarea v-model="cancelComment" rows="3" required class="field-input resize-none"
                    placeholder="Почему заявка отменяется — обязательно для истории"></textarea>
        </div>
        <div v-if="Object.keys(cancelForm.errors).length"
             class="bg-red-50 border border-red-200 rounded-xl px-3 py-2 text-sm text-red-700">
          <p v-for="(err, field) in cancelForm.errors" :key="field">{{ err }}</p>
        </div>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" @click="showCancelModal = false" class="btn-outline text-sm">Назад</button>
          <button :disabled="cancelForm.processing || !cancelComment.trim()"
                  class="btn-sm bg-gray-500 hover:bg-gray-600 text-white disabled:opacity-40">
            {{ cancelForm.processing ? 'Отменяю…' : 'Отменить заявку' }}
          </button>
        </div>
      </form>
    </Modal>

    <!-- Модалка переноса -->
    <Modal v-if="showPostponeModal" title="Перенести заявку" @close="showPostponeModal = false">
      <form @submit.prevent="submitPostpone" class="space-y-2">
        <div class="flex items-center gap-2">
          <label class="field-label w-24 shrink-0 text-right mb-0">Дата выезда *</label>
          <div class="flex-1">
            <TimePicker v-model="postponeDateTime"
                        :work-start="settings?.work_hours_start ?? '09:00'"
                        :work-end="settings?.work_hours_end ?? '17:00'"
                        :step-minutes="Number(settings?.schedule_step_minutes ?? 30)" />
          </div>
        </div>
        <div v-if="scheduledDayOff" class="p-2 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-700">
          ⚠ Выбран выходной день — {{ scheduledDayOff }} (по настройкам это общий выходной)
        </div>
        <div>
          <label class="field-label">Причина переноса</label>
          <textarea v-model="postponeComment" rows="2" class="field-input resize-none"></textarea>
        </div>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" @click="showPostponeModal = false" class="btn-outline text-sm">Отмена</button>
          <button :disabled="!postponeDateTime" class="btn-sm bg-amber-500 hover:bg-amber-600 text-white disabled:opacity-40">Перенести</button>
        </div>
      </form>
    </Modal>

    <!-- Модалка смены типа закрытой заявки -->
    <Modal v-if="showTypeModal" title="Изменить тип заявки" @close="showTypeModal = false">
      <form @submit.prevent="submitType" class="space-y-2">
        <div>
          <label class="field-label">Тип заявки *</label>
          <select v-model="typeForm.type_id" required class="field-input">
            <option v-for="t in ticketTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
          </select>
        </div>
        <div v-if="Object.keys(typeForm.errors).length"
             class="bg-red-50 border border-red-200 rounded-xl px-3 py-2 text-sm text-red-700">
          <p v-for="(err, field) in typeForm.errors" :key="field">{{ err }}</p>
        </div>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" @click="showTypeModal = false" class="btn-outline text-sm">Отмена</button>
          <button :disabled="typeForm.processing || !typeForm.type_id"
                  class="btn-sm bg-blue-600 hover:bg-blue-700 text-white disabled:opacity-40">
            {{ typeForm.processing ? 'Сохраняю…' : 'Сохранить' }}
          </button>
        </div>
      </form>
    </Modal>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { Head, useForm, router, usePage } from '@inertiajs/vue3'
import dayjs from 'dayjs'
import 'dayjs/locale/ru'
dayjs.locale('ru')
import axios from 'axios'
import AppLayout from '@/Components/Layout/AppLayout.vue'
import Badge from '@/Components/UI/Badge.vue'
import Modal from '@/Components/UI/Modal.vue'
import TimePicker from '@/Components/UI/TimePicker.vue'
import AttachmentList from '@/Components/Tickets/AttachmentList.vue'
import MaterialsForm from '@/Components/Tickets/MaterialsForm.vue'
import AttachmentUpload from '@/Components/Tickets/AttachmentUpload.vue'
import { useTour, hasSeenTour } from '@/Composables/useTour'

const createdBy = computed(() => {
  // Берём из истории — запись с action=created
  const hist = props.ticket.history ?? []
  const entry = hist.find(h => h.action === 'created')
  if (entry?.user?.name) return entry.user.name
  return props.ticket.creator?.name ?? '—'
})

const totalMaterials = computed(() =>
  (props.ticket.act?.materials ?? []).reduce((s, m) => s + m.price_at_time * m.quantity, 0).toFixed(2)
)

// Статус акта рядом с его номером -- та же разметка, что на Acts/Show.vue и
// Acts/Index.vue (см. память project-acts-feature, "Отмена акта"): completed
// не подсвечиваем (ожидаемый итог), остальные статусы, особенно cancelled,
// должны быть видны прямо на заявке, не только на карточке акта.
function actStatusLabel(status) {
  return {
    pending_foreman:          'Ждёт бригадира',
    approved:                 'Утверждён',
    processing:               'В обработке',
    pending_subscriber_dept:  'К архивации',
    cancelled:                'Отменён',
  }[status] || status
}

function actStatusClass(status) {
  return {
    pending_foreman:         'bg-amber-100 text-amber-700',
    approved:                'bg-indigo-100 text-indigo-700',
    processing:              'bg-indigo-100 text-indigo-700',
    pending_subscriber_dept: 'bg-indigo-100 text-indigo-700',
    cancelled:                'bg-red-100 text-red-700',
  }[status] || 'bg-gray-100 text-gray-600'
}

const mapAddress = computed(() => {
  const a = props.ticket?.address
  if (!a) return null
  return [a.city, a.street, a.building ? 'дом ' + a.building : null].filter(Boolean).join(', ')
})

const mapUrl = computed(() =>
  mapAddress.value ? 'https://yandex.ru/maps/?text=' + encodeURIComponent(mapAddress.value) : null
)

const ymapEl = ref(null)
let ymapInstance = null

onMounted(() => {
  if (mapAddress.value) initYandexMap()
})

onUnmounted(() => {
  if (ymapInstance) { ymapInstance.destroy(); ymapInstance = null }
})

function loadYmapsScript() {
  if (window.ymaps) return Promise.resolve(window.ymaps)
  return new Promise((resolve, reject) => {
    const s = document.createElement('script')
    s.src = 'https://api-maps.yandex.ru/2.1/?apikey=1bda077f-7f7e-45a9-9a3c-75bf6a3ded73&lang=ru_RU'
    s.onload = () => window.ymaps.ready(() => resolve(window.ymaps))
    s.onerror = reject
    document.head.appendChild(s)
  })
}

async function initYandexMap() {
  if (!ymapEl.value || !mapAddress.value) return
  const ym = await loadYmapsScript()
  if (!ymapEl.value) return
  const addr = props.ticket?.address
  let lat = addr?.lat ? parseFloat(addr.lat) : null
  let lng = addr?.lng ? parseFloat(addr.lng) : null
  if (!lat || !lng) {
    const result = await ym.geocode(mapAddress.value, { results: 1, boundedBy: [[47.0, 36.5], [49.0, 39.5]], strictBounds: true })
    const first = result.geoObjects.get(0)
    if (first) {
      const coords = first.geometry.getCoordinates()
      lat = coords[0]; lng = coords[1]
      if (!ymapEl.value) return
      if (addr?.id) saveGeocode(addr.id, lat, lng)
    }
  }
  if (!lat || !lng) return
  if (ymapInstance) { ymapInstance.destroy() }
  ymapInstance = new ym.Map(ymapEl.value, {
    center: [lat, lng],
    zoom: 16,
    controls: ['zoomControl'],
  })
  ymapInstance.geoObjects.add(new ym.Placemark([lat, lng], {}, { preset: 'islands#redDotIcon' }))
}

async function saveGeocode(addressId, lat, lng) {
  try {
    await axios.patch(`/addresses/${addressId}/geocode`, { lat, lng })
  } catch (e) { console.warn('geocode save:', e) }
}


const props = defineProps({
  ticket: Object, addressHistory: Array, statuses: Array, brigades: Array,
  recentCalls: { type: Array, default: () => [] },
  canAccessRecordings: Boolean,
  blockedLabels: { type: Object, default: () => ({}) },
  materialsCatalog: { type: Array, default: () => [] },
  promotions: { type: Array, default: () => [] },
  canTransferToPon: Boolean, ponSwitch: Object,
  canEdit: Boolean, canAssign: Boolean, canClose: Boolean, canCancel: Boolean, canComment: Boolean, canDelete: Boolean,
  canStart: Boolean, canPause: Boolean, canPostpone: Boolean,
  ticketTypes: { type: Array, default: () => [] },
  settings: { type: Object, default: () => ({ work_hours_start: '09:00', work_hours_end: '17:00', schedule_step_minutes: 30, work_days: '1,2,3,4,5' }) },
})

// ── Обучение при первом открытии карточки заявки ──
const tour = useTour()
const ticketTourSteps = [
  { selector: '[data-tour="tour-ticket-header"]', title: 'Карточка заявки', text: 'Адрес, статус, номер и время выезда — всё видно сразу, без прокрутки.' },
  { selector: '[data-tour="tour-ticket-description"]', title: 'Описание', text: 'Что нужно сделать — со слов диспетчера или абонента.' },
  { selector: '[data-tour="tour-ticket-actions"]', title: 'Действия', text: 'Кнопки меняются по статусу заявки: взять в работу, закрыть, перенести, при необходимости — удалить.' },
  { selector: '[data-tour="tour-ticket-comments"]', title: 'Комментарии', text: 'Переписка по заявке. Комментарий с пометкой «Внутренний» не увидят в других приложениях у абонента.' },
  { selector: '[data-tour="tour-ticket-history-address"]', title: 'Предыдущие заявки', text: 'Если по этому адресу уже что-то было — увидишь здесь, вместе с актами и итогами.' },
  { selector: '[data-tour="tour-ticket-history-log"]', title: 'История', text: 'Полная история изменений заявки — кто и когда что поменял.' },
]
tour.register('ticket', ticketTourSteps)

const page = usePage()
onMounted(() => {
  if (!hasSeenTour(page.props.auth?.user, 'ticket')) {
    setTimeout(() => tour.start('ticket', ticketTourSteps), 400)
  }
})

// State
const showCloseModal    = ref(false)
const showCancelModal   = ref(false)
const showPostponeModal = ref(false)
const showTypeModal     = ref(false)
const cancelComment     = ref('')
const closeActType      = ref('')
const closeComment      = ref('')
const closeFiles        = ref([])
const useMaterials      = ref(false)
const materialItems     = ref([{ material_id: '', quantity: 1 }])
const closePromotionId  = ref(null)
const postponeDateTime  = ref('')
const postponeComment   = ref('')
const WEEKDAY_RU = ['Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье']
const scheduledDayOff = computed(() => {
  const src = postponeDateTime.value
  const datePart = src ? String(src).split('T')[0] : null
  if (!datePart) return null
  const d = new Date(datePart + 'T00:00:00')
  if (isNaN(d)) return null
  const iso = d.getDay() === 0 ? 7 : d.getDay()
  const workDays = String(props.settings?.work_days ?? '1,2,3,4,5').split(',').map(s => parseInt(s, 10)).filter(Boolean)
  return workDays.includes(iso) ? null : WEEKDAY_RU[iso - 1]
})

const commentBody       = ref('')
const commentInternal   = ref(false)
const commentFiles      = ref([])

const assignForm = useForm({
  brigade_id: props.ticket.brigade_id ?? '',
})

const typeForm = useForm({
  type_id: props.ticket.type_id,
})
function submitType() {
  typeForm.post(route('tickets.update-type', props.ticket.id), {
    onSuccess: () => { showTypeModal.value = false },
  })
}

// Computed
const priorityMap = {
  low:    ['#94a3b8', 'Низкий'],
  normal: ['#3b82f6', 'Обычный'],
  high:   ['#f59e0b', 'Высокий'],
  urgent: ['#ef4444', 'Срочный'],
}
const priorityColor = computed(() => priorityMap[props.ticket.priority]?.[0] ?? '#94a3b8')
const priorityLabel = computed(() => priorityMap[props.ticket.priority]?.[1] ?? props.ticket.priority)

const closeMaterialsTotal = computed(() =>
  materialItems.value.reduce((sum, i) => {
    const m = props.materialsCatalog.find(mc => mc.id === i.material_id)
    return m && i.quantity > 0 ? sum + m.price * i.quantity : sum
  }, 0)
)
const selectedPromotion = computed(() =>
  (props.promotions ?? []).find(p => p.id === closePromotionId.value) ?? null
)

// Год показываем только если он отличается от текущего -- иначе даты в
// пределах одного года визуально загромождены, а старые записи (прошлые
// годы) без года легко спутать по числу/месяцу с недавними.
function yearSuffix(d) { return dayjs(d).year() === dayjs().year() ? '' : ' YYYY' }
function formatDate(d)     { return d ? dayjs(d).format(`DD MMM${yearSuffix(d)}, HH:mm`) : '—' }
function formatDateTime(d) { return d ? dayjs(d).format(`DD MMM${yearSuffix(d)} HH:mm`) : '—' }
function formatTime(d)     { return d ? dayjs(d).format('HH:mm') : '—' }
function formatDay(d)      { return d ? dayjs(d).format(`DD MMM${yearSuffix(d)}`) : '—' }

// Статус абонента -- это lanbilling_blocked НА МОМЕНТ звонка (снимок из
// calls, не текущее состояние в биллинге), 0 -- активен, любой другой код --
// та или иная блокировка (см. IvrLog::$blockedLabels на бэкенде).
function callStatusLabel(code) {
  if (code === null || code === undefined) return 'Неизвестно'
  return props.blockedLabels?.[code] ?? `Код ${code}`
}
function callStatusColor(code) {
  if (code === null || code === undefined) return '#94a3b8'
  return code === 0 ? '#16a34a' : '#dc2626'
}

function actionLabel(h) {
  if (h.action === 'created')        return 'Заявка создана'
  if (h.action === 'deleted')        return 'Заявка удалена'
  if (h.action === 'assigned')       return `Бригада: ${h.old_value ?? '—'} → ${h.new_value ?? '—'}`
  if (h.action === 'status_changed') return `Статус: ${h.old_value ?? '—'} → ${h.new_value ?? '—'}`
  if (h.action === 'field_changed')  return `${h.field ?? 'Поле'}: ${h.old_value ?? '—'} → ${h.new_value ?? '—'}`
  if (h.action === 'postponed')      return `Перенесена: ${h.new_value ?? ''}`
  if (h.action === 'closed')         return 'Заявка закрыта'
  if (h.action === 'cancelled')      return 'Заявка отменена' + (h.new_value ? `: ${h.new_value}` : '')
  if (h.action === 'reopened')       return 'Заявка переоткрыта'
  // Статусы на русском из старой системы
  const statusMap = {
    'new': 'Новая', 'in_progress': 'В работе', 'paused': 'Пауза',
    'closed': 'Закрыта', 'cancelled': 'Отменена', 'postponed': 'Перенесена',
  }
  return statusMap[h.action] ?? h.new_value ?? h.action
}

// Actions
const transferForm = useForm({})
function transferToPon() {
  if (confirm('Закрыть ремонтную заявку и открыть переключение на PON?')) {
    transferForm.post(route('tickets.transfer-to-pon', props.ticket.id))
  }
}

function doAction(action) {
  router.post(route(`tickets.${action}`, props.ticket.id))
}

function submitAssign() {
  assignForm.post(route('tickets.assign', props.ticket.id))
}

function submitComment() {
  const data = new FormData()
  data.append('body', commentBody.value)
  data.append('is_internal', commentInternal.value ? '1' : '0')
  commentFiles.value.forEach(f => data.append('attachments[]', f))
  router.post(route('tickets.comment', props.ticket.id), data, {
    onSuccess: () => { commentBody.value = ''; commentFiles.value = []; commentInternal.value = false }
  })
}

const closeForm = useForm({
  comment: '',
  act_type: '',
  materials: '',
  promotion_id: null,
  attachments: [],
})

function submitClose() {
  closeForm.comment = closeComment.value
  closeForm.attachments = closeFiles.value
  closeForm.act_type = ''
  closeForm.materials = ''
  closeForm.promotion_id = null
  if (useMaterials.value) {
    closeForm.act_type = closeActType.value
    const validItems = materialItems.value.filter(i => i.material_id && i.quantity > 0)
    if (validItems.length) {
      closeForm.materials = JSON.stringify(validItems)
      closeForm.promotion_id = closeActType.value === 'regular' ? closePromotionId.value : null
    }
  }
  closeForm.post(route('tickets.close', props.ticket.id), {
    onSuccess: () => {
      showCloseModal.value = false
      closeFiles.value = []
      closeComment.value = ''
      closeActType.value = ''
      useMaterials.value = false
      materialItems.value = [{ material_id: '', quantity: 1 }]
      closePromotionId.value = null
      closeForm.reset()
    }
  })
}

const cancelForm = useForm({ comment: '' })

function submitCancel() {
  cancelForm.comment = cancelComment.value
  cancelForm.post(route('tickets.cancel', props.ticket.id), {
    onSuccess: () => {
      showCancelModal.value = false
      cancelComment.value = ''
      cancelForm.reset()
    }
  })
}

function submitPostpone() {
  router.post(route('tickets.postpone', props.ticket.id), {
    scheduled_at: postponeDateTime.value,
    comment: postponeComment.value,
  }, {
    onSuccess: () => {
      showPostponeModal.value = false
      postponeDateTime.value = ''
      postponeComment.value = ''
    }
  })
}

// Inline helper component


function confirmDelete() {
  if (confirm(`Удалить заявку ${props.ticket.number}? Это действие необратимо.`)) {
    router.delete(route('tickets.destroy', props.ticket.id))
  }
}
</script>
