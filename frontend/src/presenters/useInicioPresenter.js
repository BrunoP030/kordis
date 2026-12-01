import { ref, onMounted, onBeforeUnmount } from 'vue'
import { storeToRefs } from 'pinia'
import inicioService from '../services/inicioService'
import { useSairStore } from '../stores/sair'

// Compromissos e ocupação se atualizam sozinhos; a S.A.I.R. vem da store compartilhada com a topbar.
const INTERVALO_MS = 30 * 1000

export function useInicioPresenter() {
  const compromissos = ref([])
  const ocupacao = ref(null)
  const carregando = ref(true)
  const erro = ref(null)

  const sair = useSairStore()
  const { analise, erro: erroSair } = storeToRefs(sair)

  let timer = null

  async function carregar() {
    try {
      const dados = await inicioService.resumo()
      compromissos.value = dados.Compromissos
      ocupacao.value = dados.Ocupacao
      erro.value = null
    } catch (e) {
      erro.value = e.response?.data?.message ?? 'Não foi possível carregar o resumo da unidade.'
    } finally {
      carregando.value = false
    }
  }

  const aoVoltarParaAba = () => {
    if (document.visibilityState === 'visible') carregar()
  }

  onMounted(() => {
    carregar()
    sair.iniciar()
    timer = setInterval(() => {
      if (document.visibilityState === 'visible') carregar()
    }, INTERVALO_MS)
    document.addEventListener('visibilitychange', aoVoltarParaAba)
  })

  onBeforeUnmount(() => {
    clearInterval(timer)
    sair.parar()
    document.removeEventListener('visibilitychange', aoVoltarParaAba)
  })

  return { compromissos, ocupacao, carregando, erro, analise, erroSair }
}
