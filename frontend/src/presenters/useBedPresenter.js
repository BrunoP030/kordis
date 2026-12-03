import { ref, onMounted, onUnmounted } from 'vue'
import bedService from '../services/bedService'
import { obterEcho } from '../services/echo'
import { useAuthStore } from '../stores/auth'

const CANAL = 'centro-cirurgico'
const EVENTO = '.reserva.atualizada'
// Rede de segurança: mesmo sem WebSocket, a tela se alinha com o Centro Cirúrgico a cada 30 s.
const INTERVALO_MS = 30000

export function useBedPresenter() {
  const leitos = ref([])
  const carregando = ref(false)
  const erro = ref(null)
  const auth = useAuthStore()

  // silencioso: atualizações automáticas não piscam a tela nem apagam a lista em caso de falha momentânea.
  async function carregar({ silencioso = false } = {}) {
    if (!silencioso) {
      carregando.value = true
      erro.value = null
    }
    try {
      leitos.value = await bedService.listar()
      erro.value = null
    } catch (e) {
      if (!silencioso) erro.value = e.response?.data?.message ?? 'Não foi possível carregar os leitos.'
    } finally {
      if (!silencioso) carregando.value = false
    }
  }

  let timer = null
  let canal = null
  // Agrupa rajadas de eventos (ex.: iniciar + finalizar) em um único recarregamento.
  let pendente = null
  const aoMudarCirurgia = () => {
    clearTimeout(pendente)
    pendente = setTimeout(() => carregar({ silencioso: true }), 400)
  }

  // Retorna { ok: true } ou { ok: false, erros: { campo: 'mensagem' } }.
  async function mudarStatus(id, status, dadosExtras = {}) {
    try {
      const atualizado = await bedService.atualizarStatus(id, status, dadosExtras)
      leitos.value = leitos.value.map((l) => (l.Id === id ? atualizado : l))
      return { ok: true }
    } catch (e) {
      const erros = {}
      for (const [campo, msgs] of Object.entries(e.response?.data?.errors ?? {})) {
        erros[campo] = msgs[0]
      }
      if (!Object.keys(erros).length) {
        erros.geral = e.response?.data?.message ?? 'Não foi possível alterar o status.'
      }
      return { ok: false, erros }
    }
  }

  onMounted(() => {
    carregar()
    timer = setInterval(() => !document.hidden && carregar({ silencioso: true }), INTERVALO_MS)
    // Cirurgia agendada/iniciada/finalizada muda o que o leito mostra (e a finalização move o paciente).
    if (auth.tem('centro-cirurgico.visualizar')) {
      canal = obterEcho()?.private(CANAL) ?? null
      canal?.listen(EVENTO, aoMudarCirurgia)
    }
  })

  onUnmounted(() => {
    clearInterval(timer)
    clearTimeout(pendente)
    canal?.stopListening(EVENTO, aoMudarCirurgia)
  })

  return { leitos, carregando, erro, mudarStatus }
}
