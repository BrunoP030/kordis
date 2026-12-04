import api from './api'

export default {
  async listar() {
    const { data } = await api.get('/nursing-tasks')
    return data
  },

  async criar(dados) {
    const { data } = await api.post('/nursing-tasks', dados)
    return data
  },

  async atualizar(id, dados) {
    const { data } = await api.put(`/nursing-tasks/${id}`, dados)
    return data
  },

  async excluir(id) {
    await api.delete(`/nursing-tasks/${id}`)
  },

  async atualizarStatus(id, status) {
    const { data } = await api.put(`/nursing-tasks/${id}/status`, { status })
    return data
  },
}
