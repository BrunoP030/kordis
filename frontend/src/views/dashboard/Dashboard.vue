<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import {
  KanbanComponent as EjsKanban,
  ColumnsDirective as EColumns,
  ColumnDirective as EColumn,
} from '@syncfusion/ej2-vue-kanban'
import { L10n } from '@syncfusion/ej2-base'
import { DialogComponent as EjsDialog } from '@syncfusion/ej2-vue-popups'
import { DropDownListComponent as EjsDropdownlist } from '@syncfusion/ej2-vue-dropdowns'
import { TextBoxComponent as EjsTextbox } from '@syncfusion/ej2-vue-inputs'
import { ButtonComponent as EjsButton } from '@syncfusion/ej2-vue-buttons'
import { useAuthStore } from '../../stores/auth'
import { useNursingTaskPresenter } from '../../presenters/useNursingTaskPresenter'
import opcoesService from '../../services/opcoesService'

const auth = useAuthStore()
const { tarefas, carregando, erro, moverTarefa, criarTarefa, editarTarefa, excluirTarefa } = useNursingTaskPresenter()

// Só quem tem a permissão (enfermeiros e administrador; o backend valida de novo) cria e edita atividades.
const podeEditar = computed(() => auth.tem('tarefas.criar'))

// Só o Administrador exclui atividades (a enfermagem nem vê o botão; o backend valida de novo).
const podeExcluir = computed(() => auth.tem('tarefas.excluir'))

// ---------- Busca e filtro por andar ----------
const busca = ref('')
const filtroAndar = ref('todos')
const SEM_ANDAR = 'Sem leito'
const andares = ref([])
onMounted(async () => {
  try {
    andares.value = (await opcoesService.cadastros()).Andares ?? []
  } catch {
    // Sem a lista, os botões saem dos andares presentes nas atividades.
  }
})

// Sem acento e sem diferença de maiúsculas: "higienizacao" acha "Higienização".
const normalizar = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

const tarefasBuscadas = computed(() => {
  const termo = normalizar(busca.value).trim()
  if (!termo) return tarefas.value
  return tarefas.value.filter((t) =>
    [t.Titulo, t.Descricao, t.Leito, t.Setor, t.Andar, t.Responsavel, t.Categoria, t.Paciente].some((c) => normalizar(c).includes(termo))
  )
})

// Um botão por andar do hospital (cadastro), mais "Sem leito" quando houver atividade sem andar.
const opcoesAndar = computed(() => {
  const nomes = andares.value.map((a) => a.Nome)
  for (const t of tarefas.value) if (t.Andar && !nomes.includes(t.Andar)) nomes.push(t.Andar)
  if (tarefas.value.some((t) => !t.Andar)) nomes.push(SEM_ANDAR)
  return nomes
})
const contagemAndar = computed(() => {
  const mapa = { todos: tarefasBuscadas.value.length }
  for (const nome of opcoesAndar.value) mapa[nome] = 0
  for (const t of tarefasBuscadas.value) mapa[t.Andar ?? SEM_ANDAR] += 1
  return mapa
})
const tarefasFiltradas = computed(() =>
  filtroAndar.value === 'todos' ? tarefasBuscadas.value : tarefasBuscadas.value.filter((t) => (t.Andar ?? SEM_ANDAR) === filtroAndar.value)
)

// ---------- Exclusão (Administrador) ----------
const dlgExcluir = ref(null)
const aExcluir = ref(null)
const erroExcluir = ref('')
function pedirExclusao(card) {
  aExcluir.value = card
  erroExcluir.value = ''
  dlgExcluir.value?.show()
}
async function confirmarExclusao() {
  const r = await excluirTarefa(aExcluir.value.Id)
  if (r.ok) dlgExcluir.value?.hide()
  else erroExcluir.value = r.erro
}

const kanban = ref(null)
const cardSettings = { headerField: 'Id', template: 'cardTemplate' }

// "1 item" / "4 itens" no cabeçalho de cada coluna.
function rotuloContagem(status) {
  const total = tarefasFiltradas.value.filter((t) => t.Status === status).length
  return `${total} ${total === 1 ? 'item' : 'itens'}`
}
const STATUS_TAREFA = [
  { valor: 'a_fazer', texto: 'Pendente' },
  { valor: 'em_andamento', texto: 'Em andamento' },
  { valor: 'concluido', texto: 'Concluído' },
]
// Badge de status no card (a cor da borda lateral vem do backend, por coluna).
const BADGE_STATUS = {
  a_fazer: 'Pendente',
  em_andamento: 'Em andamento',
  concluido: 'Concluído',
}
const ROTULO_PRIORIDADE = { critica: 'Crítica', alta: 'Alta', media: 'Média', baixa: 'Baixa' }

