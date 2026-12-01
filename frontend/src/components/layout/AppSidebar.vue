<template>
  <aside
    class="sidebar"
    :class="{ 'sidebar--collapsed': recolhida, 'sidebar--gaveta': ui.ehMovel, 'sidebar--aberta': ui.ehMovel && ui.gavetaAberta }"
    :aria-hidden="ui.ehMovel && !ui.gavetaAberta ? 'true' : undefined"
  >
    <div class="sidebar__brand">
      <button class="sidebar__toggle" @click="ui.alternarSidebar" :aria-label="rotuloBotao" :title="rotuloBotao">
        <span class="material-icons">{{ ui.ehMovel ? 'close' : 'menu' }}</span>
      </button>
      <img
        v-if="!recolhida"
        class="sidebar__logo"
        src="../../assets/brand/kordis-logo.png"
        alt="Kordis"
      />
    </div>

    <nav class="sidebar__nav">
      <!--
        Este v-for é a ÚNICA coisa que precisa existir aqui.
        Novos itens de menu: edite src/config/navigation.js, não este arquivo.
      -->
      <router-link
        v-for="item in itensVisiveis"
        :key="item.routeName"
        :to="{ name: item.routeName }"
        class="sidebar__item"
        :title="recolhida ? item.label : null"
      >
        <span class="material-icons">{{ item.icon }}</span>
        <span v-if="!recolhida" class="sidebar__label">{{ item.label }}</span>
      </router-link>
    </nav>
  </aside>
</template>

<script setup>
import { computed } from 'vue'
import { useUiStore } from '../../stores/ui'
import { useAuthStore } from '../../stores/auth'
import navigation from '../../config/navigation'

const ui = useUiStore()
const authStore = useAuthStore()

// some sozinho o item cujo perfil logado não tem a permissão exigida
const itensVisiveis = computed(() => navigation.filter((item) => !item.permission || authStore.tem(item.permission)))

// No celular o menu é uma gaveta completa: o modo "recolhido" (só ícones) vale só no desktop.
const recolhida = computed(() => ui.sidebarCollapsed && !ui.ehMovel)
const rotuloBotao = computed(() => {
  if (ui.ehMovel) return 'Fechar menu'
  return ui.sidebarCollapsed ? 'Expandir menu' : 'Recolher menu'
})
</script>

<style scoped>
.sidebar {
  width: var(--kordis-sidebar-width);
  background: var(--kordis-bg-sidebar);
  border-right: 1px solid var(--kordis-border);
  display: flex;
  flex-direction: column;
  transition: width 0.2s ease;
  overflow: hidden;
}
.sidebar--collapsed {
  width: var(--kordis-sidebar-width-collapsed);
}
/* Celular: gaveta fixa sobre o conteúdo, escondida até o botão de menu da topbar abrir. */
.sidebar--gaveta {
  position: fixed;
  top: 0;
  bottom: 0;
  left: 0;
  z-index: 950;
  width: min(280px, 85vw);
  transform: translateX(-100%);
  transition: transform 0.2s ease;
  box-shadow: none;
}
.sidebar--gaveta.sidebar--aberta {
  transform: translateX(0);
  box-shadow: 0 0 24px rgb(15 23 42 / 30%);
}
@media (prefers-reduced-motion: reduce) {
  .sidebar, .sidebar--gaveta { transition: none; }
}

.sidebar__brand {
  height: var(--kordis-topbar-height);
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0 0.75rem;
  border-bottom: 1px solid var(--kordis-border);
  flex-shrink: 0;
}
.sidebar__toggle {
  background: none;
  border: none;
  cursor: pointer;
  color: var(--kordis-navy-900);
  display: flex;
  align-items: center;
  padding: 0.25rem;
  border-radius: 6px;
}
.sidebar__toggle:hover {
  background: var(--kordis-border);
}
.sidebar__logo {
  height: 22px;
  object-fit: contain;
}

.sidebar__nav {
  display: flex;
  flex-direction: column;
  padding: 0.75rem 0.5rem;
  gap: 0.25rem;
}
.sidebar__item {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.6rem 0.75rem;
  border-radius: 8px;
  color: var(--kordis-text-secondary);
  text-decoration: none;
  white-space: nowrap;
}
.sidebar__item:hover {
  background: var(--kordis-border);
}
.sidebar__item.router-link-active {
  background: var(--kordis-navy-800);
  color: var(--kordis-text-on-navy);
}
.sidebar__label {
  font-size: 0.9rem;
}

/* Recolhida (três traços): só ícones, centralizados e sem sobras laterais. */
.sidebar--collapsed .sidebar__brand {
  justify-content: center;
  gap: 0;
  padding: 0;
}
.sidebar--collapsed .sidebar__nav {
  padding: 0.75rem 0;
  align-items: stretch;
}
.sidebar--collapsed .sidebar__item {
  justify-content: center;
  padding: 0.65rem 0;
  gap: 0;
  margin: 0 0.5rem;
}
</style>
