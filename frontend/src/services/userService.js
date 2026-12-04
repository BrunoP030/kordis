import api from './api'

export default {
  async listar() {
    const { data } = await api.get('/users')
    return data
  },

  async perfis() {
    const { data } = await api.get('/users/perfis')
    return data
  },

  async criar(dados) {
    const { data } = await api.post('/users', dados)
    return data
  },

  async atualizar(id, dados) {
    const { data } = await api.put(`/users/${id}`, dados)
    return data
  },

  async excluir(id) {
    await api.delete(`/users/${id}`)
  },
}
