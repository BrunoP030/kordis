<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount } from 'vue'
import { DialogComponent as EjsDialog } from '@syncfusion/ej2-vue-popups'
import { DropDownListComponent as EjsDropdownlist } from '@syncfusion/ej2-vue-dropdowns'
import { DateTimePickerComponent as EjsDatetimepicker, DatePickerComponent as EjsDatepicker } from '@syncfusion/ej2-vue-calendars'
import { ButtonComponent as EjsButton } from '@syncfusion/ej2-vue-buttons'
import { useAuthStore } from '../../stores/auth'
import { useBedPresenter } from '../../presenters/useBedPresenter'
import opcoesService from '../../services/opcoesService'

const auth = useAuthStore()
const { leitos, carregando, erro, mudarStatus } = useBedPresenter()
// Só quem gerencia leitos (enfermeiros) altera o status; os demais perfis apenas visualizam.
const podeGerenciar = computed(() => auth.tem('leitos.gerenciar'))

// Verde = vago, azul = ocupado, amarelo = aguardando higienização.
const STATUS = {
  disponivel: { texto: 'Vago', curto: 'Vago', plural: 'Vagos', icone: 'check_circle' },
  ocupado: { texto: 'Ocupado', curto: 'Ocupado', plural: 'Ocupados', icone: 'bed' },
  limpeza: { texto: 'Aguardando Higienização', curto: 'Higienização', plural: 'Higienização', icone: 'cleaning_services' },
}
const OPCOES_STATUS = Object.entries(STATUS).map(([valor, { texto }]) => ({ valor, texto }))

// ---------- Busca e filtro ----------
const busca = ref('')
const filtro = ref('todos')

// Sem acento e sem diferença de maiúsculas: "medico" acha "Médico".
const normalizar = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

// Pesquisa por código do leito, paciente, médico, setor e andar.
const leitosBuscados = computed(() => {
  const termo = normalizar(busca.value).trim()
  if (!termo) return leitos.value
  return leitos.value.filter((l) =>
    [l.Codigo, l.Paciente, l.Medico, l.Setor, l.Andar].some((campo) => normalizar(campo).includes(termo))
  )
})

// ---------- Filtro por andar e setor ----------
const filtroAndar = ref('todos')
const filtroSetor = ref('todos')

// Andares e setores existentes nos leitos, na ordem do hospital.
const andares = computed(() => {
  const mapa = new Map()
  for (const l of leitos.value) {
    if (l.SetorId && !mapa.has(l.Andar)) mapa.set(l.Andar, l.AndarNumero)
  }
  return [...mapa.entries()].sort((a, b) => a[1] - b[1]).map(([nome]) => nome)
})
const setoresDoAndar = computed(() => {
  const mapa = new Map()
  for (const l of leitos.value) {
    if (!l.SetorId || (filtroAndar.value !== 'todos' && l.Andar !== filtroAndar.value)) continue
    if (!mapa.has(l.SetorId)) mapa.set(l.SetorId, { id: l.SetorId, nome: l.Setor, ordem: l.AndarNumero })
  }
  return [...mapa.values()].sort((a, b) => a.ordem - b.ordem || a.nome.localeCompare(b.nome, 'pt-BR'))
})
function escolherAndar(andar) {
  filtroAndar.value = andar
  filtroSetor.value = 'todos' // o setor escolhido pode não pertencer ao novo andar
}