L10n.load({
  'pt-BR': {
    kanban: {
      items: 'itens',
      min: 'Mín.',
      max: 'Máx.',
      cardsSelected: 'Cartões selecionados',
      save: 'Salvar',
      delete: 'Excluir',
      cancel: 'Cancelar',
      yes: 'Sim',
      no: 'Não',
      close: 'Fechar',
      noCard: 'Nenhum cartão para exibir',
      unassigned: 'Não atribuído',
      cards: 'Cartões',
    },
  },
})

// Chamado ao soltar o card. Se o servidor recusar, devolve o card à coluna original.
async function aoSoltar(args) {
  const card = args.data?.[0]
  if (!card) return

  const colunaOrigem = card.Status
  const novaColuna = args.event?.target?.closest?.('td.e-content-cells')?.getAttribute('data-key')
  if (!novaColuna || novaColuna === colunaOrigem) return

  const ok = await moverTarefa(card.Id, novaColuna)
  if (!ok) {
    kanban.value?.updateCard({ ...card, Status: colunaOrigem })
  }
}

// A edição é feita no nosso modal; o diálogo padrão do Syncfusion (duplo clique) fica desligado.
const aoDuploClique = (args) => { args.cancel = true }
const aoClicarCard = (args) => {
  if (podeEditar.value && args.data) abrirModal(args.data)
}

// ---------- Modal "Nova Atividade" / "Editar Atividade" ----------
// Prioridades, categorias, leitos, pacientes e funcionários (ativos) vêm dos cadastros do banco.
const opcoes = reactive({ Prioridades: [], Categorias: [], Leitos: [], Pacientes: [], Funcionarios: [] })

// Responsável: só funcionários ativos. Na edição, o responsável atual continua na lista mesmo se
// tiver sido inativado depois (senão o campo ficaria em branco e a informação se perderia).
const responsavelAtual = ref(null)
const funcionariosDoForm = computed(() => {
  const atual = responsavelAtual.value
  if (!atual || opcoes.Funcionarios.some((f) => f.Id === atual.Id)) return opcoes.Funcionarios
  return [...opcoes.Funcionarios, { Id: atual.Id, Rotulo: `${atual.Nome} (inativo)` }]
})
const idPorNome = (lista, nome) => lista.find((o) => o.Nome === nome)?.Id ?? lista[0]?.Id ?? null

async function carregarOpcoes() {
  try {
    // recarregar: um funcionário ativado/inativado no Cadastro já reflete na próxima abertura do formulário.
    const [cadastros, pacientes] = await Promise.all([opcoesService.cadastros({ recarregar: true }), opcoesService.pacientes()])
    Object.assign(opcoes, cadastros, { Pacientes: pacientes })
  } catch {
    erros.geral = 'Não foi possível carregar as opções do formulário.'
  }
}

const dialogo = ref(null)
const enviando = ref(false)
const editandoId = ref(null)
const erros = reactive({})
const form = reactive({})

const limparErros = () => Object.keys(erros).forEach((k) => delete erros[k])

function formDe(card) {
  if (!card) {
    return {
      titulo: '',
      descricao: '',
      status: 'a_fazer',
      prioridade_id: idPorNome(opcoes.Prioridades, 'Média'),
      categoria_id: idPorNome(opcoes.Categorias, 'Geral'),
      leito_id: null,
      paciente_id: null,
      responsavel_id: null,
    }
  }
  return {
    titulo: card.Titulo ?? '',
    descricao: card.Descricao ?? '',
    status: card.Status,
    prioridade_id: card.PrioridadeId,
    categoria_id: card.CategoriaId,
    leito_id: card.LeitoId ?? null,
    paciente_id: card.PacienteId ?? null,
    responsavel_id: card.ResponsavelId ?? null,
  }
}

// card = null cria; com card, edita.
async function abrirModal(card = null) {
  limparErros()
  editandoId.value = card?.Id ?? null
  responsavelAtual.value = card?.ResponsavelId ? { Id: card.ResponsavelId, Nome: card.Responsavel } : null
  Object.assign(form, formDe(card))
  dialogo.value?.show()
  // As listas podem chegar depois do modal aberto: o formulário só é recomposto se ainda estiver novo.
  await carregarOpcoes()
  Object.assign(form, formDe(card))
}

