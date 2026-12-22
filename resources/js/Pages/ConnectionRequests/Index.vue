<template>
  <Head title="Подключения" />
  <AppLayout title="Подключения" help-tab="dispatcher" help-section="connections" tour-key="connections">
    <!-- На мобильном эта секция НЕ занимает фиксированную высоту экрана со своим
         внутренним скроллом -- блок фильтров сам по себе высокий (поля идут
         вертикально друг под другом), и список внутри оставшейся узкой полосы
         скроллился отдельно от страницы ("скролл в скролле"), из-за чего
         было видно 1 запись за раз. От md и шире сохранена прежняя раскладка
         (фикс. высота + собственный скролл таблицы), на мобильном -- просто
         обычный поток документа, скроллит вся страница целиком (<main> в
         AppLayout и так уже overflow-y-auto). -->
    <div class="flex flex-col md:h-full md:min-h-0">

    <!-- Вкладки территорий + Фильтры -->
    <!-- overflow-hidden здесь раньше обрезал выпадающий список "Статус" ниже --
         он абсолютно спозиционирован и выходит за нижнюю границу карточки.
         Клип убран с самой карточки, верхние скруглённые углы вкладок теперь
         держит rounded-t-xl на самой полоске вкладок (см. ниже). -->
    <div class="bg-white rounded-xl border border-gray-200 mb-2 shrink-0">

      <!-- Вкладки -- мельче шрифт/паддинги, чтобы длинные названия территорий
           (напр. "Ждановка_Домолинк") помещались в одну строку без переноса. -->
      <div data-tour="tour-conn-tabs" class="bg-gray-50 rounded-t-xl border-b border-gray-200 flex items-end gap-0.5 px-2 pt-1 flex-wrap">
        <button @click="selectTerritory(null)"
                :class="['px-2 py-1 text-xs font-medium flex items-center gap-1 rounded-t-lg transition-colors relative',
                         selectedTerritory === null
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          Все
          <span v-if="totalPending > 0"
                class="inline-flex items-center justify-center min-w-[16px] h-[16px] px-1 rounded-full text-[10px] font-bold bg-orange-500 text-white leading-none">
            {{ totalPending }}
          </span>
          <span v-if="totalOverdue > 0"
                class="inline-flex items-center justify-center min-w-[16px] h-[16px] px-1 rounded-full text-[10px] font-bold bg-red-500 text-white leading-none">
            {{ totalOverdue }}
          </span>
          <span v-if="newFromWebsite > 0" title="Новые заявки с сайта -- нужно проставить территорию"
                class="inline-flex items-center justify-center min-w-[16px] h-[16px] px-1 rounded-full text-[10px] font-bold bg-blue-500 text-white leading-none">
            🌐{{ newFromWebsite }}
          </span>
        </button>
        <button v-for="t in territories" :key="t.id"
                @click="selectTerritory(t.id)"
                :class="['px-2 py-1 text-xs font-medium flex items-center gap-1 rounded-t-lg transition-colors relative',
                         selectedTerritory === t.id
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          {{ t.name }}
          <span v-if="pendingByTerritory[t.id]"
                class="inline-flex items-center justify-center min-w-[16px] h-[16px] px-1 rounded-full text-[10px] font-bold bg-orange-500 text-white leading-none">
            {{ pendingByTerritory[t.id] }}
          </span>
          <span v-if="overdueByTerritory[t.id]"
                class="inline-flex items-center justify-center min-w-[16px] h-[16px] px-1 rounded-full text-[10px] font-bold bg-red-500 text-white leading-none">
            {{ overdueByTerritory[t.id] }}
          </span>
        </button>
      </div>

      <!-- Фильтр из отчёта "Выполнено работ" (бригада / период закрытия) -->
      <div v-if="f.brigade || f.closed_from || f.closed_to" class="px-3 pt-2 flex flex-wrap gap-1.5">
        <span class="inline-flex items-center gap-1 bg-blue-100 border border-blue-200 text-blue-700 text-xs px-2 py-0.5 rounded-full">
          Из отчёта:
          <template v-if="f.brigade === 'none'">без бригады · </template>
          <template v-else-if="f.brigade">{{ brigades.find(b => String(b.id) === String(f.brigade))?.name || 'бригада' }} · </template>
          <template v-if="f.closed_from || f.closed_to">закрыто {{ fmtFilterDate(f.closed_from) }}{{ f.closed_to && f.closed_to !== f.closed_from ? ' — ' + fmtFilterDate(f.closed_to) : '' }}</template>
          <button @click="clearReportFilter" class="hover:text-blue-900">✕</button>
        </span>
      </div>

      <!-- Участок + поиск + статус/вид + кнопки. Лейблы Статус/Вид убраны --
           слово "Все" у значения по умолчанию само несёт смысл поля
           ("Статус: Все" / "Вид: Все"), у остальных опций лейбл не нужен,
           они самоописательны. Чекбокс "Показать удалённые" убран из
           интерфейса по просьбе пользователя. -->
      <div class="px-3 py-2 flex flex-wrap items-center gap-x-2.5 gap-y-1.5">
        <div class="flex gap-1.5 flex-wrap">
          <button @click="selectServiceType(null)"
                  :class="['px-2.5 py-1 rounded-full text-xs font-medium border transition-colors',
                           !f.service_type ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-200 text-gray-600 hover:bg-gray-50']">
            Все
          </button>
          <button v-for="st in serviceTypes" :key="st.id" @click="selectServiceType(st.id)"
                  :class="['px-2.5 py-1 rounded-full text-xs font-medium border transition-colors',
                           f.service_type === st.id ? 'bg-blue-600 border-blue-600 text-white' : 'border-gray-200 text-gray-600 hover:bg-gray-50']">
            {{ serviceIcon(st.name) }} {{ st.name }}
          </button>
        </div>

        <input v-model="f.search" @keydown.enter="apply" class="field-input flex-1 min-w-40 sm:max-w-xs" placeholder="Имя, телефон, адрес..." />

        <!-- Статус -- множественный выбор чекбоксами, различает оба подвида
             "ожидает" -- раньше select был одиночного выбора и не отличал
             "ожидает техвозможность" от "ожидает прозвон". "Переключение на
             PON" сюда НЕ включён сознательно (2026-10-14) -- это отдельное
             поле kind, а не статус, тут оно только путало: бейдж ПЕРЕКЛ в
             таблице показывается у любой заявки на переключение независимо
             от статуса, а не только когда галочка отмечена. Фильтр по виду --
             select "Вид" рядом. -->
        <div class="relative">
          <button type="button" @click="statusMenuOpen = !statusMenuOpen"
                  class="field-input w-auto flex items-center gap-1.5 cursor-pointer">
            {{ statusFilterLabel }}
            <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
            </svg>
          </button>
          <div v-if="statusMenuOpen" class="fixed inset-0 z-10" @click="statusMenuOpen = false"></div>
          <div v-if="statusMenuOpen" class="absolute left-0 top-full mt-1 z-20 bg-white border border-gray-200 rounded-lg shadow-lg py-1 w-52">
            <label v-for="opt in STATUS_OPTIONS" :key="opt.key" :title="opt.hint"
                   class="flex items-center gap-2 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 cursor-pointer select-none">
              <input type="checkbox" :value="opt.key" v-model="f.statuses" class="rounded border-gray-300" />
              {{ opt.label }}
              <span v-if="opt.hint" class="text-gray-300">ⓘ</span>
            </label>
            <div class="border-t border-gray-100 mt-1 pt-1 px-3 flex items-center justify-between">
              <button @click="f.statuses = []" class="text-xs text-gray-400 hover:text-gray-600">Сбросить</button>
              <button @click="statusMenuOpen = false; apply()" class="text-xs text-blue-600 hover:text-blue-800 font-medium">Готово</button>
            </div>
          </div>
        </div>
        <select v-model="f.kind" @change="apply" class="field-input w-auto">
          <option value="">Вид: Все</option>
          <option value="connection">Подключение</option>
          <option value="switch">Переключение на PON</option>
        </select>
        <select v-model="f.creator_department" @change="apply" class="field-input w-auto">
          <option value="">Отдел: Все</option>
          <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
        </select>
        <div class="flex gap-2 shrink-0">
          <button @click="apply" class="btn-primary text-sm">Найти</button>
          <button @click="reset" class="btn-outline text-sm">Сброс</button>
        </div>

        <!-- Всего/+Новая заявка -- были отдельной строкой над таблицей (чистый
             вайтспейс, когда подсказка по наведению пуста), перенесены сюда. -->
        <span class="text-sm text-gray-500 whitespace-nowrap ml-auto">Всего: {{ requests.total }}</span>
        <Link v-if="canViewReports" :href="route('reports.index', { tab: 'connections' })"
              class="px-2.5 py-1.5 rounded-lg text-sm font-medium border border-blue-300 bg-blue-50 text-blue-700 hover:bg-blue-100 hover:border-blue-400 transition-colors shrink-0">
          Отчёт →
        </Link>
        <button @click="openCreate" data-tour="tour-conn-create"
                class="px-2.5 py-1.5 rounded-lg text-sm font-medium bg-green-600 hover:bg-green-700 text-white transition-colors shrink-0">
          + Новая заявка
        </button>
      </div>
    </div>

    <!-- Таблица -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden flex flex-col md:flex-1 md:min-h-0">
      <!-- Подсказка по строке под курсором -- тонкая строка прямо над таблицей.
           Рендерится ВСЕГДА (фиксированная высота h-7), вне наведения показывает
           плейсхолдер -- иначе при фильтрации в один результат таблица "прыгает"
           из-за появляющейся/пропадающей строки, и по нему тяжело попасть курсором. -->
      <div class="px-3 h-7 border-b border-gray-100 flex items-center gap-2 text-xs overflow-hidden whitespace-nowrap shrink-0">
        <template v-if="hoverInfo">
          <span v-if="hoverInfo.type" class="px-1.5 py-0.5 rounded font-medium shrink-0"
                :style="{ backgroundColor: (hoverInfo.type.color || '#6b7280') + '33', color: hoverInfo.type.color || '#374151' }">{{ hoverInfo.type.name }}</span>
          <span class="font-semibold text-gray-800 shrink-0">{{ hoverInfo.address }}</span>
          <span v-if="hoverInfo.subscriberName" class="text-gray-500 shrink-0">👤 {{ hoverInfo.subscriberName }}</span>
          <span v-if="hoverInfo.phone" class="text-gray-500 shrink-0">📞 {{ hoverInfo.phone }}</span>
          <span v-if="hoverInfo.description" class="text-gray-600 truncate">{{ hoverInfo.description }}</span>
          <span v-if="hoverInfo.lastComment" class="text-amber-600 truncate">💬 {{ hoverInfo.lastComment }}</span>
        </template>
        <span v-else class="text-gray-300">Наведите курсор на заявку для подробностей</span>
      </div>
      <!-- Десктопная таблица -- ровно исходная вёрстка (10 колонок, без table-fixed,
           без ограничений ширины), видна только от sm и выше. Мобильный список
           карточками ниже -- отдельный блок с тем же источником данных, таблицу под
           мобильный не подстраивал (прошлая попытка это сделать задела и десктоп). -->
      <div @scroll="hidePreview" data-tour="tour-conn-table" class="hidden sm:block overflow-auto flex-1 min-h-0">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-xs text-gray-500 uppercase sticky top-0 z-10 shadow-[0_1px_0_0_#e5e7eb]">
            <tr>
              <th class="px-2 py-1 text-center w-7"></th>
              <th class="px-1 py-1 text-center w-6"></th>
              <th class="px-2 py-1 text-left">Дата</th>
              <th class="w-12 px-1 py-1 text-center" title="Комментарии">
                <span class="sr-only">Комментарии</span>
                <span class="flex justify-center"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 18H5a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3h14a3 3 0 0 1 3 3v9a3 3 0 0 1-3 3h-7l-5 4zM7 8h10M7 13h6"/>
                  </svg></span>
              </th>
              <th class="px-2 py-1 text-left">Телефон</th>
              <th class="px-2 py-1 text-left">Адрес</th>
              <th class="px-2 py-1 text-left">Описание</th>
              <th class="px-2 py-1 text-left" data-tour="tour-conn-status-col">Статус</th>
              <th class="px-2 py-1 text-left">Дата подкл.</th>
              <th class="px-2 py-1 text-left" data-tour="tour-conn-act-col">Примечания / Акт</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100 text-xs">
            <tr v-for="(r, i) in requests.data" :key="r.id" class="hover:bg-gray-50"
                :class="{ '!border-t-2 !border-t-slate-400': i > 0 && sortGroup(r) !== sortGroup(requests.data[i - 1]),
                          'opacity-50': r.deleted_at, 'opacity-60': r.status === 'closed' && !r.deleted_at, 'bg-gray-100 text-gray-400': r.status === 'cancelled' && !r.deleted_at,
                          'ring-2 ring-inset ring-red-400': isOverdue(r),
                          'ring-2 ring-inset ring-blue-400': !r.territory_id && r.status === 'pending' && !r.deleted_at }"
                @mouseenter="hoverInfo = connectionTooltipData(r)"
                @mouseleave="hoverInfo = null">
              <td class="px-1.5 py-px text-center whitespace-nowrap">
                <button v-if="r.status === 'pending' || r.status === 'scheduled'"
                        @click="openEdit(r)" title="Редактировать"
                        class="text-gray-400 hover:text-blue-600 transition-colors">
                  <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                  </svg>
                </button>
              </td>
              <td class="px-1 py-px text-center text-sm leading-none" :title="r.service_type?.name">{{ serviceIcon(r.service_type?.name) }}</td>
              <td class="px-2 py-px whitespace-nowrap text-gray-500">{{ fmtDate(r.created_at) }}</td>
              <td class="px-1 py-px text-center">
                <button type="button" class="inline-flex items-center gap-1 rounded px-1 align-middle tabular-nums hover:bg-blue-50 focus-visible:ring-2"
                        :class="rowComments[r.id].length ? 'font-semibold text-blue-600' : 'text-gray-400'"
                        :aria-label="'Комментарии: ' + rowComments[r.id].length"
                        :aria-describedby="preview?.id === r.id ? 'connection-comments' : undefined"
                        @mouseenter="showPreview($event, r)" @mouseleave="deferHide"
                        @focus="showPreview($event, r)" @blur="hidePreview" @keydown.esc="hidePreview"
                        @click="openDetail(r)">
                  <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 18H5a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3h14a3 3 0 0 1 3 3v9a3 3 0 0 1-3 3h-7l-5 4zM7 8h10M7 13h6"/>
                  </svg>
                  {{ rowComments[r.id].length }}
                </button>
              </td>
              <td class="px-2 py-px font-mono whitespace-nowrap max-w-24">{{ r.phone }}</td>
              <td class="px-2 py-px text-blue-600 hover:underline cursor-pointer truncate max-w-36"
                  @click="openDetail(r)">
                <span v-if="r.source === 'website'" title="Заявка с сайта">🌐</span>
                {{ r.address_string }}
              </td>
              <td class="px-2 py-px text-gray-500 max-w-md">
                <div class="flex items-center gap-2 whitespace-nowrap">
                  <span v-if="r.description || !rowComments[r.id].length" class="truncate" :title="r.description">{{ r.description || '—' }}</span>
                  <span v-if="rowComments[r.id].length" class="truncate text-amber-600"
                        :class="{ 'max-w-[50%] shrink-0': r.description }"
                        :title="rowComments[r.id][0].notes">💬 {{ rowComments[r.id].map(entry => entry.notes).join(' · ') }}</span>
                </div>
              </td>
              <td class="px-2 py-px">
                <div class="flex items-center gap-1.5">
                  <span class="w-4 shrink-0 text-center">
                    <span v-if="r.feasibility === 'possible'" class="text-green-600" title="Монтажник: возможно">✅</span>
                    <span v-else-if="r.feasibility === 'impossible'" class="text-red-600"
                          :title="'Монтажник: невозможно' + (r.feasibility_comment ? ' — ' + r.feasibility_comment : '')">❌</span>
                  </span>
                  <span v-if="r.kind === 'switch'" class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 text-[10px] font-semibold whitespace-nowrap" title="Переключение на PON">ПЕРЕКЛ</span>
                  <span :class="statusClass(r.status, r.feasibility)" :title="r.status === 'scheduled' && r.number ? '№ ' + r.number : statusHint(r.status, r.feasibility)"
                        class="px-2 py-0.5 rounded-full text-xs font-medium whitespace-nowrap">
                    {{ statusLabel(r.status, r.feasibility) }}
                  </span>
                  <span v-if="r.deleted_at" class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-600">
                    Удалена
                  </span>
                  <span v-if="r.needs_callback"
                        class="animate-bounce text-amber-500"
                        title="Требуется прозвон">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
                      <path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/>
                    </svg>
                  </span>
                </div>
              </td>
              <td class="px-2 py-px whitespace-nowrap" :class="isOverdue(r) ? 'text-red-600 font-semibold' : 'text-gray-600'">{{ r.scheduled_at ? fmtDateTime(r.scheduled_at) : '—' }}</td>
              <td class="px-2 py-px text-gray-600 max-w-36 truncate" :title="r.notes">
                <button v-if="r.act"
                        @click="router.get(route('acts.show', r.act.id))"
                        class="mr-1 text-blue-600 hover:underline font-medium text-xs">[{{ r.act.number }}]</button>
                <span v-else-if="r.number" class="mr-1 text-gray-500 font-medium text-xs" title="Номер заявки (акт будет под этим же номером)">[{{ r.number }}]</span>
                {{ r.notes || '—' }}
              </td>
            </tr>
            <tr v-if="!requests.data.length">
              <td colspan="10" class="px-4 py-8 text-center text-gray-400">Нет записей</td>
            </tr>
          </tbody>
        </table>
        <Teleport to="body">
          <div v-if="preview && rowComments[preview.id]" :key="preview.id" id="connection-comments" role="tooltip"
               class="fixed z-[100] w-80 overflow-y-auto rounded-xl border border-gray-200 bg-white px-3 text-sm text-gray-800 shadow-lg"
               :style="preview.style" @mouseenter="cancelHide" @mouseleave="deferHide">
            <div v-for="entry in rowComments[preview.id]" :key="entry.id" class="border-b border-gray-100 py-2 last:border-0">
              <div class="flex flex-wrap justify-between gap-x-2 text-xs">
                <strong>{{ entry.user?.name || '—' }}</strong>
                <time class="text-gray-500">{{ fmtDateTime(entry.created_at) }}</time>
              </div>
              <p class="mt-1 whitespace-pre-wrap break-words">{{ entry.notes }}</p>
            </div>
          </div>
        </Teleport>
      </div>

      <!-- Мобильный список карточками (виден только < sm, таблица выше скрыта). -->
      <div class="sm:hidden divide-y divide-gray-100">
        <div v-for="r in requests.data" :key="'m-' + r.id"
             class="p-3 active:bg-gray-50"
             :class="{ 'opacity-50': r.deleted_at, 'opacity-60': r.status === 'closed' && !r.deleted_at, 'bg-gray-100': r.status === 'cancelled' && !r.deleted_at,
                       'ring-2 ring-inset ring-red-400': isOverdue(r),
                       'ring-2 ring-inset ring-blue-400': !r.territory_id && r.status === 'pending' && !r.deleted_at }">
          <div class="flex items-start justify-between gap-2">
            <p class="font-medium text-blue-600 text-sm leading-snug min-w-0 flex-1" @click="openDetail(r)">
              <span v-if="r.source === 'website'" title="Заявка с сайта">🌐</span>
              {{ r.address_string }}
            </p>
            <button v-if="r.status === 'pending' || r.status === 'scheduled'"
                    @click="openEdit(r)" title="Редактировать"
                    class="text-gray-400 shrink-0 p-1 -m-1">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
              </svg>
            </button>
          </div>
          <p class="text-gray-700 text-xs mt-0.5" @click="openDetail(r)">
            <span class="font-medium">{{ r.name }}</span>
            <span v-if="r.phone" class="font-mono text-gray-500 ml-1.5">{{ r.phone }}</span>
          </p>
          <p v-if="r.description" class="text-gray-500 text-xs mt-0.5" @click="openDetail(r)">{{ r.description }}</p>

          <div class="flex items-center gap-1.5 flex-wrap mt-1.5">
            <span v-if="r.feasibility === 'possible'" class="text-green-600" title="Монтажник: возможно">✅</span>
            <span v-else-if="r.feasibility === 'impossible'" class="text-red-600"
                  :title="'Монтажник: невозможно' + (r.feasibility_comment ? ' — ' + r.feasibility_comment : '')">❌</span>
            <span v-if="r.kind === 'switch'" class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 text-[10px] font-semibold" title="Переключение на PON">ПЕРЕКЛ</span>
            <span :class="statusClass(r.status, r.feasibility)" :title="statusHint(r.status, r.feasibility)"
                  class="px-2 py-0.5 rounded-full text-xs font-medium">
              {{ statusLabel(r.status, r.feasibility) }}
            </span>
            <span v-if="r.deleted_at" class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-200 text-gray-600">Удалена</span>
            <span v-if="r.needs_callback" class="animate-bounce text-amber-500" title="Требуется прозвон">
              <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
                <path d="M6.62 10.79c1.44 2.83 3.76 5.14 6.59 6.59l2.2-2.2c.27-.27.67-.36 1.02-.24 1.12.37 2.33.57 3.57.57.55 0 1 .45 1 1V20c0 .55-.45 1-1 1-9.39 0-17-7.61-17-17 0-.55.45-1 1-1h3.5c.55 0 1 .45 1 1 0 1.25.2 2.45.57 3.57.11.35.03.74-.25 1.02l-2.2 2.2z"/>
              </svg>
            </span>
          </div>

          <div class="flex items-center justify-between gap-2 mt-1.5 text-xs text-gray-500">
            <span class="flex items-center gap-1">
              <span :title="r.service_type?.name">{{ serviceIcon(r.service_type?.name) }}</span>
              {{ fmtDate(r.created_at) }}
            </span>
            <span v-if="r.scheduled_at" :class="isOverdue(r) ? 'text-red-600 font-semibold' : ''">
              📅 {{ fmtDateTime(r.scheduled_at) }}
            </span>
          </div>
          <p v-if="r.notes || r.act || r.number" class="text-xs text-gray-500 mt-1">
            <button v-if="r.act" @click.stop="router.get(route('acts.show', r.act.id))"
                    class="mr-1 text-blue-600 hover:underline font-medium">[{{ r.act.number }}]</button>
            <span v-else-if="r.number" class="mr-1 text-gray-500 font-medium">[{{ r.number }}]</span>
            {{ r.notes }}
          </p>
        </div>
        <div v-if="!requests.data.length" class="px-4 py-8 text-center text-gray-400 text-sm">Нет записей</div>
      </div>

      <!-- Пагинация -->
      <div v-if="requests.last_page > 1"
           class="px-4 py-2.5 border-t border-gray-100 flex items-center gap-2 shrink-0">
        <button v-for="link in requests.links" :key="link.label"
                :disabled="!link.url || link.active"
                @click="link.url && router.get(link.url, {}, { preserveState: true })"
                v-html="link.label"
                :class="['px-3 py-0.5 rounded-lg text-sm transition-colors',
                         link.active ? 'bg-blue-600 text-white' : 'hover:bg-gray-100 text-gray-600 disabled:opacity-40 disabled:cursor-default']" />
      </div>
    </div>

    </div>

    <!-- Модал: Создать заявку -->
    <div v-if="modals.create" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-md mx-4 p-4">
        <h3 class="text-sm font-semibold mb-3">Новая заявка на подключение</h3>
        <div class="space-y-2">
          <div class="field-row">
            <label class="field-label">Имя <span class="text-red-400">*</span></label>
            <input v-model="createForm.name" class="field-input" placeholder="Иванов Иван" />
          </div>
          <div class="field-row">
            <label class="field-label">Телефон <span class="text-red-400">*</span></label>
            <input v-model="createForm.phone" class="field-input" placeholder="+7..." />
          </div>
          <div class="field-row">
            <label class="field-label">Адрес <span class="text-red-400">*</span></label>
            <input v-model="createForm.address_string" class="field-input" placeholder="ул. Ленина, 5, кв. 10" />
          </div>
          <div class="field-row">
            <label class="field-label">Территория <span class="text-red-400">*</span></label>
            <select v-model="createForm.territory_id" class="field-input">
              <option :value="null">— выберите территорию —</option>
              <option v-for="t in territories" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
          </div>
          <div class="field-row">
            <label class="field-label">Бригада <span class="text-red-400">*</span></label>
            <select v-model="createForm.brigade_id" class="field-input">
              <option :value="null">— выберите бригаду —</option>
              <option v-for="b in createAvailableBrigades" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
          </div>
          <div class="field-row">
            <label class="field-label">Участок <span class="text-red-400">*</span></label>
            <select v-model="createForm.service_type_id" class="field-input">
              <option :value="null">— выберите участок —</option>
              <option v-for="st in serviceTypes" :key="st.id" :value="st.id">{{ st.name }}</option>
            </select>
          </div>
          <div class="field-row">
            <label class="field-label">Вид <span class="text-red-400">*</span></label>
            <select v-model="createForm.kind" class="field-input">
              <option value="connection">Подключение</option>
              <option value="switch">Переключение на PON</option>
            </select>
          </div>
          <div class="field-row">
            <label class="field-label">Откуда узнали <span class="text-red-400">*</span></label>
            <div class="flex items-center gap-1 sm:flex-1">
              <select v-model="createForm.referral_source" class="field-input flex-1">
                <option :value="null">— выберите вариант —</option>
                <option v-for="opt in activeReferralSources" :key="opt.key" :value="opt.key">{{ opt.label }}</option>
              </select>
              <button type="button" @click="openReferralSourcesModal" title="Настроить варианты"
                      class="shrink-0 p-1.5 text-gray-400 hover:text-blue-600 hover:bg-gray-100 rounded-lg transition-colors">⚙️</button>
            </div>
          </div>
          <div>
            <label class="field-label">Описание</label>
            <textarea v-model="createForm.description" class="field-input resize-y min-h-[6rem] leading-relaxed" rows="4"
                      placeholder="Желаемый тариф, заметки..."></textarea>
          </div>
        </div>
        <div v-if="createErrors" class="mt-2 text-xs text-red-600">{{ createErrors }}</div>
        <div class="mt-4 flex justify-end gap-2">
          <button @click="modals.create = false" class="btn-outline text-sm">Отмена</button>
          <button @click="submitCreate" :disabled="submitting" class="btn-primary text-sm">Создать</button>
        </div>
      </div>
    </div>

    <!-- Модал: Редактировать -->
    <div v-if="modals.edit" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-md mx-4 p-4">
        <h3 class="text-sm font-semibold mb-3">Редактировать заявку</h3>
        <div class="space-y-2">
          <div class="field-row">
            <label class="field-label">Имя <span class="text-red-400">*</span></label>
            <input v-model="editForm.name" class="field-input" />
          </div>
          <div class="field-row">
            <label class="field-label">Телефон <span class="text-red-400">*</span></label>
            <input v-model="editForm.phone" class="field-input" />
          </div>
          <div class="field-row">
            <label class="field-label">Адрес <span class="text-red-400">*</span></label>
            <input v-model="editForm.address_string" class="field-input" />
          </div>
          <div class="field-row">
            <label class="field-label">Территория</label>
            <select v-model="editForm.territory_id" class="field-input">
              <option :value="null">— не указана —</option>
              <option v-for="t in territories" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
          </div>
          <div class="field-row">
            <label class="field-label">Бригада</label>
            <select v-model="editForm.brigade_id" class="field-input">
              <option :value="null">— не указана —</option>
              <option v-for="b in editAvailableBrigades" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
          </div>
          <div class="field-row">
            <label class="field-label">Участок</label>
            <select v-model="editForm.service_type_id" class="field-input">
              <option :value="null">— не указан —</option>
              <option v-for="st in serviceTypes" :key="st.id" :value="st.id">{{ st.name }}</option>
            </select>
          </div>
          <div class="field-row">
            <label class="field-label">Вид</label>
            <select v-model="editForm.kind" class="field-input">
              <option value="connection">Подключение</option>
              <option value="switch">Переключение на PON</option>
            </select>
          </div>
          <div class="field-row">
            <label class="field-label">Откуда узнали</label>
            <div class="flex items-center gap-1 sm:flex-1">
              <select v-model="editForm.referral_source" class="field-input flex-1">
                <option :value="null">— не указано —</option>
                <option v-for="opt in activeReferralSources" :key="opt.key" :value="opt.key">{{ opt.label }}</option>
              </select>
              <button type="button" @click="openReferralSourcesModal" title="Настроить варианты"
                      class="shrink-0 p-1.5 text-gray-400 hover:text-blue-600 hover:bg-gray-100 rounded-lg transition-colors">⚙️</button>
            </div>
          </div>
          <div>
            <label class="field-label">Описание</label>
            <textarea v-model="editForm.description" class="field-input resize-y min-h-[8rem] leading-relaxed" rows="7"></textarea>
          </div>
        </div>
        <div v-if="editErrors" class="mt-2 text-xs text-red-600">{{ editErrors }}</div>
        <div class="mt-4 flex justify-end gap-2">
          <button @click="modals.edit = false" class="btn-outline text-sm">Отмена</button>
          <button @click="submitEdit" :disabled="submitting" class="btn-primary text-sm">Сохранить</button>
        </div>
      </div>
    </div>

    <!-- Модал: Варианты "Откуда узнали" -->
    <div v-if="modals.referralSources" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 p-4">
        <h3 class="text-sm font-semibold mb-1">Варианты ответа «Откуда узнали»</h3>
        <p class="text-xs text-gray-400 mb-3">Вариант, по которому уже есть ответы (🔒), нельзя переименовать или удалить — можно только отключить от выбора в новых заявках.</p>
        <div class="border border-gray-200 rounded-xl overflow-hidden divide-y divide-gray-100 max-h-80 overflow-y-auto">
          <div v-for="row in referralSources" :key="row.id" class="flex items-center gap-2 px-3 py-2 text-sm">
            <template v-if="row.usage_count > 0">
              <span class="flex-1 text-gray-700">{{ row.label }}</span>
              <span class="text-[11px] text-gray-400 whitespace-nowrap">🔒 {{ row.usage_count }} отв.</span>
            </template>
            <template v-else>
              <input v-model="rowEdit(row).label" class="field-input flex-1 !py-1 text-sm" />
              <button @click="deleteReferralSource(row)" title="Удалить" class="shrink-0 p-1 text-gray-400 hover:text-red-500 rounded">🗑</button>
            </template>
            <label class="flex items-center gap-1 shrink-0 text-xs text-gray-500 cursor-pointer whitespace-nowrap">
              <input type="checkbox" v-model="rowEdit(row).is_active" @change="saveReferralSource(row)" />
              Активен
            </label>
            <button v-if="row.usage_count === 0" @click="saveReferralSource(row)"
                    class="shrink-0 btn-sm bg-blue-50 text-blue-600 hover:bg-blue-100">Сохранить</button>
          </div>
          <div v-if="!referralSources.length" class="px-3 py-6 text-center text-gray-400 text-xs">Нет вариантов</div>
        </div>
        <div v-if="rsErrors" class="mt-2 text-xs text-red-600">{{ rsErrors }}</div>
        <div class="mt-3 flex items-center gap-2">
          <input v-model="rsNewLabel" @keydown.enter="addReferralSource" class="field-input flex-1" placeholder="Новый вариант..." />
          <button @click="addReferralSource" class="btn-sm bg-blue-50 text-blue-600 hover:bg-blue-100 shrink-0">+ Добавить</button>
        </div>
        <div class="mt-4 flex justify-end">
          <button @click="modals.referralSources = false" class="btn-outline text-sm">Закрыть</button>
        </div>
      </div>
    </div>

    <!-- Модал: Назначить/Изменить -->
    <div v-if="modals.schedule" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-md mx-4 p-4">
        <h3 class="text-sm font-semibold mb-3">Изменить заявку</h3>
        <div class="space-y-2">
          <div class="field-row">
            <label class="field-label">Статус</label>
            <select v-model="scheduleForm.status" class="field-input">
              <option value="pending">Ожидает</option>
              <option value="scheduled">Назначено</option>
              <option value="rejected">Отклонено</option>
            </select>
          </div>
          <div v-if="scheduleForm.status === 'scheduled'" class="field-row">
            <label class="field-label">Дата подкл.</label>
            <div class="flex-1">
              <TimePicker v-model="scheduleForm.scheduled_at"
                          :work-start="settings.work_hours_start"
                          :work-end="settings.work_hours_end"
                          :step-minutes="settings.schedule_step_minutes"
                          :disabled-slots="occupiedSlots"
                          @date-change="fetchOccupiedSlots" />
              <p v-if="!scheduleForm.scheduled_at" class="mt-1 text-xs text-red-500">Выберите дату подключения</p>
              <p v-else-if="scheduledDayOff" class="mt-1 text-xs text-amber-600">⚠ {{ scheduledDayOff }} — общий выходной</p>
              <p v-if="!activeRecord?.brigade_id" class="mt-1 text-xs text-amber-600">
                ⚠ Бригада не назначена — занятость слотов не проверяется
              </p>
              <p v-else-if="slotsLoading" class="mt-1 text-xs text-gray-400">Проверка занятости…</p>
              <p v-else class="mt-1 text-xs text-gray-400">Бригада: {{ activeRecord?.brigade?.name ?? '—' }}</p>
            </div>
          </div>
          <div>
            <label class="field-label">Примечания</label>
            <textarea v-model="scheduleForm.notes" class="field-input resize-none" rows="2"></textarea>
          </div>
        </div>
        <div class="mt-4 flex justify-end gap-2">
          <button @click="modals.schedule = false" class="btn-outline text-sm">Отмена</button>
          <button @click="submitSchedule" :disabled="submitting || (scheduleForm.status === 'scheduled' && !scheduleForm.scheduled_at)" class="btn-primary text-sm">Сохранить</button>
        </div>
      </div>
    </div>

    <!-- Модал: Удалить -->
    <div v-if="modals.delete" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-md mx-4 p-4">
        <h3 class="text-sm font-semibold mb-3">Удалить заявку</h3>
        <p class="text-xs text-gray-500 mb-2">Заявка пропадёт из списка, но останется в базе (можно посмотреть через «Показать удалённые»).</p>
        <div>
          <label class="field-label">Причина удаления (необязательно)</label>
          <textarea v-model="deleteForm.reason" class="field-input resize-none" rows="3"
                    placeholder="Дубль, ошибочно создана..."></textarea>
        </div>
        <div class="mt-4 flex justify-end gap-2">
          <button @click="modals.delete = false" class="btn-outline text-sm">Отмена</button>
          <button @click="submitDelete" :disabled="submitting"
                  class="px-3.5 py-1.5 rounded-lg text-sm font-medium bg-red-600 hover:bg-red-700 text-white transition-colors">
            Удалить
          </button>
        </div>
      </div>
    </div>

    <!-- Модал: Ответ монтажника (Возможно/Невозможно) -->
    <div v-if="modals.feasibility" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-md mx-4 p-4">
        <h3 class="text-sm font-semibold mb-3">
          {{ feasibilityForm.answer === 'possible' ? 'Подключение возможно' : 'Подключение невозможно' }}
        </h3>
        <div>
          <label class="field-label">Комментарий (необязательно)</label>
          <textarea v-model="feasibilityForm.comment" class="field-input resize-none" rows="3"
                    :placeholder="feasibilityForm.answer === 'possible' ? 'Например: нужна лестница до 3 этажа' : 'Например: нет технической возможности, кабель не проложен'"></textarea>
        </div>
        <div class="mt-4 flex justify-end gap-2">
          <button @click="modals.feasibility = false" class="btn-outline text-sm">Отмена</button>
          <button @click="submitFeasibility" :disabled="submitting"
                  :class="feasibilityForm.answer === 'possible' ? 'bg-green-600 hover:bg-green-700' : 'bg-red-600 hover:bg-red-700'"
                  class="px-3.5 py-1.5 rounded-lg text-sm font-medium text-white transition-colors">
            Подтвердить
          </button>
        </div>
      </div>
    </div>

    <!-- Модал: Отказ абонента -->
    <div v-if="modals.cancel" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-md mx-4 p-4">
        <h3 class="text-sm font-semibold mb-1">Отказ абонента</h3>
        <p class="text-xs text-gray-500 mb-3">Абонент сам отказался после того, как оставил заявку. Заявка станет неактивной (серой) в списке.</p>
        <div>
          <label class="field-label">Комментарий (необязательно)</label>
          <textarea v-model="cancelForm.comment" class="field-input resize-none" rows="3"
                    placeholder="Например: передумал, нашёл другого провайдера..."></textarea>
        </div>
        <div class="mt-4 flex justify-end gap-2">
          <button @click="modals.cancel = false" class="btn-outline text-sm">Отмена</button>
          <button @click="submitCancel" :disabled="submitting"
                  class="px-3.5 py-1.5 rounded-lg text-sm font-medium bg-gray-600 hover:bg-gray-700 text-white transition-colors">
            Подтвердить отказ
          </button>
        </div>
      </div>
    </div>

    <!-- Модал: Выполнено -->
    <div v-if="modals.close" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 overflow-y-auto py-8">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 p-4">
        <h3 class="text-sm font-semibold mb-3">Закрыть — подключение выполнено</h3>
        <div class="space-y-2">
          <div>
            <label class="field-label">Примечания</label>
            <textarea v-model="closeForm.notes" class="field-input resize-none" rows="2"></textarea>
          </div>
          <div>
            <label class="field-label font-medium">Использованные материалы</label>
            <div v-for="(row, idx) in closeForm.materials" :key="idx"
                 class="flex gap-2 items-center mb-1.5">
              <select v-model="row.material_id" class="field-input flex-1 text-xs">
                <option :value="null">— выберите материал —</option>
                <option v-for="m in materialsCatalog" :key="m.id" :value="m.id">
                  {{ m.code ? '[' + m.code + '] ' : '' }}{{ m.name }} — {{ m.price }} ₽/{{ m.unit }}
                </option>
              </select>
              <input v-model="row.quantity" type="number" min="0.01" step="0.01"
                     class="field-input w-20 text-xs text-center" placeholder="кол-во" />
              <div class="w-24 text-xs text-gray-500 text-right tabular-nums shrink-0">
                {{ matRowTotal(row) }} ₽
              </div>
              <button @click="removeMaterialRow(idx)" class="text-red-400 hover:text-red-600 px-1 shrink-0">✕</button>
            </div>
            <div v-if="!closeForm.materials.length" class="text-xs text-gray-400 mb-1.5">Материалы не добавлены</div>
            <!-- Кнопка добавления сразу после списка — новая строка появляется прямо здесь, а не наверху -->
            <div class="flex items-center justify-between">
              <button @click="addMaterialRow" class="text-xs text-blue-600 hover:underline">+ добавить</button>
              <div v-if="closeMaterialsTotal > 0" class="text-sm font-semibold text-gray-700">
                Материалы: <span class="text-blue-600">{{ closeMaterialsTotal.toFixed(2) }} ₽</span>
              </div>
            </div>
          </div>

          <div v-if="closeForm.materials.length">
            <label class="field-label font-medium">Акция</label>
            <select v-model="closeForm.promotion_id" class="field-input w-full text-xs">
              <option :value="null">— без акции, по реальной стоимости материалов —</option>
              <option v-for="p in promotions" :key="p.id" :value="p.id">{{ p.name }} — {{ p.price }} ₽</option>
            </select>
            <p v-if="selectedPromotion" class="text-xs text-gray-500 mt-1">
              Абонент платит <span class="font-semibold text-emerald-600">{{ selectedPromotion.price }} ₽</span>
              вместо {{ closeMaterialsTotal.toFixed(2) }} ₽ по факту материалов — реальная стоимость всё равно уйдёт в списание Логистике.
            </p>
          </div>
        </div>
        <div v-if="closeErrors" class="text-xs text-red-600 mt-2">{{ closeErrors }}</div>
        <div class="mt-4 flex justify-end gap-2">
          <button @click="modals.close = false" class="btn-outline text-sm">Отмена</button>
          <button @click="submitClose" :disabled="submitting"
                  class="px-3.5 py-1.5 rounded-lg text-sm font-medium bg-green-600 hover:bg-green-700 text-white transition-colors">
            Выполнено
          </button>
        </div>
      </div>
    </div>

    <!-- Модал: Создать акт (задним числом, к уже выполненной заявке без акта) -->
    <div v-if="modals.addAct" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 overflow-y-auto py-8">
      <div class="bg-white rounded-xl shadow-xl w-full max-w-lg mx-4 p-4">
        <h3 class="text-sm font-semibold mb-1">Создать акт задним числом</h3>
        <p class="text-xs text-gray-500 mb-3">Заявка уже выполнена, но акт с материалами при закрытии не создали. Только для бригадира этой бригады.</p>
        <div class="space-y-2">
          <div>
            <label class="field-label font-medium">Использованные материалы</label>
            <div v-for="(row, idx) in addActForm.materials" :key="idx"
                 class="flex gap-2 items-center mb-1.5">
              <select v-model="row.material_id" class="field-input flex-1 text-xs">
                <option :value="null">— выберите материал —</option>
                <option v-for="m in materialsCatalog" :key="m.id" :value="m.id">
                  {{ m.code ? '[' + m.code + '] ' : '' }}{{ m.name }} — {{ m.price }} ₽/{{ m.unit }}
                </option>
              </select>
              <input v-model="row.quantity" type="number" min="0.01" step="0.01"
                     class="field-input w-20 text-xs text-center" placeholder="кол-во" />
              <div class="w-24 text-xs text-gray-500 text-right tabular-nums shrink-0">
                {{ matRowTotal(row) }} ₽
              </div>
              <button @click="removeAddActMaterialRow(idx)" class="text-red-400 hover:text-red-600 px-1 shrink-0">✕</button>
            </div>
            <div v-if="!addActForm.materials.length" class="text-xs text-gray-400 mb-1.5">Материалы не добавлены</div>
            <div class="flex items-center justify-between">
              <button @click="addAddActMaterialRow" class="text-xs text-blue-600 hover:underline">+ добавить</button>
              <div v-if="addActMaterialsTotal > 0" class="text-sm font-semibold text-gray-700">
                Материалы: <span class="text-blue-600">{{ addActMaterialsTotal.toFixed(2) }} ₽</span>
              </div>
            </div>
          </div>

          <div v-if="addActForm.materials.length">
            <label class="field-label font-medium">Акция</label>
            <select v-model="addActForm.promotion_id" class="field-input w-full text-xs">
              <option :value="null">— без акции, по реальной стоимости материалов —</option>
              <option v-for="p in promotions" :key="p.id" :value="p.id">{{ p.name }} — {{ p.price }} ₽</option>
            </select>
          </div>
        </div>
        <div v-if="addActErrors" class="text-xs text-red-600 mt-2">{{ addActErrors }}</div>
        <div class="mt-4 flex justify-end gap-2">
          <button @click="modals.addAct = false" class="btn-outline text-sm">Отмена</button>
          <button @click="submitAddAct" :disabled="submitting || !addActForm.materials.length"
                  class="px-3.5 py-1.5 rounded-lg text-sm font-medium bg-teal-600 hover:bg-teal-700 text-white transition-colors disabled:opacity-50">
            Создать акт
          </button>
        </div>
      </div>
    </div>

    <!-- Модал: Полная информация -->
    <div v-if="modals.detail" class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="modals.detail = false">
      <div class="bg-white rounded-xl shadow-2xl w-full max-w-3xl max-h-[90vh] flex flex-col">
        <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between gap-3 flex-wrap shrink-0">
          <div class="flex items-center gap-3">
            <h3 class="text-base font-semibold text-gray-800">Заявка на подключение</h3>
            <span v-if="detailData" :class="statusClass(detailData.status, detailData.feasibility)"
                  :title="statusHint(detailData.status, detailData.feasibility)"
                  class="px-2 py-0.5 rounded-full text-xs font-medium">
              {{ statusLabel(detailData.status, detailData.feasibility) }}
            </span>
          </div>
          <div class="flex items-center gap-1.5 flex-wrap">
            <template v-if="detailData && !detailData.deleted_at">
              <button v-if="['pending', 'scheduled'].includes(detailData.status)"
                      @click="modals.detail = false; openEdit(detailData)"
                      class="px-2.5 py-1 rounded bg-slate-100 text-slate-700 hover:bg-slate-200 text-xs font-medium inline-flex items-center gap-1"
                      title="Редактировать данные заявки">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/>
                  <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/>
                </svg>
                Редактировать
              </button>
              <template v-if="detailData.status === 'pending' && !detailData.territory_id">
                <span class="text-[11px] text-blue-600 font-medium">🌐 Заявка с сайта — сначала укажите территорию (карандаш слева)</span>
              </template>
              <template v-else-if="detailData.status === 'pending' && !detailData.feasibility">
                <button @click="modals.detail = false; openFeasibility(detailData, 'possible')"
                        class="px-2.5 py-1 rounded bg-green-100 text-green-700 hover:bg-green-200 text-xs font-medium">
                  Возможно
                </button>
                <button @click="modals.detail = false; openFeasibility(detailData, 'impossible')"
                        class="px-2.5 py-1 rounded bg-red-100 text-red-700 hover:bg-red-200 text-xs font-medium">
                  Невозможно
                </button>
                <span class="text-[11px] text-gray-400">{{ detailData.kind === 'switch' ? 'ответ монтажника необязателен (переключение)' : 'ждём ответ монтажника' }}</span>
              </template>
              <button v-if="detailData.status === 'pending' && (detailData.feasibility === 'possible' || detailData.kind === 'switch')"
                      @click="modals.detail = false; openSchedule(detailData)"
                      class="px-2.5 py-1 rounded bg-blue-100 text-blue-700 hover:bg-blue-200 text-xs font-medium">
                Назначить
              </button>
              <button v-if="detailData.status === 'scheduled'"
                      @click="modals.detail = false; openClose(detailData)"
                      class="px-2.5 py-1 rounded bg-orange-100 text-orange-700 hover:bg-orange-200 text-xs font-medium">
                Завершить
              </button>
              <button v-if="detailData.status === 'scheduled'"
                      @click="modals.detail = false; openSchedule(detailData)"
                      title="Изменить назначенную дату подключения"
                      class="px-2.5 py-1 rounded bg-purple-100 text-purple-700 hover:bg-purple-200 text-xs font-medium">
                Изменить дату
              </button>
              <button v-if="detailData.status === 'pending' && detailData.feasibility === 'impossible'"
                      @click="submitMarkCalled(detailData)"
                      class="px-2.5 py-1 rounded bg-amber-100 text-amber-700 hover:bg-amber-200 text-xs font-medium"
                      title="Отметить: прозвонили клиенту">
                Прозвонил
              </button>
              <button v-if="detailData.status === 'closed' && !detailData.act"
                      @click="modals.detail = false; openAddAct(detailData)"
                      class="px-2.5 py-1 rounded bg-teal-100 text-teal-700 hover:bg-teal-200 text-xs font-medium"
                      title="Забыли добавить материалы при закрытии — создать акт задним числом (только бригадир этой бригады)">
                Создать акт
              </button>
              <button v-if="!['closed', 'rejected', 'cancelled'].includes(detailData.status)"
                      @click="modals.detail = false; openCancel(detailData)"
                      class="px-2.5 py-1 rounded bg-gray-200 text-gray-700 hover:bg-gray-300 text-xs font-medium"
                      title="Абонент сам отказался после того, как оставил заявку">
                Отказ
              </button>
            </template>
            <button @click="modals.detail = false" class="text-gray-400 hover:text-gray-600 transition-colors">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
              </svg>
            </button>
          </div>
        </div>

        <div v-if="detailLoading" class="flex-1 flex items-center justify-center py-12">
          <div class="text-gray-400 text-sm">Загрузка...</div>
        </div>

        <div v-else-if="detailData" class="flex-1 overflow-y-auto p-4 space-y-3">
          <!-- Основные данные — лейбл в строку со значением -->
          <div class="grid grid-cols-2 gap-x-3 gap-y-1.5 text-sm">
            <p><span class="text-xs text-gray-400">Имя клиента: </span><span class="font-medium">{{ detailData.name }}</span></p>
            <p><span class="text-xs text-gray-400">Телефон: </span><span class="font-mono">{{ detailData.phone }}</span></p>
            <p class="col-span-2"><span class="text-xs text-gray-400">Адрес: </span>{{ detailData.address_string }}</p>
            <p v-if="detailData.territory"><span class="text-xs text-gray-400">Территория: </span>{{ detailData.territory.name }}</p>
            <p v-if="detailData.brigade"><span class="text-xs text-gray-400">Бригада: </span>{{ detailData.brigade.name }}</p>
            <p v-if="detailData.service_type"><span class="text-xs text-gray-400">Участок: </span>{{ detailData.service_type.name }}</p>
            <p><span class="text-xs text-gray-400">Вид: </span>{{ detailData.kind === 'switch' ? 'Переключение на PON' : 'Подключение' }}</p>
            <p v-if="detailData.referral_source"><span class="text-xs text-gray-400">Откуда узнали: </span>{{ referralSourceLabel(detailData.referral_source) }}</p>
            <p v-if="detailData.scheduled_at"><span class="text-xs text-gray-400">Дата подключения: </span>{{ fmtDateTime(detailData.scheduled_at) }}</p>
            <p v-if="detailData.act">
              <span class="text-xs text-gray-400">Акт: </span>
              <button @click="router.get(route('acts.show', detailData.act.id))"
                      class="font-medium text-blue-600 hover:underline">{{ detailData.act.number }} →</button>
            </p>
            <p v-else-if="detailData.number">
              <span class="text-xs text-gray-400">Номер: </span>
              <span class="font-medium font-mono">{{ detailData.number }}</span>
            </p>
            <div v-if="detailData.description" class="col-span-2">
              <p class="text-xs text-gray-400 mb-0.5">Описание</p>
              <p class="text-gray-700 whitespace-pre-wrap">{{ detailData.description }}</p>
            </div>
            <div v-if="detailData.notes" class="col-span-2">
              <p class="text-xs text-gray-400 mb-0.5">Примечания</p>
              <p class="text-gray-700 whitespace-pre-wrap">{{ detailData.notes }}</p>
            </div>
          </div>

          <div v-if="detailData.deleted_at" class="border-t border-gray-100 pt-3 text-xs text-gray-400">
            Заявка удалена {{ fmtDateTime(detailData.deleted_at) }}
          </div>

          <!-- Звонки абонента -- первые несколько звонков по этому номеру, если нашлись (тот же
          блок, что и на карточке заявки). -->
          <div v-if="detailData.recent_calls?.length" class="border-t border-gray-100 pt-3">
            <div class="text-xs font-medium text-gray-500 mb-2">Звонки абонента</div>
            <div class="space-y-1.5">
              <div v-for="c in detailData.recent_calls" :key="c.id"
                   class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-gray-50">
                <div class="min-w-0 flex-1">
                  <p class="text-sm font-medium text-gray-700">{{ fmtDateTime(c.called_at) }}</p>
                  <p class="text-xs text-gray-400 font-mono truncate">
                    {{ c.phone }}<span v-if="c.queue_status === 'answered' && c.operator_ext"> · принял доб. {{ c.operator_ext }}</span>
                  </p>
                  <span v-if="c.recording_path && detailData.can_access_recordings" class="flex items-center gap-1 mt-1 w-full">
                    <audio controls preload="none" controlslist="nodownload noplaybackrate noremoteplayback"
                           style="height: 26px" class="flex-1 min-w-0"
                           :src="route('calls.recording', c.id)"></audio>
                    <a :href="route('calls.recording.download', c.id)"
                       class="text-xs text-blue-500 hover:underline shrink-0" title="Скачать запись">⬇</a>
                  </span>
                  <span v-else-if="c.recording_path" class="text-xs text-gray-300" title="Доступно только из доверенной сети">🔒 запись</span>
                </div>
                <span class="text-xs font-medium px-2 py-0.5 rounded-full shrink-0"
                      :style="{ color: c.status_color, backgroundColor: c.status_color + '1a' }">
                  ● {{ c.status_label }}
                </span>
              </div>
            </div>
          </div>

          <!-- Материалы (теперь на акте, не на самой заявке) -->
          <div v-if="detailData.act?.materials && detailData.act.materials.length" class="border-t border-gray-100 pt-3">
            <div class="text-xs font-medium text-gray-500 mb-2">Использованные материалы</div>
            <table class="w-full text-xs">
              <thead>
                <tr class="text-gray-400">
                  <th class="text-left pb-1">Материал</th>
                  <th class="text-right pb-1">Кол-во</th>
                  <th class="text-right pb-1">Цена</th>
                  <th class="text-right pb-1">Сумма</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-50">
                <tr v-for="m in detailData.act.materials" :key="m.id">
                  <td class="py-1">{{ m.material_name }} <span class="text-gray-400">{{ m.material_unit }}</span></td>
                  <td class="py-1 text-right">{{ m.quantity }}</td>
                  <td class="py-1 text-right text-gray-500">{{ m.price_at_time }}</td>
                  <td class="py-1 text-right font-medium">{{ (m.quantity * m.price_at_time).toFixed(2) }}</td>
                </tr>
              </tbody>
              <tfoot class="border-t border-gray-200">
                <tr>
                  <td colspan="3" class="pt-1.5 text-right text-gray-500">Итого:</td>
                  <td class="pt-1.5 text-right font-bold text-blue-600">
                    {{ detailData.act.materials.reduce((s,m) => s + m.quantity * m.price_at_time, 0).toFixed(2) }} ₽
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>

          <section v-if="!detailData.deleted_at || comments.length" aria-label="Комментарии"
                   class="border-t border-gray-100 pt-2 space-y-1.5">
            <form v-if="!detailData.deleted_at" @submit.prevent="sendComment" class="space-y-1">
              <div class="flex items-end gap-1 rounded-lg border border-gray-200 bg-gray-50 p-1 focus-within:border-blue-400 focus-within:ring-2 focus-within:ring-blue-100">
                <textarea v-model="commentText" aria-label="Комментарий" rows="1" maxlength="2000"
                          class="min-w-0 flex-1 resize-none border-0 bg-transparent px-2 py-1.5 text-sm leading-5 outline-none focus:ring-0 [field-sizing:content] min-h-8 max-h-32"
                          placeholder="Напишите комментарий…" :disabled="sendingComment"
                          @keydown.ctrl.enter.prevent="sendComment"></textarea>
                <button type="submit" :disabled="sendingComment || !commentText.trim()"
                        class="h-8 shrink-0 rounded-md bg-blue-600 px-3 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-50">
                  {{ sendingComment ? 'Отправка…' : 'Отправить' }}
                </button>
              </div>
              <p v-if="commentText.length >= 1800" class="text-right text-xs text-gray-500">{{ commentText.length }} / 2000</p>
              <p v-if="commentError" role="alert" class="text-xs text-red-600">{{ commentError }}</p>
            </form>
            <div v-if="comments.length" class="space-y-1" aria-live="polite">
              <article v-for="entry in comments" :key="entry.id" class="rounded-lg bg-slate-50 px-2.5 py-1.5">
                <div class="flex flex-wrap items-baseline justify-between gap-x-2 text-xs">
                  <strong class="text-gray-700">{{ entry.user?.name || '—' }}</strong>
                  <time class="text-gray-500">{{ fmtDateTime(entry.created_at) }}</time>
                </div>
                <p class="whitespace-pre-wrap break-words text-sm text-gray-800">{{ entry.notes }}</p>
              </article>
            </div>
          </section>

          <!-- История -->
          <div class="border-t border-gray-100 pt-3">
            <div class="text-xs font-medium text-gray-500 mb-2">История</div>
            <div v-if="!sortedLogs.length"
                 class="text-xs text-gray-400">История не записана (заявка создана до включения логирования)</div>
            <table v-else class="w-full text-xs">
              <thead>
                <tr class="text-gray-400">
                  <th class="text-left pb-1 pr-2">Действие</th>
                  <th class="text-left pb-1 pr-2 whitespace-nowrap">Дата</th>
                  <th class="text-left pb-1 pr-2">Автор</th>
                  <th class="text-left pb-1">Комментарий</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-50">
                <tr v-for="log in sortedLogs" :key="log.id" class="align-top">
                  <td class="py-1 pr-2 whitespace-nowrap">
                    <span :class="logDotClass(log.action)" class="inline-block w-1.5 h-1.5 rounded-full mr-1"></span>
                    <span class="font-medium text-gray-800">{{ logActionLabel(log.action) }}</span>
                  </td>
                  <td class="py-1 pr-2 whitespace-nowrap text-gray-400">{{ fmtDateTime(log.created_at) }}</td>
                  <td class="py-1 pr-2 text-gray-600 whitespace-nowrap">{{ log.user?.name || '—' }}</td>
                  <td class="py-1 text-gray-600">
                    <div v-if="logComment(log)">{{ logComment(log) }}</div>
                    <div v-for="(c, i) in logChanges(log)" :key="i" class="text-gray-500">
                      {{ c.field }}: <span class="text-gray-400">{{ c.old ?? '—' }}</span> → <span class="text-gray-700">{{ c.new ?? '—' }}</span>
                    </div>
                    <span v-if="!logComment(log) && !logChanges(log).length" class="text-gray-400">—</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="px-4 py-2.5 border-t border-gray-100 flex justify-between items-center shrink-0">
          <button v-if="detailData && !detailData.deleted_at"
                  @click="modals.detail = false; openDelete(detailData)"
                  class="px-2.5 py-1 rounded text-red-600 hover:bg-red-50 text-xs font-medium">
            Удалить
          </button>
          <span v-else></span>
          <button @click="modals.detail = false" class="btn-outline text-sm">Закрыть</button>
        </div>
      </div>
    </div>


  </AppLayout>

