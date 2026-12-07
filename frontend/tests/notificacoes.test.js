import { describe, expect, it, vi } from 'vitest'
import { aguardar, montarPresenter } from './montar'

const ouvintes = {}
vi.mock('../src/services/echo', () => ({
  obterEcho: () => ({
    private: (canal) => ({ listen: (evento, fn) => { ouvintes[`${canal}${evento}`] = fn } }),
    leave: vi.fn(),
  }),
}))
vi.mock('../src/services/notificacaoService', () => ({
  default: { listar: vi.fn(), marcarLida: vi.fn(() => Promise.resolve()), marcarTodas: vi.fn(() => Promise.resolve()) },
}))

import notificacaoService from '../src/services/notificacaoService'
import { useNotificacaoPresenter } from '../src/presenters/useNotificacaoPresenter'
import { useAuthStore } from '../src/stores/auth'

describe('sininho de notificações', () => {
  it('recarrega ao receber o aviso em tempo real e marca como lida', async () => {
    notificacaoService.listar.mockResolvedValue({ NaoLidas: 1, Itens: [{ Id: 'a', Lida: false }] })
    const { presenter: p, desmontar } = montarPresenter(() => {
      useAuthStore().definirSessao({ usuario: { id: 7, name: 'L' }, perfis: [], permissoes: [] })
      return useNotificacaoPresenter()
    })
    await aguardar()
    expect(p.naoLidas.value).toBe(1)

    ouvintes['App.Models.User.7.notificacao.recebida']()
    expect(notificacaoService.listar).toHaveBeenCalledTimes(2)
    await aguardar()

    await p.marcarLida(p.itens.value[0])
    expect(p.naoLidas.value).toBe(0)
    expect(notificacaoService.marcarLida).toHaveBeenCalledWith('a')
    desmontar()
  })
})
