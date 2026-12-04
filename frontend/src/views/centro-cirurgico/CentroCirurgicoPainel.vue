<script setup>
import { ref, reactive, computed, provide, watch } from 'vue'
import {
  ScheduleComponent as EjsSchedule,
  ViewsDirective as EViews,
  ViewDirective as EView,
  ResourcesDirective as EResources,
  ResourceDirective as EResource,
  Day,
} from '@syncfusion/ej2-vue-schedule'
import { DialogComponent as EjsDialog } from '@syncfusion/ej2-vue-popups'
import {
  ComboBoxComponent as EjsCombobox,
  DropDownListComponent as EjsDropdownlist,
  MultiSelectComponent as EjsMultiselect,
} from '@syncfusion/ej2-vue-dropdowns'
import { TextBoxComponent as EjsTextbox } from '@syncfusion/ej2-vue-inputs'
import { DatePickerComponent as EjsDatepicker, TimePickerComponent as EjsTimepicker } from '@syncfusion/ej2-vue-calendars'
import { ButtonComponent as EjsButton } from '@syncfusion/ej2-vue-buttons'
import { useAuthStore } from '../../stores/auth'
import { useSurgicalBoardPresenter } from '../../presenters/useSurgicalBoardPresenter'
import opcoesService from '../../services/opcoesService'

provide('schedule', [Day])

const auth = useAuthStore()
const podeGerenciar = computed(() => auth.tem('centro-cirurgico.gerenciar'))
// Só o Administrador exclui um agendamento (o backend valida de novo).
const podeExcluir = computed(() => auth.tem('centro-cirurgico.excluir'))
const {
  data, reservas, cirurgias, salas, todasSalas, resumo, carregando, erro,
  mudarDia, irParaHoje, definirData,
  criarCirurgia, atualizarCirurgia, executarAcao, excluirCirurgia, criarSala, alternarSala,
} = useSurgicalBoardPresenter()

// ---------- Catálogos ----------
const LEGENDA = [
  { chave: 'agendado', texto: 'Agendado' },
  { chave: 'em_andamento', texto: 'Em andamento' },
  { chave: 'atrasado', texto: 'Atrasado' },
  { chave: 'limpeza', texto: 'Limpeza' },
  { chave: 'concluido', texto: 'Concluído' },
]
const ROTULO_STATUS = { ...Object.fromEntries(LEGENDA.map((l) => [l.chave, l.texto])), cancelado: 'Cancelado' }

const TIPOS = [
  { valor: 'eletiva', texto: 'Eletiva' },
  { valor: 'urgencia', texto: 'Urgência' },
  { valor: 'emergencia', texto: 'Emergência' },
]
const ROTULO_TIPO = Object.fromEntries(TIPOS.map((t) => [t.valor, t.texto]))

const PORTES = [
  { valor: 'pequeno', texto: 'Pequeno porte' },
  { valor: 'medio', texto: 'Médio porte' },
  { valor: 'grande', texto: 'Grande porte' },
  { valor: 'especial', texto: 'Porte especial' },
]
const ANESTESIAS = [
  { valor: 'geral', texto: 'Geral' },
  { valor: 'raquidiana', texto: 'Raquidiana' },
  { valor: 'peridural', texto: 'Peridural' },
  { valor: 'sedacao', texto: 'Sedação' },
  { valor: 'bloqueio', texto: 'Bloqueio regional' },
  { valor: 'local', texto: 'Local' },
]
// Procedimentos vêm do cadastro (menu Cadastro > Procedimentos), recarregados a cada abertura do formulário.
const procedimentosCadastro = ref([])
// Cirurgia antiga com procedimento fora do cadastro: mantém o valor para não perdê-lo na edição.
const procedimentosOpcoes = computed(() => {
  const atual = form.procedimento
  return atual && !procedimentosCadastro.value.includes(atual) ? [atual, ...procedimentosCadastro.value] : procedimentosCadastro.value
})
// Pacientes ativos ou internados do cadastro. LGPD: a lista mostra o nome só para escolher;
// a agenda grava e exibe apenas o identificador (iniciais + nº do prontuário).
const pacientesAtivos = ref([])
async function carregarPacientes() {
  try {
    pacientesAtivos.value = await opcoesService.pacientes('', { ativos: true })
  } catch {
    erros.geral = 'Não foi possível carregar a lista de pacientes.'
  }
}
const pacientesOpcoes = computed(() => {
  const lista = pacientesAtivos.value.map((p) => ({ Valor: p.Identificador, Texto: `${p.Nome} — ${p.Identificador}` }))
  // Cirurgia antiga com paciente fora da lista (ex.: "A.R."): mantém o valor para não perdê-lo na edição.
  const atual = form.paciente
  if (atual && !lista.some((p) => p.Valor === atual)) lista.unshift({ Valor: atual, Texto: atual })
  return lista
})
// Leitos (Acompanhamento de Leitos): origem = paciente internado que vai para a cirurgia; destino = leito do pós-operatório.
// LGPD: só o identificador reduzido do paciente aparece aqui.
const leitosCadastro = ref([])
async function carregarLeitos() {
  try {
    const dados = await opcoesService.cadastros({ recarregar: true })
    leitosCadastro.value = dados.Leitos ?? []
    procedimentosCadastro.value = (dados.Procedimentos ?? []).map((p) => p.Nome)
  } catch {
    erros.geral = 'Não foi possível carregar as listas de leitos e procedimentos.'
  }
}
const ROTULO_LEITO = { disponivel: 'Vago', limpeza: 'Aguardando higienização', ocupado: 'Ocupado' }
const leitosOrigem = computed(() =>
  leitosCadastro.value
    .filter((l) => l.Id === form.leito_id || (l.Status === 'ocupado' && l.PacienteIdentificador))
    .map((l) => ({ Id: l.Id, Texto: `${l.Nome} — ${l.PacienteIdentificador ?? 'sem paciente'}${l.Setor ? ` (${l.Setor})` : ''}` }))
)
const leitosDestino = computed(() =>
  leitosCadastro.value
    .filter((l) => l.Id === form.leito_destino_id || (l.Status !== 'ocupado' && l.Id !== form.leito_id))
    .map((l) => ({ Id: l.Id, Texto: `${l.Nome} — ${ROTULO_LEITO[l.Status] ?? l.Status}${l.Setor ? ` (${l.Setor})` : ''}` }))
)
const CIRURGIOES = ['Dra. Helena', 'Dr. Rafael Costa', 'Dra. Camila Nogueira', 'Dr. André Lima']
const ANESTESISTAS = ['Dr. Marcelo Tavares', 'Dra. Paula Mendes', 'Dr. Eduardo Ribeiro']
const EQUIPE_APOIO = [
  'Bruno Pires - Enfermagem',
  'Carla Souza - Instrumentação cirúrgica',
  'Diego Martins - Técnico de enfermagem',
  'Fernanda Alves - Enfermagem',
  'João Lima - Técnico de radiologia',
  'Mariana Costa - Auxiliar de enfermagem',
]
const EQUIPAMENTOS = [
  'Intensificador de imagem',
  'Prótese ortopédica',
  'Tela cirúrgica',
  'Torre de vídeo',
]
const equipeApoioOpcoes = computed(() => [
  ...EQUIPE_APOIO,
  ...(form.equipe_apoio ?? []).filter((pessoa) => !EQUIPE_APOIO.includes(pessoa)),
])
// Materiais: vários por cirurgia (gravados separados por vírgula); os digitados também entram na lista.
const equipamentosOpcoes = computed(() => [
  ...EQUIPAMENTOS,
  ...(form.equipamentos ?? []).filter((item) => !EQUIPAMENTOS.includes(item)),
])
const rotulo = (lista, valor) => lista.find((i) => i.valor === valor)?.texto ?? '—'
const camposLista = { text: 'texto', value: 'valor' }