</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted } from 'vue'
import { router } from '@inertiajs/vue3'
import { Head, usePage, Link } from '@inertiajs/vue3'
import axios from 'axios'
import AppLayout from '@/Components/Layout/AppLayout.vue'
import TimePicker from '@/Components/UI/TimePicker.vue'
import { useTour, hasSeenTour } from '@/Composables/useTour'

const hoverInfo = ref(null)

const props = defineProps({
  canViewReports: { type: Boolean, default: false },
  requests:          Object,
  filters:           Object,
  territories:        Array,
  brigades:           { type: Array, default: () => [] },
  serviceTypes:       { type: Array, default: () => [] },
  selectedTerritory:  { type: Number, default: null },
  pendingByTerritory:  { type: Object, default: () => ({}) },
  totalPending:        { type: Number, default: 0 },
  overdueByTerritory:  { type: Object, default: () => ({}) },
  newFromWebsite:      { type: Number, default: 0 },
  materialsCatalog:  Array,
  promotions:        { type: Array, default: () => [] },
  settings:          { type: Object, default: () => ({ work_hours_start: '09:00', work_hours_end: '17:00', schedule_step_minutes: 30, work_days: '1,2,3,4,5' }) },
  referralSources:   { type: Array, default: () => [] },
  departments:       { type: Array, default: () => [] },
})

