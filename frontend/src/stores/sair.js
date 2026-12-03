import { defineStore } from 'pinia'
import sairService from '../services/sairService'

// A análise da S.A.I.R. é compartilhada entre a topbar e a tela de Início e se atualiza sozinha.
// Não gasta tokens à toa: o backend só consulta a IA (OpenAI) quando a situação dos setores muda.
const INTERVALO_MS = 30 * 1000

let timer = null
let usuarios = 0

export const useSairStore = defineStore('sair', {
  state: () => ({
    analise: null,
    carregando: false,
    erro: false,
  }),

  getters: {
    nivel: (state) => (state.erro ? null : state.analise?.status_geral ?? null),
    alertas: (state) => state.analise?.alertas ?? [],
  },

  actions: {
    async carregar() {
      if (this.carregando) return
      this.carregando = true
      try {
        this.analise = await sairService.status()
        this.erro = false
      } catch {
        this.erro = true
      } finally {
        this.carregando = false
      }
    },

    // Cada componente que mostra a S.A.I.R. chama iniciar() ao montar e parar() ao sair.
    // Um único timer atende a todos; ao voltar para a aba, atualiza na hora.
    iniciar() {
      usuarios += 1
      if (usuarios > 1) return
      this.carregar()
      timer = setInterval(() => {
        if (document.visibilityState === 'visible') this.carregar()
      }, INTERVALO_MS)
      document.addEventListener('visibilitychange', this.aoVoltarParaAba)
    },

    parar() {
      usuarios = Math.max(0, usuarios - 1)
      if (usuarios > 0) return
      clearInterval(timer)
      timer = null
      document.removeEventListener('visibilitychange', this.aoVoltarParaAba)
    },

    aoVoltarParaAba() {
      if (document.visibilityState === 'visible') useSairStore().carregar()
    },
  },
})