// Cartões de resumo do topo (campo = chave em `resumo`).
const KPIS = [
  { chave: 'total', campo: 'total', rotulo: 'Cirurgias no dia', icone: 'event_note' },
  { chave: 'andamento', campo: 'em_andamento', rotulo: 'Em andamento', icone: 'play_circle' },
  { chave: 'agendado', campo: 'agendado', rotulo: 'Agendadas', icone: 'schedule' },
  { chave: 'atrasado', campo: 'atrasado', rotulo: 'Atrasadas', icone: 'warning' },
  { chave: 'limpeza', campo: 'limpeza', rotulo: 'Em limpeza', icone: 'cleaning_services' },
  { chave: 'urgente', campo: 'urgentes', rotulo: 'Urgência / emergência', icone: 'emergency' },
  { chave: 'ocupacao', campo: 'ocupacao', rotulo: 'Ocupação das salas', icone: 'donut_small', sufixo: '%', barra: true },
]

// Cirurgias do dia por sala (cabeçalho das colunas da agenda).
const totalDaSala = (id) => cirurgias.value.filter((c) => c.RoomId === id).length

// ---------- Detalhes: equipe e equipamentos em "chips" ----------
// "Maria - Enfermagem, João - Radiologia" → [{ nome, funcao }]
const listaDe = (texto) => String(texto ?? '').split(/,|\n/).map((t) => t.trim()).filter(Boolean)
const equipeDetalhe = computed(() =>
  listaDe(detalhe.value?.EquipeApoio).map((item) => {
    const [nome, ...resto] = item.split(' - ')
    return { nome, funcao: resto.join(' - ') }
  })
)
const equipamentosDetalhe = computed(() => listaDe(detalhe.value?.Equipamentos))
const duracaoPrevista = computed(() => {
  const d = detalhe.value
  if (!d) return ''
  const min = Math.round((new Date(d.EndTime) - new Date(d.StartTime)) / 60000)
  return Number.isFinite(min) && min > 0 ? duracao(min) : ''
})
const ICONE_STATUS = { agendado: 'schedule', em_andamento: 'play_circle', atrasado: 'warning', limpeza: 'cleaning_services', concluido: 'check_circle', cancelado: 'cancel' }

// ---------- Agenda ----------
const dataSelecionada = computed(() => new Date(`${data.value}T00:00:00`))
const dataFormatada = computed(() =>
  dataSelecionada.value.toLocaleDateString('pt-BR', { weekday: 'long', day: '2-digit', month: 'long', year: 'numeric' })
)
const ehHoje = computed(() => dataSelecionada.value.toDateString() === new Date().toDateString())

// A agenda mostra as 24 h; ao abrir, rola até as 07:00 para o expediente ficar à vista.
const agendaRef = ref(null)
function rolarParaExpediente() {
  setTimeout(() => agendaRef.value?.ej2Instances?.scrollTo('07:00'), 0)
}

const eventSettings = computed(() => ({
  dataSource: reservas.value,
  template: 'eventTemplate',
  fields: {
    id: 'Id',
    subject: { name: 'Subject' },
    startTime: { name: 'StartTime' },
    endTime: { name: 'EndTime' },
  },
}))

const hora = (valor) => {
  if (!valor) return '—'
  if (valor instanceof Date) {
    return `${String(valor.getHours()).padStart(2, '0')}:${String(valor.getMinutes()).padStart(2, '0')}`
  }
  return String(valor).slice(11, 16)
}

// 45 → "45 min" · 130 → "2h10" · 9921 → "6d 21h"
function duracao(min) {
  if (min < 60) return `${min} min`
  const d = Math.floor(min / 1440)
  const h = Math.floor((min % 1440) / 60)
  const m = min % 60
  if (d) return h ? `${d}d ${h}h` : `${d}d`
  return m ? `${h}h${String(m).padStart(2, '0')}` : `${h}h`
}

function aoAbrirPopup(args) {
  // A agenda é só visual: tudo é criado/alterado pelos botões e pelo painel de detalhes.
  if (args.type === 'Editor' || args.type === 'QuickInfo' || args.type === 'DeleteAlert') args.cancel = true
}

function aoClicarEvento(args) {
  args.cancel = true
  abrirDetalhes(args.event)
}

// Clique numa célula vazia abre o agendamento já na sala e no horário escolhidos.
function aoClicarCelula(args) {
  args.cancel = true
  if (!podeGerenciar.value) return
  const sala = salas.value[args.groupIndex ?? 0]
  abrirFormulario(null, { sala: sala?.Id ?? null, inicio: args.startTime })
}

// ---------- Utilitários de formulário ----------
const dois = (n) => String(n).padStart(2, '0')
const paraIso = (dia, h) =>
  `${dia.getFullYear()}-${dois(dia.getMonth() + 1)}-${dois(dia.getDate())} ${dois(h.getHours())}:${dois(h.getMinutes())}:00`
const limpar = (obj) => Object.keys(obj).forEach((k) => delete obj[k])

// ---------- Formulário de cirurgia (criar / editar) ----------
const dlgForm = ref(null)
const enviando = ref(false)
const erros = reactive({})
const form = reactive({})

// Escolher o leito de origem define o paciente da cirurgia (o internado naquele leito).
watch(() => form.leito_id, (id) => {
  if (!id) return
  const leito = leitosCadastro.value.find((l) => l.Id === id)
  if (leito?.PacienteIdentificador) form.paciente = leito.PacienteIdentificador
  if (form.leito_destino_id === id) form.leito_destino_id = null
})
const editandoId = ref(null)

function novoForm() {
  return {
    surgical_room_id: null,
    procedimento: '',
    cirurgiao: '',
    paciente: '',
    leito_id: null,
    leito_destino_id: null,
    tipo: 'eletiva',
    porte: null,
    anestesia: null,
    anestesista: '',
    equipe_apoio: [],
    equipamentos: [],
    reserva_uti: false,
    reserva_sangue: false,
    observacoes: '',
    data: dataSelecionada.value,
    inicio: null,
    fim: null,
  }
}

function abrirFormulario(cirurgia = null, sugestao = {}) {
  limpar(erros)
  editandoId.value = cirurgia?.Id ?? null
  const base = novoForm()
  if (cirurgia) {
    const inicio = new Date(cirurgia.StartTime)
    Object.assign(base, {
      surgical_room_id: cirurgia.RoomId,
      procedimento: cirurgia.Subject,
      cirurgiao: cirurgia.Cirurgiao,
      paciente: cirurgia.Paciente ?? '',
      leito_id: cirurgia.LeitoId ?? null,
      leito_destino_id: cirurgia.LeitoDestinoId ?? null,
      tipo: cirurgia.Tipo,
      porte: cirurgia.Porte,
      anestesia: cirurgia.Anestesia,
      anestesista: cirurgia.Anestesista ?? '',
      equipe_apoio: cirurgia.EquipeApoio
        ? cirurgia.EquipeApoio.split(',').map((pessoa) => pessoa.trim()).filter(Boolean)
        : [],
      equipamentos: listaDe(cirurgia.Equipamentos),
      reserva_uti: cirurgia.ReservaUti,
      reserva_sangue: cirurgia.ReservaSangue,
      observacoes: cirurgia.Observacoes ?? '',
      data: inicio,
      inicio,
      fim: new Date(cirurgia.EndTime),
    })
  } else if (sugestao.inicio) {
    base.surgical_room_id = sugestao.sala
    base.inicio = sugestao.inicio
    base.fim = new Date(sugestao.inicio.getTime() + 60 * 60 * 1000)
  } else {
    base.surgical_room_id = salas.value.length === 1 ? salas.value[0].Id : null
  }
  limpar(form)
  Object.assign(form, base)
  carregarLeitos()
  carregarPacientes() // lista atualizada a cada abertura (altas e novas internações refletem na hora)
  dlgDetalhes.value?.hide()
  dlgForm.value?.show()
}

