<script setup>
import { computed } from 'vue'
import { useInicioPresenter } from '../../presenters/useInicioPresenter'

const { compromissos, ocupacao, carregando, erro, analise, erroSair } = useInicioPresenter()

// S.A.I.R.: o card assume a cor do nível (verde/amarelo/vermelho) e mostra o alerta principal.
const TITULOS_SAIR = { verde: 'IA S.A.I.R.', amarelo: 'IA S.A.I.R. (Atenção)', vermelho: 'IA S.A.I.R. (Alerta)' }
const nivelSair = computed(() => (erroSair.value ? 'indisponivel' : analise.value?.status_geral ?? 'carregando'))
const alertaPrincipal = computed(() => analise.value?.alertas?.[0] ?? null)
const outrosAlertas = computed(() => Math.max(0, (analise.value?.alertas?.length ?? 0) - 1))

const ROTULO_TIPO = { cirurgia: 'Cirurgia', tarefa: 'Atividade' }
</script>

<template>
  <section class="inicio">
    <header class="cabecalho">
      <h1 class="titulo">Bem-vindo ao Kordis</h1>
      <p class="subtitulo">Visão geral da unidade hospitalar.</p>
    </header>

    <p v-if="erro" class="erro" role="alert">{{ erro }}</p>

    <div class="cards">
      <!-- Próximos compromissos -->
      <article class="card card-compromissos" aria-labelledby="titulo-compromissos">
        <h2 id="titulo-compromissos" class="card-titulo">Próximos Compromissos</h2>
        <p v-if="carregando" class="vazio">Carregando...</p>
        <ul v-else-if="compromissos.length" class="compromissos">
          <li v-for="(c, i) in compromissos" :key="i">
            <RouterLink :to="{ name: c.Rota }" class="compromisso" :class="`compromisso-${c.Situacao}`" :title="`${ROTULO_TIPO[c.Tipo]}: ${c.Texto}`">
              <span class="compromisso-quando">{{ c.Quando }}</span>
              <span class="compromisso-texto">{{ c.Texto }}</span>
            </RouterLink>
          </li>
        </ul>
        <p v-else class="vazio">Nenhum compromisso pendente.</p>
      </article>

      <!-- Ocupação geral -->
      <article class="card card-ocupacao" aria-labelledby="titulo-ocupacao">
        <h2 id="titulo-ocupacao" class="card-titulo">Ocupação Geral</h2>
        <template v-if="ocupacao">
          <p class="ocupacao-numero" :aria-label="`${ocupacao.Ocupados} de ${ocupacao.Total} leitos ocupados`">
            {{ ocupacao.Ocupados }} / {{ ocupacao.Total }}
          </p>
          <p class="ocupacao-situacao" :class="`situacao-${ocupacao.Situacao}`">
            <span class="ponto" aria-hidden="true"></span>{{ ocupacao.SituacaoRotulo }}
          </p>
          <p class="ocupacao-detalhe">{{ ocupacao.Percentual }}% ocupado · {{ ocupacao.Vagos }} vagos · {{ ocupacao.EmLimpeza }} em limpeza</p>
        </template>
        <p v-else-if="carregando" class="vazio">Carregando...</p>
      </article>

      <!-- IA S.A.I.R. -->
      <article class="card card-sair" :class="`sair-${nivelSair}`" aria-labelledby="titulo-sair" aria-live="polite">
        <h2 id="titulo-sair" class="card-titulo">{{ TITULOS_SAIR[nivelSair] ?? 'IA S.A.I.R.' }}</h2>

        <p v-if="nivelSair === 'indisponivel'" class="sair-texto">Análise indisponível no momento. Uma nova tentativa é feita automaticamente.</p>
        <p v-else-if="nivelSair === 'carregando'" class="sair-texto">Analisando os andares e setores...</p>
        <template v-else-if="alertaPrincipal">
          <p class="sair-texto">
            <strong>{{ alertaPrincipal.nivel === 'vermelho' ? 'Atenção:' : 'Observação:' }}</strong>
            {{ alertaPrincipal.problema }}
          </p>
          <p class="sair-local">{{ alertaPrincipal.andar }} › {{ alertaPrincipal.setor }}</p>
          <p class="sair-acao"><span class="material-icons" aria-hidden="true">bolt</span>{{ alertaPrincipal.acao_recomendada }}</p>
          <p v-if="outrosAlertas" class="sair-mais">+ {{ outrosAlertas }} {{ outrosAlertas === 1 ? 'outro alerta' : 'outros alertas' }} no indicador S.A.I.R. do topo.</p>
        </template>
        <p v-else class="sair-texto">Nenhum gargalo previsto nos andares e setores.</p>

        <p v-if="analise" class="sair-rodape">
          {{ analise.meta.modo === 'api_real' ? (analise.meta.provedor === 'anthropic' ? 'Análise do Claude' : 'Análise da OpenAI') : 'Regras locais' }} · atualizado às {{ analise.meta.atualizado_em }} · automático
        </p>
      </article>
    </div>
  </section>
