import api from './api'

export default {
  // Análise atual da S.A.I.R. (o backend reaproveita a resposta enquanto a situação não muda).
  async status() {
    const { data } = await api.get('/sair/status')
    return data
  },
}
