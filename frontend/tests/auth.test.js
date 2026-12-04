import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

vi.mock('../src/services/api', () => ({
  default: { post: vi.fn(), get: vi.fn() },
  obterCsrfCookie: vi.fn(),
}))

import api from '../src/services/api'
import { useAuthStore } from '../src/stores/auth'

describe('store de autenticação', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  it('guarda usuário, perfis e permissões após o login', async () => {
    api.post.mockResolvedValue({
      data: { usuario: { name: 'Ana Souza' }, perfis: ['Medico'], permissoes: ['prontuarios.editar'] },
    })
    const auth = useAuthStore()
    await auth.login('a@b.com', 'x')

    expect(auth.estaAutenticado).toBe(true)
    expect(auth.tem('prontuarios.editar')).toBe(true)
    expect(auth.tem('usuarios.gerenciar')).toBe(false)
    expect(auth.iniciais).toBe('AS')
  })

  it('isRole ignora maiúsculas e aceita vários perfis', () => {
    const auth = useAuthStore()
    auth.definirSessao({ usuario: { name: 'X' }, perfis: ['Enfermeiro'], permissoes: [] })
    expect(auth.isRole('enfermeiro')).toBe(true)
    expect(auth.isRole('medico', 'ENFERMEIRO')).toBe(true)
    expect(auth.isRole('medico')).toBe(false)
  })

  it('apenasLimpeza só vale quando limpeza é o único perfil', () => {
    const auth = useAuthStore()
    auth.definirSessao({ usuario: { name: 'X' }, perfis: ['Limpeza'], permissoes: [] })
    expect(auth.apenasLimpeza).toBe(true)
    auth.definirSessao({ usuario: { name: 'X' }, perfis: ['Limpeza', 'Enfermeiro'], permissoes: [] })
    expect(auth.apenasLimpeza).toBe(false)
  })

  it('logout limpa a sessão local mesmo se o servidor falhar', async () => {
    const auth = useAuthStore()
    auth.definirSessao({ usuario: { name: 'X' }, perfis: ['Admin'], permissoes: ['a'] })
    api.post.mockRejectedValue(new Error('sessão expirada'))

    await expect(auth.logout()).rejects.toThrow()
    expect(auth.estaAutenticado).toBe(false)
    expect(auth.permissoes).toEqual([])
  })

  it('restaurarSessao marca como carregado e deixa deslogado quando /me falha', async () => {
    api.get.mockRejectedValue(new Error('401'))
    const auth = useAuthStore()
    await auth.restaurarSessao()
    expect(auth.carregado).toBe(true)
    expect(auth.estaAutenticado).toBe(false)
  })
})