</template>

<style scoped>
.cabecalho { margin-bottom: 24px; }
.titulo { margin: 0; font-size: 28px; font-weight: 700; color: var(--kordis-text-primary); }
.subtitulo { margin: 10px 0 0; font-size: 15px; color: var(--kordis-text-secondary); }
.erro { color: var(--kordis-danger-text); }

.cards {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 24px;
  align-items: stretch;
}

.card {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-height: 190px;
  padding: 22px 20px;
  background: var(--kordis-bg-page);
  border: 1px solid var(--kordis-border);
  border-radius: 12px;
}
.card-titulo { margin: 0 0 4px; font-size: 18px; font-weight: 700; color: var(--kordis-navy-900); }
.vazio { margin: 0; font-size: 14px; color: var(--kordis-text-secondary); }

/* Compromissos: borda azul Kordis, destaque no topo */
.card-compromissos { border-color: var(--kordis-navy-800); border-top-width: 3px; }
.card-compromissos .card-titulo { color: var(--kordis-navy-800); }
.compromissos { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.compromisso {
  display: flex;
  gap: 6px;
  padding: 9px 12px;
  font-size: 13px;
  color: var(--kordis-text-primary);
  text-decoration: none;
  background: var(--kordis-bg-sidebar);
  border-left: 3px solid transparent;
  border-radius: 6px;
}
.compromisso:hover { background: var(--kordis-border); }
.compromisso:focus-visible { outline: 2px solid var(--kordis-navy-800); outline-offset: 1px; }
.compromisso-quando { flex: none; font-weight: 600; }
.compromisso-quando::after { content: ' -'; font-weight: 400; }
.compromisso-texto { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.compromisso-critica, .compromisso-atrasado { border-left-color: var(--kordis-task-urgente); }
.compromisso-alta { border-left-color: var(--kordis-task-progresso); }
.compromisso-em_andamento { border-left-color: var(--kordis-status-andamento-dot); }

/* Ocupação: número grande centralizado */
.card-ocupacao { align-items: center; justify-content: center; text-align: center; }
.ocupacao-numero { margin: 0; font-size: 48px; font-weight: 800; line-height: 1; color: var(--kordis-navy-800); }
.ocupacao-situacao { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 13px; font-weight: 700; }
.ocupacao-situacao .ponto { width: 10px; height: 10px; border-radius: 50%; background: currentColor; }
.situacao-estavel { color: var(--kordis-status-andamento-dot); }
.situacao-atencao { color: #d97706; }
.situacao-critica { color: var(--kordis-danger-text); }
.ocupacao-detalhe { margin: 0; font-size: 12px; color: var(--kordis-text-secondary); }

/* S.A.I.R.: cor conforme o nível */
.card-sair { --sair-cor: var(--kordis-status-andamento-dot); border: 2px solid var(--sair-cor); background: color-mix(in srgb, var(--sair-cor) 6%, #fff); }
.card-sair .card-titulo { color: var(--sair-cor); }
.sair-vermelho { --sair-cor: #f43f5e; }
.sair-amarelo { --sair-cor: #d97706; }
.sair-verde { --sair-cor: #059669; }
.sair-carregando, .sair-indisponivel { --sair-cor: #94a3b8; }
.sair-texto { margin: 0; font-size: 14px; line-height: 1.5; color: var(--kordis-text-primary); }
.sair-local { margin: 0; font-size: 12px; font-weight: 700; color: var(--kordis-navy-900); }
.sair-acao { display: flex; gap: 4px; margin: 0; font-size: 13px; color: var(--kordis-text-secondary); }
.sair-acao .material-icons { font-size: 17px; color: var(--sair-cor); }
.sair-mais { margin: 0; font-size: 12px; color: var(--kordis-text-secondary); }
.sair-rodape { margin: auto 0 0; padding-top: 8px; font-size: 11px; color: var(--kordis-text-secondary); }

@media (max-width: 1100px) {
  .cards { grid-template-columns: 1fr; }
  .card { min-height: 0; }
}
</style>