// Локальная реактивная копия -- проще обновлять через router.reload() без
// пересвязывания шаблона, именованные обращения ниже используют её напрямую.
const referralSources = computed(() => props.referralSources)

// ── Обучение: как устроен алгоритм заявки на подключение ──
const tour = useTour()
const connectionsTourSteps = [
  { selector: '[data-tour="tour-conn-create"]', title: 'Шаг 1. Создание', text: 'Диспетчер создаёт заявку на подключение — имя, телефон, адрес, участок и бригада, которая её обслужит.' },
  { selector: '[data-tour="tour-conn-tabs"]', title: 'Территории', text: 'Оранжевый счётчик — сколько заявок ждут ответа. Красный — сколько уже просрочено. Так видно, где горит.' },
  { selector: '[data-tour="tour-conn-status-col"]', title: 'Шаг 2. Возможно / Невозможно', text: 'Прежде чем назначать дату, заявка ждёт ответа монтажника: можно ли физически подключить адрес. Кнопки «Возможно» / «Невозможно» — в карточке заявки (клик по адресу в таблице).' },
  { selector: '[data-tour="tour-conn-table"]', title: 'Шаг 3. Назначение', text: 'Если подключение возможно — диспетчер назначает дату и бригаду, статус меняется на «Назначено». Открыть карточку заявки — клик по адресу.' },
  { selector: '[data-tour="tour-conn-act-col"]', title: 'Шаг 4. Закрытие', text: 'После визита монтажник закрывает заявку и указывает использованные материалы — статус становится «Выполнено», и здесь появляется ссылка на акт.' },
]
tour.register('connections', connectionsTourSteps)

