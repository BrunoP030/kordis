import { describe, expect, it, vi } from 'vitest'
import { aguardar, montarPresenter } from './montar'

vi.mock('../src/services/userService', () => ({
  default: { listar: vi.fn(), perfis: vi.fn(), criar: vi.fn(), atualizar: vi.fn(), excluir: vi.fn() },
}))

import userService from '../src/services/userService'
import { useUserPresenter } from '../src/presenters/useUserPresenter'

const lista = [{ Id: 1, Nome: 'Zeca' }, { Id: 2, Nome: 'Ana' }]

async function montar() {
  userService.listar.mockResolvedValue(lista)
  userService.perfis.mockResolvedValue(['Admin', 'Medico'])
  const { presenter } = montarPresenter(useUserPresenter)
  await aguardar()
  return presenter
}

describe('useUserPresenter', () => {
  it('carrega usuários e perfis ao montar', async () => {
    const p = await montar()
    expect(p.usuarios.value).toHaveLength(2)
    expect(p.perfis.value).toEqual(['Admin', 'Medico'])
  })

  it('cria e mantém a lista em ordem alfabética', async () => {
    const p = await montar()
    userService.criar.mockResolvedValue({ Id: 3, Nome: 'Bia' })
    const r = await p.salvar(null, { name: 'Bia' })
    expect(r.ok).toBe(true)
    expect(p.usuarios.value.map((u) => u.Nome)).toEqual(['Ana', 'Bia', 'Zeca'])
  })

  it('atualiza substituindo o registro existente', async () => {
    const p = await montar()
    userService.atualizar.mockResolvedValue({ Id: 1, Nome: 'Zeca Editado' })
    await p.salvar(1, { name: 'Zeca Editado' })
    expect(p.usuarios.value.find((u) => u.Id === 1).Nome).toBe('Zeca Editado')
  })

  it('devolve erros de validação por campo', async () => {
    const p = await montar()
    userService.criar.mockRejectedValue({ response: { data: { errors: { email: ['E-mail já cadastrado.'] } } } })
    const r = await p.salvar(null, {})
    expect(r).toEqual({ ok: false, erros: { email: 'E-mail já cadastrado.' } })
  })

  it('exclui e remove da lista; mostra a mensagem do servidor em caso de erro', async () => {
    const p = await montar()
    userService.excluir.mockResolvedValueOnce()
    expect((await p.excluir(1)).ok).toBe(true)
    expect(p.usuarios.value.map((u) => u.Id)).toEqual([2])

    userService.excluir.mockRejectedValueOnce({ response: { data: { message: 'Não pode excluir a si mesmo.' } } })
    const r = await p.excluir(2)
    expect(r.erros.geral).toBe('Não pode excluir a si mesmo.')
  })
})
