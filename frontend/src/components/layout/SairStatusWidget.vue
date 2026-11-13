<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import sairService from '../../services/sairService'

// Cores do semáforo: verde = normal, amarelo = atenção, vermelho = gargalo crítico.
const NIVEIS = {
  verde: { cor: '#10B981', texto: 'Operação normal' },
  amarelo: { cor: '#F59E0B', texto: 'Atenção' },
  vermelho: { cor: '#EF4444', texto: 'Gargalo crítico' },
}
const INTERVALO_MS = 2 * 60 * 1000

const analise = ref(null)
const carregando = ref(false)
const erro = ref(false)
const aberto = ref(false)
const raiz = ref(null)
let timer = null

const nivel = computed(() => (erro.value ? null : NIVEIS[analise.value?.status_geral] ?? null))
const cor = computed(() => nivel.value?.cor ?? '#94A3B8')
const critico = computed(() => analise.value?.status_geral === 'vermelho' && !erro.value)

async function carregar(atualizar = false) {
  carregando.value = true
  try {
    analise.value = await sairService.status({ atualizar })
    erro.value = false
  } catch {
    erro.value = true
  } finally {
    carregando.value = false
  }
}

const aoClicarFora = (e) => {
  if (aberto.value && raiz.value && !raiz.value.contains(e.target)) aberto.value = false
}
const aoTeclar = (e) => {
  if (e.key === 'Escape') aberto.value = false
}

onMounted(() => {
  carregar()
  timer = setInterval(() => carregar(), INTERVALO_MS)
  document.addEventListener('click', aoClicarFora)
  document.addEventListener('keydown', aoTeclar)
})
onBeforeUnmount(() => {
  clearInterval(timer)
  document.removeEventListener('click', aoClicarFora)
  document.removeEventListener('keydown', aoTeclar)
})
</script>

<template>
  <div ref="raiz" class="sair">
    <button
      type="button"
      class="sair__badge"
      :class="{ 'sair__badge--critico': critico }"
      :style="{ '--sair-cor': cor }"
      :aria-expanded="aberto"
      aria-haspopup="dialog"
      :title="erro ? 'S.A.I.R. indisponível' : (analise?.resumo_curto ?? 'S.A.I.R.')"
      @click="aberto = !aberto"
    >
      <span class="sair__dot" aria-hidden="true"></span>
      <span class="sair__nome">S.A.I.R.</span>
      <span class="sr-only">{{ erro ? 'indisponível' : nivel?.texto }}</span>
    </button>

    <div v-if="aberto" class="sair__popover" role="dialog" aria-label="Análise da S.A.I.R.">
      <header class="sair__cabecalho">
        <span class="sair__dot sair__dot--estatico" :style="{ '--sair-cor': cor }" aria-hidden="true"></span>
        <div>
          <strong class="sair__titulo">{{ erro ? 'S.A.I.R. indisponível' : (analise?.resumo_curto || nivel?.texto) }}</strong>
          <span v-if="nivel" class="sair__sub">{{ nivel.texto }}</span>
        </div>
      </header>

      <p v-if="erro" class="sair__vazio">Não foi possível obter a análise agora. Tente atualizar.</p>
      <p v-else-if="!analise" class="sair__vazio">Carregando análise...</p>
      <p v-else-if="!analise.alertas.length" class="sair__vazio">Nenhum gargalo previsto nos andares e setores.</p>

      <ul v-else class="sair__alertas">
        <li v-for="(a, i) in analise.alertas" :key="i" class="sair__alerta" :style="{ '--sair-cor': NIVEIS[a.nivel]?.cor }">
          <span class="sair__local">{{ a.andar }} › {{ a.setor }}</span>
          <p class="sair__problema">{{ a.problema }}</p>
          <p class="sair__acao"><span class="material-icons" aria-hidden="true">bolt</span>{{ a.acao_recomendada }}</p>
        </li>
      </ul>

      <footer class="sair__rodape">
        <span class="sair__meta">
          <template v-if="analise">
            {{ analise.meta.modo === 'api_real' ? 'IA' : 'Simulação local' }} · {{ analise.meta.atualizado_em }}
            <template v-if="analise.meta.modo === 'api_real'"> · {{ analise.meta.tokens_utilizados }} tokens</template>
          </template>
        </span>
        <button type="button" class="sair__atualizar" :disabled="carregando" @click="carregar(true)">
          <span class="material-icons" :class="{ girando: carregando }" aria-hidden="true">refresh</span>
          {{ carregando ? 'Analisando...' : 'Atualizar Análise' }}
        </button>
      </footer>
    </div>
  </div>
