<template>
  <Head>
    <link rel="manifest" href="/manifest.json" />
    <meta name="theme-color" content="#2563eb" />
  </Head>
  <div class="flex h-screen bg-slate-100 overflow-hidden">

    <!-- Overlay для мобильного -->
    <div v-if="sidebarOpen"
         class="fixed inset-0 bg-black/50 z-30 md:hidden"
         @click="sidebarOpen = false" />

    <!-- Sidebar -->
    <div :class="['print:hidden fixed md:relative flex flex-col shrink-0 h-full z-40 transition-all duration-200',
                  collapsed ? 'w-56 md:w-14' : 'w-56',
                  sidebarOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0']">
      <Sidebar :user="$page.props.auth.user" />
    </div>

    <!-- Main -->
    <div class="flex-1 flex flex-col overflow-hidden min-w-0">

      <!-- Topbar: 3 колонки (слева/заголовок по центру/справа), чтобы заголовок
           оставался по центру независимо от того, сколько кнопок слева и справа -->
      <header class="print:hidden min-h-11 bg-white border-b border-slate-200 shadow-sm shrink-0 grid grid-cols-[auto_minmax(0,1fr)_auto] md:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center px-3 py-1 gap-x-2 gap-y-1">
        <div class="flex items-center gap-2 min-w-0">
          <!-- Бургер для мобильного -->
          <button @click="sidebarOpen = !sidebarOpen"
                  class="md:hidden p-1.5 rounded-lg hover:bg-gray-100 transition-colors shrink-0">
            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>
          <slot name="before-title" />
          <button v-if="tourKey" @click="replayTour" title="Показать обучение заново"
                  class="p-1.5 rounded-lg text-gray-400 hover:text-blue-600 hover:bg-gray-100 transition-colors shrink-0">
            <span class="text-sm leading-none">🎓</span>
          </button>
          <a v-if="helpTab" :href="helpUrl" target="_blank" title="Справка по этой странице"
             class="p-1.5 rounded-lg text-gray-400 hover:text-blue-600 hover:bg-gray-100 transition-colors shrink-0">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9.09 9a3 3 0 015.83 1c0 2-3 2-3 4M12 17h.01" />
              <circle cx="12" cy="12" r="9" stroke-linecap="round" />
            </svg>
          </a>
        </div>

        <h1 class="text-sm font-semibold text-gray-800 truncate text-center">{{ title }}</h1>

        <div class="contents md:flex md:items-center md:justify-end md:gap-1.5 md:min-w-0">
          <div v-if="$slots.actions" class="col-span-3 row-start-2 flex min-w-0 flex-wrap items-center gap-1.5">
            <slot name="actions" />
          </div>
          <div class="col-start-3 row-start-1 justify-self-end shrink-0">
            <PushNotifications />
          </div>
        </div>
      </header>

      <!-- Flash -->
      <div v-if="flash.success || flash.error" class="px-3 pt-2 shrink-0">
        <div v-if="flash.success"
             class="flex items-center gap-2 bg-green-50 border border-green-200 text-green-800
                    rounded-lg px-3 py-1.5 text-sm">
          ✓ {{ flash.success }}
        </div>
        <div v-if="flash.error"
             class="flex items-center gap-2 bg-red-50 border border-red-200 text-red-800
                    rounded-lg px-3 py-1.5 text-sm">
          ✕ {{ flash.error }}
        </div>
      </div>

      <!-- Content -->
      <main class="flex-1 overflow-y-auto px-3 md:px-4 py-3" style="scrollbar-gutter: stable">
        <slot />
      </main>
    </div>
  </div>

  <TourOverlay />
</template>

<script setup>
import { ref, computed } from 'vue'
import { usePage } from '@inertiajs/vue3'
import Sidebar from './Sidebar.vue'
import PushNotifications from '@/Components/PushNotifications.vue'
import TourOverlay from '@/Components/Onboarding/TourOverlay.vue'
import { useTour } from '@/Composables/useTour'
import { useSidebarCollapsed } from '@/Composables/useSidebarCollapsed'

const props = defineProps({
  title:       { type: String, default: '' },
  // Ссылка на справку в шапке страницы — id вкладки (см. tabs в Help/Index.vue)
  // и, опционально, id конкретного раздела (HelpSection) для прокрутки к нему.
  helpTab:     { type: String, default: '' },
  helpSection: { type: String, default: '' },
  // Ключ интерактивного обучения (onboarding-тура), зарегистрированного этой
  // страницей через useTour().register() — если задан, в шапке появляется
  // значок "🎓" для повторного запуска уже пройденного тура.
  tourKey:     { type: String, default: '' },
})

const sidebarOpen = ref(false)
const { collapsed } = useSidebarCollapsed()
const page  = usePage()
const flash = computed(() => page.props.flash ?? {})
const tour  = useTour()

const helpUrl = computed(() => {
  const params = new URLSearchParams({ tab: props.helpTab })
  if (props.helpSection) params.set('section', props.helpSection)
  return route('help') + '?' + params.toString()
})

function replayTour() {
  tour.replay(props.tourKey)
}
</script>