// A busca e o andar/setor valem para todos os botões de status (as contagens acompanham).
const leitosDoLocal = computed(() =>
  leitosBuscados.value.filter((l) =>
    (filtroAndar.value === 'todos' || l.Andar === filtroAndar.value) &&
    (filtroSetor.value === 'todos' || l.SetorId === filtroSetor.value)
  )
)
const contagemAndar = (andar) => leitosBuscados.value.filter((l) => andar === 'todos' ? true : l.Andar === andar).length
const contagem = computed(() => ({
  todos: leitosDoLocal.value.length,
  ...Object.fromEntries(Object.keys(STATUS).map((s) => [s, leitosDoLocal.value.filter((l) => l.Status === s).length])),
}))
const comCirurgia = computed(() => leitosDoLocal.value.filter((l) => l.Cirurgia).length)
const leitosFiltrados = computed(() => {
  if (filtro.value === 'todos') return leitosDoLocal.value
  if (filtro.value === 'cirurgia') return leitosDoLocal.value.filter((l) => l.Cirurgia)
  return leitosDoLocal.value.filter((l) => l.Status === filtro.value)
})

// ---------- Ligação com o Centro Cirúrgico ----------
const hora = (iso) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })

// Como a cirurgia aparece no card: paciente em cirurgia (origem) ou leito reservado para o pós-operatório (destino).
function infoCirurgia(leito) {
  const c = leito.Cirurgia
  if (!c) return null
  const sala = c.Sala ? ` · ${c.Sala}` : ''
  if (c.Papel === 'origem') {
    if (c.Estado === 'em_andamento') {
      return { tom: 'andamento', icone: 'local_hospital', titulo: 'Paciente em cirurgia', detalhe: `Saiu do leito${sala}${c.OutroLeito ? ` · volta para o ${c.OutroLeito}` : ' · retorna a este leito'}` }
    }
    return {
      tom: c.Estado === 'atrasado' ? 'atrasada' : 'agendada',
      icone: 'event',
      titulo: c.Estado === 'atrasado' ? `Cirurgia atrasada (prevista ${hora(c.Inicio)})` : `Vai para cirurgia às ${hora(c.Inicio)}`,
      detalhe: `${c.Sala ?? 'Centro Cirúrgico'}${c.OutroLeito ? ` · depois segue para o ${c.OutroLeito}` : ' · retorna a este leito'}`,
    }
  }
  return {
    tom: c.Estado === 'em_andamento' ? 'andamento' : 'reserva',
    icone: 'bookmark',
    titulo: c.Estado === 'em_andamento' ? 'Aguardando paciente da cirurgia' : `Reservado para pós-operatório (${hora(c.Inicio)})`,
    detalhe: `${c.OutroLeito ? `Vem do ${c.OutroLeito}` : 'Centro Cirúrgico'}${sala}`,
  }
}

// Agrupa por Andar › Setor (cadastrados em Cadastro); leitos sem setor ficam num grupo à parte.
const grupos = computed(() => {
  const mapa = new Map()
  for (const l of leitosFiltrados.value) {
    const chave = l.SetorId ?? 'sem'
    if (!mapa.has(chave)) {
      mapa.set(chave, {
        chave,
        titulo: l.SetorId ? `${l.Andar} › ${l.Setor}` : 'Sem setor definido',
        ordem: l.SetorId ? l.AndarNumero : Number.MAX_SAFE_INTEGER,
        leitos: [],
      })
    }
    mapa.get(chave).leitos.push(l)
  }
  return [...mapa.values()].sort((a, b) => a.ordem - b.ordem || a.titulo.localeCompare(b.titulo, 'pt-BR'))
})

// ---------- Tempo no status atual ----------
const agora = ref(Date.now())
let relogio = null
onMounted(() => { relogio = setInterval(() => { agora.value = Date.now() }, 30000) })
onBeforeUnmount(() => clearInterval(relogio))

function tempoNoStatus(iso) {
  if (!iso) return '—'
  const min = Math.max(0, Math.floor((agora.value - new Date(iso).getTime()) / 60000))
  if (min < 1) return 'agora'
  if (min < 60) return `${min} min`
  const h = Math.floor(min / 60)
  if (h < 24) return `${h} h ${String(min % 60).padStart(2, '0')} min`
  return `${Math.floor(h / 24)} d ${h % 24} h`
}

