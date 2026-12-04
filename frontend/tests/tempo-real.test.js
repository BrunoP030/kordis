import { beforeEach, describe, expect, it, vi } from 'vitest'
import { aguardar, montarPresenter } from './montar'

const ouvintes = {}
const echoFalso = {
  private: vi.fn((canal) => ({ listen: (evento, fn) => { ouvintes[`${canal}${evento}`] = fn } })),
  leave: vi.fn(),
}

vi.mock('../src/services/echo', () => ({ obterEcho: () => echoFalso }))
vi.mock('../src/services/nursingTaskService', () => ({ default: { listar: vi.fn() } }))
vi.mock('../src/services/surgicalBookingService', () => ({
  default: { listar: vi.fn(), listarSalas: vi.fn() },
}))

import nursingTaskService from '../src/services/nursingTaskService'
import surgicalBookingService from '../src/services/surgicalBookingService'
import { useNursingTaskPresenter } from '../src/presenters/useNursingTaskPresenter'
import { useSurgicalBoardPresenter } from '../src/presenters/useSurgicalBoardPresenter'
import { useAuthStore } from '../src/stores/auth'

beforeEach(() => {
  vi.clearAllMocks()
  for (const k of Object.keys(ouvintes)) delete ouvintes[k]
})

describe('quadro de atividades (tempo real)', () => {
  it('insere, substitui e remove cards conforme os eventos', async () => {
    nursingTaskService.listar.mockResolvedValue([{ Id: 1, Categoria: 'Medicação', Status: 'a_fazer' }])
    const { presenter: p } = montarPresenter(useNursingTaskPresenter)
    await aguardar()
    const receber = ouvintes['tarefas.tarefa.atualizada']

    receber({ tarefa: { Id: 2, Categoria: 'Higienização' } })
    expect(p.tarefas.value.map((t) => t.Id)).toEqual([1, 2])

    receber({ tarefa: { Id: 1, Categoria: 'Medicação', Status: 'feito' } })
    expect(p.tarefas.value.find((t) => t.Id === 1).Status).toBe('feito')

    receber({ tarefa: { Id: 1, Excluida: true } })
    expect(p.tarefas.value.map((t) => t.Id)).toEqual([2])
  })

  it('a limpeza escuta o canal de higienização e só vê esses cards', async () => {
    nursingTaskService.listar.mockResolvedValue([
      { Id: 1, Categoria: 'Medicação' },
      { Id: 2, Categoria: 'Higienização' },
    ])
    const { presenter: p } = montarPresenter(() => {
      useAuthStore().definirSessao({ usuario: { name: 'L' }, perfis: ['Limpeza'], permissoes: [] })
      return useNursingTaskPresenter()
    })
    await aguardar()
    expect(echoFalso.private).toHaveBeenCalledWith('tarefas.higienizacao')
    expect(p.tarefas.value.map((t) => t.Id)).toEqual([2])
  })

  it('sai do canal ao desmontar', async () => {
    nursingTaskService.listar.mockResolvedValue([])
    const { desmontar } = montarPresenter(useNursingTaskPresenter)
    desmontar()
    expect(echoFalso.leave).toHaveBeenCalledWith('tarefas')
  })
})

describe('mapa cirúrgico (tempo real)', () => {
  const hoje = () => {
    const d = new Date()
    const dois = (n) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${dois(d.getMonth() + 1)}-${dois(d.getDate())}`
  }

  it('aplica eventos do dia, ignora outros dias e remove excluídas', async () => {
    surgicalBookingService.listarSalas.mockResolvedValue([{ Id: 1 }])
    surgicalBookingService.listar.mockResolvedValue([])
    const { presenter: p } = montarPresenter(useSurgicalBoardPresenter)
    await aguardar()
    const receber = ouvintes['centro-cirurgico.reserva.atualizada']
    const dia = hoje()

    receber({ reserva: { Id: 10, Status: 'agendado', StartTime: `${dia}T23:00:00`, EndTime: `${dia}T23:30:00` } })
    expect(p.cirurgias.value).toHaveLength(1)

    receber({ reserva: { Id: 11, Status: 'agendado', StartTime: '2000-01-01T10:00:00', EndTime: '2000-01-01T11:00:00' } })
    expect(p.cirurgias.value).toHaveLength(1)

    receber({ reserva: { Id: 10, Excluida: true } })
    expect(p.cirurgias.value).toHaveLength(0)
  })

  it('agendada com horário vencido vira atrasada e canceladas saem da grade, mas contam no resumo', async () => {
    const dia = hoje()
    surgicalBookingService.listarSalas.mockResolvedValue([{ Id: 1 }])
    surgicalBookingService.listar.mockResolvedValue([
      { Id: 1, Status: 'agendado', Tipo: 'eletiva', StartTime: `${dia}T00:00:00`, EndTime: `${dia}T00:30:00` },
      { Id: 2, Status: 'cancelado', Tipo: 'eletiva', StartTime: `${dia}T08:00:00`, EndTime: `${dia}T09:00:00` },
    ])
    const { presenter: p } = montarPresenter(useSurgicalBoardPresenter)
    await aguardar()

    expect(p.cirurgias.value.find((c) => c.Id === 1).Status).toBe('atrasado')
    expect(p.reservas.value.map((c) => c.Id)).toEqual([1])
    expect(p.resumo.value.cancelado).toBe(1)
    expect(p.resumo.value.atrasado).toBe(1)
  })
})
