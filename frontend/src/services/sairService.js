import api from './api'

export default {
  // atualizar = true ignora o cache do backend (botão "Atualizar Análise").
  async status({ atualizar = false } = {}) {
    const { data } = await api.get('/sair/status', { params: atualizar ? { atualizar: 1 } : {} })
    return data
  },
}
