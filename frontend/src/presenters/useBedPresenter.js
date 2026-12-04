import { ref, onMounted, onUnmounted } from 'vue'
import bedService from '../services/bedService'
import { obterEcho } from '../services/echo'

const CANAL = 'leitos'
const EVENTO = '.leitos.atualizados'
// Rede de segurança: se o WebSocket cair, a tela ainda se atualiza sozinha a cada 60 s.
const INTERVALO_MS = 60000

export function useBedPresenter() {
  const leitos = ref([])
  const carregando = ref(false)
  const erro = ref(null)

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
  // Agrupa rajadas de eventos (ex.: finalizar cirurgia = 2 leitos mudam) em um único recarregamento.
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
    // O servidor avisa a cada mudança de leito (status, paciente, cirurgia ligada); a lista é recarregada pelo endpoint autenticado.
    canal = obterEcho()?.private(CANAL) ?? null
    canal?.listen(EVENTO, aoMudarCirurgia)
  })

  onUnmounted(() => {
    clearInterval(timer)
    clearTimeout(pendente)
    canal?.stopListening(EVENTO, aoMudarCirurgia)
  })

  return { leitos, carregando, erro, mudarStatus }
}