async function salvar() {
  limparErros()
  if (!form.titulo.trim()) {
    erros.titulo = 'Informe o título da atividade.'
    return
  }

  enviando.value = true
  const texto = (v) => v.trim() || null
  const dados = {
    titulo: form.titulo.trim(),
    descricao: texto(form.descricao),
    status: form.status,
    prioridade_id: form.prioridade_id,
    categoria_id: form.categoria_id,
    leito_id: form.leito_id || null,
    paciente_id: form.paciente_id || null,
    responsavel_id: form.responsavel_id || null,
  }
  const resultado = editandoId.value ? await editarTarefa(editandoId.value, dados) : await criarTarefa(dados)
  enviando.value = false

  if (resultado.ok) {
    dialogo.value?.hide()
    return
  }
  Object.assign(erros, resultado.erros)
}
</script>

<template>
  <section class="dashboard">
    <header class="cabecalho">
      <h1 class="titulo">Fluxo de Atividades da Enfermagem</h1>
      <ejs-button v-if="podeEditar" :is-primary="true" title="Criar uma nova atividade" @click="abrirModal()">
        <span class="material-icons">add</span> Nova Atividade
      </ejs-button>
    </header>

    <div class="barra">
      <label class="busca">
        <span class="material-icons busca-icone" aria-hidden="true">search</span>
        <input
          v-model="busca"
          class="busca-input"
          type="search"
          placeholder="Buscar por título, leito, setor, andar, responsável ou categoria"
          aria-label="Buscar atividades"
        />
        <button v-if="busca" type="button" class="busca-limpar" aria-label="Limpar busca" @click="busca = ''">
          <span class="material-icons" aria-hidden="true">close</span>
        </button>
      </label>

      <div class="filtros" role="group" aria-label="Filtrar atividades por andar">
        <button class="filtro" :class="{ ativo: filtroAndar === 'todos' }" type="button" @click="filtroAndar = 'todos'">
          Todos <span class="contagem">{{ contagemAndar.todos }}</span>
        </button>
        <button
          v-for="nome in opcoesAndar"
          :key="nome"
          class="filtro"
          :class="{ ativo: filtroAndar === nome }"
          type="button"
          @click="filtroAndar = nome"
        >{{ nome }} <span class="contagem">{{ contagemAndar[nome] }}</span></button>
      </div>
    </div>

    <p v-if="erro" class="erro" role="alert">{{ erro }}</p>
    <p v-if="!carregando && tarefas.length && !tarefasFiltradas.length" class="carregando">Nenhuma atividade encontrada com esses filtros.</p>
    <p v-if="carregando" class="carregando">Carregando atividades...</p>

    <!-- Em telas estreitas o quadro rola na horizontal em vez de espremer as colunas. -->
    <div class="quadro">
    <ejs-kanban
      ref="kanban"
      keyField="Status"
      :dataSource="tarefasFiltradas"
      :cardSettings="cardSettings"
      locale="pt-BR"
      :allowDragAndDrop="true"
      @dragStop="aoSoltar"
      @cardClick="aoClicarCard"
      @cardDoubleClick="aoDuploClique"
    >
      <e-columns>
        <!-- headerText é só o rótulo; o keyField continua "a_fazer" para casar com o banco. -->
        <!-- Contagem própria: a do Kanban só tem a forma "itens" (gerava "1 itens"). -->
        <e-column headerText="Pendente" keyField="a_fazer" :showItemCount="false" template="cabecalhoColuna" />
        <e-column headerText="Em andamento" keyField="em_andamento" :showItemCount="false" template="cabecalhoColuna" />
        <e-column headerText="Concluído" keyField="concluido" :showItemCount="false" template="cabecalhoColuna" />
      </e-columns>

      <template v-slot:cabecalhoColuna="{ data }">
        <div class="coluna-cabecalho">
          <span class="coluna-titulo">{{ data.headerText }}</span>
          <span class="coluna-contagem">{{ rotuloContagem(data.keyField) }}</span>
        </div>
      </template>

      <template v-slot:cardTemplate="{ data }">
        <article
          class="tarefa"
          :class="[`tarefa--${data.Status}`, { 'tarefa--editavel': podeEditar }]"
          :style="{ borderLeftColor: data.CorBorda }"
          :title="`${data.Titulo} — ${data.Subtitulo}`"
        >
          <header class="tarefa-topo">
            <span class="badge-status" :class="`badge-status--${data.Status}`">{{ BADGE_STATUS[data.Status] }}</span>
            <span class="tag-prioridade" :class="`tag-prioridade--${data.PrioridadeNivel}`">
              {{ ROTULO_PRIORIDADE[data.PrioridadeNivel] ?? data.Prioridade }}
            </span>
            <button
              v-if="podeEditar"
              type="button"
              class="tarefa-editar"
              title="Editar atividade"
              aria-label="Editar atividade"
              @click.stop="abrirModal(data)"
            >
              <span class="material-icons" aria-hidden="true">edit</span>
            </button>
            <button
              v-if="podeExcluir"
              type="button"
              class="tarefa-editar tarefa-excluir"
              title="Excluir atividade"
              aria-label="Excluir atividade"
              @click.stop="pedirExclusao(data)"
            >
              <span class="material-icons" aria-hidden="true">delete</span>
            </button>
          </header>

          <strong class="tarefa-titulo">{{ data.Titulo }}</strong>
          <span v-if="data.Subtitulo" class="tarefa-subtitulo">{{ data.Subtitulo }}</span>

          <div v-if="data.Leito || (data.Categoria && data.Categoria !== 'Geral')" class="tarefa-vinculos">
            <span v-if="data.Leito" class="vinculo" :title="[data.Andar, data.Setor].filter(Boolean).join(' › ')">
              <span class="material-icons" aria-hidden="true">king_bed</span>
              {{ data.Leito }}<template v-if="data.Setor"> · {{ data.Setor }}</template>
            </span>
            <span v-if="data.Categoria && data.Categoria !== 'Geral'" class="tarefa-categoria">{{ data.Categoria }}</span>
          </div>

          <footer class="tarefa-rodape">
            <span class="rodape-item"><span class="material-icons" aria-hidden="true">schedule</span>{{ data.Horario ?? '—' }}</span>
            <span class="rodape-item" :title="data.Responsavel ? 'Responsável' : 'Sem responsável'">
              <span class="material-icons" aria-hidden="true">person</span>{{ data.Responsavel ?? 'Sem responsável' }}
            </span>
          </footer>
        </article>
      </template>
    </ejs-kanban>
    </div>

    <ejs-dialog
      v-if="podeEditar"
      ref="dialogo"
      :header="editandoId ? 'Editar Atividade' : 'Nova Atividade'"
      width="480px"
      :visible="false"
      :isModal="true"
      :showCloseIcon="true"
      :closeOnEscape="true"
    >
      <form class="formulario" novalidate @submit.prevent="salvar">
        <p v-if="erros.geral" class="erro" role="alert">{{ erros.geral }}</p>

        <label class="campo">Título *
          <ejs-textbox v-model="form.titulo" placeholder="Ex.: Troca de curativo — Leito 203" />
          <span v-if="erros.titulo" class="campo-erro">{{ erros.titulo }}</span>
        </label>

        <label class="campo">Descrição
          <ejs-textbox v-model="form.descricao" :multiline="true" />
          <span v-if="erros.descricao" class="campo-erro">{{ erros.descricao }}</span>
        </label>

        <div class="linha">
          <label class="campo">Prioridade
            <ejs-dropdownlist v-model="form.prioridade_id" :dataSource="opcoes.Prioridades" :fields="{ text: 'Nome', value: 'Id' }" />
            <span v-if="erros.prioridade_id" class="campo-erro">{{ erros.prioridade_id }}</span>
          </label>
          <label class="campo">Status
            <ejs-dropdownlist v-model="form.status" :dataSource="STATUS_TAREFA" :fields="{ text: 'texto', value: 'valor' }" />
            <span v-if="erros.status" class="campo-erro">{{ erros.status }}</span>
          </label>
        </div>

        <div class="linha">
          <label class="campo">Categoria
            <ejs-dropdownlist v-model="form.categoria_id" :dataSource="opcoes.Categorias" :fields="{ text: 'Nome', value: 'Id' }" />
            <span v-if="erros.categoria_id" class="campo-erro">{{ erros.categoria_id }}</span>
          </label>
          <label class="campo">Leito
            <ejs-dropdownlist
              v-model="form.leito_id"
              :dataSource="opcoes.Leitos"
              :fields="{ text: 'Nome', value: 'Id' }"
              :showClearButton="true"
              placeholder="Nenhum"
            />
            <span v-if="erros.leito_id" class="campo-erro">{{ erros.leito_id }}</span>
          </label>
        </div>

        <div class="linha">
          <label class="campo">Paciente
            <ejs-dropdownlist
              v-model="form.paciente_id"
              :dataSource="opcoes.Pacientes"
              :fields="{ text: 'Nome', value: 'Id' }"
              :allowFiltering="true"
              filterType="Contains"
              :showClearButton="true"
              placeholder="Nenhum"
            />
            <span v-if="erros.paciente_id" class="campo-erro">{{ erros.paciente_id }}</span>
          </label>
          <label class="campo">Responsável
            <ejs-dropdownlist
              v-model="form.responsavel_id"
              :dataSource="funcionariosDoForm"
              :fields="{ text: 'Rotulo', value: 'Id' }"
              :allowFiltering="true"
              filterType="Contains"
              :showClearButton="true"
              placeholder="Sem responsável"
              popupWidth="320px"
            />
            <span v-if="erros.responsavel_id" class="campo-erro">{{ erros.responsavel_id }}</span>
          </label>
        </div>

        <div class="acoes">
          <ejs-button type="button" @click="dialogo?.hide()">Cancelar</ejs-button>
          <ejs-button type="submit" :is-primary="true" :disabled="enviando">
            {{ enviando ? 'Salvando...' : editandoId ? 'Salvar alterações' : 'Criar atividade' }}
          </ejs-button>
        </div>
      </form>
    </ejs-dialog>

    <ejs-dialog
      v-if="podeExcluir"
      ref="dlgExcluir"
      header="Excluir atividade"
      width="420px"
      :visible="false"
      :isModal="true"
      :showCloseIcon="true"
      :closeOnEscape="true"
    >
      <p>Excluir a atividade <strong>{{ aExcluir?.Titulo }}</strong>? Esta ação não pode ser desfeita.</p>
      <p v-if="aExcluir?.Categoria === 'Higienização'" class="aviso-exclusao">
        O leito {{ aExcluir.Leito }} continua aguardando higienização; só a pendência do painel é removida.
      </p>
      <p v-if="erroExcluir" class="erro" role="alert">{{ erroExcluir }}</p>
      <div class="acoes">
        <ejs-button type="button" @click="dlgExcluir?.hide()">Cancelar</ejs-button>
        <ejs-button type="button" :is-primary="true" @click="confirmarExclusao">Excluir</ejs-button>
      </div>
    </ejs-dialog>

  </section>