const page = usePage()
onMounted(() => {
  if (!hasSeenTour(page.props.auth?.user, 'connections')) {
    setTimeout(() => tour.start('connections', connectionsTourSteps), 400)
  }
})

const totalOverdue = computed(() =>
  Object.values(props.overdueByTerritory ?? {}).reduce((a, b) => a + b, 0)
)

// Просрочена -- назначена, но дата подключения уже в прошлом (тот же порог
// "< начала сегодняшнего дня", что и в overdueByTerritory на бэкенде,
// см. ConnectionRequestController::index()).
function isOverdue(r) {
  if (r.status !== 'scheduled' || !r.scheduled_at) return false
  const startOfToday = new Date(); startOfToday.setHours(0, 0, 0, 0)
  return new Date(r.scheduled_at) < startOfToday
}

// Группа сортировки — зеркало ORDER BY в ConnectionRequestController::index
function sortGroup(r) {
  if (r.needs_callback || (!r.territory_id && r.status === 'pending')) return 0
  if (['closed', 'rejected', 'cancelled'].includes(r.status)) return 2
  return 1
}

function connectionTooltipData(r) {
  return {
    number: null,
    type: r.service_type,
    address: r.address_string,
    subscriberName: r.name,
    description: r.description,
    lastComment: addedComments[r.id]?.[0]?.notes ?? r.last_comment,
    status: { is_final: r.status === 'closed' },
    act: r.act,
    closeNotes: r.notes,
    closedBy: r.closed_by,
    phone: r.phone,
  }
}

