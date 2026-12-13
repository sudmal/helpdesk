<template>
  <Head title="Настройки" />
  <AppLayout title="Настройки" help-tab="admin" help-section="admin-users">

    <!-- Табы -->
    <div class="bg-white rounded-2xl border border-gray-200 overflow-hidden">
      <div class="bg-gray-50 border-b border-gray-200 flex items-end gap-0.5 px-3 pt-2 flex-wrap">
        <button v-for="tab in tabs" :key="tab.key" @click="activeTab = tab.key"
                :class="['px-4 py-2 rounded-t-xl text-sm font-medium transition-colors',
                         activeTab === tab.key
                           ? 'bg-white border border-gray-200 border-b-white -mb-px z-10 text-gray-800'
                           : 'text-gray-500 hover:text-gray-700 hover:bg-white/60']">
          {{ tab.label }}
        </button>
      </div>

    <div v-if="activeTab === 'types'">
      <div class="px-4 py-2 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-semibold">Типы заявок</h2>
        <button @click="openTypeModal()" class="btn-primary text-sm">+ Добавить</button>
      </div>
      <div class="divide-y divide-gray-100">
        <div v-for="t in ticketTypes" :key="t.id"
             class="flex items-center px-4 py-1 gap-2 hover:bg-gray-50">
          <span class="w-3 h-3 rounded-full shrink-0" :style="{ background: t.color }"></span>
          <span class="flex-1 text-sm font-medium">{{ t.name }}</span>
          <span v-if="t.allows_promotion" class="text-xs px-2 py-0.5 rounded-full bg-amber-100 text-amber-700">
            🏷 Акции
          </span>
          <span :class="['text-xs px-2 py-0.5 rounded-full',
                         t.is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500']">
            {{ t.is_active ? 'Активен' : 'Скрыт' }}
          </span>
          <button @click="openTypeModal(t)" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg">✏️</button>
          <button @click="deleteType(t)"    class="p-1.5 text-gray-400 hover:text-red-500 rounded-lg">🗑</button>
        </div>
        <div v-if="!ticketTypes.length" class="px-6 py-8 text-center text-sm text-gray-400">Нет типов заявок</div>
      </div>
    </div>

    <!-- ── Участки (сервисы) ── -->
    <div v-if="activeTab === 'services'">
      <div class="px-4 py-2 border-b border-gray-100 flex items-center justify-between">
        <div>
          <h2 class="font-semibold">Участки</h2>
          <p class="text-xs text-gray-400 mt-0.5">Интернет, КТВ и другие направления обслуживания</p>
        </div>
        <button @click="openServiceModal()" class="btn-primary text-sm">+ Добавить</button>
      </div>
      <div class="p-4 space-y-2">
        <div v-for="(s, idx) in sortableServiceTypes" :key="s.id"
             draggable="true"
             @dragstart="onDragStart('st', idx)"
             @dragover.prevent="onDragOver('st', idx)"
             @dragend="onDragEnd('st')"
             :class="['flex items-center gap-2 px-3 py-1 border rounded-xl transition-colors cursor-grab',
                      dragOver_st === idx ? 'border-blue-400 bg-blue-50' : 'border-gray-200 hover:bg-gray-50']">
          <span class="text-gray-300 select-none text-lg">⠿</span>
          <span class="w-3 h-3 rounded-full shrink-0" :style="{ background: s.color }"></span>
          <span class="flex-1 text-sm font-medium">{{ s.name }}</span>
          <span :class="['text-xs px-2 py-0.5 rounded-full',
                         s.is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500']">
            {{ s.is_active ? 'Активен' : 'Скрыт' }}
          </span>
          <button @click="openServiceModal(s)" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg">✏️</button>
          <button @click="deleteService(s)"    class="p-1.5 text-gray-400 hover:text-red-500 rounded-lg">🗑</button>
        </div>
        <div v-if="!sortableServiceTypes?.length" class="py-8 text-center text-sm text-gray-400">
          Нет участков — добавьте Интернет, КТВ и т.д.
        </div>
      </div>
    </div>

    <!-- ── Акции по подключениям ── -->
    <div v-if="activeTab === 'promotions'">
      <div class="px-4 py-2 border-b border-gray-100 flex items-center justify-between">
        <div>
          <h2 class="font-semibold">Акции по подключениям</h2>
          <p class="text-xs text-gray-400 mt-0.5">Фиксированная цена для абонента при закрытии заявки на подключение — реальная стоимость материалов при этом учитывается отдельно, для списания в Логистике</p>
        </div>
        <button @click="openPromotionModal()" class="btn-primary text-sm">+ Добавить</button>
      </div>
      <div class="divide-y divide-gray-100">
        <div v-for="p in promotions" :key="p.id"
             class="flex items-center px-4 py-1 gap-2 hover:bg-gray-50">
          <span class="flex-1 text-sm font-medium">{{ p.name }}</span>
          <span class="text-sm text-gray-600 tabular-nums">{{ p.price }} ₽</span>
          <span :class="['text-xs px-2 py-0.5 rounded-full',
                         p.is_active ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-500']">
            {{ p.is_active ? 'Активна' : 'Отключена' }}
          </span>
          <button @click="openPromotionModal(p)" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg">✏️</button>
          <button @click="deletePromotion(p)"    class="p-1.5 text-gray-400 hover:text-red-500 rounded-lg">🗑</button>
        </div>
        <div v-if="!promotions?.length" class="px-6 py-8 text-center text-sm text-gray-400">Нет акций</div>
      </div>
    </div>

    <!-- ── Общие настройки ── -->
    <div v-if="activeTab === 'general'" class="p-4 max-w-3xl">
      <form @submit.prevent="saveGeneral" class="bg-white rounded-2xl border border-gray-200 p-6 space-y-5">
        <h2 class="font-semibold mb-1">Рабочее время и расписание</h2>

        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="field-label">Начало рабочего дня</label>
            <input v-model="generalForm.work_hours_start" type="time" class="field-input" />
          </div>
          <div>
            <label class="field-label">Конец рабочего дня</label>
            <input v-model="generalForm.work_hours_end" type="time" class="field-input" />
          </div>
        </div>

        <div>
          <label class="field-label">Шаг времени при записи (минут)</label>
          <select v-model="generalForm.schedule_step_minutes" class="field-input">
            <option value="15">15 минут</option>
            <option value="30">30 минут</option>
            <option value="60">1 час</option>
          </select>
        </div>

        <div>
          <label class="field-label">Хранить вложения (дней)</label>
          <select v-model="generalForm.attachment_ttl_days" class="field-input">
            <option value="90">3 месяца</option>
            <option value="180">6 месяцев</option>
            <option value="365">1 год (по умолчанию)</option>
            <option value="730">2 года</option>
            <option value="0">Бессрочно</option>
          </select>
        </div>

        <div>
          <label class="field-label">Рабочие дни</label>
          <div class="flex gap-2 flex-wrap">
            <label v-for="day in weekDays" :key="day.value"
                   class="flex items-center gap-1.5 text-sm cursor-pointer border border-gray-200
                          rounded-lg px-3 py-1 hover:bg-gray-50 transition-colors"
                   :class="{ 'bg-blue-50 border-blue-300 text-blue-700': generalForm.work_days.includes(day.value) }">
              <input type="checkbox" :value="day.value" v-model="generalForm.work_days" class="hidden" />
              {{ day.label }}
            </label>
          </div>
        </div>

        <div>
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" v-model="generalForm.calls_show_session_icon" />
            <span>Показывать иконку интернет-сессии в разделе «Звонки»</span>
          </label>
          <p class="text-xs text-gray-400 mt-1">Значок наличия/отсутствия активной RADIUS-сессии абонента в журнале звонков и очереди АТС.</p>
        </div>

        <div class="border-t border-gray-100 pt-4">
          <div class="flex items-center justify-between mb-3">
            <h2 class="font-semibold">🔐 Защита от перебора</h2>
            <button type="button" @click="openSecurityModal" class="btn-outline text-xs py-1 px-3">Журнал / блокировки →</button>
          </div>
          <div class="grid grid-cols-3 gap-4">
            <div>
              <label class="field-label">Капча после N попыток</label>
              <input v-model.number="generalForm.login_captcha_attempts" type="number" min="1" max="10" class="field-input" />
            </div>
            <div>
              <label class="field-label">Блок IP после N попыток</label>
              <input v-model.number="generalForm.login_block_attempts" type="number" min="2" max="20" class="field-input" />
            </div>
            <div>
              <label class="field-label">Длительность блокировки</label>
              <select v-model.number="generalForm.login_block_minutes" class="field-input">
                <option :value="15">15 минут</option>
                <option :value="30">30 минут</option>
                <option :value="60">1 час</option>
                <option :value="120">2 часа</option>
                <option :value="1440">24 часа</option>
              </select>
            </div>
          </div>
        </div>

        <div class="max-w-xs">
          <label for="user-inactivity-days" class="field-label">Отключать после неактивности, дней</label>
          <input id="user-inactivity-days" v-model.number="generalForm.user_inactivity_days"
                 type="number" min="1" max="365" required class="field-input" />
          <p v-if="generalForm.errors.user_inactivity_days" class="mt-1 text-xs text-red-600">
            {{ generalForm.errors.user_inactivity_days }}
          </p>
        </div>

        <div class="border-t border-gray-100 pt-4">
          <h2 class="font-semibold mb-2">🌐 Доверенные IP / сети</h2>
          <p class="text-xs text-gray-500 mb-2">
            Общий список для всех проверок доверенной сети: исключение из защиты от перебора
            (не блокируются, не считаются в попытках), доступ к записям разговоров независимо
            от роли, и другие операции с проверкой доверенной сети — по одному CIDR или IP на
            строку (или через запятую). Например: <code class="font-mono">192.168.1.0/24</code>.
          </p>
          <textarea v-model="securityModal.whitelistDraft" rows="6"
                    class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm font-mono resize-none
                           focus:outline-none focus:ring-2 focus:ring-blue-500/30"
                    placeholder="193.233.140.0/22&#10;212.66.43.0/24&#10;10.0.0.0/8"></textarea>
          <p v-if="securityModal.whitelistError" class="text-xs text-red-600 mt-1">{{ securityModal.whitelistError }}</p>
          <div class="flex justify-end gap-2 mt-2">
            <button type="button" @click="securityModal.whitelistDraft = securityModal.data?.whitelist ?? ''"
                    class="px-3 py-1.5 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 text-gray-600">
              Отменить изменения
            </button>
            <button type="button" @click="saveWhitelist"
                    :disabled="securityModal.whitelistSaving"
                    class="px-3 py-1.5 text-sm bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-medium disabled:opacity-50">
              {{ securityModal.whitelistSaving ? 'Сохранение...' : 'Сохранить' }}
            </button>
          </div>
        </div>

        <div class="pt-2">
          <button class="btn-primary text-sm">Сохранить настройки</button>
        </div>
        <p v-if="generalSaved" class="text-sm text-green-600">✓ Настройки сохранены</p>
      </form>
    </div>

    <!-- ── Территории ── -->
    <div v-if="activeTab === 'territories'">
      <div class="flex items-center justify-between px-4 py-2 border-b border-gray-100">
        <div>
          <h2 class="font-semibold">Территории</h2>
          <p class="text-xs text-gray-400 mt-0.5">
            {{ territoriesView === 'list' ? 'Перетащите для изменения порядка вкладок' : 'Кто и откуда видит каждую территорию (только незаблокированные)' }}
          </p>
        </div>
        <div class="flex items-center gap-2">
          <div class="flex gap-1 bg-gray-100 rounded-xl p-1">
            <button @click="territoriesView = 'list'"
                    :class="['px-3 py-1 rounded-lg text-xs font-medium transition-colors',
                             territoriesView === 'list' ? 'bg-white shadow text-gray-800' : 'text-gray-500 hover:text-gray-700']">
              Список
            </button>
            <button @click="territoriesView = 'matrix'"
                    :class="['px-3 py-1 rounded-lg text-xs font-medium transition-colors',
                             territoriesView === 'matrix' ? 'bg-white shadow text-gray-800' : 'text-gray-500 hover:text-gray-700']">
              Матрица доступа
            </button>
          </div>
          <button v-if="territoriesView === 'list'" @click="openTerritoryModal(null)"
                  class="btn-primary text-sm">+ Добавить</button>
        </div>
      </div>

      <!-- Список (перетаскивание для сортировки) -->
      <div v-if="territoriesView === 'list'" class="divide-y divide-gray-100 p-2 space-y-1">
        <div v-if="!sortableTerritories.length" class="text-center py-6 text-gray-400 text-sm">
          Территории не добавлены
        </div>
        <div v-for="(t, idx) in sortableTerritories" :key="t.id"
             draggable="true"
             @dragstart="onDragStart('ter', idx)"
             @dragover.prevent="onDragOver('ter', idx)"
             @dragend="onDragEnd('ter')"
             :class="['flex items-center gap-2 p-2 bg-white border rounded-xl transition-colors cursor-grab',
                      dragOver_ter === idx ? 'border-blue-400 bg-blue-50' : 'border-gray-200']">
          <span class="text-gray-300 select-none text-lg">⠿</span>
          <div class="flex-1 min-w-0">
            <div class="font-medium text-sm text-gray-800">{{ t.name }}</div>
            <div v-if="t.description || t.brigades?.length" class="text-xs text-gray-400 truncate">
              <span v-if="t.description">{{ t.description }}</span>
              <span v-if="t.description && t.brigades?.length"> · </span>
              <span v-if="t.brigades?.length">{{ t.brigades.map(b => b.name).join(', ') }}</span>
            </div>
          </div>
          <button @click="openTerritoryModal(t)"
                  class="text-xs text-blue-600 hover:text-blue-800 mr-2">✏️</button>
          <button @click="deleteTerritory(t)"
                  class="text-xs text-gray-300 hover:text-red-500">✕</button>
        </div>
      </div>

      <!-- Матрица доступа: выбор территории + кто и откуда её видит -->
      <div v-else class="p-3">
        <div class="flex items-center gap-2 mb-3">
          <label class="text-xs text-gray-500">Территория:</label>
          <select v-model="matrixTerritoryId"
                  class="border border-gray-200 rounded-xl px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500/30">
            <option v-for="t in sortableTerritories" :key="t.id" :value="t.id">{{ t.name }}</option>
          </select>
        </div>

        <div v-if="!sortableTerritories.length" class="text-center py-6 text-gray-400 text-sm">Территории не добавлены</div>
        <template v-else>
          <div v-if="missingDeptUsers.length" class="mb-3 bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-800">
            ⚠️ Не видят эту территорию, хотя роль предполагает доступ ко всем: {{ missingDeptUsers.map(u => u.name + ' (' + u.role + ')').join(', ') }}
          </div>

          <div class="overflow-auto border border-gray-200 rounded-xl max-h-[70vh]">
            <table class="w-full text-sm">
              <thead>
                <tr class="bg-gray-50 border-b border-gray-100">
                  <th class="text-left px-3 py-2 text-xs font-medium text-gray-500 sticky top-0 bg-gray-50">Сотрудник</th>
                  <th class="text-left px-3 py-2 text-xs font-medium text-gray-500 sticky top-0 bg-gray-50">Роль</th>
                  <th class="text-left px-3 py-2 text-xs font-medium text-gray-500 sticky top-0 bg-gray-50">Индивидуально</th>
                  <th class="text-left px-3 py-2 text-xs font-medium text-gray-500 sticky top-0 bg-gray-50">Бригада</th>
                  <th class="text-center px-3 py-2 text-xs font-medium text-gray-500 sticky top-0 bg-gray-50">Админ</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-if="!matrixRows.length">
                  <td colspan="5" class="text-center py-6 text-gray-400 text-xs">Никто из незаблокированных сотрудников не видит эту территорию</td>
                </tr>
                <tr v-for="u in matrixRows" :key="u.id" :class="deptRoles.includes(u.role_slug) ? 'bg-purple-50/40' : ''">
                  <td class="px-3 py-1.5 font-medium text-gray-800 whitespace-nowrap">{{ u.name }}</td>
                  <td class="px-3 py-1.5 text-xs text-gray-500 whitespace-nowrap">{{ u.role }}</td>
                  <td class="px-3 py-1.5 text-green-600 font-semibold">
                    <span v-if="!u.is_admin && u.personal_territory_ids.includes(matrixTerritoryId)">✓</span>
                  </td>
                  <td class="px-3 py-1.5 text-blue-700 text-xs whitespace-nowrap">
                    {{ !u.is_admin ? (u.brigade_territory_names[matrixTerritoryId] ?? '') : '' }}
                  </td>
                  <td class="px-3 py-1.5 text-center text-gray-500 font-semibold">
                    <span v-if="u.is_admin">✓</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="text-xs text-gray-400 mt-2">
            {{ matrixRows.length }} из {{ territoryAccessMatrix.length }} незаблокированных сотрудников видят эту территорию
          </div>
        </template>
      </div>
    </div>

    <!-- ── Статусы ── -->
    <div v-if="activeTab === 'statuses'">
      <div class="px-4 py-2 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-semibold">Статусы заявок</h2>
        <button @click="openStatusModal()" class="btn-primary text-sm">+ Добавить</button>
      </div>
      <div class="divide-y divide-gray-100">
        <div v-for="s in ticketStatuses" :key="s.id"
             class="flex items-center px-4 py-1 gap-2 hover:bg-gray-50">
          <span class="w-3 h-3 rounded-full shrink-0" :style="{ background: s.color }"></span>
          <span class="flex-1 text-sm font-medium">{{ s.name }}</span>
          <span class="text-xs text-gray-400 font-mono">{{ s.slug }}</span>
          <span v-if="s.is_final" class="text-xs bg-green-100 text-green-700 px-2 py-0.5 rounded-full">Финальный</span>
          <span v-if="s.requires_comment" class="text-xs bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full">Требует комментарий</span>
          <button @click="openStatusModal(s)" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg">✏️</button>
          <button @click="deleteStatus(s)"    class="p-1.5 text-gray-400 hover:text-red-500 rounded-lg">🗑</button>
        </div>
      </div>
    </div>

    <!-- ── Пользователи ── -->
    <div v-if="activeTab === 'users'">
      <div class="px-4 py-2 border-b border-gray-100 flex items-center justify-between">
        <h2 class="font-semibold">Пользователи ({{ filteredUsers.length }}{{ filteredUsers.length !== users.length ? " из " + users.length : "" }})</h2>
        <button @click="openUserModal()" class="btn-primary text-sm">+ Добавить</button>
      </div>
      <div class="px-4 py-2 border-b border-gray-100 flex items-center gap-3 flex-wrap">
        <input v-model="userNameFilter" type="text" placeholder="Поиск по имени…" class="field-input text-sm max-w-xs" />
        <select v-model="userRoleFilter" class="field-input text-sm max-w-xs">
          <option value="">Все роли</option>
          <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
        </select>
        <select v-model="userDepartmentFilter" class="field-input text-sm max-w-xs">
          <option value="">Все отделы</option>
          <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
        </select>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-xs table-fixed">
          <thead>
            <tr class="border-b border-gray-100 bg-gray-50/50">
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-40">Пользователь</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-20">Роль</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-20">Отдел</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-28">Телефон</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-14">TG</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-14">MAX</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-20">Бригада</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-28">Территории</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-28">Активность</th>
              <th class="text-left px-2 py-1 text-xs text-gray-500 font-medium w-20">Статус</th>
              <th class="px-2 py-1 w-20"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-if="!filteredUsers.length">
              <td colspan="10" class="text-center py-10 text-gray-400">Нет пользователей</td>
            </tr>
            <tr v-for="u in filteredUsers" :key="u.id" class="hover:bg-gray-50">
              <td class="px-2 py-1 overflow-hidden">
                <p class="font-medium leading-tight truncate" :title="u.name">{{ u.name }}</p>
                <p class="text-[11px] text-gray-400 leading-tight truncate" :title="u.email">{{ u.email }}</p>
                <p v-if="u.description" class="text-[11px] text-gray-500 leading-tight truncate"
                   :title="u.description">{{ u.description }}</p>
              </td>
              <td class="px-2 py-1 overflow-hidden">
                <span class="text-[11px] bg-blue-50 text-blue-700 px-1.5 py-0.5 rounded-full truncate block w-fit max-w-full">{{ u.role?.name }}</span>
              </td>
              <td class="px-2 py-1 overflow-hidden">
                <span v-if="u.department" class="text-[11px] bg-amber-50 text-amber-700 px-1.5 py-0.5 rounded-full truncate block w-fit max-w-full">{{ u.department.name }}</span>
                <span v-else class="text-[11px] text-gray-300">—</span>
              </td>
              <td class="px-2 py-1 text-gray-600 truncate" :title="u.phone ?? '—'">{{ u.phone ?? '—' }}</td>
              <td class="px-2 py-1 text-gray-500 font-mono truncate" :title="u.telegram_chat_id ?? '—'">{{ u.telegram_chat_id ?? '—' }}</td>
              <td class="px-2 py-1 text-gray-500 font-mono truncate" :title="u.max_chat_id ?? '—'">{{ u.max_chat_id ?? '—' }}</td>
              <td class="px-2 py-1 text-gray-500 truncate" :title="u.brigades?.[0]?.name ?? '—'">{{ u.brigades?.[0]?.name ?? '—' }}</td>
              <td class="px-2 py-1 text-gray-500 truncate" :title="u.territories?.map(t => t.name).join(', ') || '—'">
                {{ u.territories?.map(t => t.name).join(', ') || '—' }}
              </td>
              <td class="px-2 py-1 overflow-hidden whitespace-nowrap">
                <span v-for="ch in activityChannels" :key="ch.key"
                      class="inline-flex items-center gap-0.5 mr-1"
                      :class="u.activity?.[ch.key]?.online ? 'text-green-700 font-medium' : 'text-gray-400'"
                      :title="`${ch.label}: ${u.activity?.[ch.key]?.online ? 'сейчас' : (formatLastSeen(u.activity?.[ch.key]?.last) ?? 'нет данных')}`">
                  <span class="w-1.5 h-1.5 rounded-full shrink-0"
                        :class="u.activity?.[ch.key]?.online ? 'bg-green-500' : 'bg-gray-300'"></span>{{ ch.icon }}{{ u.activity?.[ch.key]?.online ? '' : (formatLastSeen(u.activity?.[ch.key]?.last) ?? '—') }}
                </span>
              </td>
              <td class="px-2 py-1 overflow-hidden">
                <span :class="['text-[11px] px-1.5 py-0.5 rounded-full truncate block w-fit max-w-full',
                               u.is_active
                                 ? 'bg-green-100 text-green-700'
                                 : 'bg-red-100 text-red-600']">
                  {{ u.is_active ? 'Активен' : 'Заблокирован' }}
                </span>
              </td>
              <td class="px-1 py-1 text-right whitespace-nowrap">
                <button @click="openUserModal(u)"   class="p-0.5 text-gray-400 hover:text-blue-600 rounded-lg">✏️</button>
                <button @click="toggleBlock(u)"
                        class="p-0.5 rounded-lg"
                        :class="u.is_active ? 'text-gray-400 hover:text-amber-500' : 'text-gray-400 hover:text-green-500'">
                  {{ u.is_active ? '🔒' : '🔓' }}
                </button>
                <button @click="deleteUser(u)"      class="p-0.5 text-gray-400 hover:text-red-500 rounded-lg">🗑</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── Отделы ── -->
    <div v-if="activeTab === 'departments'">
      <div class="px-4 py-2 border-b border-gray-100 flex items-center justify-between">
        <div>
          <h2 class="font-semibold">Отделы</h2>
          <p class="text-xs text-gray-400 mt-0.5">Орг.принадлежность пользователя — НЕ то же, что роль. Используется для бейджа автора в заявках/календаре и фильтра по отделу.</p>
        </div>
        <button @click="openDepartmentModal()" class="btn-primary text-sm">+ Добавить</button>
      </div>
      <div class="p-4 space-y-2">
        <div v-for="d in departments" :key="d.id"
             class="flex items-center gap-2 px-3 py-1.5 border border-gray-200 rounded-xl hover:bg-gray-50">
          <span class="text-[11px] font-semibold px-1.5 py-0.5 rounded shrink-0"
                :style="{ backgroundColor: (d.color ?? '#6B7280') + '22', color: d.color ?? '#6B7280' }">{{ d.short_name }}</span>
          <span class="flex-1 text-sm font-medium">{{ d.name }}</span>
          <span class="text-xs text-gray-400">{{ d.users_count ?? 0 }} чел.</span>
          <button @click="openDepartmentModal(d)" class="p-1.5 text-gray-400 hover:text-blue-600 rounded-lg">✏️</button>
          <button @click="deleteDepartment(d)"    class="p-1.5 text-gray-400 hover:text-red-500 rounded-lg">🗑</button>
        </div>
        <div v-if="!departments?.length" class="py-8 text-center text-sm text-gray-400">Нет отделов</div>
      </div>
    </div>

    <!-- ── Роли ── -->
    <div v-if="activeTab === 'roles'" class="p-4 space-y-3">
      <div v-for="role in roles" :key="role.id"
           class="bg-white rounded-2xl border border-gray-200 overflow-hidden">

        <!-- Заголовок роли -->
        <div class="flex items-center justify-between px-4 py-2 border-b border-gray-100">
          <div class="flex items-center gap-3">
            <div :class="['w-9 h-9 rounded-xl flex items-center justify-center text-lg',
                          roleColor(role.slug).bg]">
              {{ roleColor(role.slug).icon }}
            </div>
            <div>
              <h3 class="font-semibold text-gray-800">{{ role.name }}</h3>
              <p class="text-xs text-gray-400 font-mono">{{ role.slug }}</p>
            </div>
          </div>
          <div class="flex items-center gap-3">
            <span v-if="role.permissions?.includes('*')"
                  class="text-xs bg-amber-100 text-amber-700 px-2.5 py-1 rounded-full font-medium">
              ⚡ Полный доступ
            </span>
            <span v-else class="text-xs text-gray-400">
              {{ (role.permissions ?? []).length }} прав
            </span>
            <button @click="openRoleModal(role)"
                    class="flex items-center gap-1.5 text-sm border border-gray-200
                           hover:bg-gray-50 px-3 py-1 rounded-xl transition-colors text-gray-600">
              ✏️ Редактировать
            </button>
          </div>
        </div>

        <!-- Права сгруппированные -->
        <div v-if="!(role.permissions ?? []).includes('*')" class="px-5 py-4">
          <div v-if="!(role.permissions ?? []).length"
               class="text-sm text-gray-400 italic">Нет назначенных прав</div>
          <div v-else class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-2">
            <template v-for="group in permissionGroups" :key="group.key">
              <template v-for="perm in group.permissions" :key="perm.key">
                <div v-if="(role.permissions ?? []).includes(perm.key)"
                     :title="perm.desc"
                     class="flex items-center gap-2 px-3 py-2 rounded-xl border text-sm"
                     :class="group.badgeClass ?? 'bg-blue-50 border-blue-100 text-blue-700'">
                  <span>{{ group.icon }}</span>
                  <span class="font-medium truncate">{{ perm.label }}</span>
                </div>
              </template>
            </template>
          </div>
        </div>
        <div v-else class="px-5 py-3 text-sm text-amber-700 bg-amber-50">
          Роль имеет неограниченный доступ ко всем функциям системы
        </div>
      </div>
    </div>

    <!-- ── Уведомления ── -->
    <div v-if="activeTab === 'notifications'" class="p-5 space-y-5">
      <div class="bg-white rounded-2xl border border-gray-200 p-6">
        <h2 class="font-semibold mb-4">Расписание уведомлений</h2>
        <div class="space-y-4 text-sm">

          <!-- Утренняя сводка -->
          <div class="flex items-start justify-between gap-4 py-3 border-b border-gray-100">
            <div class="flex items-start gap-3">
              <input type="checkbox" v-model="notifForm.daily_summary_enabled" class="mt-0.5 rounded" />
              <div>
                <p class="font-medium">Утренняя сводка бригадирам</p>
                <p class="text-gray-400 text-xs">Список заявок на сегодня — отправляется бригадирам</p>
              </div>
            </div>
            <input type="time" v-model="notifForm.daily_summary_time"
                   :disabled="!notifForm.daily_summary_enabled"
                   class="border border-gray-200 rounded-lg px-2 py-1 text-xs font-mono bg-slate-50 disabled:opacity-40 focus:outline-none focus:ring-2 focus:ring-blue-500/30" />
          </div>

          <!-- Вечерний отчёт -->
          <div class="flex items-start justify-between gap-4 py-3">
            <div class="flex items-start gap-3">
              <input type="checkbox" v-model="notifForm.evening_report_enabled" class="mt-0.5 rounded" />
              <div>
                <p class="font-medium">Вечерний отчёт руководителям</p>
                <p class="text-gray-400 text-xs">Итоги дня для Администратора и Начальника ТП</p>
              </div>
            </div>
            <input type="time" v-model="notifForm.evening_report_time"
                   :disabled="!notifForm.evening_report_enabled"
                   class="border border-gray-200 rounded-lg px-2 py-1 text-xs font-mono bg-slate-50 disabled:opacity-40 focus:outline-none focus:ring-2 focus:ring-blue-500/30" />
          </div>

        </div>

        <div class="flex items-center gap-3 mt-4">
          <button @click="saveNotifSettings" :disabled="notifForm.processing" class="btn-primary text-sm">
            Сохранить
          </button>
          <span v-if="notifSaved" class="text-sm text-green-600">✓ Сохранено</span>
        </div>

        <h3 class="font-semibold mt-6 mb-3">Отправить сейчас</h3>
        <div class="flex gap-3">
          <button @click="sendSummary" :disabled="sending" class="btn-outline text-sm">
            {{ sending === 'summary' ? 'Отправка...' : '📋 Утренняя сводка' }}
          </button>
          <button @click="sendReport" :disabled="sending" class="btn-outline text-sm">
            {{ sending === 'report' ? 'Отправка...' : '📊 Вечерний отчёт' }}
          </button>
        </div>
        <p v-if="sendResult" :class="['mt-3 text-sm', sendResult.ok ? 'text-green-600' : 'text-red-600']">
          {{ sendResult.message }}
        </p>
      </div>

      <div class="bg-white rounded-2xl border border-gray-200 p-6">
        <h2 class="font-semibold mb-1">Каналы уведомлений</h2>
        <p class="text-xs text-gray-400 mb-4">Настраиваются индивидуально для каждого пользователя во вкладке «Пользователи»</p>
        <div class="grid grid-cols-3 gap-4">
          <div class="border border-gray-200 rounded-xl p-4 text-center">
            <p class="text-2xl mb-1">✉️</p>
            <p class="text-sm font-medium">Email</p>
            <p class="text-xs text-gray-400">SMTP</p>
          </div>
          <div class="border border-gray-200 rounded-xl p-4 text-center">
            <p class="text-2xl mb-1">✈️</p>
            <p class="text-sm font-medium">Telegram</p>
            <p class="text-xs text-gray-400">Bot API</p>
          </div>
          <div class="border border-gray-200 rounded-xl p-4 text-center">
            <p class="text-2xl mb-1">💬</p>
            <p class="text-sm font-medium">Max</p>
            <p class="text-xs text-gray-400">Мессенджер</p>
          </div>
        </div>
      </div>
    </div>

    <!-- ── LANBilling ── -->
    <div v-if="activeTab === 'lanbilling'" class="p-4 max-w-xl">
      <div class="bg-white rounded-2xl border border-gray-200 p-4 mb-4 flex items-center justify-between">
        <div>
          <p class="text-sm font-medium text-gray-800">LANBilling интеграция</p>
          <p class="text-xs text-gray-400">Блок поиска абонента при создании заявки</p>
        </div>
        <div class="flex items-center gap-2 cursor-pointer select-none"
             @click="toggleLanbilling">
          <span class="text-sm" :class="settingsForm.lanbilling_enabled ? 'text-green-600' : 'text-gray-400'">
            {{ settingsForm.lanbilling_enabled ? 'Включена' : 'Выключена' }}
          </span>
          <div :class="['relative w-11 h-6 rounded-full transition-colors',
                        settingsForm.lanbilling_enabled ? 'bg-green-500' : 'bg-gray-300']">
            <div :class="['absolute top-0.5 w-5 h-5 bg-white rounded-full shadow transition-transform',
                          settingsForm.lanbilling_enabled ? 'translate-x-5' : 'translate-x-0.5']"></div>
          </div>
        </div>
      </div>
      <form @submit.prevent="saveLanbilling" class="bg-white rounded-2xl border border-gray-200 p-6 space-y-4">
        <div class="flex items-center gap-3 mb-2">
          <div class="w-10 h-10 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center text-lg">🔗</div>
          <div>
            <h2 class="font-semibold">LANBilling API</h2>
            <p class="text-xs text-gray-400">Поиск абонентов по телефону и договору</p>
          </div>
        </div>
        <div>
          <label class="field-label">URL API *</label>
          <input v-model="lbForm.url" type="url" required class="field-input" placeholder="http://billing.example.com/api" />
        </div>
        <div>
          <label class="field-label">Логин *</label>
          <input v-model="lbForm.login" required class="field-input" />
        </div>
        <div>
          <label class="field-label">Пароль</label>
          <input v-model="lbForm.password" type="password" class="field-input" placeholder="Оставьте пустым чтобы не менять" />
        </div>
        <div class="flex gap-3 pt-2">
          <button :disabled="lbForm.processing" class="btn-primary text-sm">Сохранить</button>
          <button type="button" @click="testLanbilling" :disabled="lbTesting" class="btn-outline text-sm">
            {{ lbTesting ? 'Проверка...' : '🔌 Проверить' }}
          </button>
        </div>
        <div v-if="lbResult"
             :class="['rounded-xl p-3 text-sm', lbResult.ok ? 'bg-green-50 text-green-800' : 'bg-red-50 text-red-800']">
          {{ lbResult.message }}
        </div>
      </form>
    </div>

    <!-- ── Список услуг для запросов ── -->
    <div v-if="activeTab === 'svc-list'">
      <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between">
        <div>
          <h2 class="font-semibold">Услуги для запросов</h2>
          <p class="text-xs text-gray-400 mt-0.5">Список услуг, которые абоненты могут запросить</p>
        </div>
      </div>
      <div class="p-4 space-y-2">
        <div v-for="(svc, idx) in svcList" :key="idx"
             class="flex items-center gap-2">
          <input v-model="svcList[idx]" class="field-input flex-1 text-sm" placeholder="Название услуги" />
          <button @click="removeSvc(idx)"
                  class="text-red-400 hover:text-red-600 px-2 py-1 rounded-lg shrink-0">✕</button>
        </div>
        <div v-if="!svcList.length" class="text-xs text-gray-400 py-2">Список пуст</div>
        <button @click="addSvc"
                class="text-sm text-blue-600 hover:underline mt-1">+ Добавить услугу</button>
      </div>
      <div class="px-4 pb-4 flex gap-2">
        <button @click="saveSvcList" :disabled="svcSaving"
                class="btn-primary text-sm">
          {{ svcSaving ? 'Сохранение...' : 'Сохранить' }}
        </button>
      </div>
    </div>

    <div v-if="activeTab === 'health'" class="p-4 space-y-3">
      <div class="flex items-center justify-between">
        <p class="text-xs text-gray-400">Данные снимаются в момент открытия — не в реальном времени</p>
        <button @click="loadHealth" :disabled="health.loading" class="btn-outline text-xs py-1 px-3">
          {{ health.loading ? 'Обновление...' : 'Обновить' }}
        </button>
      </div>

      <div v-if="health.loading && !health.data" class="py-10 text-center text-gray-400 text-sm">Загрузка...</div>

      <template v-else-if="health.data">
        <div v-if="health.data.anomalies?.length" class="bg-red-50 border border-red-200 rounded-xl p-3 text-sm text-red-700 space-y-1">
          <p class="font-medium">⚠ Обнаружены проблемы:</p>
          <p v-for="(issue, i) in health.data.anomalies" :key="i">• {{ issue }}</p>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <!-- Диск -->
          <div class="bg-white border border-gray-200 rounded-xl p-3.5">
            <h3 class="font-medium text-sm text-gray-700 mb-2">💾 Диск</h3>
            <div class="flex gap-4">
              <div class="w-[230px] shrink-0">
                <div class="w-full bg-gray-100 rounded-full h-2 mb-1.5 overflow-hidden">
                  <div class="h-full rounded-full" :class="diskBarClass(health.data.disk.used_pct)"
                       :style="{ width: (health.data.disk.used_pct ?? 0) + '%' }"></div>
                </div>
                <p class="text-xs text-gray-500 mb-2">{{ fmtBytes(health.data.disk.used_bytes) }} / {{ fmtBytes(health.data.disk.total_bytes) }} ({{ health.data.disk.used_pct }}%)</p>

                <template v-if="health.data.smart">
                  <p><span class="text-xs text-gray-400">SMART: </span>
                    <span :class="health.data.smart.passed ? 'text-green-600' : 'text-red-600'" class="font-medium">
                      {{ health.data.smart.passed ? 'PASSED' : 'FAILED' }}
                    </span>
                  </p>
                  <p v-if="health.data.smart.lifetime_remain_pct !== null"><span class="text-xs text-gray-400">Ресурс SSD: </span>{{ health.data.smart.lifetime_remain_pct }}%</p>
                  <p><span class="text-xs text-gray-400">Reallocated blocks: </span>{{ health.data.smart.reallocated_blocks ?? '—' }}</p>
                  <p><span class="text-xs text-gray-400">Наработка: </span>{{ health.data.smart.power_on_hours ?? '—' }} ч</p>
                  <p v-if="health.data.smart.temperature_c"><span class="text-xs text-gray-400">Температура: </span>{{ health.data.smart.temperature_c }}°C</p>
                  <p class="text-[11px] text-gray-400 mt-1">Снимок SMART обновляется раз в 10 мин, на {{ fmtSnapshotTime(health.data.smart.snapshot_at) }}</p>
                </template>
                <p v-else class="text-xs text-gray-400">SMART недоступен</p>
              </div>

              <div class="flex-1 min-w-0">
                <p class="text-xs text-gray-400 mb-1">Занятость по дням</p>
                <div v-if="diskHistoryPoints.length < 3" class="text-xs text-gray-400 py-8 text-center">
                  Копится история (снимок раз в сутки) — график и прогноз появятся через несколько дней
                </div>
                <template v-else>
                  <svg :viewBox="`0 0 ${DISK_CHART_W} ${DISK_CHART_H}`" preserveAspectRatio="none" class="w-full" style="max-height: 140px">
                    <g v-for="g in diskChart.gridY" :key="g.label">
                      <line :x1="28" :x2="DISK_CHART_W - 6" :y1="g.y" :y2="g.y" stroke="#e5e7eb" stroke-width="1" />
                      <text :x="24" :y="g.y + 3" text-anchor="end" font-size="9" fill="#9ca3af">{{ g.label }}%</text>
                    </g>
                    <text v-for="(t, i) in diskChart.xTicks" :key="i" :x="t.x" :y="DISK_CHART_H - 2" text-anchor="middle" font-size="9" fill="#9ca3af">{{ t.label }}</text>
                    <path :d="diskChart.areaPath" fill="#2a78d61a" stroke="none" />
                    <path :d="diskChart.path" fill="none" stroke="#2a78d6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                  </svg>
                  <p class="text-xs mt-1" :class="diskForecastClass">{{ diskForecastText }}</p>
                </template>
              </div>
            </div>
          </div>

          <!-- CPU/RAM -->
          <div class="bg-white border border-gray-200 rounded-xl p-3.5">
            <h3 class="font-medium text-sm text-gray-700 mb-2">⚙ CPU / RAM</h3>

            <p class="text-xs text-gray-400 mb-1">Load average ({{ health.data.cpu.cores }} ядер)</p>
            <div v-for="l in [
                   { label: '1 мин',  value: health.data.cpu.load1 },
                   { label: '5 мин',  value: health.data.cpu.load5 },
                   { label: '15 мин', value: health.data.cpu.load15 },
                 ]" :key="l.label" class="flex items-center gap-2 mb-1">
              <span class="text-[11px] text-gray-400 w-11 shrink-0">{{ l.label }}</span>
              <div class="flex-1 bg-gray-100 rounded-full h-2 overflow-hidden">
                <div class="h-full rounded-full" :class="loadBarClass(l.value, health.data.cpu.cores)"
                     :style="{ width: loadBarWidth(l.value, health.data.cpu.cores) + '%' }"></div>
              </div>
              <span class="text-xs text-gray-500 w-10 text-right shrink-0">{{ fmtLoad(l.value) }}</span>
            </div>

            <p class="text-xs text-gray-400 mt-3 mb-1">RAM</p>
            <div class="w-full bg-gray-100 rounded-full h-2 mb-1.5 overflow-hidden">
              <div class="h-full rounded-full" :class="diskBarClass(health.data.memory.used_pct)"
                   :style="{ width: (health.data.memory.used_pct ?? 0) + '%' }"></div>
            </div>
            <p class="text-xs text-gray-500 mb-2">{{ fmtBytes(health.data.memory.used_bytes) }} / {{ fmtBytes(health.data.memory.total_bytes) }} ({{ health.data.memory.used_pct }}%)</p>

            <p class="text-xs text-gray-400 mb-1">Swap</p>
            <div class="w-full bg-gray-100 rounded-full h-2 mb-1.5 overflow-hidden">
              <div class="h-full rounded-full" :class="diskBarClass(swapPct())"
                   :style="{ width: (swapPct() ?? 0) + '%' }"></div>
            </div>
            <p class="text-xs text-gray-500 mb-2">{{ fmtBytes(health.data.memory.swap_used_bytes) }} / {{ fmtBytes(health.data.memory.swap_total_bytes) }} ({{ swapPct() }}%)</p>

            <p><span class="text-xs text-gray-400">Аптайм: </span>{{ fmtUptime(health.data.uptime) }}</p>
          </div>
        </div>

        <!-- RAID -- показывается только если на сервере есть аппаратный контроллер (см. raid-snapshot.py) -->
        <div v-if="health.data.raid" class="bg-white border border-gray-200 rounded-xl p-3.5">
          <h3 class="font-medium text-sm text-gray-700 mb-2">🗃 RAID</h3>
          <div v-for="ctrl in health.data.raid.controllers" :key="ctrl.model" class="mb-3 last:mb-0">
            <p class="text-xs font-medium text-gray-700 mb-1.5">{{ ctrl.model }}</p>
            <div class="flex flex-wrap gap-x-4 gap-y-1 mb-1.5 text-xs">
              <span><span class="text-gray-400">Контроллер: </span>
                <span :class="ctrl.controller_status === 'OK' ? 'text-green-600' : 'text-red-600'" class="font-medium">{{ ctrl.controller_status ?? '—' }}</span>
              </span>
              <span><span class="text-gray-400">Кэш: </span>
                <span :class="ctrl.cache_status === 'Enabled' ? 'text-green-600' : 'text-amber-600'" class="font-medium">{{ ctrl.cache_status ?? '—' }}</span>
              </span>
              <span><span class="text-gray-400">Батарея: </span>
                <span :class="(ctrl.battery_status || '').includes('Fail') ? 'text-red-600' : 'text-green-600'" class="font-medium">{{ ctrl.battery_status ?? '—' }}</span>
              </span>
            </div>
            <p v-if="ctrl.cache_status_details" class="text-[11px] text-gray-400 mb-2">{{ ctrl.cache_status_details }}</p>

            <div v-for="arr in ctrl.arrays" :key="arr.name" class="mb-2 last:mb-0">
              <p class="text-xs text-gray-500 mb-1">
                Массив {{ arr.name }} —
                <span :class="arr.status === 'OK' ? 'text-green-600' : 'text-red-600'" class="font-medium">{{ arr.status ?? '—' }}</span>
                <span v-if="arr.raid_level" class="text-gray-400">, RAID {{ arr.raid_level }}</span>
              </p>
              <table class="w-full text-xs">
                <thead>
                  <tr class="text-gray-400">
                    <th class="text-left font-normal pb-1">Диск</th>
                    <th class="text-left font-normal pb-1">Модель</th>
                    <th class="text-right font-normal pb-1">Размер</th>
                    <th class="text-right font-normal pb-1">Темп.</th>
                    <th class="text-right font-normal pb-1">Статус</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                  <tr v-for="pd in arr.physical_drives" :key="pd.id">
                    <td class="py-1 font-mono text-gray-700">{{ pd.id }}</td>
                    <td class="py-1 text-gray-600">{{ pd.model ?? '—' }}</td>
                    <td class="py-1 text-right text-gray-500 tabular-nums whitespace-nowrap">{{ pd.size ?? '—' }}</td>
                    <td class="py-1 text-right text-gray-500 tabular-nums whitespace-nowrap">{{ pd.temp_c ? pd.temp_c + '°C' : '—' }}</td>
                    <td class="py-1 text-right">
                      <span :class="pd.status === 'OK' ? 'text-green-600' : 'text-red-600'" class="font-medium">{{ pd.status ?? '—' }}</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
          <p class="text-[11px] text-gray-400 mt-1">Снимок RAID обновляется раз в 15 мин, на {{ fmtSnapshotTime(health.data.raid.snapshot_at) }}</p>
        </div>

        <!-- CPU/RAM -- график за последний час -->
        <div class="bg-white border border-gray-200 rounded-xl p-3.5">
          <div class="flex items-center justify-between mb-2 flex-wrap gap-2">
            <h3 class="font-medium text-sm text-gray-700">📈 CPU / RAM — последний час</h3>
            <div class="flex items-center gap-3 text-xs text-gray-500">
              <span class="flex items-center gap-1"><span class="inline-block w-3 h-0.5" style="background:#2a78d6"></span>CPU (% от ядер)</span>
              <span class="flex items-center gap-1"><span class="inline-block w-3 h-0.5" style="background:#eb6834"></span>RAM</span>
            </div>
          </div>

          <div v-if="historyPoints.length < 2" class="text-xs text-gray-400 py-10 text-center">
            Копится история (снимок раз в минуту) — график заполнится в течение часа
          </div>

          <div v-else class="relative">
            <svg :viewBox="`0 0 ${CHART_W} ${CHART_H}`" preserveAspectRatio="none" class="w-full" style="aspect-ratio: 640 / 200; max-height: 260px"
                 @mousemove="onChartMove" @mouseleave="onChartLeave">
              <g v-for="g in chart.gridY" :key="g.label">
                <line :x1="34" :x2="CHART_W - 12" :y1="g.y" :y2="g.y" stroke="#e5e7eb" stroke-width="1" />
                <text :x="30" :y="g.y + 3" text-anchor="end" font-size="9" fill="#9ca3af">{{ g.label }}%</text>
              </g>
              <text v-for="(t, i) in chart.xTicks" :key="i" :x="t.x" :y="CHART_H - 4" text-anchor="middle" font-size="9" fill="#9ca3af">{{ t.label }}</text>

              <path :d="chart.memPath" fill="none" stroke="#eb6834" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
              <path :d="chart.cpuPath" fill="none" stroke="#2a78d6" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />

              <template v-if="hoverCpu">
                <line :x1="hoverCpu.x" :x2="hoverCpu.x" :y1="14" :y2="CHART_H - 26" stroke="#9ca3af" stroke-width="1" stroke-dasharray="2,2" />
                <circle :cx="hoverMem.x" :cy="hoverMem.y" r="4" fill="#eb6834" stroke="white" stroke-width="2" />
                <circle :cx="hoverCpu.x" :cy="hoverCpu.y" r="4" fill="#2a78d6" stroke="white" stroke-width="2" />
              </template>
            </svg>

            <div v-if="hoverCpu" class="absolute top-1 bg-white border border-gray-200 rounded-lg shadow-sm px-2.5 py-1.5 text-xs pointer-events-none whitespace-nowrap"
                 :style="{ left: Math.min(82, Math.max(0, hoverCpu.x / CHART_W * 100)) + '%' }">
              <div class="text-gray-400 mb-0.5">{{ fmtHistTime(hoverCpu.ts) }}</div>
              <div><span class="font-medium text-gray-700">{{ hoverCpu.value.toFixed(1) }}%</span> <span class="text-gray-400">CPU</span></div>
              <div><span class="font-medium text-gray-700">{{ hoverMem.value.toFixed(1) }}%</span> <span class="text-gray-400">RAM</span></div>
            </div>
          </div>
        </div>

        <!-- Сервисы -->
        <div class="bg-white border border-gray-200 rounded-xl p-3.5">
          <h3 class="font-medium text-sm text-gray-700 mb-2">🧩 Сервисы</h3>
          <div class="grid grid-cols-3 gap-2">
            <div v-for="svc in health.data.services" :key="svc.name" class="flex items-center gap-1.5 text-sm">
              <span class="w-2 h-2 rounded-full shrink-0" :class="svc.active ? 'bg-green-500' : 'bg-red-500'"></span>
              {{ svc.name }}
            </div>
          </div>
        </div>

        <!-- Бэкапы -->
        <div class="bg-white border border-gray-200 rounded-xl p-3.5">
          <h3 class="font-medium text-sm text-gray-700 mb-2">🗄 Бэкапы</h3>
          <div v-if="!health.data.backups?.length" class="text-xs text-gray-400">Не найдены</div>
          <table v-else class="w-full text-xs">
            <tbody class="divide-y divide-gray-50">
              <tr v-for="b in health.data.backups" :key="b.name">
                <td class="py-1 pr-3 font-mono text-gray-700">{{ b.name }}</td>
                <td class="py-1 pr-3 text-gray-500 text-right tabular-nums whitespace-nowrap">{{ fmtBytes(b.size) }}</td>
                <td class="py-1 text-gray-400 text-right whitespace-nowrap">{{ fmtBackupDate(b.mtime) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </div>

    <!-- ══ МОДАЛКИ ══════════════════════════════════════════════════ -->

    <!-- Тип заявки -->
    </div><!-- end settings card -->

    <Modal v-if="showTypeModal" :title="editingType ? 'Редактировать тип' : 'Новый тип'" @close="closeTypeModal">
      <form @submit.prevent="submitType" class="space-y-4">
        <div>
          <label class="field-label">Название *</label>
          <input v-model="typeForm.name" required class="field-input" />
        </div>
        <div>
          <label class="field-label">Цвет</label>
          <input v-model="typeForm.color" type="color" class="h-10 w-20 rounded cursor-pointer border border-gray-200" />
        </div>
        <label class="flex items-center gap-2 text-sm cursor-pointer">
          <input type="checkbox" v-model="typeForm.is_active" class="rounded" /> Активен
        </label>
        <label class="flex items-center gap-2 text-sm cursor-pointer">
          <input type="checkbox" v-model="typeForm.allows_promotion" class="rounded" /> Разрешить акции при закрытии
        </label>
        <div class="flex justify-end gap-3 pt-2">
          <button type="button" @click="closeTypeModal" class="btn-outline text-sm">Отмена</button>
          <button class="btn-primary text-sm">{{ editingType ? 'Сохранить' : 'Создать' }}</button>
        </div>
      </form>
    </Modal>

    <!-- Акция -->
    <Modal v-if="showPromotionModal" :title="editingPromotion ? 'Редактировать акцию' : 'Новая акция'" @close="closePromotionModal">
      <form @submit.prevent="submitPromotion" class="space-y-4">
        <div>
          <label class="field-label">Название *</label>
          <input v-model="promotionForm.name" required class="field-input" placeholder="Летняя акция 500" />
        </div>
        <div>
          <label class="field-label">Фиксированная цена для абонента, ₽ *</label>
          <input v-model="promotionForm.price" required type="number" min="0" step="0.01" class="field-input" />
        </div>
        <label class="flex items-center gap-2 text-sm cursor-pointer">
          <input type="checkbox" v-model="promotionForm.is_active" class="rounded" /> Активна
        </label>
        <div v-if="promotionErrors" class="text-xs text-red-600">{{ promotionErrors }}</div>
        <div class="flex justify-end gap-3 pt-2">
          <button type="button" @click="closePromotionModal" class="btn-outline text-sm">Отмена</button>
          <button class="btn-primary text-sm">{{ editingPromotion ? 'Сохранить' : 'Создать' }}</button>
        </div>
      </form>
    </Modal>

    <!-- Статус заявки -->
    <Modal v-if="showStatusModal" :title="editingStatus ? 'Редактировать статус' : 'Новый статус'" @close="closeStatusModal">
      <form @submit.prevent="submitStatus" class="space-y-4">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="field-label">Название *</label>
            <input v-model="statusForm.name" required class="field-input" />
          </div>
          <div>
            <label class="field-label">Slug * (латиница, _)</label>
            <input v-model="statusForm.slug" required class="field-input" placeholder="in_progress" />
          </div>
        </div>
        <div>
          <label class="field-label">Цвет</label>
          <input v-model="statusForm.color" type="color" class="h-10 w-20 rounded cursor-pointer border border-gray-200" />
        </div>
        <div class="flex gap-4 flex-wrap">
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" v-model="statusForm.is_final" class="rounded" /> Финальный
          </label>
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" v-model="statusForm.requires_comment" class="rounded" /> Требует комментарий
          </label>
          <label class="flex items-center gap-2 text-sm cursor-pointer">
            <input type="checkbox" v-model="statusForm.is_active" class="rounded" /> Активен
          </label>
        </div>
        <div class="flex justify-end gap-3 pt-2">
          <button type="button" @click="closeStatusModal" class="btn-outline text-sm">Отмена</button>
          <button class="btn-primary text-sm">{{ editingStatus ? 'Сохранить' : 'Создать' }}</button>
        </div>
      </form>
    </Modal>

    <!-- Пользователь -->
    <Modal v-if="showUserModal" size="xl" :title="editingUser ? 'Редактировать пользователя' : 'Новый пользователь'" @close="closeUserModal">
      <form @submit.prevent="submitUser" class="space-y-4">
        <div class="grid grid-cols-[1fr_210px] gap-5">

          <!-- Левая колонка: все настройки -->
          <div class="space-y-3">
            <!-- ФИО + Логин -->
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="field-label">Фамилия Имя *</label>
                <input v-model="userForm.name" required class="field-input" placeholder="Иванов Иван" />
              </div>
              <div>
                <label class="field-label">Логин *</label>
                <input v-model="userForm.login" required class="field-input" placeholder="ivanov" autocomplete="off" />
              </div>
            </div>
            <!-- Телефон + Роль -->
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="field-label">Телефон</label>
                <input v-model="userForm.phone" class="field-input" placeholder="+7..." />
              </div>
              <div>
                <label class="field-label">Роль *</label>
                <select v-model="userForm.role_id" required class="field-input">
                  <option value="">— Выбрать роль —</option>
                  <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
                </select>
              </div>
            </div>
            <div v-if="editingUser?.description">
              <p class="field-label">Описание</p>
              <p class="whitespace-pre-line text-sm text-gray-600">{{ editingUser.description }}</p>
            </div>
            <!-- Отдел -- орг.единица, НЕ то же самое, что роль (см. Department.php):
                 у Администратора отдел не выводится из роли автоматически -->
            <div>
              <label class="field-label">Отдел</label>
              <select v-model="userForm.department_id" class="field-input">
                <option value="">— Не указан —</option>
                <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
              </select>
            </div>
            <!-- Бригада -->
            <div>
              <label class="field-label">Бригада</label>
              <select v-model="userForm.brigade_id" class="field-input">
                <option value="">— Не в бригаде —</option>
                <option v-for="b in brigades" :key="b.id" :value="b.id">{{ b.name }}</option>
              </select>
            </div>
            <!-- Пароль + Повтор -->
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="field-label">{{ editingUser ? 'Новый пароль (если нужно сменить)' : 'Пароль *' }}</label>
                <input v-model="userForm.password" type="password"
                       :required="!editingUser"
                       autocomplete="new-password"
                       class="field-input"
                       :placeholder="editingUser ? 'Оставьте пустым — не изменится' : 'Минимум 8 символов'" />
              </div>
              <div>
                <label class="field-label">Повтор пароля</label>
                <input v-model="userForm.password_confirmation" type="password"
                       autocomplete="new-password"
                       class="field-input" />
              </div>
            </div>

            <!-- Уведомления -->
            <div class="space-y-2">
              <label class="field-label">Уведомления</label>

              <!-- Email -->
              <div class="flex items-center gap-2 rounded-xl border border-gray-200 px-3 py-2">
                <input type="checkbox" v-model="userForm.notify_email" class="rounded shrink-0" />
                <span class="text-sm font-medium w-16 shrink-0">Email</span>
                <input v-model="userForm.email" type="email" class="field-input flex-1 min-w-0" placeholder="email@example.com" autocomplete="off" />
                <button v-if="editingUser" type="button" @click="sendTestNotify('email')"
                        :disabled="!!testNotifyLoading"
                        class="text-xs text-blue-500 hover:text-blue-700 border border-blue-200 hover:border-blue-400 rounded px-2 py-1 transition-colors disabled:opacity-40 shrink-0">
                  {{ testNotifyLoading === 'email' ? '…' : 'Тест' }}
                </button>
              </div>

              <!-- Telegram -->
              <div class="flex items-center gap-2 rounded-xl border border-gray-200 px-3 py-2">
                <input type="checkbox" v-model="userForm.notify_telegram" class="rounded shrink-0" />
                <span class="text-sm font-medium w-16 shrink-0">Telegram</span>
                <input v-model="userForm.telegram_chat_id" class="field-input flex-1 min-w-0" placeholder="Chat ID: 123456789" autocomplete="off" />
                <a href="https://t.me/userinfobot" target="_blank" title="Узнать свой ID" class="shrink-0 text-base leading-none opacity-60 hover:opacity-100 transition-opacity">ℹ️</a>
                <button v-if="editingUser && userForm.notify_telegram" type="button" @click="sendTestNotify('telegram')"
                        :disabled="!!testNotifyLoading"
                        class="text-xs text-blue-500 hover:text-blue-700 border border-blue-200 hover:border-blue-400 rounded px-2 py-1 transition-colors disabled:opacity-40 shrink-0">
                  {{ testNotifyLoading === 'telegram' ? '…' : 'Тест' }}
                </button>
              </div>

              <!-- Max -->
              <div class="flex items-center gap-2 rounded-xl border border-gray-200 px-3 py-2">
                <input type="checkbox" v-model="userForm.notify_max" class="rounded shrink-0" />
                <span class="text-sm font-medium w-16 shrink-0">Max</span>
                <input v-model="userForm.max_chat_id" class="field-input flex-1 min-w-0" placeholder="ID в Max" autocomplete="off" />
                <a href="https://max.ru/id380124799522_1_bot" target="_blank" title="Узнать свой ID" class="shrink-0 text-base leading-none opacity-60 hover:opacity-100 transition-opacity">ℹ️</a>
                <button v-if="editingUser && userForm.notify_max" type="button" @click="sendTestNotify('max')"
                        :disabled="!!testNotifyLoading"
                        class="text-xs text-blue-500 hover:text-blue-700 border border-blue-200 hover:border-blue-400 rounded px-2 py-1 transition-colors disabled:opacity-40 shrink-0">
                  {{ testNotifyLoading === 'max' ? '…' : 'Тест' }}
                </button>
              </div>

              <!-- Уведомления на выходных -->
              <label class="flex items-center gap-2 text-sm cursor-pointer px-1">
                <input type="checkbox" v-model="userForm.notify_on_days_off" class="rounded" />
                <span>Получать уведомления в выходные дни</span>
              </label>

              <div v-if="testNotifyResult"
                   :class="['text-xs px-3 py-1.5 rounded-lg', testNotifyResult.ok ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700']">
                {{ testNotifyResult.ok ? '✓' : '✗' }} {{ testNotifyResult.message }}
              </div>
            </div>
            <label v-if="editingUser" class="flex items-center gap-2 text-sm cursor-pointer">
              <input type="checkbox" v-model="userForm.is_active" class="rounded" /> Активен
            </label>
          </div>

          <!-- Правая колонка: территории -->
          <div class="flex flex-col">
            <label class="field-label">Территории</label>
            <div v-if="roleSeesEverything"
                 class="border border-gray-200 rounded-xl p-3 flex-1 min-h-48 flex items-center justify-center text-center">
              <p class="text-sm text-gray-500">🌐 Эта роль всегда видит все территории<br />(заявки, акты, адреса) — выбор недоступен</p>
            </div>
            <div v-else class="border border-gray-200 rounded-xl p-3 overflow-y-auto space-y-1 flex-1 min-h-48">
              <label v-for="t in territories" :key="t.id"
                     class="flex items-center gap-2 text-sm p-1 hover:bg-gray-50 rounded"
                     :class="inheritedTerritoryIds.has(t.id) ? 'cursor-help' : 'cursor-pointer'"
                     :title="inheritedTerritoryIds.has(t.id) ? `Унаследовано от бригады «${inheritedBrigadeName}» — снять галочку нельзя, пока состоит в этой бригаде` : ''">
                <input type="checkbox"
                       :checked="userForm.territory_ids.includes(t.id) || inheritedTerritoryIds.has(t.id)"
                       :disabled="inheritedTerritoryIds.has(t.id)"
                       @change="toggleTerritory(t.id, $event.target.checked)"
                       class="rounded" />
                {{ t.name }}
                <span v-if="inheritedTerritoryIds.has(t.id)" class="text-[10px] text-gray-400">(от бригады)</span>
              </label>
              <p v-if="!territories.length" class="text-xs text-gray-400">Нет территорий</p>
            </div>
          </div>
        </div>

        <div v-if="userForm.errors && Object.keys(userForm.errors).length"
             class="bg-red-50 border border-red-200 rounded-xl p-3 text-sm text-red-700">
          <p v-for="(err, field) in userForm.errors" :key="field">{{ err }}</p>
        </div>
        <div class="flex justify-end gap-3 pt-2 border-t border-gray-100">
          <button type="button" @click="closeUserModal" class="btn-outline text-sm">Отмена</button>
          <button :disabled="userForm.processing" class="btn-primary text-sm">
            {{ editingUser ? 'Сохранить' : 'Создать' }}
          </button>
        </div>
      </form>
    </Modal>

    <!-- Роль -->
    <Modal v-if="showRoleModal" title="Редактировать роль" @close="showRoleModal = false">
      <form @submit.prevent="submitRole" class="space-y-4">
        <div>
          <label class="field-label">Название роли</label>
          <input v-model="roleForm.name" required class="field-input" />
        </div>

        <!-- Группы прав -->
        <div class="space-y-3 max-h-[60vh] overflow-y-auto pr-1">
          <div v-for="group in permissionGroups" :key="group.key"
               class="border border-gray-200 rounded-xl overflow-hidden">
            <!-- Заголовок группы -->
            <div class="flex items-center justify-between px-4 py-2.5 bg-gray-50 border-b border-gray-200">
              <div class="flex items-center gap-2">
                <span>{{ group.icon }}</span>
                <span class="font-medium text-sm text-gray-700">{{ group.label }}</span>
              </div>
              <div class="flex gap-3">
                <button type="button" @click="selectGroup(group, true)"
                        class="text-xs text-blue-600 hover:text-blue-800">Все</button>
                <button type="button" @click="selectGroup(group, false)"
                        class="text-xs text-gray-400 hover:text-gray-600">Снять</button>
              </div>
            </div>
            <!-- Права группы -->
            <div class="grid grid-cols-2 gap-0 divide-y divide-gray-100">
              <label v-for="perm in group.permissions" :key="perm.key"
                     class="flex items-center gap-2.5 px-4 py-2 hover:bg-blue-50
                            cursor-pointer transition-colors text-sm"
                     :class="{ 'col-span-2': perm.wide }">
                <input type="checkbox"
                       :value="perm.key"
                       :checked="roleForm.permissions.includes(perm.key) || roleForm.permissions.includes('*')"
                       :disabled="roleForm.permissions.includes('*') && perm.key !== '*'"
                       @change="togglePerm(perm.key, $event.target.checked)"
                       class="rounded w-4 h-4 text-blue-600" />
                <div>
                  <p class="text-sm font-medium text-gray-700">{{ perm.label }}</p>
                  <p class="text-xs text-gray-400">{{ perm.desc }}</p>
                </div>
              </label>
            </div>
          </div>
        </div>

        <!-- Итог -->
        <div class="bg-gray-50 rounded-xl px-4 py-2.5 text-xs text-gray-500">
          Активных прав: <span class="font-medium text-blue-600">{{ roleForm.permissions.length }}</span>
          <span v-if="roleForm.permissions.includes('*')" class="ml-2 text-amber-600 font-medium">
            ⚠ Полный доступ (все права)
          </span>
        </div>

        <div class="flex justify-end gap-3 pt-2">
          <button type="button" @click="showRoleModal = false" class="btn-outline text-sm">Отмена</button>
          <button class="btn-primary text-sm">Сохранить</button>
        </div>
      </form>
    </Modal>

    <!-- Модалка участка -->
    <Modal v-if="showServiceModal" :title="editingService ? 'Редактировать участок' : 'Новый участок'" @close="closeServiceModal">
      <form @submit.prevent="submitService" class="space-y-4">
        <div>
          <label class="field-label">Название *</label>
          <input v-model="serviceForm.name" required class="field-input" placeholder="Интернет, КТВ..." />
        </div>
        <div>
          <label class="field-label">Цвет</label>
          <input v-model="serviceForm.color" type="color" class="h-10 w-20 rounded cursor-pointer border border-gray-200" />
        </div>
        <label class="flex items-center gap-2 text-sm cursor-pointer">
          <input type="checkbox" v-model="serviceForm.is_active" class="rounded" /> Активен
        </label>
        <div class="flex justify-end gap-3 pt-2">
          <button type="button" @click="closeServiceModal" class="btn-outline text-sm">Отмена</button>
          <button class="btn-primary text-sm">{{ editingService ? 'Сохранить' : 'Создать' }}</button>
        </div>
      </form>
    </Modal>

    <!-- Модалка отдела -->
    <Modal v-if="showDepartmentModal" :title="editingDepartment ? 'Редактировать отдел' : 'Новый отдел'" @close="closeDepartmentModal">
      <form @submit.prevent="submitDepartment" class="space-y-4">
        <div>
          <label class="field-label">Название *</label>
          <input v-model="departmentForm.name" required class="field-input" placeholder="Абонотдел, ТП..." />
        </div>
        <div>
          <label class="field-label">Сокращение для бейджа *</label>
          <input v-model="departmentForm.short_name" required maxlength="10" class="field-input" placeholder="АО, ТП, Мон..." />
        </div>
        <div>
          <label class="field-label">Цвет</label>
          <input v-model="departmentForm.color" type="color" class="h-10 w-20 rounded cursor-pointer border border-gray-200" />
        </div>
        <div class="flex justify-end gap-3 pt-2">
          <button type="button" @click="closeDepartmentModal" class="btn-outline text-sm">Отмена</button>
          <button class="btn-primary text-sm">{{ editingDepartment ? 'Сохранить' : 'Создать' }}</button>
        </div>
      </form>
    </Modal>

  <!-- Модалка территории -->
  <Modal v-if="showTerritoryModal"
         :title="editingTerritory ? 'Редактировать территорию' : 'Новая территория'"
         @close="showTerritoryModal = false">
    <form @submit.prevent="submitTerritory" class="space-y-4">
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Название *</label>
        <input v-model="territoryForm.name" required
               class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm
                      focus:outline-none focus:ring-2 focus:ring-blue-500/30" />
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Описание</label>
        <textarea v-model="territoryForm.description" rows="2"
                  class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm resize-none
                         focus:outline-none focus:ring-2 focus:ring-blue-500/30"></textarea>
      </div>
      <div class="flex justify-end gap-2 pt-2 border-t border-gray-100">
        <button type="button" @click="showTerritoryModal = false"
                class="px-4 py-2 text-sm border border-gray-200 rounded-xl hover:bg-gray-50 text-gray-600">
          Отмена
        </button>
        <button type="submit"
                class="px-4 py-2 text-sm bg-blue-600 hover:bg-blue-700 text-white rounded-xl font-medium">
          Сохранить
        </button>
      </div>
    </form>
  </Modal>

  </AppLayout>
    <!-- ── Модалка безопасности ── -->
    <Modal v-if="securityModal.show" @close="securityModal.show = false" size="xl">
      <template #title>Безопасность входа</template>
      <div class="flex border-b border-gray-200 mb-4">
        <button @click="securityModal.tab = 'blocked'"
                class="px-4 py-2 text-sm font-medium border-b-2 transition-colors"
                :class="securityModal.tab === 'blocked' ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700'">
          Заблокированные IP
          <span v-if="securityModal.data?.blocked?.length" class="ml-1.5 bg-red-100 text-red-700 text-xs rounded-full px-1.5 py-0.5">{{ securityModal.data.blocked.length }}</span>
        </button>
        <button @click="securityModal.tab = 'log'"
                class="px-4 py-2 text-sm font-medium border-b-2 transition-colors"
                :class="securityModal.tab === 'log' ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700'">
          Журнал попыток
        </button>
      </div>
      <div v-if="securityModal.loading" class="py-10 text-center text-gray-400">Загрузка...</div>
      <div v-else-if="securityModal.tab === 'blocked'">
        <div v-if="!securityModal.data?.blocked?.length" class="py-8 text-center text-gray-400 text-sm">Заблокированных IP нет</div>
        <table v-else class="w-full text-sm">
          <thead><tr class="border-b border-gray-100 text-xs text-gray-500 text-left">
            <th class="pb-2 pr-4">IP</th><th class="pb-2 pr-4">Причина</th><th class="pb-2 pr-4">Заблокирован</th><th class="pb-2 pr-4">Истекает</th><th class="pb-2"></th>
          </tr></thead>
          <tbody class="divide-y divide-gray-50">
            <tr v-for="b in securityModal.data.blocked" :key="b.id">
              <td class="py-2 pr-4 font-mono font-medium">{{ b.ip }}</td>
              <td class="py-2 pr-4 text-gray-500">{{ b.auto_blocked ? 'Авто (перебор)' : 'Вручную' }}</td>
              <td class="py-2 pr-4 text-gray-500">{{ b.created_at }}</td>
              <td class="py-2 pr-4 text-gray-500">{{ b.blocked_until ?? '—' }}</td>
              <td class="py-2">
                <button @click="unblockIp(b.ip)" class="text-xs text-red-600 hover:text-red-800 border border-red-200 rounded px-2 py-0.5 hover:bg-red-50 transition-colors">Разблокировать</button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else-if="securityModal.tab === 'log'">
        <div v-if="!securityModal.data?.attempts?.length" class="py-8 text-center text-gray-400 text-sm">Попыток входа нет</div>
        <div v-else class="overflow-auto max-h-[60vh]">
          <table class="w-full text-xs">
            <thead class="sticky top-0 bg-white"><tr class="border-b border-gray-100 text-gray-500 text-left">
              <th class="pb-2 pr-3 whitespace-nowrap">Время</th><th class="pb-2 pr-3">Метод</th><th class="pb-2 pr-3 font-mono">IP</th><th class="pb-2 pr-3">Логин</th><th class="pb-2 pr-3">Пароль</th><th class="pb-2">Результат</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-50">
              <tr v-for="a in securityModal.data.attempts" :key="a.id" :class="a.caused_block ? 'bg-red-50' : a.success ? 'bg-green-50' : ''">
                <td class="py-1 pr-3 whitespace-nowrap text-gray-500">{{ a.created_at }}</td>
                <td class="py-1 pr-3"><span class="rounded px-1 py-0.5 text-xs font-medium" :class="a.method === 'api' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700'">{{ a.method.toUpperCase() }}</span></td>
                <td class="py-1 pr-3 font-mono">{{ a.ip }}</td>
                <td class="py-1 pr-3 font-medium">{{ a.login ?? '—' }}</td>
                <td class="py-1 pr-3 font-mono text-gray-500">{{ a.password ? (a.password.length > 3 ? a.password.substring(0,2) + '•••' : '•••') : '—' }}</td>
                <td class="py-1">
                  <span v-if="a.was_blocked" class="text-red-600 font-medium">Уже заблокирован</span>
                  <span v-else-if="a.caused_block" class="text-red-600 font-medium">⛔ Заблокировал IP</span>
                  <span v-else-if="a.success" class="text-green-600 font-medium">✓ Успех</span>
                  <span v-else class="text-orange-500">✗ Ошибка</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </Modal>
</template>

<script setup>
import { ref, computed , watch } from 'vue'
import dayjs from 'dayjs'
import { Head, useForm, router } from '@inertiajs/vue3'
import axios from 'axios'
import AppLayout from '@/Components/Layout/AppLayout.vue'
import Modal from '@/Components/UI/Modal.vue'

const props = defineProps({
  lanbillingEnabled: { type: Boolean, default: true },
  ticketTypes:    Array,
  ticketStatuses: Array,
  serviceTypes:   { type: Array, default: () => [] },
  promotions:     { type: Array, default: () => [] },
  users:          { type: Array, default: () => [] },
  roles:          { type: Array, default: () => [] },
  departments:    { type: Array, default: () => [] },
  territories:    { type: Array, default: () => [] },
  territoryAccessMatrix: { type: Array, default: () => [] },
  brigades:       { type: Array, default: () => [] },
  lanbillingConfig:       { type: Object, default: () => ({}) },
  generalSettings:        { type: Object, default: () => ({}) },
  notificationSettings:   { type: Object, default: () => ({}) },
  serviceRequestServices: { type: Array,  default: () => [] },
})

const activeTab = ref('types')
const tabs = [
  { key: 'types',         label: 'Типы заявок' },
  { key: 'svc-list',      label: 'Услуги (запросы)' },
  { key: 'services',      label: 'Участки' },
  { key: 'promotions',    label: 'Акции' },
  { key: 'territories',   label: 'Территории' },
  { key: 'statuses',      label: 'Статусы' },
  { key: 'users',         label: 'Пользователи' },
  { key: 'departments',   label: 'Отделы' },
  { key: 'roles',         label: 'Роли' },
  { key: 'general',       label: 'Общие' },
  { key: 'notifications', label: 'Уведомления' },
  { key: 'lanbilling',    label: 'LANBilling' },
  { key: 'health',        label: 'Здоровье сервера' },
]

// ── Список услуг (Запросы услуг) ────────────────────────────────────
const svcList  = ref(Array.isArray(props.serviceRequestServices) ? [...props.serviceRequestServices] : ['Реальный IP', 'IPTV'])
const svcSaving = ref(false)
watch(() => props.serviceRequestServices, (val) => { if (Array.isArray(val)) svcList.value = [...val] })

function addSvc()              { svcList.value.push('') }
function removeSvc(idx)        { svcList.value.splice(idx, 1) }
function saveSvcList() {
  const clean = svcList.value.map(s => s.trim()).filter(Boolean)
  if (!clean.length) return
  svcSaving.value = true
  router.put(route('settings.service-request-services.update'), { services: clean }, {
    onSuccess: () => { svcList.value = [...clean] },
    onFinish:  () => { svcSaving.value = false },
  })
}

// ── Типы ────────────────────────────────────────────────────────────
const showTypeModal = ref(false)
const editingType   = ref(null)
const typeForm = useForm({ name: '', color: '#3b82f6', is_active: true, allows_promotion: false, sort_order: 0 })

function openTypeModal(t = null) {
  editingType.value = t
  if (t) Object.assign(typeForm, { name: t.name, color: t.color, is_active: t.is_active, allows_promotion: t.allows_promotion })
  else typeForm.reset()
  showTypeModal.value = true
}
function closeTypeModal() { showTypeModal.value = false; editingType.value = null; typeForm.reset() }
function submitType() {
  const opts = { onSuccess: closeTypeModal }
  editingType.value
    ? typeForm.put(route('settings.ticket-types.update', editingType.value.id), opts)
    : typeForm.post(route('settings.ticket-types.store'), opts)
}
function deleteType(t) {
  if (confirm(`Удалить тип «${t.name}»?`)) router.delete(route('settings.ticket-types.destroy', t.id))
}

// ── Акции ────────────────────────────────────────────────────────────
const showPromotionModal = ref(false)
const editingPromotion   = ref(null)
const promotionForm = useForm({ name: '', price: '', is_active: true, sort_order: 0 })
const promotionErrors = ref('')

function openPromotionModal(p = null) {
  editingPromotion.value = p
  if (p) Object.assign(promotionForm, { name: p.name, price: p.price, is_active: p.is_active })
  else promotionForm.reset()
  promotionErrors.value = ''
  showPromotionModal.value = true
}
function closePromotionModal() { showPromotionModal.value = false; editingPromotion.value = null; promotionForm.reset() }
function submitPromotion() {
  const opts = { onSuccess: closePromotionModal, onError: (errs) => { promotionErrors.value = Object.values(errs)[0] ?? 'Ошибка' } }
  editingPromotion.value
    ? promotionForm.put(route('settings.promotions.update', editingPromotion.value.id), opts)
    : promotionForm.post(route('settings.promotions.store'), opts)
}
function deletePromotion(p) {
  if (confirm(`Удалить акцию «${p.name}»?`)) router.delete(route('settings.promotions.destroy', p.id))
}

// ── Статусы ──────────────────────────────────────────────────────────
const showStatusModal = ref(false)
const editingStatus   = ref(null)
const statusForm = useForm({ name: '', slug: '', color: '#6366f1', is_final: false, requires_comment: false, is_active: true })

function openStatusModal(s = null) {
  editingStatus.value = s
  if (s) Object.assign(statusForm, { name: s.name, slug: s.slug, color: s.color, is_final: s.is_final, requires_comment: s.requires_comment, is_active: s.is_active })
  else statusForm.reset()
  showStatusModal.value = true
}
function closeStatusModal() { showStatusModal.value = false; editingStatus.value = null; statusForm.reset() }
function submitStatus() {
  const opts = { onSuccess: closeStatusModal }
  editingStatus.value
    ? statusForm.put(route('settings.ticket-statuses.update', editingStatus.value.id), opts)
    : statusForm.post(route('settings.ticket-statuses.store'), opts)
}
function deleteStatus(s) {
  if (confirm(`Удалить статус «${s.name}»?`)) router.delete(route('settings.ticket-statuses.destroy', s.id))
}

// ── Пользователи ─────────────────────────────────────────────────────
const activityChannels = [
  { key: 'web',    label: 'Веб',   icon: '🌐' },
  { key: 'webapp', label: 'Прил.', icon: '📱' },
  { key: 'api',    label: 'API',   icon: '🔌' },
]

function formatLastSeen(dt) {
  if (!dt) return null
  const d = dayjs(dt)
  const diffMin = dayjs().diff(d, 'minute')
  if (diffMin < 1)  return 'сейчас'
  if (diffMin < 60) return `${diffMin}м`
  const diffHours = dayjs().diff(d, 'hour')
  if (diffHours < 24) return `${diffHours}ч`
  const diffDays = dayjs().diff(d, 'day')
  if (diffDays < 30) return `${diffDays}д`
  return d.format('DD.MM.YY')
}

const showUserModal = ref(false)
const editingUser        = ref(null)
const testNotifyLoading  = ref(null)
const testNotifyResult   = ref(null)

const userNameFilter = ref('')
const userRoleFilter = ref('')
const userDepartmentFilter = ref('')
const filteredUsers = computed(() => {
  const q = userNameFilter.value.trim().toLowerCase()
  return props.users.filter(u => {
    if (q && !u.name.toLowerCase().includes(q)) return false
    if (userRoleFilter.value && String(u.role_id) !== String(userRoleFilter.value)) return false
    if (userDepartmentFilter.value && String(u.department_id) !== String(userDepartmentFilter.value)) return false
    return true
  })
})
const userForm = useForm({
  name: '', login: '', email: '', phone: '', role_id: '', department_id: '',
  telegram_chat_id: '', max_chat_id: '',
  password: '', password_confirmation: '',
  notify_email: true, notify_telegram: false, notify_max: false, notify_on_days_off: true,
  is_active: true, territory_ids: [], brigade_id: '',
})

// Admin + Оператор ТП/Начальник ТП/ПЭО/Логистика по бизнес-правилам всегда
// видят все территории. У admin это отдельный хардкод-байпас в коде (не
// смотрит в user_territory вообще), у остальных четырёх — бэкенд сам форсит
// все территории при сохранении (см.
// SettingsController::forceAllTerritoriesIfSeesEverything()). Здесь просто
// визуально отражаем это для всех пяти, чтобы не создавать иллюзию выбора.
const ROLE_SLUGS_SEE_EVERYTHING = ['admin', 'operator', 'head_support', 'peo', 'logistics']
const roleSeesEverything = computed(() => {
  const role = props.roles.find(r => r.id === userForm.role_id)
  return ROLE_SLUGS_SEE_EVERYTHING.includes(role?.slug)
})

// Территории выбранной в форме бригады — показываются в списке личных
// территорий отмеченными и заблокированными для снятия (2026-09-29, по
// просьбе пользователя): доступ к ним и так есть через бригаду
// (ActPolicy::scopeMatch), дублировать его отдельной личной записью не
// нужно — при сохранении эти id НЕ попадают в userForm.territory_ids
// (см. toggleTerritory), только реально личные остаются в payload.
const selectedBrigade = computed(() => props.brigades.find(b => b.id === userForm.brigade_id))
const inheritedTerritoryIds = computed(() => new Set((selectedBrigade.value?.territories ?? []).map(t => t.id)))
const inheritedBrigadeName = computed(() => selectedBrigade.value?.name ?? '')

function toggleTerritory(id, checked) {
  if (inheritedTerritoryIds.value.has(id)) return // заблокированный чекбокс, сюда не дойдёт, но на всякий случай
  const idx = userForm.territory_ids.indexOf(id)
  if (checked && idx === -1) userForm.territory_ids.push(id)
  if (!checked && idx !== -1) userForm.territory_ids.splice(idx, 1)
}

function openUserModal(u = null) {
  editingUser.value = u
  if (u) {
    userForm.name              = u.name            ?? ''
    userForm.login             = u.login           ?? ''
    userForm.email             = u.email           ?? ''
    userForm.phone             = u.phone           ?? ''
    userForm.role_id           = u.role_id         ?? ''
    userForm.department_id     = u.department_id   ?? ''
    userForm.telegram_chat_id  = u.telegram_chat_id ?? ''
    userForm.max_chat_id       = u.max_chat_id     ?? ''
    userForm.password          = ''
    userForm.password_confirmation = ''
    userForm.notify_email      = u.notify_email    ?? true
    userForm.notify_telegram   = u.notify_telegram ?? false
    userForm.notify_max           = u.notify_max           ?? false
    userForm.notify_on_days_off   = u.notify_on_days_off ?? true
    userForm.is_active            = u.is_active            ?? true
    userForm.territory_ids     = u.territories?.map(t => t.id) ?? []
    userForm.brigade_id        = u.brigades?.[0]?.id ?? ''
  } else {
    userForm.name = ''; userForm.login = ''; userForm.email = ''
    userForm.phone = ''; userForm.role_id = ''; userForm.department_id = ''
    userForm.telegram_chat_id = ''; userForm.max_chat_id = ''
    userForm.password = ''; userForm.password_confirmation = ''
    userForm.notify_email = true; userForm.notify_telegram = false
    userForm.notify_max = false; userForm.notify_on_days_off = true; userForm.is_active = true
    userForm.territory_ids = []
    userForm.brigade_id = ''
  }
  showUserModal.value = true
}
async function sendTestNotify(channel) {
  if (!editingUser.value) return
  testNotifyLoading.value = channel
  testNotifyResult.value  = null
  try {
    const res = await axios.post(route('settings.users.test-notify', editingUser.value.id), { channel })
    testNotifyResult.value = res.data
  } catch (e) {
    testNotifyResult.value = { ok: false, message: e.response?.data?.message ?? e.message }
  } finally {
    testNotifyLoading.value = null
    setTimeout(() => { testNotifyResult.value = null }, 5000)
  }
}
function closeUserModal() { showUserModal.value = false; editingUser.value = null; testNotifyResult.value = null }
function submitUser() {
  const opts = { onSuccess: closeUserModal }
  editingUser.value
    ? userForm.put(route('settings.users.update', editingUser.value.id), opts)
    : userForm.post(route('settings.users.store'), opts)
}
function toggleBlock(u) {
  if (confirm(`${u.is_active ? 'Заблокировать' : 'Разблокировать'} пользователя «${u.name}»?`)) {
    router.put(route('settings.users.update', u.id), { ...u, is_active: !u.is_active, role_id: u.role_id })
  }
}
function deleteUser(u) {
  if (confirm(`Удалить пользователя «${u.name}»? Это действие необратимо.`)) {
    router.delete(route('settings.users.destroy', u.id))
  }
}

// ── Роли ─────────────────────────────────────────────────────────────
const showRoleModal = ref(false)
const editingRole   = ref(null)
const roleForm = useForm({ name: '', permissions: [] })

// Цвета для ролей
function roleColor(slug) {
  const map = {
    admin:        { bg: 'bg-red-100',    icon: '👑' },
    head_support: { bg: 'bg-purple-100', icon: '🎯' },
    operator:     { bg: 'bg-blue-100',   icon: '🖥️' },
    foreman:      { bg: 'bg-amber-100',  icon: '👷' },
    technician:   { bg: 'bg-green-100',  icon: '🔧' },
  }
  return map[slug] ?? { bg: 'bg-gray-100', icon: '👤' }
}

// Каталог всех прав системы
const permissionGroups = [
  {
    key: 'system', icon: '⚡', label: 'Полный доступ', badgeClass: 'bg-amber-50 border-amber-100 text-amber-700',
    permissions: [
      { key: '*', label: 'Суперадминистратор', desc: 'Все права без ограничений', wide: true },
    ]
  },
  {
    key: 'tickets', icon: '📋', label: 'Заявки', badgeClass: 'bg-blue-50 border-blue-100 text-blue-700',
    permissions: [
      { key: 'tickets.view',    label: 'Просмотр заявок',       desc: 'Видеть список и карточки заявок' },
      { key: 'tickets.create',  label: 'Создание заявок',       desc: 'Создавать новые заявки' },
      { key: 'tickets.update',  label: 'Редактирование заявок', desc: 'Изменять данные заявки' },
      { key: 'tickets.delete',  label: 'Удаление заявок',       desc: 'Удалять заявки' },
      { key: 'tickets.assign',  label: 'Назначение бригады',    desc: 'Назначать бригаду на заявку' },
      { key: 'tickets.start',   label: 'Взятие в работу',       desc: 'Переводить заявку в статус "В работу"' },
      { key: 'tickets.pause',   label: 'Приостановка заявок',   desc: 'Приостанавливать выполнение заявки' },
      { key: 'tickets.close',   label: 'Закрытие заявок',       desc: 'Закрывать и отменять заявки' },
      { key: 'tickets.comment', label: 'Комментарии к заявкам', desc: 'Добавлять комментарии к заявкам' },
    ]
  },
  {
    key: 'addresses', icon: '📍', label: 'Адреса', badgeClass: 'bg-green-50 border-green-100 text-green-700',
    permissions: [
      { key: 'addresses.view',   label: 'Просмотр адресов',       desc: 'Просматривать базу адресов' },
      { key: 'addresses.create', label: 'Добавление адресов',     desc: 'Добавлять новые адреса' },
      { key: 'addresses.update', label: 'Редактирование адресов', desc: 'Редактировать адреса' },
      { key: 'addresses.delete', label: 'Удаление адресов',       desc: 'Удалять адреса' },
      { key: 'addresses.import', label: 'Импорт адресов',         desc: 'Импортировать адреса из файла' },
    ]
  },
  {
    key: 'calendar', icon: '📅', label: 'Календарь', badgeClass: 'bg-purple-50 border-purple-100 text-purple-700',
    permissions: [
      { key: 'calendar.view', label: 'Просмотр календаря', desc: 'Видеть календарь заявок' },
    ]
  },
  {
    key: 'acts', icon: '📝', label: 'Акты', badgeClass: 'bg-indigo-50 border-indigo-100 text-indigo-700',
    permissions: [
      { key: 'acts.view',               label: 'Просмотр актов',            desc: 'Видеть список и карточки актов' },
      { key: 'acts.foreman_review',     label: 'Утверждение актов',         desc: 'Утверждать состав акта как бригадир, редактировать материалы до утверждения' },
      { key: 'acts.process_peo',        label: 'Обработка актов (ПЭО)',     desc: 'Отмечать акт проведённым со стороны ПЭО' },
      { key: 'acts.process_logistics',  label: 'Обработка актов (Логистика)', desc: 'Отмечать акт проведённым со стороны Логистики' },
      { key: 'acts.process_subscriber_dept', label: 'Виза актов (Абонотдел)', desc: 'Ставить визу со стороны Абонотдела (независимо от ПЭО/Логистики)' },
      { key: 'acts.complete',           label: 'Завершение актов',          desc: 'Отправлять акт в архив со стороны Абонотдела, когда проведены все требуемые стороны' },
      { key: 'acts.cancel',             label: 'Отмена актов',              desc: 'Отменять акт (абонент отказался от оплаты/услуг) — данные акта сохраняются, в архив не уходит' },
    ]
  },
  {
    key: 'surveys', icon: '📞', label: 'Опросы абонентов', badgeClass: 'bg-teal-50 border-teal-100 text-teal-700',
    permissions: [
      { key: 'surveys.conduct', label: 'Проведение опросов',  desc: 'Вкладка «Опросы» в Актах: звонить абонентам после подключения, ставить оценки, отмечать «не дозвонился»/отказ' },
      { key: 'surveys.manage',  label: 'Настройка опросов',   desc: 'Вкладка «Настройки опроса» в Актах: вопросы, к каким актам нужен опрос, срок звонка' },
    ]
  },
  {
    key: 'reports', icon: '📊', label: 'Отчёты', badgeClass: 'bg-pink-50 border-pink-100 text-pink-700',
    permissions: [
      { key: 'reports.view', label: 'Просмотр отчётов', desc: 'Видеть раздел Отчёты, включая отчёт по расходу материалов во вкладке Акты' },
    ]
  },
  {
    key: 'calls', icon: '📞', label: 'Звонки', badgeClass: 'bg-cyan-50 border-cyan-100 text-cyan-700',
    permissions: [
      { key: 'calls.view', label: 'Просмотр звонков', desc: 'Видеть раздел Звонки — журнал входящих звонков и данные IVR' },
    ]
  },
  {
    key: 'settings', icon: '⚙️', label: 'Настройки', badgeClass: 'bg-gray-50 border-gray-200 text-gray-700',
    permissions: [
      { key: 'settings.view',          label: 'Просмотр настроек',      desc: 'Видеть раздел настроек' },
      { key: 'settings.edit',          label: 'Редактирование настроек', desc: 'Изменять настройки системы' },
      { key: 'users.operators.create', label: 'Создание операторов',    desc: 'Добавлять операторов и диспетчеров' },
      { key: 'users.operators.delete', label: 'Удаление операторов',    desc: 'Удалять операторов и диспетчеров' },
    ]
  },
  {
    key: 'materials', icon: '📦', label: 'Расходные материалы', badgeClass: 'bg-teal-50 border-teal-100 text-teal-700',
    permissions: [
      { key: 'materials.view',   label: 'Просмотр материалов',   desc: 'Видеть справочник материалов' },
      { key: 'materials.manage', label: 'Управление материалами', desc: 'Добавлять и редактировать материалы' },
    ]
  },
  {
    key: 'brigades', icon: '👷', label: 'Бригады и территории', badgeClass: 'bg-amber-50 border-amber-100 text-amber-700',
    permissions: [
      { key: 'brigades.view',      label: 'Просмотр бригад',      desc: 'Видеть список бригад' },
      { key: 'brigades.manage',    label: 'Управление бригадами', desc: 'Создавать и редактировать бригады' },
      { key: 'territories.view',   label: 'Просмотр участков',    desc: 'Видеть список участков' },
      { key: 'territories.manage', label: 'Управление участками', desc: 'Создавать и редактировать участки' },
    ]
  },
]

function openRoleModal(r) {
  editingRole.value = r
  roleForm.name        = r.name
  roleForm.permissions = Array.isArray(r.permissions) ? [...r.permissions] : []
  showRoleModal.value  = true
}

function togglePerm(key, checked) {
  if (checked) {
    if (!roleForm.permissions.includes(key)) {
      roleForm.permissions.push(key)
    }
  } else {
    roleForm.permissions = roleForm.permissions.filter(p => p !== key)
  }
}

function selectGroup(group, selectAll) {
  group.permissions.forEach(perm => {
    if (selectAll) {
      if (!roleForm.permissions.includes(perm.key)) {
        roleForm.permissions.push(perm.key)
      }
    } else {
      roleForm.permissions = roleForm.permissions.filter(p => p !== perm.key)
    }
  })
}

function submitRole() {
  router.put(route('settings.roles.update', editingRole.value.id), {
    name:        roleForm.name,
    permissions: roleForm.permissions,
  }, { onSuccess: () => { showRoleModal.value = false } })
}

// ── Участки ──────────────────────────────────────────────────────────
const showServiceModal = ref(false)
const editingService   = ref(null)
const serviceForm = useForm({ name: '', color: '#3b82f6', is_active: true, sort_order: 0 })

function openServiceModal(s = null) {
  editingService.value = s
  if (s) Object.assign(serviceForm, { name: s.name, color: s.color, is_active: s.is_active })
  else serviceForm.reset()
  showServiceModal.value = true
}
function closeServiceModal() { showServiceModal.value = false; editingService.value = null; serviceForm.reset() }
function submitService() {
  const opts = { onSuccess: closeServiceModal }
  editingService.value
    ? serviceForm.put(route('settings.services.update', editingService.value.id), opts)
    : serviceForm.post(route('settings.services.store'), opts)
}
function deleteService(s) {
  if (confirm(`Удалить участок «${s.name}»?`)) router.delete(route('settings.services.destroy', s.id))
}

// ── Отделы ─────────────────────────────────────────────────────────────────
const showDepartmentModal = ref(false)
const editingDepartment   = ref(null)
const departmentForm = useForm({ name: '', short_name: '', color: '#6b7280' })

function openDepartmentModal(d = null) {
  editingDepartment.value = d
  if (d) Object.assign(departmentForm, { name: d.name, short_name: d.short_name, color: d.color })
  else departmentForm.reset()
  showDepartmentModal.value = true
}
function closeDepartmentModal() { showDepartmentModal.value = false; editingDepartment.value = null; departmentForm.reset() }
function submitDepartment() {
  const opts = { onSuccess: closeDepartmentModal }
  editingDepartment.value
    ? departmentForm.put(route('settings.departments.update', editingDepartment.value.id), opts)
    : departmentForm.post(route('settings.departments.store'), opts)
}
function deleteDepartment(d) {
  if (confirm(`Удалить отдел «${d.name}»?`)) router.delete(route('settings.departments.destroy', d.id))
}

// ── Общие настройки ───────────────────────────────────────────────────
const weekDays = [
  { value: '1', label: 'Пн' }, { value: '2', label: 'Вт' },
  { value: '3', label: 'Ср' }, { value: '4', label: 'Чт' },
  { value: '5', label: 'Пт' }, { value: '6', label: 'Сб' },
  { value: '7', label: 'Вс' },
]
const generalSaved = ref(false)
const generalForm = useForm({
  user_inactivity_days:    props.generalSettings?.user_inactivity_days ?? 10,
  work_hours_start:      props.generalSettings?.work_hours_start ?? '09:00',
  work_hours_end:        props.generalSettings?.work_hours_end ?? '17:00',
  schedule_step_minutes: props.generalSettings?.schedule_step_minutes ?? '30',
  attachment_ttl_days:   props.generalSettings?.attachment_ttl_days ?? '365',
  work_days:             (props.generalSettings?.work_days ?? '1,2,3,4,5').split(','),
  login_captcha_attempts:  props.generalSettings?.login_captcha_attempts ?? 3,
  login_block_attempts:    props.generalSettings?.login_block_attempts ?? 6,
  login_block_minutes:     props.generalSettings?.login_block_minutes ?? 60,
  calls_show_session_icon: props.generalSettings?.calls_show_session_icon ?? true,
})

function saveGeneral() {
  generalForm.put(route('settings.general.update'), {
    onSuccess: () => { generalSaved.value = true; setTimeout(() => generalSaved.value = false, 3000) }
  })
}

// ── Уведомления ──────────────────────────────────────────────────────
const notifForm = useForm({
  daily_summary_enabled:  props.notificationSettings.daily_summary_enabled ?? true,
  daily_summary_time:     props.notificationSettings.daily_summary_time    ?? '08:00',
  evening_report_enabled: props.notificationSettings.evening_report_enabled ?? true,
  evening_report_time:    props.notificationSettings.evening_report_time   ?? '20:00',
})
const notifSaved = ref(false)
function saveNotifSettings() {
  notifForm.put(route('settings.notifications.update'), {
    onSuccess: () => { notifSaved.value = true; setTimeout(() => notifSaved.value = false, 3000) }
  })
}

const sending    = ref(null)
const sendResult = ref(null)

async function sendSummary() {
  sending.value = 'summary'
  sendResult.value = null
  try {
    await axios.post(route('settings.notifications.send-summary'))
    sendResult.value = { ok: true, message: 'Утренняя сводка отправлена!' }
  } catch (e) {
    sendResult.value = { ok: false, message: e.response?.data?.message ?? 'Ошибка отправки' }
  } finally { sending.value = null }
}

async function sendReport() {
  sending.value = 'report'
  sendResult.value = null
  try {
    await axios.post(route('settings.notifications.send-report'))
    sendResult.value = { ok: true, message: 'Вечерний отчёт отправлен!' }
  } catch (e) {
    sendResult.value = { ok: false, message: e.response?.data?.message ?? 'Ошибка отправки' }
  } finally { sending.value = null }
}

// ── LANBilling ───────────────────────────────────────────────────────
const settingsForm = ref({ lanbilling_enabled: props.lanbillingEnabled })

async function toggleLanbilling() {
  settingsForm.value.lanbilling_enabled = !settingsForm.value.lanbilling_enabled
  await router.put(route('settings.general.update'), { lanbilling_enabled: settingsForm.value.lanbilling_enabled }, {
    preserveState: true,
    preserveScroll: true,
  })
}

const lbForm    = useForm({ url: props.lanbillingConfig?.url ?? '', login: props.lanbillingConfig?.login ?? '', password: '' })
const lbTesting = ref(false)
const lbResult  = ref(null)

function saveLanbilling() {
  lbForm.put(route('settings.lanbilling.update'), { onSuccess: () => { lbResult.value = { ok: true, message: 'Настройки сохранены' } } })
}
// ── Сортировка вкладок ───────────────────────────────────────────
const sortableServiceTypes = ref([...(props.serviceTypes ?? [])])
const sortableTerritories  = ref([...(props.territories  ?? [])])
const dragOver_st  = ref(null)
const dragOver_ter = ref(null)
let dragIdx  = null
let dragType = null

watch(() => props.serviceTypes, v => { sortableServiceTypes.value = [...(v ?? [])] })
watch(() => props.territories,  v => { sortableTerritories.value  = [...(v ?? [])] })

// Территории
const territoriesView = ref('list') // 'list' | 'matrix'
// Роли, которые по бизнес-правилам должны видеть все территории (реализовано
// через данные, не хардкод — см. память project-territory-visibility-system).
// Используется только для подсветки строк матрицы, саму видимость это не определяет.
const deptRoles = ['operator', 'head_support', 'peo', 'logistics']

// Матрица теперь по одной территории за раз (2026-09-12) — таблица "все
// территории колонками" разрасталась бы бесконтрольно по мере добавления
// территорий. Выбор через select, по умолчанию — первая по сортировке.
const matrixTerritoryId = ref(null)
watch(() => sortableTerritories.value, (list) => {
  if (matrixTerritoryId.value == null && list.length) matrixTerritoryId.value = list[0].id
}, { immediate: true })

const matrixRows = computed(() => {
  const tid = matrixTerritoryId.value
  if (tid == null) return []
  return props.territoryAccessMatrix.filter(u =>
    u.is_admin || !!u.brigade_territory_names[tid] || u.personal_territory_ids.includes(tid)
  )
})

// Роли "видит всё по правилам" (deptRoles), у которых при этом НЕТ доступа
// к выбранной территории — реальная дыра в данных, а не то, что список
// матрицы просто отфильтровал их как "не имеющих доступа".
const missingDeptUsers = computed(() => {
  const tid = matrixTerritoryId.value
  if (tid == null) return []
  return props.territoryAccessMatrix.filter(u =>
    deptRoles.includes(u.role_slug) && !u.is_admin &&
    !u.brigade_territory_names[tid] && !u.personal_territory_ids.includes(tid)
  )
})
const showTerritoryModal = ref(false)
const editingTerritory   = ref(null)
const territoryForm      = ref({ name: '', description: '' })

function openTerritoryModal(t) {
  editingTerritory.value = t
  territoryForm.value = { name: t?.name ?? '', description: t?.description ?? '' }
  showTerritoryModal.value = true
}

function submitTerritory() {
  if (editingTerritory.value) {
    router.put(route('territories.update', editingTerritory.value.id), territoryForm.value, {
      onSuccess: () => { showTerritoryModal.value = false }
    })
  } else {
    router.post(route('territories.store'), territoryForm.value, {
      onSuccess: () => { showTerritoryModal.value = false }
    })
  }
}

function deleteTerritory(t) {
  if (confirm(`Удалить территорию "${t.name}"?`)) {
    router.delete(route('territories.destroy', t.id))
  }
}

function onDragStart(type, idx) { dragType = type; dragIdx = idx }
function onDragOver(type, idx) {
  if (type === 'st')  dragOver_st.value  = idx
  if (type === 'ter') dragOver_ter.value = idx
  if (dragType !== type || dragIdx === idx) return
  const arr = type === 'st' ? sortableServiceTypes : sortableTerritories
  const items = [...arr.value]
  const [moved] = items.splice(dragIdx, 1)
  items.splice(idx, 0, moved)
  arr.value = items
  dragIdx = idx
}
async function onDragEnd(type) {
  dragOver_st.value  = null
  dragOver_ter.value = null
  const arr = type === 'st' ? sortableServiceTypes : sortableTerritories
  const name = type === 'st' ? 'settings.sort.service-types' : 'settings.sort.territories'
  try {
    await axios.post(route(name), { order: arr.value.map(i => i.id) })
  } catch(e) { console.error('Sort save failed', e) }
}

async function testLanbilling() {
  lbTesting.value = true; lbResult.value = null
  try {
    await axios.get(route('lanbilling.lookup'), { params: { phone: '70000000000' } })
    lbResult.value = { ok: true, message: 'API отвечает корректно' }
  } catch (e) {
    lbResult.value = e.response?.status === 404
      ? { ok: true,  message: 'API работает (абонент не найден — это нормально для теста)' }
      : { ok: false, message: e.response?.data?.message ?? 'Ошибка подключения' }
  } finally { lbTesting.value = false }
}
// ── Безопасность ─────────────────────────────────────────────────────
// ── Здоровье сервера ─────────────────────────────────────────────
const health = ref({ loading: false, data: null })

async function loadHealth() {
  health.value.loading = true
  try {
    const { data } = await axios.get(route('settings.health.data'))
    health.value.data = data
  } catch (e) {
    console.error('Health data load failed', e)
  } finally {
    health.value.loading = false
  }
}

watch(activeTab, (tab) => {
  if (tab === 'health' && !health.value.data) loadHealth()
  if (tab === 'general' && !securityModal.value.data) loadSecurityData()
})

function diskBarClass(pct) {
  if (pct >= 90) return 'bg-red-500'
  if (pct >= 75) return 'bg-amber-500'
  return 'bg-green-500'
}

// Порог по загрузке CPU принято мерить относительно числа ядер (load/cores),
// не в абсолютных единицах -- 2.0 при 8 ядрах это простой, при 2 ядрах перегруз.
function loadBarClass(load, cores) {
  const ratio = cores > 0 ? load / cores : 0
  if (ratio >= 1) return 'bg-red-500'
  if (ratio >= 0.7) return 'bg-amber-500'
  return 'bg-green-500'
}

function loadBarWidth(load, cores) {
  const ratio = cores > 0 ? load / cores : 0
  return Math.min(100, ratio * 100)
}

function swapPct() {
  const mem = health.value.data?.memory
  if (!mem?.swap_total_bytes) return 0
  return Math.round((mem.swap_used_bytes / mem.swap_total_bytes) * 1000) / 10
}

// ── График CPU/RAM за последний час (resource-snapshot.timer пишет раз в минуту) ──
const CHART_W = 640
const CHART_H = 200
const CHART_PAD = { top: 14, right: 12, bottom: 26, left: 34 }

const historyPoints = computed(() => health.value.data?.history ?? [])

const chart = computed(() => {
  const points = historyPoints.value
  const cores  = health.value.data?.cpu?.cores || 1
  const plotW  = CHART_W - CHART_PAD.left - CHART_PAD.right
  const plotH  = CHART_H - CHART_PAD.top - CHART_PAD.bottom

  const now  = Date.now() / 1000
  const xMin = now - 3600
  const xMax = now

  const xScale = (ts) => CHART_PAD.left + ((ts - xMin) / (xMax - xMin)) * plotW
  const yScale = (pct) => CHART_PAD.top + (1 - Math.min(100, Math.max(0, pct)) / 100) * plotH

  const toSeries = (getValue) => points.map((p) => {
    const value = getValue(p)
    return { ts: p.ts, x: xScale(p.ts), y: yScale(value), value }
  })

  const cpuPts = toSeries((p) => (p.load1 / cores) * 100)
  const memPts = toSeries((p) => p.mem_used_pct)

  const toPath = (pts) => pts.length ? 'M' + pts.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' L') : ''

  const gridY = [0, 25, 50, 75, 100].map((v) => ({ y: yScale(v), label: v }))

  const xTicks = []
  for (let i = 0; i <= 4; i++) {
    const ts = xMin + (i / 4) * (xMax - xMin)
    xTicks.push({ x: xScale(ts), label: new Date(ts * 1000).toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' }) })
  }

  return { cpuPts, memPts, cpuPath: toPath(cpuPts), memPath: toPath(memPts), gridY, xTicks }
})

const hoverIdx = ref(null)

function onChartMove(e) {
  const pts = chart.value.cpuPts
  if (!pts.length) return
  const rect = e.currentTarget.getBoundingClientRect()
  const svgX = ((e.clientX - rect.left) / rect.width) * CHART_W
  let nearest = 0, best = Infinity
  pts.forEach((p, i) => {
    const d = Math.abs(p.x - svgX)
    if (d < best) { best = d; nearest = i }
  })
  hoverIdx.value = nearest
}

function onChartLeave() {
  hoverIdx.value = null
}

const hoverCpu = computed(() => hoverIdx.value !== null ? chart.value.cpuPts[hoverIdx.value] : null)
const hoverMem = computed(() => hoverIdx.value !== null ? chart.value.memPts[hoverIdx.value] : null)

function fmtHistTime(ts) {
  return new Date(ts * 1000).toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}

function fmtBytes(bytes) {
  if (bytes == null) return '—'
  const gb = bytes / 1024 / 1024 / 1024
  return gb >= 1 ? `${gb.toFixed(1)} ГБ` : `${(bytes / 1024 / 1024).toFixed(0)} МБ`
}

// ── Диск: занятость по дням (disk-history-snapshot.timer пишет раз в сутки) ──
const DISK_CHART_W = 280
const DISK_CHART_H = 120
const DISK_CHART_PAD = { top: 10, right: 6, bottom: 14, left: 28 }

const diskHistoryPoints = computed(() => health.value.data?.disk_history ?? [])

const diskChart = computed(() => {
  const points = diskHistoryPoints.value
  const plotW  = DISK_CHART_W - DISK_CHART_PAD.left - DISK_CHART_PAD.right
  const plotH  = DISK_CHART_H - DISK_CHART_PAD.top - DISK_CHART_PAD.bottom

  const xMin = points[0].ts
  const xMax = points[points.length - 1].ts
  const span = Math.max(1, xMax - xMin)

  const xScale = (ts) => DISK_CHART_PAD.left + ((ts - xMin) / span) * plotW
  const yScale = (pct) => DISK_CHART_PAD.top + (1 - Math.min(100, Math.max(0, pct)) / 100) * plotH

  const pts = points.map((p) => ({ x: xScale(p.ts), y: yScale(p.used_pct), ts: p.ts, value: p.used_pct }))

  const path = pts.length ? 'M' + pts.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' L') : ''
  const baseline = (DISK_CHART_PAD.top + plotH).toFixed(1)
  const areaPath = pts.length
    ? `${path} L${pts[pts.length - 1].x.toFixed(1)},${baseline} L${pts[0].x.toFixed(1)},${baseline} Z`
    : ''

  const gridY  = [0, 50, 100].map((v) => ({ y: yScale(v), label: v }))
  const xTicks = [
    { x: xScale(xMin), label: fmtDiskDate(xMin) },
    { x: xScale(xMax), label: fmtDiskDate(xMax) },
  ]

  return { path, areaPath, gridY, xTicks }
})

function fmtDiskDate(ts) {
  return new Date(ts * 1000).toLocaleDateString('ru-RU', { day: '2-digit', month: '2-digit' })
}

const diskForecastText = computed(() => {
  const days = health.value.data?.disk_forecast_days
  if (days === null || days === undefined) return 'Рост не обнаружен — прогноз не требуется'
  if (days <= 0) return 'Место уже заканчивается'
  return `Прогноз: закончится примерно через ${days} дн.`
})

const diskForecastClass = computed(() => {
  const days = health.value.data?.disk_forecast_days
  if (days === null || days === undefined) return 'text-gray-400'
  if (days <= 14) return 'text-red-600 font-medium'
  if (days <= 30) return 'text-amber-600'
  return 'text-gray-500'
})

function fmtBackupDate(unixTs) {
  if (!unixTs) return '—'
  return new Date(unixTs * 1000).toLocaleString('ru-RU', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' })
}

function fmtSnapshotTime(unixTs) {
  if (!unixTs) return '—'
  return new Date(unixTs * 1000).toLocaleTimeString('ru-RU', { hour: '2-digit', minute: '2-digit' })
}

function fmtUptime(seconds) {
  if (seconds == null) return '—'
  const days = Math.floor(seconds / 86400)
  const hours = Math.floor((seconds % 86400) / 3600)
  const minutes = Math.floor((seconds % 3600) / 60)
  return `${days} дн. ${hours} ч. ${minutes} мин.`
}

function fmtLoad(value) {
  if (value == null) return '—'
  return Number(value).toFixed(2)
}

const securityModal = ref({
  show: false, tab: 'blocked', loading: false, data: null,
  whitelistDraft: '', whitelistSaving: false, whitelistError: '',
})

async function loadSecurityData() {
  securityModal.value.loading = true
  try {
    const { data } = await axios.get(route('settings.security.data'))
    securityModal.value.data = data
    securityModal.value.whitelistDraft = data.whitelist
    securityModal.value.whitelistError = ''
  } catch (e) {
    console.error('Security data load failed', e)
  } finally {
    securityModal.value.loading = false
  }
}

async function openSecurityModal() {
  securityModal.value.show = true
  if (!securityModal.value.data) await loadSecurityData()
}

async function saveWhitelist() {
  securityModal.value.whitelistSaving = true
  securityModal.value.whitelistError  = ''
  try {
    const { data } = await axios.post(route('settings.security.whitelist.update'), {
      whitelist: securityModal.value.whitelistDraft,
    })
    securityModal.value.data.whitelist = data.whitelist
    securityModal.value.whitelistDraft = data.whitelist
  } catch (e) {
    securityModal.value.whitelistError = e.response?.data?.message ?? 'Ошибка сохранения'
  } finally {
    securityModal.value.whitelistSaving = false
  }
}

async function unblockIp(ip) {
  if (!confirm(`Разблокировать IP ${ip}?`)) return
  try {
    await axios.post(route('settings.security.unblock'), { ip })
    securityModal.value.data.blocked = securityModal.value.data.blocked.filter(b => b.ip !== ip)
  } catch (e) {
    alert('Ошибка разблокировки: ' + (e.response?.data?.message ?? e.message))
  }
}
</script>

