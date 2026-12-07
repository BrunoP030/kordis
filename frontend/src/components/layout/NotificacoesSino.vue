<template>
  <div ref="raiz" class="sino">
    <button
      type="button"
      class="sino__botao"
      :aria-label="naoLidas ? `Notificações: ${naoLidas} não lida(s)` : 'Notificações'"
      title="Notificações"
      aria-haspopup="true"
      :aria-expanded="aberto"
      @click="alternar"
    >
      <span class="material-icons" aria-hidden="true">notifications</span>
      <span v-if="naoLidas" class="sino__contador">{{ naoLidas > 9 ? '9+' : naoLidas }}</span>
    </button>

    <div v-if="aberto" class="sino__painel">
      <div class="sino__topo">
        <strong>Notificações</strong>
        <button v-if="naoLidas" type="button" class="sino__todas" @click="marcarTodas">Marcar todas como lidas</button>
      </div>
      <p v-if="!itens.length" class="sino__vazio">Nenhuma notificação por enquanto.</p>
      <ul v-else class="sino__lista">
        <li v-for="item in itens" :key="item.Id">
          <button type="button" class="sino__item" :class="{ 'sino__item--nova': !item.Lida }" @click="abrir(item)">
            <span class="material-icons sino__icone" aria-hidden="true">{{ ICONES[item.Tipo] ?? 'info' }}</span>
            <span class="sino__texto">
              <strong>{{ item.Titulo }}</strong>
              <span>{{ item.Mensagem }}</span>
              <small>{{ quando(item.CriadaEm) }}</small>
            </span>
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import { useNotificacaoPresenter } from '../../presenters/useNotificacaoPresenter'

const ICONES = { limpeza: 'cleaning_services', liberado: 'bed', cirurgia: 'medical_services' }

const { itens, naoLidas, carregar, marcarLida, marcarTodas } = useNotificacaoPresenter()
const router = useRouter()
const aberto = ref(false)
const raiz = ref(null)

const quando = (iso) =>
  new Date(iso).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

function alternar() {
  aberto.value = !aberto.value
  if (aberto.value) carregar()
}

function abrir(item) {
  marcarLida(item)
  aberto.value = false
  if (item.Rota) router.push(item.Rota)
}

const aoClicarFora = (e) => {
  if (aberto.value && !raiz.value?.contains(e.target)) aberto.value = false
}
const aoTeclar = (e) => {
  if (e.key === 'Escape') aberto.value = false
}
onMounted(() => {
  document.addEventListener('click', aoClicarFora, true)
  document.addEventListener('keydown', aoTeclar)
})
onBeforeUnmount(() => {
  document.removeEventListener('click', aoClicarFora, true)
  document.removeEventListener('keydown', aoTeclar)
})
</script>

<style scoped>
.sino { position: relative; }
.sino__botao {
  position: relative;
  display: flex;
  padding: 0.35rem;
  background: none;
  border: 0;
  border-radius: 8px;
  color: inherit;
  cursor: pointer;
}
.sino__botao:hover,
.sino__botao[aria-expanded='true'] { background: rgba(255, 255, 255, 0.1); }
.sino__botao:focus-visible { outline: 2px solid var(--kordis-teal-500); }
.sino__contador {
  position: absolute;
  top: -2px;
  right: -4px;
  min-width: 18px;
  padding: 0 4px;
  font-size: 0.65rem;
  font-weight: 700;
  line-height: 18px;
  color: #fff;
  background: var(--kordis-danger-text);
  border-radius: 999px;
}
.sino__painel {
  position: absolute;
  top: calc(100% + 8px);
  right: 0;
  z-index: 1000;
  width: 320px;
  background: #fff;
  color: var(--kordis-text-primary);
  border: 1px solid var(--kordis-border);
  border-radius: 10px;
  box-shadow: 0 12px 28px rgba(15, 23, 42, 0.22);
  overflow: hidden;
}
.sino__topo {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 0.7rem 0.9rem;
  font-size: 0.85rem;
  border-bottom: 1px solid var(--kordis-border);
}
.sino__todas {
  background: none;
  border: 0;
  color: var(--kordis-navy-800);
  font: inherit;
  font-size: 0.72rem;
  font-weight: 600;
  cursor: pointer;
}
.sino__vazio { margin: 0; padding: 1.25rem 0.9rem; font-size: 0.8rem; color: var(--kordis-text-secondary); }
.sino__lista { margin: 0; padding: 0; list-style: none; max-height: 360px; overflow-y: auto; }
.sino__item {
  display: flex;
  gap: 0.6rem;
  width: 100%;
  padding: 0.65rem 0.9rem;
  text-align: left;
  font: inherit;
  background: #fff;
  border: 0;
  border-bottom: 1px solid var(--kordis-border);
  cursor: pointer;
}
.sino__item:hover { background: var(--kordis-bg-sidebar); }
.sino__item--nova { background: #eff6ff; }
.sino__icone { font-size: 1.15rem; color: var(--kordis-navy-800); }
.sino__texto { display: flex; flex-direction: column; gap: 2px; font-size: 0.78rem; }
.sino__texto small { color: var(--kordis-text-secondary); }
@media (max-width: 768px) {
  .sino__painel { position: fixed; top: var(--kordis-topbar-height); right: 8px; width: min(320px, calc(100vw - 16px)); }
}
</style>
