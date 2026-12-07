import { ref, onMounted, onUnmounted } from 'vue'
import notificacaoService from '../services/notificacaoService'
import { obterEcho } from '../services/echo'
import { useAuthStore } from '../stores/auth'

// Reserva para quando o tempo real estiver fora do ar.
const INTERVALO_MS = 60000

export function useNotificacaoPresenter() {
  const auth = useAuthStore()
  const itens = ref([])
  const naoLidas = ref(0)
  const canal = `App.Models.User.${auth.usuario?.id}`
  let relogio = null

  async function carregar() {
    try {
      const dados = await notificacaoService.listar()
      itens.value = dados.Itens
      naoLidas.value = dados.NaoLidas
    } catch {
      // Sem conexão: mantém o que já está na tela e tenta de novo no próximo ciclo.
    }
  }

  async function marcarLida(item) {
    if (item.Lida) return
    item.Lida = true
    naoLidas.value = Math.max(0, naoLidas.value - 1)
    await notificacaoService.marcarLida(item.Id).catch(carregar)
  }

  async function marcarTodas() {
    itens.value = itens.value.map((i) => ({ ...i, Lida: true }))
    naoLidas.value = 0
    await notificacaoService.marcarTodas().catch(carregar)
  }

  onMounted(() => {
    carregar()
    relogio = setInterval(carregar, INTERVALO_MS)
    obterEcho()?.private(canal).listen('.notificacao.recebida', carregar)
  })

  onUnmounted(() => {
    clearInterval(relogio)
    obterEcho()?.leave(canal)
  })

  return { itens, naoLidas, carregar, marcarLida, marcarTodas }
}