// ---------- Modal "Alterar Status do Leito" ----------
const dialogo = ref(null)
const enviando = ref(false)
const leitoAtual = ref(null)
const erros = reactive({})
const form = reactive({ status: null, paciente_id: null, medico_id: null, entrada_em: null, previsao_alta: null })
const pacientes = ref([])
const medicos = ref([])

async function carregarOpcoes() {
  try {
    // recarregar: médicos ativados/inativados já refletem na próxima abertura do modal.
    const [lista, cadastros] = await Promise.all([opcoesService.pacientes(), opcoesService.cadastros({ recarregar: true })])
    pacientes.value = lista
    medicos.value = cadastros.Medicos ?? []
  } catch {
    erros.geral = 'Não foi possível carregar a lista de pacientes.'
  }
}

function abrirModal(leito) {
  if (!podeGerenciar.value) return
  leitoAtual.value = leito
  Object.keys(erros).forEach((k) => delete erros[k])
  Object.assign(form, {
    status: leito.Status,
    paciente_id: leito.PacienteId ?? null,
    medico_id: leito.MedicoId ?? null,
    entrada_em: new Date(),
    previsao_alta: null,
  })
  carregarOpcoes()
  dialogo.value?.show()
}

const dois = (n) => String(n).padStart(2, '0')
const paraData = (d) => `${d.getFullYear()}-${dois(d.getMonth() + 1)}-${dois(d.getDate())}`
const paraDataHora = (d) => `${paraData(d)} ${dois(d.getHours())}:${dois(d.getMinutes())}:00`

// Espelha as regras do backend (BedStatusRequest).
function validar() {
  Object.keys(erros).forEach((k) => delete erros[k])
  if (!form.status) erros.status = 'O status é obrigatório.'
  if (form.status === 'ocupado') {
    if (!form.paciente_id) erros.paciente_id = 'Selecione o paciente para ocupar o leito.'
    if (!form.medico_id) erros.medico_id = 'Selecione o médico responsável pelo leito.'
    if (!form.entrada_em) erros.entrada_em = 'Informe a data/hora de entrada.'
    else if (form.previsao_alta && paraData(form.previsao_alta) < paraData(form.entrada_em)) {
      erros.previsao_alta = 'A previsão de alta não pode ser antes da entrada.'
    }
  }
  return Object.keys(erros).length === 0
}

async function salvar() {
  if (!validar()) return
  enviando.value = true
  const extras = form.status === 'ocupado'
    ? {
        paciente_id: form.paciente_id,
        medico_id: form.medico_id,
        entrada_em: paraDataHora(form.entrada_em),
        previsao_alta: form.previsao_alta ? paraData(form.previsao_alta) : null,
      }
    : {}
  const resultado = await mudarStatus(leitoAtual.value.Id, form.status, extras)
  enviando.value = false

  if (resultado.ok) {
    dialogo.value?.hide()
    return
  }
  Object.assign(erros, resultado.erros)
}
</script>

