import { ref } from 'vue'
import clinicalRecordService from '../services/clinicalRecordService'

export function useClinicalRecordPresenter() {
  const pacientes = ref([])
  const paciente = ref(null)
  const registros = ref([])
  const carregandoPacientes = ref(false)
  const carregandoHistorico = ref(false)
  const erro = ref(null)

  // Só consulta o servidor quando há o que pesquisar: sem busca, nenhum paciente é carregado.
  const MIN_BUSCA = 2
  const pesquisou = ref(false)
  async function buscarPacientes(busca = '') {
    pesquisou.value = busca.length >= MIN_BUSCA
    if (!pesquisou.value) {
      pacientes.value = []
      return
    }
    carregandoPacientes.value = true
    erro.value = null
    try {
      pacientes.value = await clinicalRecordService.listarPacientes(busca)
    } catch (e) {
      erro.value = e.response?.data?.message ?? 'Não foi possível carregar os pacientes.'
    } finally {
      carregandoPacientes.value = false
    }
  }

  async function selecionarPaciente(id) {
    carregandoHistorico.value = true
    erro.value = null
    try {
      const dados = await clinicalRecordService.historico(id)
      paciente.value = dados.Paciente
      registros.value = dados.Registros
    } catch (e) {
      erro.value = e.response?.data?.message ?? 'Não foi possível carregar o prontuário.'
    } finally {
      carregandoHistorico.value = false
    }
  }

  // Retorna { ok: true } ou { ok: false, erros: { campo: 'mensagem' } }.
  async function criarRegistro(dados) {
    try {
      const novo = await clinicalRecordService.criar(paciente.value.Id, dados)
      registros.value = [novo, ...registros.value]
      return { ok: true }
    } catch (e) {
      const erros = {}
      for (const [campo, msgs] of Object.entries(e.response?.data?.errors ?? {})) {
        erros[campo] = msgs[0]
      }
      if (!Object.keys(erros).length) {
        erros.geral = e.response?.data?.message ?? 'Não foi possível salvar o registro.'
      }
      return { ok: false, erros }
    }
  }

  function extrairErros(e, padrao) {
    const erros = {}
    for (const [campo, msgs] of Object.entries(e.response?.data?.errors ?? {})) erros[campo] = msgs[0]
    if (!Object.keys(erros).length) erros.geral = e.response?.data?.message ?? padrao
    return erros
  }

  // Retorna { ok: true } ou { ok: false, erros: { campo: 'mensagem' } }.
  async function atualizarRegistro(id, dados) {
    try {
      const atualizado = await clinicalRecordService.atualizar(id, dados)
      registros.value = registros.value.map((r) => (r.Id === id ? atualizado : r))
      return { ok: true }
    } catch (e) {
      return { ok: false, erros: extrairErros(e, 'Não foi possível atualizar o registro.') }
    }
  }

  // Retorna { ok: true } ou { ok: false, erro }.
  async function excluirRegistro(id) {
    try {
      await clinicalRecordService.excluir(id)
      registros.value = registros.value.filter((r) => r.Id !== id)
      return { ok: true }
    } catch (e) {
      return { ok: false, erro: e.response?.data?.message ?? 'Não foi possível excluir o registro.' }
    }
  }

  return {
    pacientes, paciente, registros, carregandoPacientes, carregandoHistorico, erro,
    buscarPacientes, selecionarPaciente, criarRegistro, atualizarRegistro, excluirRegistro, pesquisou,
  }
}
