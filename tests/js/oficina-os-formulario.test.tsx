/**
 * OficinaAuto/ServiceOrders/{Create,Edit}: o formulário da OS com o `useForm` guardando estado de verdade.
 *
 * @covers-us UC-OCR-11 UC-OCR-12 UC-OCR-13 UC-OCR-14 UC-OCR-15 UC-OCR-17 UC-OED-22 UC-OED-23 UC-OED-24 UC-OED-25
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react'
import { useState } from 'react'

const visit = vi.fn()
const enviado = vi.fn()
let antes: ((e: unknown) => unknown) | null = null

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...p }: { children: React.ReactNode; href: string }) => <a href={href} {...p}>{children}</a>,
  router: {
    visit: (...a: unknown[]) => visit(...a),
    on: (_: string, f: (e: unknown) => unknown) => { antes = f; return () => { antes = null } },
  },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/' }),
  useForm: (inicial: Record<string, unknown>) => {
    const [data, setTudo] = useState(inicial)
    const [errors] = useState({})
    const mandar = (url: string) => enviado(url, data)
    return {
      data, errors, processing: false, isDirty: JSON.stringify(data) !== JSON.stringify(inicial),
      setData: (k: string, v: unknown) => setTudo((d) => ({ ...d, [k]: v })),
      post: mandar, put: mandar, transform: vi.fn(),
    }
  },
}))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }))
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }))

import Create from '@/Pages/OficinaAuto/ServiceOrders/Create'
import Edit from '@/Pages/OficinaAuto/ServiceOrders/Edit'
import { niveisPara } from '@/Pages/OficinaAuto/ServiceOrders/_components/formulario/combustivel'
import { paraCampoDeData } from '@/Pages/OficinaAuto/ServiceOrders/_components/formulario/tipos'

const carro = (id: number, plate: string, nome: string, contact_id: number | null, cliente: string | null) =>
  ({ id, plate, secondary_plate: null, vehicle_type: 'caminhao', nome, contact_id, cliente })
const vehicles = [
  carro(1, 'TST-1A23', 'Volvo FMX', 5, 'Transportes Ágil'),
  carro(2, 'TST2B34', 'Scania R450', 6, 'Areias do Sul'),
  ...[3, 4, 5, 6, 7].map((n) => carro(n, `OUT000${n}`, 'Caminhão', null, null)),
]
const contacts = [{ id: 5, name: 'Transportes Ágil' }, { id: 6, name: 'Areias do Sul' }, { id: 7, name: 'Quem paga' }]
const historico = { km: { 1: 45000 }, aberta: { 1: 88 } }
const opcoes = { mecanicos: [{ id: 9, nome: 'Ana Reis' }], boxes: [], boxes_usados: ['Elevador 1'] }
const order = {
  id: 77, vehicle_id: 1, contact_id: 5, transaction_id: null, status: 'aberta', mileage_at_service: 100, fuel_level_at_entry: 60,
  entry_damages: ['Risco', 'Amassado'], entered_at: '2026-12-24T14:30:00.000000Z', expected_completion: null, completed_at: null,
  delivered_at: null, assigned_user_id: 9, box_label: 'Elevador 1', notes: 'Barulho no freio', items: [],
}

const nova = (x: object = {}) => render(<Create {...({ vehicles, contacts, vehicleTypes: { caminhao: 'Caminhão' }, historico, opcoes, ...x } as never)} />)
const editar = (x: object = {}, props: object = {}) => render(
  <Edit {...({ order: { ...order, ...x }, vehicles, contacts, statuses: { aberta: 'Aberta' }, historico, opcoes, ...props } as never)} />,
)
const busca = () => screen.getByLabelText('Buscar por placa, modelo ou cliente')
const achados = () => within(screen.getByRole('list', { name: 'Veículos encontrados' })).getAllByRole('button')
const escolher = (texto: string) => {
  fireEvent.change(busca(), { target: { value: texto } })
  fireEvent.click(achados()[0]!)
}
const clienteEscolhido = () => screen.getByRole('combobox', { name: 'Cliente' }).textContent

afterEach(() => {
  cleanup()
  visit.mockReset()
  enviado.mockReset()
})

describe('Nova OS', () => {
  it('UC-OCR-11 · sem veículo ou sem relato não envia, diz o que falta e leva o foco ao primeiro campo', () => {
    nova()
    fireEvent.click(screen.getByRole('button', { name: 'Abrir OS' }))
    expect(enviado).not.toHaveBeenCalled()
    expect(screen.getByTestId('resumo-de-erros').textContent).toContain('Corrija 2 campos')
    expect(document.activeElement).toBe(busca())
    escolher('TST1')
    fireEvent.click(screen.getByRole('button', { name: 'Abrir OS' }))
    expect(enviado).not.toHaveBeenCalled()
    expect(document.activeElement).toBe(screen.getByLabelText(/^Relato( obrigatório)?$/))
    fireEvent.change(screen.getByLabelText(/^Relato( obrigatório)?$/), { target: { value: 'Freio' } })
    expect(screen.queryByTestId('resumo-de-erros')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Abrir OS' }))
    expect(enviado.mock.calls).toEqual([['/oficina-auto/ordens-servico', expect.objectContaining({ vehicle_id: '1', notes: 'Freio', status: 'aberta', order_type: 'mecanica' })]])
  })

  it('UC-OCR-12 · acha por placa com ou sem hífen, modelo ou cliente sem acento, cinco por vez', () => {
    nova()
    expect(achados()).toHaveLength(5)
    expect(screen.getByText('Mais 2. Continue digitando para achar.')).toBeTruthy()
    for (const [texto, placa] of [['tst1a', 'TST-1A23'], ['TST-2B', 'TST2B34'], ['scania', 'TST2B34'], ['agil', 'TST-1A23']] as const) {
      fireEvent.change(busca(), { target: { value: texto } })
      expect(achados().map((b) => b.textContent)).toEqual([expect.stringContaining(placa)])
    }
    fireEvent.change(busca(), { target: { value: 'zzz' } })
    expect(screen.getByText('Nenhum veículo com essa busca.')).toBeTruthy()
  })

  it('UC-OCR-13 · o cliente acompanha o dono do veículo, e quem foi escolhido à mão fica', () => {
    nova()
    escolher('volvo')
    expect(clienteEscolhido()).toContain('Transportes Ágil')
    fireEvent.click(screen.getByRole('button', { name: /^Trocar/ }))
    escolher('scania')
    expect(clienteEscolhido()).toContain('Areias do Sul')
    fireEvent.click(screen.getByRole('combobox', { name: 'Cliente' }))
    fireEvent.click(screen.getByRole('option', { name: 'Quem paga' }))
    fireEvent.click(screen.getByRole('button', { name: /^Trocar/ }))
    escolher('volvo')
    expect(clienteEscolhido()).toContain('Quem paga')
  })

  it('UC-OCR-14 · avisa a OS que o veículo já tem aberta e o último km, sem preencher o campo', () => {
    nova()
    escolher('volvo')
    expect(screen.getByRole('link', { name: 'Ver OS #88' }).getAttribute('href')).toBe('/oficina-auto/ordens-servico/88')
    expect(screen.getByText('Última visita: 45.000 km')).toBeTruthy()
    const km = screen.getByLabelText('Quilometragem') as HTMLInputElement
    expect(km.value).toBe('')
    fireEvent.change(km, { target: { value: '46.100' } })
    expect(km.value).toBe('46100')
  })

  it('UC-OCR-15 · relato por atalho, avaria marcada, desmarcada e escrita à mão, e box em texto vão no envio', () => {
    nova()
    escolher('volvo')
    fireEvent.click(screen.getByRole('button', { name: 'Revisão' }))
    fireEvent.click(screen.getByRole('button', { name: 'Vazamento' }))
    const avarias = within(screen.getByRole('group', { name: 'Avarias na chegada' }))
    fireEvent.click(avarias.getByRole('button', { name: 'Amassado' }))
    fireEvent.click(avarias.getByRole('button', { name: 'Pneu ruim' }))
    fireEvent.click(avarias.getByRole('button', { name: 'Amassado' }))
    fireEvent.change(screen.getByLabelText('Outra avaria'), { target: { value: 'Retrovisor' } })
    fireEvent.keyDown(screen.getByLabelText('Outra avaria'), { key: 'Enter' })
    expect(avarias.getByRole('button', { name: 'Retrovisor' }).getAttribute('aria-pressed')).toBe('true')
    fireEvent.change(screen.getByLabelText('Box ou elevador'), { target: { value: 'Elevador 1' } })
    fireEvent.click(screen.getByRole('button', { name: 'Abrir OS' }))
    expect(enviado.mock.calls[0]?.[1]).toMatchObject({ notes: 'Revisão, vazamento', entry_damages: ['Pneu ruim', 'Retrovisor'], box_label: 'Elevador 1' })
  })

  it('UC-OCR-17 · mudar de aba com algo digitado pergunta antes; as partes adiadas da própria tela não', () => {
    nova()
    const ir = (url: string) => {
      const preventDefault = vi.fn()
      act(() => { antes?.({ detail: { visit: { method: 'get', url: new URL(url, window.location.origin) } }, preventDefault }) })
      return preventDefault
    }
    expect(ir('/oficina-auto/agenda')).not.toHaveBeenCalled()
    fireEvent.change(screen.getByLabelText(/^Relato( obrigatório)?$/), { target: { value: 'x' } })
    expect(ir(window.location.pathname)).not.toHaveBeenCalled()
    expect(ir('/oficina-auto/agenda?dia=1')).toHaveBeenCalled()
    fireEvent.click(screen.getByRole('button', { name: 'Continuar preenchendo' }))
    expect(visit).not.toHaveBeenCalled()
    ir('/oficina-auto/agenda?dia=1')
    fireEvent.click(screen.getByRole('button', { name: 'Descartar' }))
    expect(visit.mock.calls).toEqual([['/oficina-auto/agenda?dia=1']])
  })
})

describe('Editar OS', () => {
  it('UC-OED-22 · abrir e salvar sem mexer devolve os mesmos dados, inclusive hora, tanque e avaria fora da lista', () => {
    editar()
    expect(screen.getByRole('button', { name: 'Risco' }).getAttribute('aria-pressed')).toBe('true')
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    const [url, dados] = enviado.mock.calls[0] as [string, Record<string, unknown>]
    expect(url).toBe('/oficina-auto/ordens-servico/77')
    expect(dados).toMatchObject({ vehicle_id: '1', contact_id: '5', fuel_level_at_entry: '60', entry_damages: ['Risco', 'Amassado'], assigned_user_id: '9', box_label: 'Elevador 1', notes: 'Barulho no freio' })
    // O campo está no relógio local: volta ao mesmo instante que o servidor mandou.
    expect(new Date(dados.entered_at as string).toISOString()).toBe('2026-12-24T14:30:00.000Z')
    expect(paraCampoDeData(null)).toBe('')
    expect(niveisPara('60').at(-1)).toEqual({ valor: '60', nome: '60%' })
    expect(niveisPara('50')).toHaveLength(5)
  })

  it('UC-OED-23 · a OS que nasceu sem relato salva; a que tem não pode ficar sem', () => {
    editar({ notes: null })
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    expect(enviado).toHaveBeenCalledTimes(1)
    cleanup()
    editar()
    fireEvent.change(screen.getByLabelText(/^Relato( obrigatório)?$/), { target: { value: '  ' } })
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    expect(enviado).toHaveBeenCalledTimes(1)
    expect(screen.getByTestId('resumo-de-erros').textContent).toContain('Anote o que o cliente relatou')
  })

  it('UC-OED-24 · mecânico e box seguem na OS enquanto as listas não chegam, e box fora do cadastro não some', () => {
    editar({}, { opcoes: undefined })
    expect(screen.getByRole('combobox', { name: 'Mecânico' }).textContent).toBe('Carregando…')
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    expect(enviado.mock.calls[0]?.[1]).toMatchObject({ assigned_user_id: '9', box_label: 'Elevador 1' })
    cleanup()
    editar({}, { opcoes: { ...opcoes, boxes: ['Box A'] } })
    expect(screen.getByRole('combobox', { name: 'Mecânico' }).textContent).toBe('Ana Reis')
    expect(screen.getByRole('combobox', { name: 'Box ou elevador' }).textContent).toBe('Elevador 1')
  })

  it('as duas telas abrem e aceitam a escolha do veículo antes de o histórico e as listas chegarem', () => {
    const semDados = { historico: undefined, opcoes: undefined }
    nova(semDados)
    escolher('scania')
    expect(screen.getByRole('combobox', { name: 'Mecânico' }).textContent).toBe('Carregando…')
    fireEvent.change(screen.getByLabelText(/^Relato( obrigatório)?$/), { target: { value: 'Freio' } })
    expect((screen.getByLabelText(/^Relato( obrigatório)?$/) as HTMLTextAreaElement).value).toBe('Freio')
    cleanup()
    editar({}, semDados)
    expect((screen.getByLabelText(/^Relato( obrigatório)?$/) as HTMLTextAreaElement).value).toBe('Barulho no freio')
  })

  it('UC-OED-25 · faturada, trocar o veículo não mexe no cliente; Cancelar volta para a OS', () => {
    editar({ transaction_id: 3 })
    expect(screen.queryByRole('combobox', { name: 'Cliente' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /^Trocar/ }))
    escolher('scania')
    fireEvent.click(screen.getByRole('button', { name: 'Salvar' }))
    expect(enviado.mock.calls[0]?.[1]).toMatchObject({ vehicle_id: '2', contact_id: '5' })
    cleanup()
    editar()
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(visit.mock.calls).toEqual([['/oficina-auto/ordens-servico/77']])
  })
})