// Статус теперь множественный выбор (OR между отмеченными вариантами).
// Бэкенд принимает массив `statuses` с токенами pending_tech/pending_callback/
// scheduled/rejected/cancelled/closed/switch -- см. ConnectionRequestController.
// Бэклинки из Дашборда/Отчёта "Выполнено работ" шлют старый одиночный `status`
// (pending/closed) -- тут приводим его к массиву для совместимости.
function initialStatuses() {
  if (Array.isArray(props.filters?.statuses)) return props.filters.statuses
  if (props.filters?.statuses) return [props.filters.statuses]
  if (props.filters?.status) return [props.filters.status]
  return []
}

function referralSourceLabel(key) {
  return referralSources.value.find(o => o.key === key)?.label ?? key ?? '—'
}
const activeReferralSources = computed(() => referralSources.value.filter(o => o.is_active))
const rsEdits = reactive({})
function rowEdit(row) {
  if (!rsEdits[row.id]) rsEdits[row.id] = { label: row.label, is_active: row.is_active }
  return rsEdits[row.id]
}
const rsNewLabel = ref('')
const rsErrors   = ref('')
function openReferralSourcesModal() { rsErrors.value = ''; modals.referralSources = true }
function saveReferralSource(row) {
  rsErrors.value = ''
  router.put(route('referral-sources.update', row.id), { ...rowEdit(row) }, {
    preserveScroll: true,
    onError: (errors) => { rsErrors.value = firstBackendError(errors) },
  })
}
function deleteReferralSource(row) {
  if (!confirm(`Удалить вариант «${row.label}»?`)) return
  rsErrors.value = ''
  router.delete(route('referral-sources.destroy', row.id), {
    preserveScroll: true,
    onError: (errors) => { rsErrors.value = firstBackendError(errors) },
  })
}
function addReferralSource() {
  if (!rsNewLabel.value.trim()) return
  rsErrors.value = ''
  router.post(route('referral-sources.store'), { label: rsNewLabel.value.trim() }, {
    preserveScroll: true,
    onSuccess: () => { rsNewLabel.value = '' },
    onError: (errors) => { rsErrors.value = firstBackendError(errors) },
  })
}