<template>
  <section class="painel">
    <header class="cabecalho">
      <h1 class="titulo">Acompanhamento de Leitos</h1>
    </header>

    <div class="barra">
      <label class="busca">
        <span class="material-icons busca-icone" aria-hidden="true">search</span>
        <input
          v-model="busca"
          class="busca-input"
          type="search"
          placeholder="Buscar por leito (ex.: 201), paciente, médico, setor ou andar"
          aria-label="Buscar leitos"
        />
        <button v-if="busca" type="button" class="busca-limpar" aria-label="Limpar busca" @click="busca = ''">
          <span class="material-icons" aria-hidden="true">close</span>
        </button>
      </label>

      <div class="filtros" role="group" aria-label="Filtrar leitos por status">
        <button
          class="filtro"
          :class="{ ativo: filtro === 'todos' }"
          type="button"
          @click="filtro = 'todos'"
        >Todos <span class="contagem">{{ contagem.todos }}</span></button>
        <button
          v-for="(info, chave) in STATUS"
          :key="chave"
          class="filtro"
          :class="[`filtro-${chave}`, { ativo: filtro === chave }]"
          type="button"
          @click="filtro = chave"
        >
          <span class="bolinha" aria-hidden="true"></span>{{ info.plural }} <span class="contagem">{{ contagem[chave] }}</span>
        </button>
        <button
          class="filtro filtro-cirurgia"
          :class="{ ativo: filtro === 'cirurgia' }"
          type="button"
          @click="filtro = 'cirurgia'"
        >
          <span class="bolinha" aria-hidden="true"></span>Cirurgia <span class="contagem">{{ comCirurgia }}</span>
        </button>
      </div>
    </div>

    <div class="filtros filtros-local" role="group" aria-label="Filtrar leitos por andar">
      <span class="filtros-rotulo"><span class="material-icons" aria-hidden="true">apartment</span>Andar</span>
      <button class="filtro" :class="{ ativo: filtroAndar === 'todos' }" type="button" @click="escolherAndar('todos')">
        Todos <span class="contagem">{{ contagemAndar('todos') }}</span>
      </button>
      <button
        v-for="andar in andares"
        :key="andar"
        class="filtro"
        :class="{ ativo: filtroAndar === andar }"
        type="button"
        @click="escolherAndar(andar)"
      >{{ andar }} <span class="contagem">{{ contagemAndar(andar) }}</span></button>
    </div>
    <div v-if="setoresDoAndar.length > 1" class="filtros filtros-local" role="group" aria-label="Filtrar leitos por setor">
      <span class="filtros-rotulo"><span class="material-icons" aria-hidden="true">account_tree</span>Setor</span>
      <button class="filtro" :class="{ ativo: filtroSetor === 'todos' }" type="button" @click="filtroSetor = 'todos'">Todos</button>
      <button
        v-for="setor in setoresDoAndar"
        :key="setor.id"
        class="filtro"
        :class="{ ativo: filtroSetor === setor.id }"
        type="button"
        @click="filtroSetor = setor.id"
      >{{ setor.nome }}</button>
    </div>

    <p v-if="erro" class="erro" role="alert">{{ erro }}</p>
    <p v-if="!carregando && !leitosFiltrados.length" class="vazio">
      {{ busca ? `Nenhum leito encontrado para "${busca}".` : 'Nenhum leito para exibir.' }}
    </p>

    <section v-for="grupo in grupos" :key="grupo.chave" class="grupo">
      <h2 class="grupo-titulo">{{ grupo.titulo }} <span class="contagem">{{ grupo.leitos.length }}</span></h2>
      <div class="grade">
        <article v-for="leito in grupo.leitos" :key="leito.Id" class="leito" :class="[`leito-${leito.Status}`, { 'leito-cirurgia': leito.Cirurgia }]">
          <header class="leito-cabecalho">
            <div class="leito-id">
              <strong class="leito-codigo">{{ leito.Codigo }}</strong>
              <span v-if="leito.Setor" class="leito-local" :title="`${leito.Andar} › ${leito.Setor}`">
                {{ leito.Andar }} · {{ leito.Setor }}
              </span>
            </div>
            <span class="leito-badge">
              <span class="material-icons" aria-hidden="true">{{ STATUS[leito.Status].icone }}</span>
              {{ STATUS[leito.Status].curto }}
            </span>
          </header>

          <div class="leito-corpo">
            <template v-if="leito.Status === 'ocupado'">
              <p class="leito-paciente"><span class="material-icons" aria-hidden="true">person</span>{{ leito.Paciente ?? 'Paciente não informado' }}</p>
              <p class="leito-linha"><span class="material-icons" aria-hidden="true">medical_services</span>{{ leito.Medico ?? 'Médico não informado' }}</p>
              <p v-if="leito.PrevisaoAlta" class="leito-linha"><span class="material-icons" aria-hidden="true">event_available</span>Alta prevista: {{ leito.PrevisaoAlta }}</p>
            </template>
            <template v-else-if="leito.Status === 'limpeza'">
              <p class="leito-paciente leito-paciente--vazio"><span class="material-icons" aria-hidden="true">cleaning_services</span>Aguardando higienização</p>
              <p v-if="leito.Responsavel" class="leito-linha"><span class="material-icons" aria-hidden="true">person</span>Registrado por {{ leito.Responsavel }}</p>
            </template>
            <p v-else class="leito-paciente leito-paciente--vazio"><span class="material-icons" aria-hidden="true">check_circle</span>Disponível para admissão</p>
          </div>

          <div v-if="infoCirurgia(leito)" class="leito-cirurgia-faixa" :class="`cirurgia-${infoCirurgia(leito).tom}`" role="status">
            <span class="material-icons" aria-hidden="true">{{ infoCirurgia(leito).icone }}</span>
            <div>
              <strong>{{ infoCirurgia(leito).titulo }}</strong>
              <span>{{ infoCirurgia(leito).detalhe }}</span>
            </div>
          </div>

          <footer class="leito-rodape">
            <span class="leito-tempo" title="Tempo no status atual">
              <span class="material-icons" aria-hidden="true">schedule</span>{{ tempoNoStatus(leito.DesdeEm) }}
            </span>
            <button
              v-if="podeGerenciar"
              type="button"
              class="leito-acao"
              :title="`Alterar o status do ${leito.Codigo}`"
              @click="abrirModal(leito)"
            >
              <span class="material-icons" aria-hidden="true">swap_horiz</span>Alterar status
            </button>
          </footer>
        </article>
      </div>
    </section>

    <ejs-dialog
      v-if="podeGerenciar"
      ref="dialogo"
      :header="`Alterar Status do Leito — ${leitoAtual?.Codigo ?? ''}`"
      width="420px"
      :visible="false"
      :isModal="true"
      :showCloseIcon="true"
      :closeOnEscape="true"
    >
      <form class="formulario" novalidate @submit.prevent="salvar">
        <p v-if="erros.geral" class="erro" role="alert">{{ erros.geral }}</p>

        <label class="campo">Novo status
          <ejs-dropdownlist
            v-model="form.status"
            :dataSource="OPCOES_STATUS"
            :fields="{ text: 'texto', value: 'valor' }"
          />
          <span v-if="erros.status" class="campo-erro">{{ erros.status }}</span>
        </label>

        <p v-if="form.status === 'limpeza' && leitoAtual?.Status !== 'limpeza'" class="aviso">
          Uma tarefa de higienização será criada automaticamente na coluna Pendente do Painel.
        </p>

        <template v-if="form.status === 'ocupado'">
          <label class="campo">Paciente *
            <ejs-dropdownlist
              v-model="form.paciente_id"
              :dataSource="pacientes"
              :fields="{ text: 'Nome', value: 'Id' }"
              :allowFiltering="true"
              filterType="Contains"
              placeholder="Selecione o paciente"
            />
            <span v-if="erros.paciente_id" class="campo-erro">{{ erros.paciente_id }}</span>
          </label>
          <label class="campo">Médico responsável *
            <ejs-dropdownlist
              v-model="form.medico_id"
              :dataSource="medicos"
              :fields="{ text: 'Nome', value: 'Id' }"
              :allowFiltering="true"
              filterType="Contains"
              placeholder="Selecione o médico"
              noRecordsTemplate="Nenhum médico ativo cadastrado"
            />
            <span v-if="erros.medico_id" class="campo-erro">{{ erros.medico_id }}</span>
          </label>
          <label class="campo">Entrada *
            <ejs-datetimepicker v-model="form.entrada_em" format="dd/MM/yyyy HH:mm" />
            <span v-if="erros.entrada_em" class="campo-erro">{{ erros.entrada_em }}</span>
          </label>
          <label class="campo">Previsão de alta (opcional)
            <ejs-datepicker v-model="form.previsao_alta" format="dd/MM/yyyy" />
            <span v-if="erros.previsao_alta" class="campo-erro">{{ erros.previsao_alta }}</span>
          </label>
        </template>

        <div class="acoes">
          <ejs-button type="button" @click="dialogo?.hide()">Cancelar</ejs-button>
          <ejs-button type="submit" :is-primary="true" :disabled="enviando">
            {{ enviando ? 'Salvando...' : 'Salvar' }}
          </ejs-button>
        </div>
      </form>
    </ejs-dialog>
  </section>
