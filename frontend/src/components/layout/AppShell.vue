<template>
  <div class="shell" v-if="authStore.estaAutenticado">
    <AppSidebar />
    <!-- Celular: fundo escurecido atrás da gaveta do menu; tocar nele fecha a gaveta. -->
    <div v-if="ui.ehMovel && ui.gavetaAberta" class="shell__fundo" aria-hidden="true" @click="ui.fecharGaveta" />
    <div class="shell__main">
      <AppTopbar />
      <main class="shell__conteudo">
        <router-view />
      </main>
    </div>
  </div>
  <router-view v-else />
</template>

<script setup>
import { watch, onMounted, onBeforeUnmount } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { useUiStore } from '../../stores/ui'
import AppSidebar from './AppSidebar.vue'
import AppTopbar from './AppTopbar.vue'

const authStore = useAuthStore()
const ui = useUiStore()
const route = useRoute()

// Escolher uma tela no celular fecha a gaveta.
watch(() => route.fullPath, () => ui.fecharGaveta())

const aoTeclar = (e) => {
  if (e.key === 'Escape') ui.fecharGaveta()
}
onMounted(() => {
  ui.observarTela()
  document.addEventListener('keydown', aoTeclar)
})
onBeforeUnmount(() => document.removeEventListener('keydown', aoTeclar))
</script>

<style scoped>
.shell {
  display: flex;
  min-height: 100vh;
}
.shell__main {
  flex: 1;
  display: flex;
  flex-direction: column;
  min-width: 0;
}
.shell__conteudo {
  flex: 1;
  min-width: 0;
  padding: 2rem;
  background: var(--kordis-bg-page);
}
.shell__fundo {
  position: fixed;
  inset: 0;
  z-index: 900;
  background: rgb(15 23 42 / 45%);
}

@media (max-width: 768px) {
  .shell__conteudo { padding: 1rem; }
}
</style>