const STATUS_OPTIONS = [
  { key: 'pending_tech',     label: 'Ожидает техвозм.',
    hint: 'Заявка создана, монтажник ещё не оценил, можно ли технически подключить по этому адресу.' },
  { key: 'pending_callback', label: 'Ожидает прозвон',
    hint: 'Техвозможность подтверждена монтажником — осталось дозвониться до абонента и согласовать дату.' },
  { key: 'scheduled',        label: 'Назначено',
    hint: 'Согласована дата и время выезда бригады (подключение или переключение на ПОН).' },
  { key: 'rejected',         label: 'Отклонено',
    hint: 'Подключение технически невозможно — ставится автоматически, когда монтажник после прозвона отмечает «невозможно».' },
  { key: 'cancelled',        label: 'Самоотказ',
    hint: 'Абонент сам отказался от подключения после того, как оставил заявку — технически подключить было можно.' },
  { key: 'closed',           label: 'Выполнено',
    hint: 'Подключение/переключение выполнено бригадой, по заявке создан акт.' },
]
const statusMenuOpen = ref(false)
const statusFilterLabel = computed(() => {
  const n = f.value.statuses.length
  if (n === 0) return 'Статус: Все'
  if (n === 1) return STATUS_OPTIONS.find(o => o.key === f.value.statuses[0])?.label ?? 'Статус'
  return `Статус: выбрано ${n}`
})