</template>

<style scoped>
.cabecalho {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  margin-bottom: 16px;
}

.titulo { margin: 0; font-size: 20px; color: var(--kordis-navy-900); }
.erro { color: var(--kordis-danger-text); }
.vazio { color: var(--kordis-text-secondary); }

/* Busca + filtros */
.barra { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 20px; }
.busca {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: 1 1 320px;
  max-width: 520px;
  padding: 0 12px;
  background: #fff;
  border: 1px solid var(--kordis-border);
  border-radius: 999px;
  box-shadow: 0 1px 2px rgb(15 23 42 / 6%);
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
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  font: inherit;
  font-size: 13px;
  color: var(--kordis-text-secondary);
  background: var(--kordis-bg-page);
  border: 1px solid var(--kordis-border);
  border-radius: 999px;
  cursor: pointer;
}
.filtro.ativo { color: var(--kordis-text-on-navy); background: var(--kordis-navy-800); border-color: var(--kordis-navy-800); }
.contagem { font-weight: 700; }
.filtros-local { align-items: center; margin-bottom: 12px; }
.filtros-rotulo { display: inline-flex; align-items: center; gap: 4px; margin-right: 4px; font-size: 12px; font-weight: 700; color: var(--kordis-navy-900); }
.filtros-rotulo .material-icons { font-size: 18px; }
.bolinha { width: 8px; height: 8px; border-radius: 50%; }
.filtro-disponivel .bolinha { background: var(--kordis-task-concluido); }
.filtro-ocupado .bolinha { background: var(--kordis-status-agendado-dot); }
.filtro-limpeza .bolinha { background: var(--kordis-task-progresso); }
.filtro-cirurgia .bolinha { background: #8b5cf6; }

/* Grade de cards */
.grupo { margin-bottom: 28px; }
.grupo-titulo { font-size: 0.95rem; font-weight: 700; margin: 0 0 12px; display: flex; align-items: center; gap: 8px; color: var(--kordis-navy-900); }
.grade { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; }

.leito {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 14px 14px 12px;
  color: var(--kordis-text-primary);
  background: #fff;
  border: 1px solid var(--kordis-border);
  border-top: 5px solid var(--cor-leito);
  border-radius: 12px;
  box-shadow: 0 1px 3px rgb(15 23 42 / 8%), 0 6px 16px rgb(15 23 42 / 5%);
  transition: box-shadow 0.15s, transform 0.15s;
}
.leito:hover { box-shadow: 0 4px 12px rgb(20 36 91 / 15%); transform: translateY(-2px); }
.leito-disponivel { --cor-leito: #10b981; --cor-leito-fundo: #d1fae5; --cor-leito-texto: #047857; }
.leito-ocupado { --cor-leito: #3b82f6; --cor-leito-fundo: #dbeafe; --cor-leito-texto: #1d4ed8; }
.leito-limpeza { --cor-leito: #f59e0b; --cor-leito-fundo: #fef3c7; --cor-leito-texto: #b45309; }

.leito-cabecalho { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.leito-id { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.leito-codigo { font-size: 22px; line-height: 1.1; color: var(--kordis-navy-900); }
.leito-local {
  align-self: flex-start;
  max-width: 100%;
  padding: 1px 8px;
  font-size: 11px;
  font-weight: 600;
  color: var(--kordis-text-secondary);
  background: var(--kordis-bg-sidebar);
  border-radius: 999px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.leito-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  flex: none;
  padding: 3px 9px;
  font-size: 11px;
  font-weight: 700;
  color: var(--cor-leito-texto);
  background: var(--cor-leito-fundo);
  border-radius: 999px;
}
.leito-badge .material-icons { font-size: 14px; }

.leito-corpo { display: flex; flex-direction: column; gap: 5px; min-height: 64px; }
.leito-corpo p { display: flex; align-items: center; gap: 6px; margin: 0; }
.leito-corpo .material-icons { font-size: 17px; color: var(--kordis-text-secondary); flex: none; }
.leito-paciente { font-size: 14px; font-weight: 700; color: var(--kordis-navy-900); }
.leito-paciente .material-icons { color: var(--cor-leito); }
.leito-paciente--vazio { font-weight: 600; color: var(--kordis-text-secondary); }
.leito-linha { font-size: 12.5px; color: var(--kordis-text-primary); }

.leito-rodape {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding-top: 10px;
  border-top: 1px solid var(--kordis-border);
}
.leito-tempo { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; color: var(--kordis-text-secondary); }
.leito-tempo .material-icons { font-size: 16px; }
.leito-acao {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 5px 10px;
  font: inherit;
  font-size: 12px;
  font-weight: 600;
  color: var(--kordis-navy-800);
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  border-radius: 8px;
  cursor: pointer;
}
.leito-acao:hover { background: #dbeafe; }
.leito-acao:focus-visible { outline: 2px solid var(--kordis-navy-800); outline-offset: 2px; }
.leito-acao .material-icons { font-size: 16px; }

/* Ligação com o Centro Cirúrgico */
.leito-cirurgia-faixa {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 8px 10px;
  font-size: 12px;
  color: var(--faixa-texto);
  background: var(--faixa-fundo);
  border-left: 4px solid var(--faixa-cor);
  border-radius: 6px;
}
.leito-cirurgia-faixa > .material-icons { flex: none; font-size: 18px; color: var(--faixa-cor); }
.leito-cirurgia-faixa div { display: flex; flex-direction: column; gap: 1px; min-width: 0; }
.leito-cirurgia-faixa strong { font-size: 12.5px; }
.cirurgia-andamento { --faixa-cor: #7c3aed; --faixa-fundo: #ede9fe; --faixa-texto: #5b21b6; }
.cirurgia-agendada { --faixa-cor: #2563eb; --faixa-fundo: #eff6ff; --faixa-texto: #1e40af; }
.cirurgia-reserva { --faixa-cor: #0d9488; --faixa-fundo: #ccfbf1; --faixa-texto: #115e59; }
.cirurgia-atrasada { --faixa-cor: #dc2626; --faixa-fundo: #fee2e2; --faixa-texto: #991b1b; }
.leito-cirurgia { box-shadow: 0 0 0 2px rgb(139 92 246 / 25%), 0 6px 16px rgb(15 23 42 / 5%); }

/* Modal */
.formulario { display: flex; flex-direction: column; gap: 12px; }
.campo { display: flex; flex-direction: column; gap: 4px; font-size: 13px; color: var(--kordis-text-secondary); }
.campo-erro { color: var(--kordis-danger-text); font-size: 12px; }
.aviso {
  margin: 0;
  padding: 8px 10px;
  font-size: 12px;
  color: var(--kordis-text-primary);
  background: color-mix(in srgb, var(--kordis-task-progresso) 15%, var(--kordis-bg-page));
  border-left: 3px solid var(--kordis-task-progresso);
  border-radius: 4px;
}
.acoes { display: flex; justify-content: flex-end; gap: 8px; }
</style>
