import api from './api'

export default {
  // { NaoLidas, Itens: [{ Id, Tipo, Titulo, Mensagem, Rota, Lida, CriadaEm }] }
  async listar() {
    const { data } = await api.get('/notificacoes')
    return data
  },
  async marcarLida(id) {
    await api.post(`/notificacoes/${id}/lida`)
  },
  async marcarTodas() {
    await api.post('/notificacoes/lidas')
  },
}