</template>

<style scoped>
.quadro { overflow-x: auto; -webkit-overflow-scrolling: touch; }
@media (max-width: 768px) {
  /* ~260px por coluna: o usuário desliza para ver as outras colunas. */
  .quadro :deep(.e-kanban) { min-width: 800px; }
  .cabecalho { flex-wrap: wrap; }
  .linha { flex-direction: column; }
}

.coluna-cabecalho { display: flex; align-items: baseline; gap: 6px; }
.coluna-titulo { font-size: 14px; font-weight: 600; color: var(--kordis-text-primary); }
.coluna-contagem { font-size: 12px; color: var(--kordis-text-secondary); }

.cabecalho {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 16px;
}

.titulo {
  margin: 0;
  font-size: 20px;
  color: var(--kordis-navy-900);
}

.cabecalho .material-icons { margin-right: 4px; }

.erro {
  color: var(--kordis-danger-text);
}

.carregando {
  color: var(--kordis-text-secondary);
}

/* ---------- Busca e filtro por andar ---------- */
.barra { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
.busca {
  display: flex; align-items: center; gap: 8px; flex: 1 1 320px; max-width: 520px; padding: 0 12px;
  background: #fff; border: 1px solid var(--kordis-border); border-radius: 999px; box-shadow: 0 1px 2px rgb(15 23 42 / 6%);
}
.busca:focus-within { border-color: var(--kordis-navy-800); box-shadow: 0 0 0 3px rgb(30 58 138 / 15%); }
.busca-icone { color: var(--kordis-text-secondary); font-size: 20px; }
.busca-input { flex: 1; min-width: 0; padding: 9px 0; font: inherit; font-size: 13px; color: var(--kordis-text-primary); background: none; border: 0; outline: none; }
.busca-input::-webkit-search-cancel-button { display: none; }
.busca-limpar { display: flex; padding: 2px; color: var(--kordis-text-secondary); background: none; border: 0; border-radius: 50%; cursor: pointer; }
.busca-limpar:hover { background: var(--kordis-bg-sidebar); }
.busca-limpar .material-icons { font-size: 18px; }
.filtros { display: flex; flex-wrap: wrap; gap: 8px; }
.filtro {
  display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; font: inherit; font-size: 13px;
  color: var(--kordis-text-secondary); background: var(--kordis-bg-page); border: 1px solid var(--kordis-border);
  border-radius: 999px; cursor: pointer;
}
.filtro.ativo { color: var(--kordis-text-on-navy); background: var(--kordis-navy-800); border-color: var(--kordis-navy-800); }
.contagem { font-weight: 700; }
.tarefa-excluir:hover { color: #b91c1c; background: #fee2e2; }
.aviso-exclusao { padding: 8px 10px; font-size: 12px; background: #fef3c7; border-left: 3px solid #f59e0b; border-radius: 4px; }

/* ---------- Card ---------- */
.tarefa {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 12px 12px 10px;
  /* Tipografia própria: o tema Syncfusion v35 aumentou a fonte padrão do card (15px/24px). */
  font-size: 12px;
  line-height: 1.35;
  background: #fff;
  border: 1px solid var(--kordis-border);
  border-left: 5px solid #2563eb; /* cor real vem do backend (por coluna) */
  border-radius: 8px;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08), 0 4px 10px rgba(15, 23, 42, 0.05);
  transition: box-shadow 0.15s ease, transform 0.15s ease;
}
.tarefa--editavel { cursor: pointer; }
.tarefa--editavel:hover {
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.12), 0 8px 18px rgba(15, 23, 42, 0.08);
  transform: translateY(-1px);
}

.tarefa-topo { display: flex; align-items: center; gap: 6px; }
.tarefa-topo .badge-status { margin-right: auto; }

.badge-status,
.tag-prioridade {
  padding: 1px 8px;
  font-size: 10.5px;
  font-weight: 700;
  line-height: 1.6;
  border-radius: 999px;
  white-space: nowrap;
}
.badge-status--a_fazer { color: #1d4ed8; background: #dbeafe; }
.badge-status--em_andamento { color: #b45309; background: #fef3c7; }
.badge-status--concluido { color: #047857; background: #d1fae5; }

.tag-prioridade--critica { color: #b91c1c; background: #fee2e2; }
.tag-prioridade--alta { color: #c2410c; background: #ffedd5; }
.tag-prioridade--media { color: #0369a1; background: #e0f2fe; }
.tag-prioridade--baixa { color: #475569; background: #e2e8f0; }

.tarefa-editar {
  display: flex;
  padding: 2px;
  color: var(--kordis-text-secondary);
  background: none;
  border: 0;
  border-radius: 6px;
  cursor: pointer;
}
.tarefa-editar:hover { color: var(--kordis-navy-800); background: var(--kordis-bg-sidebar); }
.tarefa-editar .material-icons { font-size: 16px; }

.tarefa-titulo {
  font-size: 13.5px;
  font-weight: 700;
  color: var(--kordis-navy-900);
}

.tarefa-subtitulo {
  font-size: 12px;
  color: var(--kordis-text-secondary);
}

.tarefa-vinculos { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.vinculo {
  display: inline-flex;
  align-items: center;
  gap: 3px;
  font-size: 11.5px;
  font-weight: 600;
  color: var(--kordis-text-primary);
}
.vinculo .material-icons { font-size: 14px; color: var(--kordis-teal-500); }

.tarefa-categoria {
  padding: 1px 8px;
  font-size: 11px;
  font-weight: 600;
  color: var(--kordis-text-secondary);
  background: var(--kordis-bg-sidebar);
  border: 1px solid var(--kordis-border);
  border-radius: 999px;
}

.tarefa-rodape {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-top: 2px;
  padding-top: 6px;
  border-top: 1px solid var(--kordis-border);
  font-size: 11px;
  color: var(--kordis-text-secondary);
}
.rodape-item { display: inline-flex; align-items: center; gap: 3px; min-width: 0; }
.rodape-item:last-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rodape-item .material-icons { font-size: 14px; }

/* ---------- Modal ---------- */
.formulario {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.campo {
  display: flex;
  flex-direction: column;
  gap: 4px;
  flex: 1;
  font-size: 13px;
  color: var(--kordis-text-secondary);
}

.campo-erro {
  color: var(--kordis-danger-text);
  font-size: 12px;
}

.linha { display: flex; gap: 12px; }

.acoes {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
</style>
