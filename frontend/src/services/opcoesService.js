import api from './api'

// Cadastros de apoio mudam pouco: uma busca por sessão de página basta (use recarregar para atualizar).
let cadastros = null

export default {
  // { Prioridades, Categorias, Especialidades, TiposProntuario, Medicos, Leitos, Funcionarios }
  // — cada item { Id, Nome } (Funcionarios também traz Rotulo "Nome — Cargo"). Só registros ativos.
  async cadastros({ recarregar = false } = {}) {
    if (!cadastros || recarregar) {
      cadastros = api.get('/opcoes').then(({ data }) => data)
      cadastros.catch(() => { cadastros = null })
    }
    return cadastros
  },

  // [{ Id, Nome, Identificador }] — exige leitos.gerenciar, tarefas.criar ou centro-cirurgico.gerenciar.
  // ativos: true traz só pacientes ativos ou internados (sem alta nem óbito).
  async pacientes(busca = '', { ativos = false } = {}) {
    const params = {}
    if (busca) params.busca = busca
    if (ativos) params.ativos = 1
    const { data } = await api.get('/opcoes/pacientes', { params })
    return data
  },
}