</template>

<style scoped>
.sair { position: relative; }

.sair__badge {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.2rem 0.6rem;
  border-radius: 999px;
  border: 1px solid color-mix(in srgb, var(--sair-cor) 60%, transparent);
  background: color-mix(in srgb, var(--sair-cor) 16%, transparent);
  color: var(--kordis-text-on-navy);
  font: inherit;
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 0.05em;
  cursor: pointer;
}
.sair__badge:focus-visible { outline: 2px solid var(--sair-cor); outline-offset: 2px; }

.sair__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--sair-cor);
  box-shadow: 0 0 0 0 var(--sair-cor);
  animation: sair-pulso 2s ease-out infinite;
}
.sair__dot--estatico { animation: none; flex: none; margin-top: 0.3rem; }
.sair__badge--critico { animation: sair-badge 1.4s ease-in-out infinite; }
.sair__badge--critico .sair__dot { animation-duration: 1.2s; }

@keyframes sair-pulso {
  0% { box-shadow: 0 0 0 0 color-mix(in srgb, var(--sair-cor) 70%, transparent); }
  70% { box-shadow: 0 0 0 6px transparent; }
  100% { box-shadow: 0 0 0 0 transparent; }
}
@keyframes sair-badge {
  50% { background: color-mix(in srgb, var(--sair-cor) 32%, transparent); }
}
@media (prefers-reduced-motion: reduce) {
  .sair__dot, .sair__badge--critico { animation: none; }
}

.sr-only {
  position: absolute; width: 1px; height: 1px; overflow: hidden;
  clip: rect(0 0 0 0); white-space: nowrap;
}

.sair__popover {
  position: absolute;
  top: calc(100% + 10px);
  right: 0;
  z-index: 1000;
  width: 340px;
  max-width: calc(100vw - 24px);
  background: #fff;
  color: var(--kordis-text-primary);
  border: 1px solid var(--kordis-border);
  border-radius: 10px;
  box-shadow: 0 12px 28px rgba(15, 23, 42, 0.22);
  font-size: 0.8rem;
}
.sair__cabecalho { display: flex; gap: 0.6rem; padding: 0.8rem 0.9rem 0.6rem; }
.sair__titulo { display: block; font-size: 0.9rem; color: var(--kordis-navy-900); }
.sair__sub { font-size: 0.7rem; color: var(--kordis-text-secondary); }
.sair__vazio { margin: 0; padding: 0.4rem 0.9rem 0.9rem; color: var(--kordis-text-secondary); }

.sair__alertas { list-style: none; margin: 0; padding: 0 0.9rem; max-height: 300px; overflow-y: auto; }
.sair__alerta {
  padding: 0.55rem 0.7rem;
  margin-bottom: 0.5rem;
  border-left: 4px solid var(--sair-cor);
  border-radius: 6px;
  background: color-mix(in srgb, var(--sair-cor) 8%, #fff);
}
.sair__local { font-weight: 700; font-size: 0.75rem; color: var(--kordis-navy-900); }
.sair__problema { margin: 0.25rem 0; }
.sair__acao { margin: 0; display: flex; gap: 0.3rem; color: var(--kordis-text-secondary); }
.sair__acao .material-icons { font-size: 1rem; color: var(--sair-cor); }

.sair__rodape {
  display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;
  padding: 0.6rem 0.9rem; border-top: 1px solid var(--kordis-border);
}
.sair__meta { font-size: 0.68rem; color: var(--kordis-text-secondary); }
.sair__atualizar {
  display: inline-flex; align-items: center; gap: 0.25rem;
  padding: 0.3rem 0.65rem; border: 0; border-radius: 6px;
  background: var(--kordis-navy-800); color: #fff; font: inherit; font-size: 0.75rem; font-weight: 600; cursor: pointer;
}
.sair__atualizar:disabled { opacity: 0.6; cursor: progress; }
.sair__atualizar .material-icons { font-size: 1rem; }
.girando { animation: sair-giro 1s linear infinite; }
@keyframes sair-giro { to { transform: rotate(360deg); } }
</style>