// Espelha as regras do backend (SurgicalBookingRequest).
function validar() {
  limpar(erros)
  if (!form.surgical_room_id) erros.surgical_room_id = 'Selecione a sala.'
  if (!form.procedimento.trim()) erros.procedimento = 'Informe o procedimento.'
  if (!form.cirurgiao.trim()) erros.cirurgiao = 'Informe o cirurgião.'
  if (form.leito_id && form.leito_id === form.leito_destino_id) erros.leito_destino_id = 'O leito de destino deve ser diferente do de origem.'
  if (!(form.paciente ?? '').trim()) erros.paciente = 'Selecione o paciente ou o leito de origem.'
  else if (form.paciente.length > 30) erros.paciente = 'Use apenas iniciais ou nº do prontuário (máx. 30 caracteres).'
  if (!form.data) erros.data = 'Informe a data.'
  if (!form.inicio) erros.inicio = 'Informe o horário de início.'
  if (!form.fim) erros.fim = 'Informe o horário de fim.'
  if (form.data && form.inicio && form.fim && paraIso(form.data, form.fim) <= paraIso(form.data, form.inicio)) {
    erros.fim = 'O fim deve ser depois do início.'
  }
  return Object.keys(erros).length === 0
}

async function salvar() {
  if (!validar()) return
  enviando.value = true
  const texto = (v) => v?.trim() || null
  const dados = {
    surgical_room_id: form.surgical_room_id,
    procedimento: form.procedimento.trim(),
    cirurgiao: form.cirurgiao.trim(),
    paciente: (form.paciente ?? '').trim(),
    leito_id: form.leito_id || null,
    leito_destino_id: form.leito_destino_id || null,
    tipo: form.tipo,
    porte: form.porte,
    anestesia: form.anestesia,
    anestesista: texto(form.anestesista),
    equipe_apoio: form.equipe_apoio.length ? form.equipe_apoio.join(', ') : null,
    equipamentos: form.equipamentos?.length ? form.equipamentos.join(', ') : null,
    reserva_uti: form.reserva_uti,
    reserva_sangue: form.reserva_sangue,
    observacoes: texto(form.observacoes),
    inicio_previsto: paraIso(form.data, form.inicio),
    fim_previsto: paraIso(form.data, form.fim),
  }
  const resultado = editandoId.value
    ? await atualizarCirurgia(editandoId.value, dados)
    : await criarCirurgia(dados)
  enviando.value = false

  if (resultado.ok) {
    dlgForm.value?.hide()
    // Se a cirurgia foi para outro dia, acompanha a data para o usuário vê-la.
    if (!resultado.cirurgia.StartTime.startsWith(data.value)) definirData(form.data)
    return
  }
  const mapa = { inicio_previsto: 'inicio', fim_previsto: 'fim' }
  for (const [campo, msg] of Object.entries(resultado.erros)) erros[mapa[campo] ?? campo] = msg
}

// ---------- Detalhes + ações de fluxo ----------
const dlgDetalhes = ref(null)
const detalheId = ref(null)
const acaoEmCurso = ref(false)
const erroAcao = ref(null)
const cancelando = ref(false)
const motivo = ref('')
const excluindo = ref(false)

// Sempre lê a versão mais recente (atualizada em tempo real pelo broadcast).
const detalhe = computed(() => cirurgias.value.find((c) => c.Id === detalheId.value) ?? null)
const nomeSala = (id) => todasSalas.value.concat(salas.value).find((s) => s.Id === id)?.Nome ?? '—'
const emAgendamento = computed(() => ['agendado', 'atrasado'].includes(detalhe.value?.Status))

function abrirDetalhes(cirurgia) {
  detalheId.value = cirurgia.Id
  erroAcao.value = null
  cancelando.value = false
  excluindo.value = false
  motivo.value = ''
  dlgDetalhes.value?.show()
}

async function rodarAcao(acao, corpo) {
  acaoEmCurso.value = true
  erroAcao.value = null
  const r = await executarAcao(detalheId.value, acao, corpo)
  acaoEmCurso.value = false
  if (!r.ok) {
    erroAcao.value = Object.values(r.erros)[0]
    return false
  }
  return true
}

async function confirmarCancelamento() {
  if (!motivo.value.trim()) {
    erroAcao.value = 'Informe o motivo do cancelamento.'
    return
  }
  if (await rodarAcao('cancelar', { motivo: motivo.value.trim() })) dlgDetalhes.value?.hide()
}

async function confirmarExclusao() {
  acaoEmCurso.value = true
  erroAcao.value = null
  const r = await excluirCirurgia(detalheId.value)
  acaoEmCurso.value = false
  if (r.ok) dlgDetalhes.value?.hide()
  else erroAcao.value = r.erro
}

// ---------- Cadastro de salas ----------
const dlgSalas = ref(null)
const formSala = reactive({ nome: '', especialidade_id: null })
const errosSala = reactive({})
const especialidades = ref([])

async function abrirSalas() {
  limpar(errosSala)
  Object.assign(formSala, { nome: '', especialidade_id: null })
  dlgSalas.value?.show()
  try {
    especialidades.value = (await opcoesService.cadastros()).Especialidades
  } catch {
    errosSala.geral = 'Não foi possível carregar as especialidades.'
  }
}

async function adicionarSala() {
  limpar(errosSala)
  if (!formSala.nome.trim()) {
    errosSala.nome = 'Informe o nome da sala.'
    return
  }
  // status: 1 = Sim (sala ativa)
  const r = await criarSala({ nome: formSala.nome.trim(), especialidade_id: formSala.especialidade_id || null, status: 1 })
  if (r.ok) Object.assign(formSala, { nome: '', especialidade_id: null })
  else Object.assign(errosSala, r.erros)
}

async function trocarSala(sala) {
  limpar(errosSala)
  const r = await alternarSala(sala)
  if (!r.ok) Object.assign(errosSala, r.erros)
}
</script>