// "trashed" сознательно НЕ читается из props.filters сюда (2026-10-14) --
// чекбокс "Показать удалённые" убрали из UI раньше (7d3e99e), но если бы
// значение продолжало зеркалиться из URL в f.value, apply() молча слал бы
// его в каждом следующем запросе навсегда -- у кого в URL/закладке уже был
// ?trashed=1, застревал бы только на удалённых заявках без единого способа
// это увидеть или снять через интерфейс (список выглядел просто "почти
// пустым", а не как ошибка). Бэкенд параметр ?trashed=1 всё ещё понимает,
// но фронт больше никогда не читает и не пересылает его сам.
const f = ref({
  search:       props.filters?.search       ?? '',
  statuses:     initialStatuses(),
  kind:         props.filters?.kind         ?? '',
  service_type: props.filters?.service_type ? Number(props.filters.service_type) : null,
  brigade:      props.filters?.brigade      ?? '',
  closed_from:  props.filters?.closed_from  ?? '',
  closed_to:    props.filters?.closed_to    ?? '',
  creator_department: props.filters?.creator_department ?? '',
})

const fmtFilterDate = (d) => d ? d.split('-').reverse().join('.') : ''

function clearReportFilter() {
  f.value.brigade = ''
  f.value.closed_from = ''
  f.value.closed_to = ''
  apply()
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

function selectTerritory(id) {
  router.get(route('connection-requests.index'), { ...f.value, territory: id }, { preserveState: true })
}

function selectServiceType(id) {
  f.value.service_type = id
  apply()
}

function apply() {
  router.get(route('connection-requests.index'), {
    ...f.value,
    territory: props.selectedTerritory,
  }, { preserveState: true })
}

function reset() {
  f.value = { search: '', statuses: [], kind: '', service_type: null, creator_department: '' }
  router.get(route('connection-requests.index'), { territory: props.selectedTerritory }, { preserveState: true })
}

// Модалы
const modals      = reactive({ create: false, edit: false, schedule: false, delete: false, close: false, detail: false, feasibility: false, addAct: false, cancel: false, referralSources: false })
const submitting  = ref(false)
const activeRecord = ref(null)
const closeErrors  = ref('')

const createForm  = reactive({ name: '', phone: '', address_string: '', description: '', territory_id: null, brigade_id: null, service_type_id: null, kind: 'connection', referral_source: null })
const editForm    = reactive({ name: '', phone: '', address_string: '', description: '', territory_id: null, brigade_id: null, service_type_id: null, kind: 'connection', referral_source: null })
const editErrors  = ref('')

// Бригады, обслуживающие выбранную территорию (пустая территория = все
// бригады) и выбранный участок -- но у бригады, в отличие от территорий,
// пустой список service_types означает "обслуживает все участки", а не
// "не обслуживает ничего" (см. Brigade::serviceTypes()), иначе бригады без
// настроенных участков разом пропали бы из формы.
function filterBrigadesFor(territoryId, serviceTypeId) {
  return (props.brigades ?? []).filter(b => {
    const byTerritory = !territoryId || b.territories?.some(t => t.id == territoryId)
    const byService    = !serviceTypeId || !b.service_types?.length ||
                          b.service_types.some(s => s.id == serviceTypeId)
    return byTerritory && byService
  })
}
const createAvailableBrigades = computed(() => filterBrigadesFor(createForm.territory_id, createForm.service_type_id))
const editAvailableBrigades   = computed(() => filterBrigadesFor(editForm.territory_id, editForm.service_type_id))

// Если смена территории/участка делает выбранную бригаду недоступной — сбросить выбор
watch(() => createForm.territory_id, (territoryId) => {
  if (createForm.brigade_id && territoryId && !createAvailableBrigades.value.some(b => b.id == createForm.brigade_id)) {
    createForm.brigade_id = null
  }
})
watch(() => editForm.territory_id, (territoryId) => {
  if (editForm.brigade_id && territoryId && !editAvailableBrigades.value.some(b => b.id == editForm.brigade_id)) {
    editForm.brigade_id = null
  }
})
watch(() => createForm.service_type_id, () => {
  if (createForm.brigade_id && !createAvailableBrigades.value.some(b => b.id == createForm.brigade_id)) {
    createForm.brigade_id = null
  }
})
watch(() => editForm.service_type_id, () => {
  if (editForm.brigade_id && !editAvailableBrigades.value.some(b => b.id == editForm.brigade_id)) {
    editForm.brigade_id = null
  }
})
const createErrors = ref('')
const scheduleForm = reactive({ status: 'scheduled', scheduled_at: '', territory_id: null, notes: '' })
const WEEKDAY_RU = ['Понедельник', 'Вторник', 'Среда', 'Четверг', 'Пятница', 'Суббота', 'Воскресенье']
const scheduledDayOff = computed(() => {
  const src = scheduleForm.scheduled_at
  const datePart = src ? String(src).split('T')[0] : null
  if (!datePart) return null
  const d = new Date(datePart + 'T00:00:00')
  if (isNaN(d)) return null
  const iso = d.getDay() === 0 ? 7 : d.getDay()
  const workDays = String(props.settings?.work_days ?? '1,2,3,4,5').split(',').map(s => parseInt(s, 10)).filter(Boolean)
  return workDays.includes(iso) ? null : WEEKDAY_RU[iso - 1]
})

const occupiedSlots = ref([])
const slotsLoading  = ref(false)

// Занятость тайм-слотов бригады на дату — та же логика, что и у обычных
// заявок (TicketController::occupiedSlots, брат-близнец freeSlot/
// checkSlotConflict). Без назначенной бригады фильтровать нечего —
// TimePicker покажет все слоты, оператор увидит предупреждение выше.
async function fetchOccupiedSlots(date) {
  const brigadeId = activeRecord.value?.brigade_id
  if (!date || !brigadeId) { occupiedSlots.value = []; return }
  slotsLoading.value = true
  try {
    const { data } = await axios.get(route('tickets.occupied-slots'), {
      params: { brigade_id: brigadeId, service_type_id: activeRecord.value?.service_type_id, date },
    })
    occupiedSlots.value = data.occupied ?? []
  } finally {
    slotsLoading.value = false
  }
}
const deleteForm   = reactive({ reason: '' })
const feasibilityForm = reactive({ answer: '', comment: '' })
const cancelForm      = reactive({ comment: '' })
const closeForm    = reactive({ notes: '', materials: [], promotion_id: null })
const addActForm   = reactive({ materials: [], promotion_id: null })
const addActErrors = ref('')

function openCreate() {
  Object.assign(createForm, {
    name: '', phone: '', address_string: '', description: '',
    territory_id: props.selectedTerritory ?? null, brigade_id: null, service_type_id: null, referral_source: null,
  })
  createErrors.value = ''
  modals.create = true
}

function openEdit(r) {
  activeRecord.value = r
  Object.assign(editForm, {
    name:           r.name,
    phone:          r.phone,
    address_string: r.address_string,
    description:    r.description ?? '',
    territory_id:   r.territory_id ?? null,
    brigade_id:     r.brigade_id ?? null,
    service_type_id: r.service_type_id ?? null,
    kind:           r.kind ?? 'connection',
    referral_source: r.referral_source ?? null,
  })
  editErrors.value = ''
  modals.edit = true
}

function openSchedule(r) {
  activeRecord.value = r
  Object.assign(scheduleForm, {
    status:       r.status === 'pending' ? 'scheduled' : r.status,
    scheduled_at: r.scheduled_at ? r.scheduled_at.slice(0, 16) : '',
    territory_id: r.territory_id ?? null,
    notes:        r.notes ?? '',
  })
  occupiedSlots.value = []
  const initialDate = r.scheduled_at ? r.scheduled_at.slice(0, 10) : ''
  if (initialDate) fetchOccupiedSlots(initialDate)
  modals.schedule = true
}

function openDelete(r) {
  activeRecord.value = r
  deleteForm.reason = ''
  modals.delete = true
}

function openFeasibility(r, answer) {
  activeRecord.value = r
  feasibilityForm.answer  = answer
  feasibilityForm.comment = ''
  modals.feasibility = true
}

function openCancel(r) {
  activeRecord.value = r
  cancelForm.comment = ''
  modals.cancel = true
}

function openClose(r) {
  activeRecord.value = r
  Object.assign(closeForm, { notes: r.notes ?? '', materials: [], promotion_id: null })
  closeErrors.value = ''
  modals.close = true
}

function openAddAct(r) {
  activeRecord.value = r
  Object.assign(addActForm, { materials: [], promotion_id: null })
  addActErrors.value = ''
  modals.addAct = true
}

const selectedPromotion = computed(() =>
  (props.promotions ?? []).find(p => p.id === closeForm.promotion_id) ?? null
)

function matRowTotal(row) {
  if (!row.material_id || !row.quantity) return '0.00'
  const m = props.materialsCatalog?.find(m => m.id === row.material_id)
  return m ? (m.price * parseFloat(row.quantity || 0)).toFixed(2) : '0.00'
}

const closeMaterialsTotal = computed(() =>
  closeForm.materials.reduce((sum, row) => {
    if (!row.material_id || !row.quantity) return sum
    const m = props.materialsCatalog?.find(m => m.id === row.material_id)
    return sum + (m ? m.price * parseFloat(row.quantity || 0) : 0)
  }, 0)
)

function addMaterialRow()       { closeForm.materials.push({ material_id: null, quantity: '' }) }
function removeMaterialRow(idx) { closeForm.materials.splice(idx, 1) }

const addActMaterialsTotal = computed(() =>
  addActForm.materials.reduce((sum, row) => {
    if (!row.material_id || !row.quantity) return sum
    const m = props.materialsCatalog?.find(m => m.id === row.material_id)
    return sum + (m ? m.price * parseFloat(row.quantity || 0) : 0)
  }, 0)
)

function addAddActMaterialRow()       { addActForm.materials.push({ material_id: null, quantity: '' }) }
function removeAddActMaterialRow(idx) { addActForm.materials.splice(idx, 1) }

// Телефон только из цифр/+/-/()/пробелов -- ловит частую ошибку "вставили
// адрес не в то поле" (см. фикс несовпадающего Телефон/Адрес в карточке
// заявки) ещё на клиенте, не дожидаясь ответа сервера.
const PHONE_RE = /^\+?[0-9\s\-()]{10,30}$/
function isValidPhone(phone) {
  return PHONE_RE.test(phone?.trim() ?? '')
}
function firstBackendError(errors) {
  return Object.values(errors ?? {})[0] ?? 'Не удалось сохранить, проверьте поля'
}

function submitCreate() {
  if (!createForm.name || !createForm.phone || !createForm.address_string) {
    createErrors.value = 'Заполните обязательные поля'
    return
  }
  if (!isValidPhone(createForm.phone)) {
    createErrors.value = 'Телефон должен содержать только цифры (похоже, в поле вставлен не номер)'
    return
  }
  if (!createForm.territory_id) {
    createErrors.value = 'Выберите территорию'
    return
  }
  if (!createForm.brigade_id) {
    createErrors.value = 'Выберите бригаду'
    return
  }
  if (!createForm.service_type_id) {
    createErrors.value = 'Выберите участок'
    return
  }
  if (!createForm.referral_source) {
    createErrors.value = 'Укажите, откуда абонент узнал о компании'
    return
  }
  submitting.value = true
  router.post(route('connection-requests.store'), { ...createForm }, {
    onSuccess: () => { modals.create = false },
    onError:   (errors) => { createErrors.value = firstBackendError(errors) },
    onFinish:  () => { submitting.value = false },
  })
}

function submitEdit() {
  if (!editForm.name || !editForm.phone || !editForm.address_string) {
    editErrors.value = 'Заполните обязательные поля'
    return
  }
  if (!isValidPhone(editForm.phone)) {
    editErrors.value = 'Телефон должен содержать только цифры (похоже, в поле вставлен не номер)'
    return
  }
  submitting.value = true
  router.put(route('connection-requests.update', activeRecord.value.id), { ...editForm }, {
    onSuccess: () => { modals.edit = false },
    onError:   (errors) => { editErrors.value = firstBackendError(errors) },
    onFinish:  () => { submitting.value = false },
  })
}

function submitSchedule() {
  submitting.value = true
  router.put(route('connection-requests.update', activeRecord.value.id), { ...scheduleForm }, {
    onSuccess: () => { modals.schedule = false },
    onFinish:  () => { submitting.value = false },
  })
}

function submitDelete() {
  submitting.value = true
  router.delete(route('connection-requests.destroy', activeRecord.value.id), {
    data: { reason: deleteForm.reason },
    onSuccess: () => { modals.delete = false },
    onFinish:  () => { submitting.value = false },
  })
}

function submitClose() {
  const materials = closeForm.materials.filter(m => m.material_id && m.quantity)
  if (materials.length > 0 && !activeRecord.value?.service_type_id) {
    closeErrors.value = 'У заявки не указан участок (тип услуги) — укажите его в редактировании заявки перед закрытием с материалами'
    return
  }
  closeErrors.value = ''
  submitting.value = true
  router.post(route('connection-requests.close', activeRecord.value.id), {
    notes: closeForm.notes,
    materials,
    promotion_id: materials.length ? closeForm.promotion_id : null,
  }, {
    onSuccess: () => { modals.close = false },
    onFinish:  () => { submitting.value = false },
  })
}

function submitMarkCalled(r) {
  router.post(route('connection-requests.mark-called', r.id))
}

function submitAddAct() {
  const materials = addActForm.materials.filter(m => m.material_id && m.quantity)
  addActErrors.value = ''
  submitting.value = true
  router.post(route('connection-requests.add-act', activeRecord.value.id), {
    materials,
    promotion_id: materials.length ? addActForm.promotion_id : null,
  }, {
    onSuccess: () => { modals.addAct = false },
    onFinish:  () => { submitting.value = false },
  })
}

function submitFeasibility() {
  submitting.value = true
  router.post(route('connection-requests.feasibility', activeRecord.value.id), {
    answer:  feasibilityForm.answer,
    comment: feasibilityForm.comment,
  }, {
    onSuccess: () => { modals.feasibility = false },
    onFinish:  () => { submitting.value = false },
  })
}

function submitCancel() {
  submitting.value = true
  router.post(route('connection-requests.cancel', activeRecord.value.id), {
    comment: cancelForm.comment,
  }, {
    onSuccess: () => { modals.cancel = false },
    onFinish:  () => { submitting.value = false },
  })
}

function statusLabel(s, feasibility) {
  if (s === 'pending') return feasibility ? 'Ожидает прозвон' : 'Ожидает техвозм.'
  return { pending: 'Ожидает', scheduled: 'Назначено', rejected: 'Отклонено', cancelled: 'Самоотказ', closed: 'Выполнено' }[s] ?? s
}
function statusHint(s, feasibility) {
  if (s === 'pending') {
    return feasibility
      ? 'Техвозможность подтверждена монтажником — осталось дозвониться до абонента и согласовать дату.'
      : 'Заявка создана, монтажник ещё не оценил, можно ли технически подключить по этому адресу.'
  }
  return {
    scheduled: 'Согласована дата и время выезда бригады (подключение или переключение на ПОН).',
    rejected:  'Подключение технически невозможно — ставится автоматически, когда монтажник после прозвона отмечает «невозможно».',
    cancelled: 'Абонент сам отказался от подключения после того, как оставил заявку — технически подключить было можно.',
    closed:    'Подключение/переключение выполнено бригадой, по заявке создан акт.',
  }[s] ?? null
}
function statusClass(s, feasibility) {
  if (s === 'pending') return feasibility ? 'bg-amber-100 text-amber-800' : 'bg-yellow-100 text-yellow-800'
  return {
    pending:   'bg-yellow-100 text-yellow-800',
    scheduled: 'bg-blue-100 text-blue-800',
    rejected:  'bg-red-100 text-red-700',
    cancelled: 'bg-gray-200 text-gray-600',
    closed:    'bg-green-100 text-green-800',
  }[s] ?? 'bg-gray-100 text-gray-600'
}
function fmtDate(val) {
  if (!val) return '—'
  return new Date(val).toLocaleDateString('ru-RU')
}
function fmtDateTime(val) {
  if (!val) return '—'
  const d = new Date(val)
  return d.toLocaleDateString('ru-RU') + ' ' + d.toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}

// Detail modal
const detailData    = ref(null)
const detailLoading = ref(false)

// Переход сюда со страницы акта (Acts/Show.vue -> "Заявка на подключение") —
// сразу открываем карточку конкретной заявки по ?open=<id>.
onMounted(() => {
  const openId = new URLSearchParams(window.location.search).get('open')
  if (openId) openDetail({ id: openId })
})

const commentText = ref('')
const commentError = ref('')
const sendingComment = ref(false)
// Комментарии из старых версий приложения остались среди событий.
function collectComments(card) {
  return [
    ...(card?.comments ?? []),
    ...(card?.logs ?? []).filter(log => log.meta?.comment || String(log.is_comment) === 'true')
      .map(log => ({ ...log, id: -log.id })),
  ].sort((a, b) => Date.parse(b.created_at) - Date.parse(a.created_at))
}
const comments = computed(() => collectComments(detailData.value))
const addedComments = reactive({})
const rowComments = computed(() => Object.fromEntries(props.requests.data.map(row => {
  const saved = collectComments(row)
  const added = (addedComments[row.id] ?? []).filter(c => !saved.some(item => item.id === c.id))
  return [row.id, [...added, ...saved]]
})))

const preview = ref(null)
let hideTimer
function cancelHide() { clearTimeout(hideTimer) }
function hidePreview() {
  cancelHide()
  preview.value = null
}
function deferHide() {
  cancelHide()
  hideTimer = setTimeout(hidePreview, 180)
}
function showPreview(event, row) {
  hidePreview()
  if (!rowComments.value[row.id].length) return
  const rect = event.currentTarget.getBoundingClientRect()
  const above = rect.top > window.innerHeight - rect.bottom
  const space = above ? rect.top : window.innerHeight - rect.bottom
  preview.value = {
    id: row.id,
    style: {
      left: Math.max(8, Math.min(rect.left, window.innerWidth - 328)) + 'px',
      [above ? 'bottom' : 'top']: (above ? window.innerHeight - rect.top : rect.bottom) + 4 + 'px',
      maxHeight: Math.min(300, space - 12) + 'px',
    },
  }
}
watch(() => props.requests, hidePreview)
onMounted(() => window.addEventListener('resize', hidePreview))
onUnmounted(() => {
  cancelHide()
  window.removeEventListener('resize', hidePreview)
})

async function sendComment() {
  const card = detailData.value
  const body = commentText.value.trim()
  if (!card || card.deleted_at || !body || sendingComment.value) return
  sendingComment.value = true
  commentError.value = ''
  try {
    const { data, status } = await axios.post(route('connection-requests.comment', card.id), { body })
    if (status !== 201 || !data?.id) throw new Error('Invalid comment response')
    addedComments[card.id] = [data, ...(addedComments[card.id] ?? [])]
    if (card !== detailData.value) return
    card.comments.unshift(data)
    commentText.value = ''
  } catch (error) {
    if (card === detailData.value) {
      commentError.value = error.response?.data?.errors?.body?.[0] || 'Не удалось отправить комментарий. Проверьте подключение и повторите попытку.'
    }
  } finally {
    if (card === detailData.value) sendingComment.value = false
  }
}

let detailVersion = 0
async function openDetail(r) {
  hidePreview()
  const version = ++detailVersion
  commentText.value = ''
  commentError.value = ''
  sendingComment.value = false
  detailData.value = null
  detailLoading.value = true
  modals.detail = true
  try {
    const { data } = await axios.get(route('connection-requests.detail', r.id))
    if (version === detailVersion) detailData.value = data
  } catch (e) {
    console.error(e)
  } finally {
    if (version === detailVersion) detailLoading.value = false
  }
}

function logActionLabel(action) {
  return {
    created:    'Заявка создана',
    edited:     'Данные изменены',
    scheduled:  'Назначено',
    pending:    'Возвращено в ожидание',
    rejected:   'Отклонено',
    cancelled:  'Абонент отказался',
    closed:     'Выполнено',
    called_back:'Прозвонили клиенту',
    feasibility_possible:   'Монтажник: возможно',
    feasibility_impossible: 'Монтажник: невозможно',
    deleted:    'Заявка удалена',
    act_added_retroactively: 'Акт добавлен задним числом',
  }[action] ?? action
}

function logDotClass(action) {
  return {
    created:    'bg-green-400',
    edited:     'bg-gray-300',
    scheduled:  'bg-blue-400',
    pending:    'bg-yellow-400',
    rejected:   'bg-red-400',
    cancelled:  'bg-gray-400',
    closed:     'bg-emerald-500',
    called_back:'bg-amber-400',
    feasibility_possible:   'bg-green-500',
    feasibility_impossible: 'bg-red-500',
    deleted:    'bg-gray-500',
    act_added_retroactively: 'bg-teal-500',
  }[action] ?? 'bg-gray-300'
}

const sortedLogs = computed(() => (detailData.value?.logs ?? []).filter(log => !log.meta?.comment).reverse())

function logComment(log) {
  const parts = []
  if (log.notes) parts.push(log.notes)
  if (log.meta?.act_number) parts.push('Акт: ' + log.meta.act_number)
  if (log.meta?.scheduled_at) {
    parts.push(log.meta?.scheduled_at_old
      ? 'Дата: ' + fmtDateTime(log.meta.scheduled_at_old) + ' → ' + fmtDateTime(log.meta.scheduled_at)
      : 'Дата: ' + fmtDateTime(log.meta.scheduled_at))
  }
  if (parts.length) return parts.join(' · ')
  return log.meta?.changes?.length ? '' : '—'
}

function logChanges(log) {
  return log.meta?.changes ?? []
}
</script>
