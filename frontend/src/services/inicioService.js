import api from './api'

export default {
  // { Compromissos: [{ Tipo, Quando, Texto, Situacao, Rota }], Ocupacao: { Ocupados, Total, Percentual, ... } }
  async resumo() {
    const { data } = await api.get('/inicio')
    return data
  },
}