<template>
  <section class="painel">
    <header class="cabecalho">
      <div>
        <h1 class="titulo">Centro Cirúrgico</h1>
        <p class="subtitulo">Mapa cirúrgico diário · atualização em tempo real</p>
      </div>

      <div class="acoes-topo">
        <ejs-button v-if="podeGerenciar" title="Cadastrar e ativar salas cirúrgicas" @click="abrirSalas">
          <span class="material-icons">meeting_room</span> Salas
        </ejs-button>
        <ejs-button
          v-if="podeGerenciar"
          :is-primary="true"
          :disabled="!salas.length"
          :title="salas.length ? 'Agendar uma nova cirurgia' : 'Cadastre uma sala antes de agendar'"
          @click="abrirFormulario()"
        >
          <span class="material-icons">add</span> Nova Cirurgia
        </ejs-button>
      </div>
    </header>

    <!-- Resumo do dia -->
    <div class="kpis">
      <article v-for="k in KPIS" :key="k.chave" class="kpi" :class="`kpi-${k.chave}`">
        <span class="kpi-icone material-icons" aria-hidden="true">{{ k.icone }}</span>
        <div class="kpi-texto">
          <span class="kpi-valor">{{ resumo[k.campo] }}{{ k.sufixo ?? '' }}</span>
          <span class="kpi-rotulo">{{ k.rotulo }}</span>
          <span v-if="k.barra" class="barra" aria-hidden="true"><span class="barra-preenchida" :style="{ width: `${resumo.ocupacao}%` }"></span></span>
        </div>
      </article>
    </div>

    <!-- Navegação de data + legenda -->
    <div class="barra-agenda">
      <div class="navegacao">
        <ejs-button title="Dia anterior" aria-label="Dia anterior" @click="mudarDia(-1)"><span class="material-icons">chevron_left</span></ejs-button>
        <!-- A largura fica no contêiner: no próprio componente ela ia para o <input> e o ícone transbordava. -->
        <div class="seletor-data">
          <ejs-datepicker
            :value="dataSelecionada"
            format="dd/MM/yyyy"
            :showClearButton="false"
            @change="(e) => definirData(e.value)"
          />
        </div>
        <ejs-button title="Próximo dia" aria-label="Próximo dia" @click="mudarDia(1)"><span class="material-icons">chevron_right</span></ejs-button>
        <ejs-button :disabled="ehHoje" @click="irParaHoje">Hoje</ejs-button>
        <span class="data-extenso">{{ dataFormatada }}</span>
      </div>

      <ul class="legenda" aria-label="Legenda de status">
        <li v-for="item in LEGENDA" :key="item.chave" class="legenda-item">
          <span class="bolinha" :class="`status-${item.chave}`" aria-hidden="true"></span>
          {{ item.texto }}
        </li>
      </ul>
    </div>

    <p v-if="erro" class="erro" role="alert">{{ erro }}</p>

    <div v-if="!carregando && !salas.length" class="vazio">
      <span class="material-icons vazio-icone">meeting_room</span>
      <h2>Nenhuma sala cirúrgica cadastrada</h2>
      <p v-if="podeGerenciar">Cadastre as salas do centro cirúrgico para começar a agendar cirurgias.</p>
      <p v-else>Peça a um responsável pelo centro cirúrgico para cadastrar as salas.</p>
      <ejs-button v-if="podeGerenciar" :is-primary="true" @click="abrirSalas">Cadastrar salas</ejs-button>
    </div>

    <template v-else>
      <p v-if="!carregando && !cirurgias.length" class="dica">
        Nenhuma cirurgia agendada para este dia.
        <template v-if="podeGerenciar">Use <strong>Nova Cirurgia</strong> ou clique em um horário livre da sala.</template>
      </p>

      <ejs-schedule
        ref="agendaRef"
        class="agenda"
        height="620px"
        currentView="Day"
        :selectedDate="dataSelecionada"
        :showHeaderBar="false"
        timeFormat="HH:mm"
        :readonly="true"
        startHour="00:00"
        endHour="24:00"
        :workHours="{ highlight: true, start: '07:00', end: '19:00' }"
        :timeScale="{ enable: true, interval: 60, slotCount: 2 }"
        :group="{ resources: ['Salas'] }"
        :eventSettings="eventSettings"
        :eventClick="aoClicarEvento"
        :cellClick="aoClicarCelula"
        :popupOpen="aoAbrirPopup"
        :created="rolarParaExpediente"
      >
        <e-views><e-view option="Day" /></e-views>
        <e-resources>
          <e-resource field="RoomId" title="Sala" name="Salas" :dataSource="salas" textField="Nome" idField="Id" />
        </e-resources>

        <template v-slot:resourceHeaderTemplate="{ data: sala }">
          <div class="sala-cabecalho">
            <span class="material-icons sala-cabecalho-icone" aria-hidden="true">meeting_room</span>
            <strong class="sala-cabecalho-nome">{{ sala.resourceData?.Nome ?? sala.Nome }}</strong>
            <span class="sala-cabecalho-total">{{ totalDaSala(sala.resourceData?.Id ?? sala.Id) }} cirurgia(s)</span>
          </div>
        </template>

        <template v-slot:eventTemplate="{ data: c }">
          <div
            class="reserva"
            :class="[`status-${c.Status}`, `tipo-${c.Tipo}`]"
            :title="`${c.Subject} — ${c.Cirurgiao} (${ROTULO_STATUS[c.Status]})`"
          >
            <div class="reserva-topo">
              <span class="reserva-hora">{{ hora(c.StartTime) }}–{{ hora(c.FimPrevisto) }}</span>
              <span class="reserva-status">{{ ROTULO_STATUS[c.Status] }}</span>
              <span v-if="c.Excedente > 0" class="reserva-excedente" title="Tempo além do fim previsto">+{{ duracao(c.Excedente) }}</span>
              <span v-if="c.Tipo !== 'eletiva'" class="selo" :class="`selo-${c.Tipo}`">{{ ROTULO_TIPO[c.Tipo] }}</span>
              <span v-if="c.ReservaUti" class="material-icons reserva-icone" title="Leito de UTI reservado">local_hospital</span>
              <span v-if="c.ReservaSangue" class="material-icons reserva-icone" title="Hemoderivados reservados">bloodtype</span>
            </div>
            <strong class="reserva-procedimento">{{ c.Subject }}</strong>
            <span class="reserva-linha"><span class="material-icons" aria-hidden="true">badge</span>{{ c.Cirurgiao }}</span>
            <span class="reserva-linha"><span class="material-icons" aria-hidden="true">person</span>{{ c.Paciente }}</span>
            <span v-if="c.Leito || c.LeitoDestino" class="reserva-linha">
              <span class="material-icons" aria-hidden="true">bed</span>{{ c.Leito ?? '—' }}<template v-if="c.LeitoDestino"> → {{ c.LeitoDestino }}</template>
            </span>
          </div>
        </template>
      </ejs-schedule>
    </template>

    <!-- ============ Modal: nova / editar cirurgia ============ -->
    <ejs-dialog
      ref="dlgForm"
      :header="editandoId ? 'Editar Cirurgia' : 'Nova Cirurgia'"
      width="720px"
      :visible="false"
      :isModal="true"
      :showCloseIcon="true"
      :closeOnEscape="true"
    >
      <form class="formulario" novalidate @submit.prevent="salvar">
        <p v-if="erros.geral || erros.status" class="erro" role="alert">{{ erros.geral || erros.status }}</p>

        <fieldset class="grupo">
          <legend>Caráter da cirurgia</legend>
          <div class="segmentos" role="radiogroup" aria-label="Caráter da cirurgia">
            <button
              v-for="t in TIPOS"
              :key="t.valor"
              type="button"
              role="radio"
              :aria-checked="form.tipo === t.valor"
              class="segmento"
              :class="[`segmento-${t.valor}`, { ativo: form.tipo === t.valor }]"
              @click="form.tipo = t.valor"
            >{{ t.texto }}</button>
          </div>
        </fieldset>

        <fieldset class="grupo">
          <legend>Procedimento</legend>
          <label class="campo">Procedimento *
            <ejs-combobox
              v-model="form.procedimento"
              :dataSource="procedimentosOpcoes"
              :allowFiltering="true"
              :allowCustom="false"
              noRecordsTemplate="Nenhum procedimento cadastrado. Inclua em Cadastro > Procedimentos."
              placeholder="Selecione o procedimento"
            />
            <span v-if="erros.procedimento" class="campo-erro">{{ erros.procedimento }}</span>
          </label>
          <div class="linha">
            <label class="campo">Paciente *
              <ejs-combobox
                v-model="form.paciente"
                :enabled="!form.leito_id"
                :dataSource="pacientesOpcoes"
                :fields="{ text: 'Texto', value: 'Valor' }"
                :allowFiltering="true"
                :allowCustom="false"
                filterType="Contains"
                popupWidth="340px"
                placeholder="Busque pelo nome do paciente"
                noRecordsTemplate="Nenhum paciente ativo ou internado"
              />
              <span class="campo-ajuda">{{ form.leito_id ? 'Definido pelo leito de origem.' : 'Só pacientes ativos ou internados. LGPD: a agenda mostra apenas as iniciais e o nº do prontuário.' }}</span>
              <span v-if="erros.paciente" class="campo-erro">{{ erros.paciente }}</span>
            </label>
            <label class="campo">Porte
              <ejs-dropdownlist v-model="form.porte" :dataSource="PORTES" :fields="camposLista" placeholder="Selecione" :showClearButton="true" />
            </label>
          </div>
        </fieldset>

        <fieldset class="grupo">
          <legend>Leitos (Acompanhamento de Leitos)</legend>
          <div class="linha">
            <label class="campo">Leito de origem
              <ejs-dropdownlist
                v-model="form.leito_id"
                :dataSource="leitosOrigem"
                :fields="{ text: 'Texto', value: 'Id' }"
                :allowFiltering="true"
                :showClearButton="true"
                placeholder="De onde o paciente sai"
                noRecordsTemplate="Nenhum leito ocupado"
              />
              <span v-if="erros.leito_id" class="campo-erro">{{ erros.leito_id }}</span>
            </label>
            <label class="campo">Leito de destino (pós-operatório)
              <ejs-dropdownlist
                v-model="form.leito_destino_id"
                :dataSource="leitosDestino"
                :fields="{ text: 'Texto', value: 'Id' }"
                :allowFiltering="true"
                :showClearButton="true"
                placeholder="Para onde o paciente vai"
                noRecordsTemplate="Nenhum leito livre"
              />
              <span v-if="erros.leito_destino_id" class="campo-erro">{{ erros.leito_destino_id }}</span>
            </label>
          </div>
          <span class="campo-ajuda">Aparece no painel de leitos: o de origem como "em cirurgia" e o de destino como reservado. Ao finalizar, o paciente passa ao destino e o de origem vai para higienização. Sem destino, o paciente volta ao mesmo leito.</span>
        </fieldset>

        <fieldset class="grupo">
          <legend>Sala e horário</legend>
          <div class="linha">
            <label class="campo">Sala *
              <ejs-dropdownlist v-model="form.surgical_room_id" :dataSource="salas" :fields="{ text: 'Nome', value: 'Id' }" placeholder="Selecione a sala" />
              <span v-if="erros.surgical_room_id" class="campo-erro">{{ erros.surgical_room_id }}</span>
            </label>
            <label class="campo">Data *
              <ejs-datepicker v-model="form.data" format="dd/MM/yyyy" />
              <span v-if="erros.data" class="campo-erro">{{ erros.data }}</span>
            </label>
          </div>
          <div class="linha">
            <label class="campo">Início *
              <ejs-timepicker v-model="form.inicio" format="HH:mm" :step="15" />
              <span v-if="erros.inicio" class="campo-erro">{{ erros.inicio }}</span>
            </label>
            <label class="campo">Fim previsto *
              <ejs-timepicker v-model="form.fim" format="HH:mm" :step="15" />
              <span v-if="erros.fim" class="campo-erro">{{ erros.fim }}</span>
            </label>
          </div>
        </fieldset>

        <fieldset class="grupo">
          <legend>Equipe</legend>
          <div class="linha">
            <label class="campo">Cirurgião *
              <ejs-combobox
                v-model="form.cirurgiao"
                :dataSource="CIRURGIOES"
                :allowFiltering="true"
                placeholder="Selecione ou digite o nome"
              />
              <span v-if="erros.cirurgiao" class="campo-erro">{{ erros.cirurgiao }}</span>
            </label>
            <label class="campo">Anestesista
              <ejs-combobox
                v-model="form.anestesista"
                :dataSource="ANESTESISTAS"
                :allowFiltering="true"
                placeholder="Selecione ou digite o nome"
              />
            </label>
          </div>
          <div class="linha">
            <label class="campo">Tipo de anestesia
              <ejs-dropdownlist v-model="form.anestesia" :dataSource="ANESTESIAS" :fields="camposLista" placeholder="Selecione" :showClearButton="true" />
            </label>
            <label class="campo">Equipe de apoio
              <ejs-multiselect
                v-model="form.equipe_apoio"
                :dataSource="equipeApoioOpcoes"
                mode="Box"
                :allowFiltering="true"
                :closePopupOnSelect="false"
                :showDropDownIcon="true"
                placeholder="Selecione uma ou mais pessoas"
              />
            </label>
          </div>
        </fieldset>

        <fieldset class="grupo">
          <legend>Preparo e recursos</legend>
          <label class="campo">Materiais e equipamentos especiais (OPME)
            <ejs-multiselect
              v-model="form.equipamentos"
              :dataSource="equipamentosOpcoes"
              mode="Box"
              :allowFiltering="true"
              :allowCustomValue="true"
              :closePopupOnSelect="false"
              :showDropDownIcon="true"
              placeholder="Selecione um ou mais (ou digite um novo)"
            />
            <span class="campo-ajuda">Pode selecionar vários. Para incluir um item que não está na lista, digite e tecle Enter.</span>
          </label>
          <div class="linha opcoes">
            <label class="opcao"><input v-model="form.reserva_uti" type="checkbox" /> Reservar leito de UTI no pós-operatório</label>
            <label class="opcao"><input v-model="form.reserva_sangue" type="checkbox" /> Reservar hemoderivados</label>
          </div>
          <label class="campo">Observações
            <ejs-textbox v-model="form.observacoes" :multiline="true" />
          </label>
        </fieldset>

        <div class="acoes">
          <ejs-button type="button" @click="dlgForm?.hide()">Cancelar</ejs-button>
          <ejs-button type="submit" :is-primary="true" :disabled="enviando">
            {{ enviando ? 'Salvando...' : editandoId ? 'Salvar alterações' : 'Agendar cirurgia' }}
          </ejs-button>
        </div>
      </form>
    </ejs-dialog>

    <!-- ============ Modal: detalhes da cirurgia ============ -->
    <ejs-dialog
      ref="dlgDetalhes"
      header="Detalhes da Cirurgia"
      width="560px"
      :visible="false"
      :isModal="true"
      :showCloseIcon="true"
      :closeOnEscape="true"
    >
      <!-- Sem v-if na raiz: o diálogo precisa nascer com conteúdo para ter o espaçamento interno. -->
      <div class="detalhe">
        <template v-if="detalhe">
        <!-- Faixa de destaque, na cor do status -->
        <section class="detalhe-hero" :class="`status-${detalhe.Status}`">
          <div class="detalhe-topo">
            <h2 class="detalhe-titulo">{{ detalhe.Subject }}</h2>
            <span class="status-selo" :class="`status-${detalhe.Status}`">
              <span class="material-icons" aria-hidden="true">{{ ICONE_STATUS[detalhe.Status] }}</span>{{ ROTULO_STATUS[detalhe.Status] }}
            </span>
          </div>

          <div class="detalhe-horario">
            <span class="material-icons" aria-hidden="true">schedule</span>
            <strong>{{ hora(detalhe.StartTime) }} – {{ hora(detalhe.EndTime) }}</strong>
            <span v-if="duracaoPrevista" class="detalhe-duracao">{{ duracaoPrevista }}</span>
            <span class="detalhe-sala"><span class="material-icons" aria-hidden="true">meeting_room</span>{{ nomeSala(detalhe.RoomId) }}</span>
          </div>

          <div class="selos">
            <span class="selo" :class="`selo-${detalhe.Tipo}`">{{ ROTULO_TIPO[detalhe.Tipo] }}</span>
            <span v-if="detalhe.Porte" class="selo selo-neutro">{{ rotulo(PORTES, detalhe.Porte) }}</span>
            <span v-if="detalhe.ReservaUti" class="selo selo-neutro">UTI reservada</span>
            <span v-if="detalhe.ReservaSangue" class="selo selo-neutro">Hemoderivados reservados</span>
          </div>
        </section>

        <dl class="dados">
          <div class="dado"><span class="material-icons" aria-hidden="true">person</span><div><dt>Paciente</dt><dd>{{ detalhe.Paciente }}</dd></div></div>
          <div v-if="detalhe.Leito" class="dado"><span class="material-icons" aria-hidden="true">bed</span><div><dt>Leito de origem</dt><dd>{{ detalhe.Leito }}</dd></div></div>
          <div v-if="detalhe.LeitoDestino" class="dado"><span class="material-icons" aria-hidden="true">bookmark</span><div><dt>Leito de destino</dt><dd>{{ detalhe.LeitoDestino }}</dd></div></div>
          <div class="dado"><span class="material-icons" aria-hidden="true">badge</span><div><dt>Cirurgião</dt><dd>{{ detalhe.Cirurgiao }}</dd></div></div>
          <div class="dado"><span class="material-icons" aria-hidden="true">medical_services</span><div><dt>Anestesista</dt><dd>{{ detalhe.Anestesista || '—' }}</dd></div></div>
          <div class="dado"><span class="material-icons" aria-hidden="true">vaccines</span><div><dt>Anestesia</dt><dd>{{ rotulo(ANESTESIAS, detalhe.Anestesia) }}</dd></div></div>
          <div v-if="detalhe.InicioReal" class="dado"><span class="material-icons" aria-hidden="true">play_arrow</span><div><dt>Início real</dt><dd>{{ hora(detalhe.InicioReal) }}</dd></div></div>
          <div v-if="detalhe.FimReal" class="dado"><span class="material-icons" aria-hidden="true">stop</span><div><dt>Fim real</dt><dd>{{ hora(detalhe.FimReal) }}</dd></div></div>
        </dl>

        <section v-if="equipeDetalhe.length" class="bloco">
          <h3 class="bloco-titulo"><span class="material-icons" aria-hidden="true">groups</span>Equipe de apoio</h3>
          <ul class="chips">
            <li v-for="p in equipeDetalhe" :key="p.nome + p.funcao" class="chip">
              <span class="chip-avatar" aria-hidden="true">{{ p.nome.charAt(0) }}</span>
              <span class="chip-texto"><strong>{{ p.nome }}</strong><small v-if="p.funcao">{{ p.funcao }}</small></span>
            </li>
          </ul>
        </section>

        <section v-if="equipamentosDetalhe.length" class="bloco">
          <h3 class="bloco-titulo"><span class="material-icons" aria-hidden="true">construction</span>Materiais e equipamentos</h3>
          <ul class="chips">
            <li v-for="e in equipamentosDetalhe" :key="e" class="chip chip-simples">{{ e }}</li>
          </ul>
        </section>

        <section v-if="detalhe.Observacoes" class="bloco">
          <h3 class="bloco-titulo"><span class="material-icons" aria-hidden="true">notes</span>Observações</h3>
          <p class="bloco-texto">{{ detalhe.Observacoes }}</p>
        </section>

        <section v-if="detalhe.MotivoCancelamento" class="bloco bloco-alerta">
          <h3 class="bloco-titulo"><span class="material-icons" aria-hidden="true">cancel</span>Motivo do cancelamento</h3>
          <p class="bloco-texto">{{ detalhe.MotivoCancelamento }}</p>
        </section>

        <p v-if="erroAcao" class="erro" role="alert">{{ erroAcao }}</p>

        <div v-if="podeGerenciar && cancelando" class="cancelamento">
          <label class="campo">Motivo do cancelamento *
            <ejs-textbox v-model="motivo" :multiline="true" placeholder="Ex.: Paciente sem jejum, exames pendentes..." />
          </label>
          <div class="acoes">
            <ejs-button :disabled="acaoEmCurso" @click="cancelando = false">Voltar</ejs-button>
            <ejs-button class="e-danger" :disabled="acaoEmCurso" @click="confirmarCancelamento">Confirmar cancelamento</ejs-button>
          </div>
        </div>

        <div v-else-if="podeGerenciar" class="acoes acoes-detalhe">
          <template v-if="emAgendamento">
            <ejs-button class="e-danger e-outline" :disabled="acaoEmCurso" @click="cancelando = true">Cancelar cirurgia</ejs-button>
            <ejs-button :disabled="acaoEmCurso" @click="abrirFormulario(detalhe)">Editar</ejs-button>
            <ejs-button :is-primary="true" :disabled="acaoEmCurso" @click="rodarAcao('iniciar')">Iniciar cirurgia</ejs-button>
          </template>
          <ejs-button v-else-if="detalhe.Status === 'em_andamento'" :is-primary="true" :disabled="acaoEmCurso" @click="rodarAcao('finalizar')">
            Finalizar cirurgia
          </ejs-button>
          <ejs-button v-else-if="detalhe.Status === 'limpeza'" :is-primary="true" :disabled="acaoEmCurso" @click="rodarAcao('liberar-sala')">
            Liberar sala (limpeza concluída)
          </ejs-button>
        </div>

        <div v-if="podeExcluir && !cancelando" class="exclusao">
          <template v-if="excluindo">
            <p class="exclusao-aviso">
              Excluir este agendamento definitivamente? Ele some da agenda e o leito de destino é liberado. Esta ação não pode ser desfeita.
            </p>
            <div class="acoes">
              <ejs-button :disabled="acaoEmCurso" @click="excluindo = false">Voltar</ejs-button>
              <ejs-button class="e-danger" :disabled="acaoEmCurso" @click="confirmarExclusao">Excluir definitivamente</ejs-button>
            </div>
          </template>
          <ejs-button v-else class="e-danger e-outline" :disabled="acaoEmCurso" @click="excluindo = true">
            <span class="material-icons" aria-hidden="true">delete</span> Excluir agendamento
          </ejs-button>
        </div>
        </template>
      </div>
    </ejs-dialog>

    <!-- ============ Modal: salas ============ -->
    <ejs-dialog
      ref="dlgSalas"
      header="Salas Cirúrgicas"
      width="480px"
      :visible="false"
      :isModal="true"
      :showCloseIcon="true"
      :closeOnEscape="true"
    >
      <form class="formulario" novalidate @submit.prevent="adicionarSala">
        <p v-if="errosSala.geral" class="erro" role="alert">{{ errosSala.geral }}</p>
        <div class="linha">
          <label class="campo">Nome da sala *
            <ejs-textbox v-model="formSala.nome" placeholder="Ex.: Sala 05" />
            <span v-if="errosSala.nome" class="campo-erro">{{ errosSala.nome }}</span>
          </label>
          <label class="campo">Especialidade
            <ejs-dropdownlist
              v-model="formSala.especialidade_id"
              :dataSource="especialidades"
              :fields="{ text: 'Nome', value: 'Id' }"
              :showClearButton="true"
              placeholder="Nenhuma"
            />
            <span v-if="errosSala.especialidade_id" class="campo-erro">{{ errosSala.especialidade_id }}</span>
          </label>
        </div>
        <div class="acoes"><ejs-button type="submit" :is-primary="true">Adicionar sala</ejs-button></div>
      </form>

      <ul class="lista-salas">
        <li v-for="s in todasSalas" :key="s.Id" class="sala" :class="{ inativa: !s.Ativa }">
          <div>
            <strong>{{ s.Nome }}</strong>
            <span v-if="s.Especialidade" class="sala-esp">{{ s.Especialidade }}</span>
          </div>
          <ejs-button @click="trocarSala(s)">{{ s.Ativa ? 'Desativar' : 'Ativar' }}</ejs-button>
        </li>
        <li v-if="!todasSalas.length" class="sala-vazia">Nenhuma sala cadastrada ainda.</li>
      </ul>
    </ejs-dialog>
  </section>
