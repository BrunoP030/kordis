import { defineStore } from 'pinia'

const CHAVE_STORAGE = 'kordis:sidebar-collapsed'

// Abaixo desta largura o menu lateral vira gaveta (abre sobre o conteúdo).
export const LARGURA_MOVEL = 768
const consultaMovel = typeof window !== 'undefined' ? window.matchMedia(`(max-width: ${LARGURA_MOVEL}px)`) : null

function lerPreferencia() {
  try {
    return localStorage.getItem(CHAVE_STORAGE) === '1'
  } catch {
    return false
  }
}

export const useUiStore = defineStore('ui', {
  state: () => ({
    // Desktop: menu recolhido (só ícones). Preferência salva no navegador.
    sidebarCollapsed: lerPreferencia(),
    // Celular: gaveta do menu aberta ou fechada.
    gavetaAberta: false,
    ehMovel: consultaMovel?.matches ?? false,
  }),

  actions: {
    // O botão de menu faz a coisa certa em cada tamanho de tela.
    alternarSidebar() {
      if (this.ehMovel) {
        this.gavetaAberta = !this.gavetaAberta
        return
      }
      this.sidebarCollapsed = !this.sidebarCollapsed
      try {
        localStorage.setItem(CHAVE_STORAGE, this.sidebarCollapsed ? '1' : '0')
      } catch {
        // Sem acesso ao armazenamento: a preferência vale só nesta sessão.
      }
    },

    fecharGaveta() {
      this.gavetaAberta = false
    },

    // Acompanha a troca de tamanho de tela (girar o celular, redimensionar a janela).
    observarTela() {
      consultaMovel?.addEventListener('change', (e) => {
        this.ehMovel = e.matches
        if (!e.matches) this.gavetaAberta = false
      })
    },
  },
})
