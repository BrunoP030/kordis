<template>
  <header class="topbar">
    <div class="topbar__esquerda">
      <!-- Celular: abre a gaveta do menu lateral. -->
      <button
        v-if="ui.ehMovel"
        type="button"
        class="topbar__menu-movel"
        aria-label="Abrir menu"
        title="Abrir menu"
        :aria-expanded="ui.gavetaAberta"
        @click.stop="ui.alternarSidebar"
      >
        <span class="material-icons" aria-hidden="true">menu</span>
      </button>
      <span class="topbar__titulo">SISTEMA OPERACIONAL</span>
    </div>

    <div class="topbar__direita">
      <SairStatusWidget v-if="authStore.usuario" />
      <NotificacoesSino v-if="authStore.usuario" :key="authStore.usuario.id" />

      <div v-if="authStore.usuario" ref="raiz" class="topbar__menu">
        <button
          type="button"
          class="topbar__usuario"
          :aria-expanded="aberto"
          aria-haspopup="menu"
          @click="aberto = !aberto"
        >
          <span class="topbar__usuario-texto">
            <span class="topbar__nome">{{ authStore.usuario.name }}</span>
            <span class="topbar__perfil">{{ rotuloPerfil }}</span>
          </span>
          <span class="topbar__avatar">{{ authStore.iniciais }}</span>
          <span class="material-icons topbar__seta" aria-hidden="true">{{ aberto ? 'expand_less' : 'expand_more' }}</span>
        </button>

        <div v-if="aberto" class="topbar__dropdown" role="menu">
          <div class="topbar__cartao">
            <span class="topbar__avatar topbar__avatar--grande">{{ authStore.iniciais }}</span>
            <div class="topbar__cartao-texto">
              <strong>{{ authStore.usuario.name }}</strong>
              <span class="topbar__chip">{{ rotuloPerfil }}</span>
              <span class="topbar__email">{{ authStore.usuario.email }}</span>
            </div>
          </div>
          <button type="button" class="topbar__sair" role="menuitem" :disabled="saindo" @click="sair">
            <span class="material-icons" aria-hidden="true">logout</span>
            {{ saindo ? 'Saindo...' : 'Sair / trocar usuário' }}
          </button>
        </div>
      </div>
    </div>
  </header>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { useUiStore } from '../../stores/ui'
import SairStatusWidget from './SairStatusWidget.vue'
import NotificacoesSino from './NotificacoesSino.vue'

const authStore = useAuthStore()
const ui = useUiStore()
const router = useRouter()

const ROTULOS_PERFIL = {
  administrador: 'Administrador',
  enfermeiro: 'Enfermeiro Chefe',
  medico: 'Médico Cirurgião',
  limpeza: 'Equipe de Limpeza',
}
const rotuloPerfil = computed(() => {
  const perfil = authStore.perfis[0]
  return ROTULOS_PERFIL[perfil?.toLowerCase()] ?? perfil ?? '—'
})

const aberto = ref(false)
const saindo = ref(false)
const raiz = ref(null)

async function sair() {
  saindo.value = true
  try {
    await authStore.logout()
  } catch {
    // A sessão local já foi limpa pela store; segue para o login mesmo assim.
  } finally {
    saindo.value = false
    aberto.value = false
    router.replace({ name: 'login' })
  }
}

const aoClicarFora = (e) => {
  if (aberto.value && raiz.value && !raiz.value.contains(e.target)) aberto.value = false
}
const aoTeclar = (e) => {
  if (e.key === 'Escape') aberto.value = false
}
onMounted(() => {
  document.addEventListener('click', aoClicarFora)
  document.addEventListener('keydown', aoTeclar)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', aoClicarFora)
  document.removeEventListener('keydown', aoTeclar)
})
</script>

<style scoped>
.topbar {
  height: var(--kordis-topbar-height);
  background: var(--kordis-navy-800);
  color: var(--kordis-text-on-navy);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0 1.25rem;
}
.topbar__titulo {
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  opacity: 0.85;
}
.topbar__direita {
  display: flex;
  align-items: center;
  gap: 1rem;
}
.topbar__menu { position: relative; }
.topbar__usuario {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding: 0.25rem 0.5rem;
  background: none;
  border: 0;
  border-radius: 8px;
  color: inherit;
  font: inherit;
  cursor: pointer;
}
.topbar__usuario:hover,
.topbar__usuario[aria-expanded='true'] { background: rgba(255, 255, 255, 0.1); }
.topbar__usuario:focus-visible { outline: 2px solid var(--kordis-teal-500); }
.topbar__usuario-texto {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  line-height: 1.2;
}
.topbar__nome { font-size: 0.8rem; font-weight: 600; }
.topbar__perfil { font-size: 0.7rem; opacity: 0.75; }
.topbar__seta { font-size: 1.1rem; opacity: 0.8; }
.topbar__avatar {
  width: 30px;
  height: 30px;
  border-radius: 50%;
  background: var(--kordis-teal-500);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 0.75rem;
  font-weight: 700;
  flex: none;
}
.topbar__avatar--grande { width: 44px; height: 44px; font-size: 1rem; }

.topbar__dropdown {
  position: absolute;
  top: calc(100% + 8px);
  right: 0;
  z-index: 1000;
  width: 260px;
  background: #fff;
  color: var(--kordis-text-primary);
  border: 1px solid var(--kordis-border);
  border-radius: 10px;
  box-shadow: 0 12px 28px rgba(15, 23, 42, 0.22);
  overflow: hidden;
}
.topbar__cartao { display: flex; gap: 0.75rem; align-items: center; padding: 0.9rem; }
.topbar__cartao-texto { display: flex; flex-direction: column; gap: 2px; min-width: 0; font-size: 0.85rem; }
.topbar__chip {
  align-self: flex-start;
  padding: 1px 8px;
  font-size: 0.68rem;
  font-weight: 700;
  color: var(--kordis-navy-800);
  background: #dbeafe;
  border-radius: 999px;
}
.topbar__email { font-size: 0.72rem; color: var(--kordis-text-secondary); overflow: hidden; text-overflow: ellipsis; }
.topbar__sair {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  width: 100%;
  padding: 0.7rem 0.9rem;
  background: none;
  border: 0;
  border-top: 1px solid var(--kordis-border);
  color: var(--kordis-danger-text);
  font: inherit;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
}
.topbar__sair:hover { background: #fff1f2; }
.topbar__sair:disabled { opacity: 0.6; cursor: progress; }
.topbar__sair .material-icons { font-size: 1.1rem; }

.topbar__esquerda { display: flex; align-items: center; gap: 0.5rem; min-width: 0; }
.topbar__menu-movel {
  display: flex;
  align-items: center;
  padding: 0.25rem;
  background: none;
  border: 0;
  border-radius: 6px;
  color: inherit;
  cursor: pointer;
}
.topbar__menu-movel:hover { background: rgba(255, 255, 255, 0.1); }
.topbar__menu-movel:focus-visible { outline: 2px solid var(--kordis-teal-500); }

/* Celular: só o essencial (menu, S.A.I.R. e avatar); nome e perfil ficam no menu do usuário. */
@media (max-width: 768px) {
  .topbar { padding: 0 0.75rem; }
  .topbar__titulo, .topbar__usuario-texto { display: none; }
  .topbar__direita { gap: 0.5rem; }
  .topbar__dropdown { width: min(260px, calc(100vw - 24px)); }
}
</style>