</template>

<style scoped>
.cabecalho {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  margin-bottom: 16px;
}
.titulo { margin: 0; font-size: 22px; color: var(--kordis-navy-900); }
.subtitulo { margin: 2px 0 0; font-size: 13px; color: var(--kordis-text-secondary); }
.acoes-topo { display: flex; gap: 8px; }
.acoes-topo .material-icons { margin-right: 4px; }

/* KPIs */
.kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 12px;
  margin-bottom: 16px;
}
.kpi {
  --kpi-cor: var(--kordis-navy-800);
  /* Ícone + número na 1ª linha, rótulo na largura toda abaixo: números alinhados entre os cards. */
  display: grid;
  grid-template-columns: 40px minmax(0, 1fr);
  align-items: center;
  align-content: start;
  column-gap: 12px;
  row-gap: 8px;
  padding: 12px 14px;
  background: #fff;
  border: 1px solid var(--kordis-border);
  border-radius: 12px;
  box-shadow: 0 1px 3px rgb(15 23 42 / 8%), 0 4px 10px rgb(15 23 42 / 4%);
}
.kpi-icone {
  display: flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 40px;
  height: 40px;
  font-size: 22px;
  color: var(--kpi-cor);
  background: color-mix(in srgb, var(--kpi-cor) 12%, #fff);
  border-radius: 10px;
}
.kpi-texto { display: contents; }
.kpi-valor { font-size: 24px; font-weight: 700; color: var(--kordis-navy-900); line-height: 1.1; }
.kpi-rotulo { grid-column: 1 / -1; font-size: 12px; line-height: 1.3; color: var(--kordis-text-secondary); }
.kpi .barra { grid-column: 1 / -1; margin-top: 0; }
.kpi-andamento { --kpi-cor: #10b981; }
.kpi-agendado { --kpi-cor: #3b82f6; }
.kpi-atrasado, .kpi-urgente { --kpi-cor: #ef4444; }
.kpi-limpeza { --kpi-cor: #f59e0b; }
.kpi-ocupacao { --kpi-cor: var(--kordis-teal-500); }
.barra { height: 6px; margin-top: 6px; background: var(--kordis-bg-sidebar); border-radius: 3px; overflow: hidden; }
.barra-preenchida { display: block; height: 100%; background: var(--kordis-teal-500); }

/* Navegação + legenda */
.barra-agenda {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: wrap;
  gap: 12px;
  margin-bottom: 12px;
}
.navegacao { display: flex; align-items: center; flex-wrap: nowrap; flex: 0 0 auto; gap: 8px; }
.seletor-data { width: 185px; flex: none; }
.data-extenso {
  display: inline-block;
  margin-left: 8px;
  padding: 0 4px;
  flex: none;
  font-size: 14px;
  font-weight: 600;
  white-space: nowrap;
  color: var(--kordis-text-primary);
}
/* Só a 1ª letra maiúscula ("domingo, 15 de novembro de 2026" → "Domingo, ..."); o capitalize deixava "De" em maiúscula. */
.data-extenso::first-letter { text-transform: uppercase; }

/* Esconde a linha do dia da semana ("Sun 15"), no cabeçalho e no recuo à esquerda: o topo mostra só as salas. */
.agenda :deep(tr:has(> .e-header-cells)) { display: none; }
.legenda { display: flex; gap: 14px; margin: 0; padding: 0; list-style: none; font-size: 13px; color: var(--kordis-text-secondary); }
.legenda-item { display: flex; align-items: center; gap: 6px; }
.bolinha { width: 10px; height: 10px; border-radius: 50%; }
.bolinha.status-agendado { background: var(--kordis-status-agendado-dot); }
.bolinha.status-em_andamento { background: var(--kordis-status-andamento-dot); }
.bolinha.status-atrasado { background: var(--kordis-task-urgente); }
.bolinha.status-limpeza { background: var(--kordis-task-progresso); }
.bolinha.status-concluido { background: var(--kordis-text-secondary); }

.erro { color: var(--kordis-danger-text); }
.dica { margin: 0 0 8px; font-size: 13px; color: var(--kordis-text-secondary); }

.vazio {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 56px 16px;
  text-align: center;
  color: var(--kordis-text-secondary);
  border: 1px dashed var(--kordis-border);
  border-radius: 8px;
}
.vazio h2 { margin: 0; font-size: 18px; color: var(--kordis-navy-900); }
.vazio p { margin: 0 0 8px; }
.vazio-icone { font-size: 44px; color: var(--kordis-teal-500); }

/* Blocos na agenda */
.reserva {
  display: flex;
  box-sizing: border-box;
  height: 100%;
  flex-direction: column;
  gap: 3px;
  overflow: hidden;
  padding: 8px 10px;
  color: var(--kordis-text-primary);
  border-left: 4px solid var(--kordis-status-agendado-dot);
  background: var(--kordis-status-agendado-bg);
  cursor: pointer;
}
.reserva-topo { display: flex; align-items: center; gap: 6px; font-size: 11px; color: var(--kordis-text-secondary); }
.reserva-status { font-size: 10px; font-weight: 700; text-transform: uppercase; }
.reserva-icone { font-size: 14px; }
.reserva-excedente { font-size: 10px; font-weight: 700; color: var(--kordis-danger-text); }
.reserva-procedimento { font-weight: 700; }
.reserva-cirurgiao { font-size: 12px; color: var(--kordis-text-secondary); }
.reserva-paciente { font-size: 11px; color: var(--kordis-text-secondary); }

/* O tema EJ2 pinta o bloco de roxo com `.e-schedule .e-vertical-view .e-day-wrapper .e-appointment`;
   o seletor precisa ser mais específico para vencer, e o template tem de ocupar a altura toda. */
.agenda :deep(.e-vertical-view .e-day-wrapper .e-appointment),
.agenda :deep(.e-vertical-view .e-all-day-appointment-wrapper .e-appointment) {
  padding: 0;
  border: 0;
  border-radius: 0;
  background: transparent;
  box-shadow: none;
}
.agenda :deep(.e-vertical-view .e-day-wrapper .e-appointment > *) { height: 100%; }
.reserva.status-em_andamento { background: var(--kordis-status-andamento-bg); border-left-color: var(--kordis-status-andamento-dot); }
.reserva.status-atrasado { background: color-mix(in srgb, var(--kordis-task-urgente) 15%, var(--kordis-bg-page)); border-left-color: var(--kordis-task-urgente); }
.reserva.status-limpeza { background: color-mix(in srgb, var(--kordis-task-progresso) 18%, var(--kordis-bg-page)); border-left-color: var(--kordis-task-progresso); }
.reserva.status-concluido { background: var(--kordis-bg-sidebar); border-left-color: var(--kordis-text-secondary); }
.reserva.tipo-emergencia { box-shadow: inset 0 0 0 1px var(--kordis-task-urgente); }

/* Selos */
.selo {
  display: inline-block;
  padding: 1px 8px;
  font-size: 11px;
  font-weight: 600;
  border-radius: 999px;
  color: var(--kordis-text-on-navy);
}
.selo-urgencia { background: var(--kordis-task-progresso); color: var(--kordis-text-primary); }
.selo-emergencia { background: var(--kordis-task-urgente); }
.selo-eletiva { background: var(--kordis-navy-800); }
.selo-neutro { background: var(--kordis-bg-sidebar); color: var(--kordis-text-secondary); border: 1px solid var(--kordis-border); }

/* Formulário */
.formulario { display: flex; flex-direction: column; gap: 14px; }
.grupo { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 10px 14px 14px; border: 1px solid var(--kordis-border); border-radius: 8px; }
.grupo legend { padding: 0 6px; font-size: 12px; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; color: var(--kordis-navy-800); }
.campo { display: flex; flex-direction: column; gap: 4px; flex: 1; font-size: 13px; color: var(--kordis-text-secondary); }
.campo-erro { color: var(--kordis-danger-text); font-size: 12px; }
.campo-ajuda { font-size: 11px; color: var(--kordis-text-secondary); }
.linha { display: flex; gap: 12px; }
.opcoes { flex-wrap: wrap; gap: 8px 24px; }
.opcao { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--kordis-text-primary); cursor: pointer; }
.acoes { display: flex; justify-content: flex-end; gap: 8px; }

.segmentos { display: flex; gap: 8px; }
.segmento {
  flex: 1;
  padding: 8px 12px;
  font: inherit;
  font-size: 13px;
  font-weight: 600;
  color: var(--kordis-text-secondary);
  background: var(--kordis-bg-page);
  border: 1px solid var(--kordis-border);
  border-radius: 6px;
  cursor: pointer;
}
.segmento.ativo { color: var(--kordis-text-on-navy); }
.segmento-eletiva.ativo { background: var(--kordis-navy-800); border-color: var(--kordis-navy-800); }
.segmento-urgencia.ativo { background: var(--kordis-task-progresso); border-color: var(--kordis-task-progresso); color: var(--kordis-text-primary); }
.segmento-emergencia.ativo { background: var(--kordis-task-urgente); border-color: var(--kordis-task-urgente); }

/* Detalhes */
.detalhe { display: flex; flex-direction: column; gap: 14px; }
.detalhe-topo { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
.detalhe-titulo { margin: 0; font-size: 18px; color: var(--kordis-navy-900); }
.selos { display: flex; flex-wrap: wrap; gap: 6px; }
.status-selo { flex-shrink: 0; padding: 2px 10px; font-size: 12px; font-weight: 700; border-radius: 999px; color: var(--kordis-text-primary); background: var(--kordis-bg-sidebar); }
.status-selo.status-agendado { background: var(--kordis-status-agendado-bg); }
.status-selo.status-em_andamento { background: var(--kordis-status-andamento-bg); }
.status-selo.status-atrasado { background: color-mix(in srgb, var(--kordis-task-urgente) 18%, var(--kordis-bg-page)); }
.status-selo.status-limpeza { background: color-mix(in srgb, var(--kordis-task-progresso) 22%, var(--kordis-bg-page)); }

.dados { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 16px; margin: 0; }
.dados div { display: flex; flex-direction: column; gap: 2px; }
.dados .largo { grid-column: 1 / -1; }
.dados dt { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--kordis-text-secondary); }
.dados dd { margin: 0; font-size: 14px; color: var(--kordis-text-primary); white-space: pre-wrap; }
.acoes-detalhe { border-top: 1px solid var(--kordis-border); padding-top: 12px; }

/* Detalhe: faixa de destaque (cor do status), dados com ícone e blocos de equipe/materiais */
.detalhe-hero {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 14px;
  border-radius: 8px;
  border-left: 4px solid var(--kordis-navy-800);
  background: var(--kordis-bg-sidebar);
}
.detalhe-hero.status-agendado { border-left-color: var(--kordis-status-agendado-dot); background: var(--kordis-status-agendado-bg); }
.detalhe-hero.status-em_andamento { border-left-color: var(--kordis-status-andamento-dot); background: var(--kordis-status-andamento-bg); }
.detalhe-hero.status-atrasado { border-left-color: var(--kordis-task-urgente); background: color-mix(in srgb, var(--kordis-task-urgente) 10%, var(--kordis-bg-page)); }
.detalhe-hero.status-limpeza { border-left-color: var(--kordis-task-progresso); background: color-mix(in srgb, var(--kordis-task-progresso) 12%, var(--kordis-bg-page)); }
.detalhe-hero .status-selo { display: inline-flex; align-items: center; gap: 4px; background: var(--kordis-bg-page); }
.detalhe-hero .status-selo .material-icons { font-size: 16px; }
.detalhe-horario { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; font-size: 14px; color: var(--kordis-text-primary); }
.detalhe-horario > .material-icons { font-size: 18px; color: var(--kordis-text-secondary); }
.detalhe-duracao {
  padding: 1px 8px;
  font-size: 12px;
  font-weight: 600;
  border-radius: 999px;
  color: var(--kordis-text-secondary);
  background: var(--kordis-bg-page);
}
.detalhe-sala { display: inline-flex; align-items: center; gap: 4px; margin-left: auto; color: var(--kordis-text-secondary); }
.detalhe-sala .material-icons { font-size: 18px; }

.dados .dado { flex-direction: row; align-items: flex-start; gap: 10px; }
.dados .dado > .material-icons { margin-top: 2px; font-size: 20px; color: var(--kordis-navy-800); }

.bloco { display: flex; flex-direction: column; gap: 8px; padding-top: 12px; border-top: 1px solid var(--kordis-border); }
.bloco-titulo { display: flex; align-items: center; gap: 6px; margin: 0; font-size: 13px; font-weight: 700; color: var(--kordis-navy-900); }
.bloco-titulo .material-icons { font-size: 18px; color: var(--kordis-navy-800); }
.bloco-texto { margin: 0; font-size: 14px; color: var(--kordis-text-primary); white-space: pre-wrap; }
.bloco-alerta { padding: 10px 12px; border: 1px solid color-mix(in srgb, var(--kordis-danger) 40%, transparent); border-radius: 8px; background: color-mix(in srgb, var(--kordis-danger) 8%, var(--kordis-bg-page)); }
.bloco-alerta .bloco-titulo, .bloco-alerta .material-icons { color: var(--kordis-danger-text); }

.chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
.chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 4px 12px 4px 4px;
  font-size: 13px;
  border: 1px solid var(--kordis-border);
  border-radius: 999px;
  background: var(--kordis-bg-page);
}
.chip-simples { padding: 4px 12px; }
.chip-avatar {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  flex-shrink: 0;
  font-size: 12px;
  font-weight: 700;
  border-radius: 50%;
  color: var(--kordis-text-on-navy);
  background: var(--kordis-teal-500);
}
.chip-texto { display: flex; flex-direction: column; line-height: 1.2; }
.chip-texto small { font-size: 11px; color: var(--kordis-text-secondary); }
.cancelamento { display: flex; flex-direction: column; gap: 10px; }

/* Salas */
.lista-salas { margin: 16px 0 0; padding: 0; list-style: none; border-top: 1px solid var(--kordis-border); }
.sala { display: flex; align-items: center; justify-content: space-between; padding: 10px 0; border-bottom: 1px solid var(--kordis-border); }
.sala.inativa { opacity: 0.55; }
.sala-esp { margin-left: 8px; font-size: 12px; color: var(--kordis-text-secondary); }
.sala-vazia { padding: 12px 0; font-size: 13px; color: var(--kordis-text-secondary); }

/* Telas estreitas: legenda quebra em linhas e os campos do formulário empilham. */
@media (max-width: 768px) {
  .legenda { flex-wrap: wrap; gap: 6px 14px; }
  .legenda-item { white-space: nowrap; }
  .linha { flex-direction: column; }
}

/* Cabeçalho da sala e linhas dos blocos da agenda */
.sala-cabecalho { display: flex; align-items: center; gap: 6px; padding: 4px 6px; min-width: 0; }
.sala-cabecalho-icone { font-size: 20px; color: var(--kordis-navy-800); }
.sala-cabecalho-nome { font-size: 13px; color: var(--kordis-navy-900); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.sala-cabecalho-total { margin-left: auto; font-size: 11px; color: var(--kordis-text-secondary); white-space: nowrap; }
.reserva-linha { display: flex; align-items: center; gap: 4px; font-size: 11px; line-height: 1.3; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.reserva-linha .material-icons { font-size: 13px; flex: none; opacity: 0.8; }
.exclusao { margin-top: 14px; padding-top: 12px; border-top: 1px dashed var(--kordis-border); display: flex; flex-direction: column; gap: 8px; align-items: flex-start; }
.exclusao .material-icons { font-size: 16px; margin-right: 4px; vertical-align: middle; }
.exclusao-aviso { margin: 0; padding: 8px 10px; font-size: 12px; background: #fee2e2; border-left: 3px solid #dc2626; border-radius: 4px; }
.exclusao .acoes { align-self: stretch; }
</style>
