/**
 * OficinaAuto/ServiceOrders/Create — recuperação de erro ao abrir a OS.
 *
 * @covers-us UC-OCR-06 UC-OCR-07 UC-OCR-08 UC-OCR-09
 *
 * São casos de TELA: o Pest prova o que o backend recusa, mas só o render prova que o atendente
 * vê o que errou e não perde o check-in ao sair sem querer.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

const visit = vi.fn()
const post = vi.fn()
const setData = vi.fn()
let formState: { isDirty: boolean; errors: Record<string, string> } = { isDirty: false, errors: {} }

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { visit: (...a: unknown[]) => visit(...a), on: () => () => undefined },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/oficina-auto/ordens-servico/create' }),
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData,
    post,
    processing: false,
    errors: formState.errors,
    isDirty: formState.isDirty,
  }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))

import ServiceOrdersCreate from '@/Pages/OficinaAuto/ServiceOrders/Create'

const props = {
  vehicles: [{ id: 1, plate: 'TST1A23', secondary_plate: null, vehicle_type: 'caminhao' }],
  statuses: { aberta: 'Aberta' },
}

const ENTRADA = { id: 31, quando: '22/12 às 14:00', vehicle_id: 1, contact_id: null, motivo: 'Troca de lona' }

afterEach(() => {
  cleanup()
  formState = { isDirty: false, errors: {} }
  visit.mockReset()
  post.mockReset()
  setData.mockReset()
})

describe('OficinaAuto/ServiceOrders/Create · recuperação de erro', () => {
  it('UC-OCR-06 · sair com o formulário começado pede confirmação e não navega', () => {
    formState = { isDirty: true, errors: {} }
    render(<ServiceOrdersCreate {...(props as never)} />)
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(screen.getByText('Descartar a OS em preparo?')).toBeTruthy()
    expect(visit).not.toHaveBeenCalled()
  })

  it('UC-OCR-06 · sem nada preenchido, Cancelar volta direto para o Pátio', () => {
    render(<ServiceOrdersCreate {...(props as never)} />)
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(screen.queryByText('Descartar a OS em preparo?')).toBeNull()
    expect(visit.mock.calls).toEqual([['/oficina-auto/ordens-servico/board']])
  })

  it('UC-OCR-07 · erro do servidor aparece no resumo do topo, anunciado e com o nome do campo', () => {
    formState = { isDirty: true, errors: { vehicle_id: 'Selecione o veículo.' } }
    render(<ServiceOrdersCreate {...(props as never)} />)
    const resumo = screen.getByTestId('resumo-de-erros')
    expect(resumo.getAttribute('role')).toBe('alert')
    expect(resumo.textContent).toContain('Veículo: Selecione o veículo.')
    expect(resumo.querySelector('a')?.getAttribute('href')).toBe('#vehicle_id')
  })

  it('UC-OCR-08 · Ctrl+Enter cria a OS sem sair do campo', () => {
    render(<ServiceOrdersCreate {...({ ...props, agendamento: ENTRADA } as never)} />)
    fireEvent.keyDown(screen.getByLabelText(/^Relato( obrigatório)?$/), { key: 'Enter', ctrlKey: true })
    expect(post).toHaveBeenCalledWith('/oficina-auto/ordens-servico')
  })
})

// ─── Cadastro rápido de veículo sem sair da OS ──────────────────────────────
vi.mock('@/Pages/Sells/_components/QuickAddVehicleSheet', () => ({
  default: ({ open, onCreated, onClose }: { open: boolean; onCreated: (v: unknown) => void; onClose: () => void }) =>
    open ? (
      <button
        type="button"
        onClick={() => {
          onCreated({ id: 55, plate: 'NOV0A00', secondary_plate: null, vehicle_type: 'caminhao' })
          onClose()
        }}
      >
        simular-cadastro
      </button>
    ) : null,
}))

describe('OficinaAuto/ServiceOrders/Create · veículo novo', () => {
  it('UC-OCR-09 · sem veículo cadastrado, cadastra na gaveta e a OS segue aberta com ele selecionado', () => {
    render(
      <ServiceOrdersCreate
        {...({ vehicles: [], statuses: {}, vehicleTypes: { caminhao: 'Caminhão' } } as never)}
      />,
    )
    fireEvent.click(screen.getByTestId('os-cadastrar-veiculo'))
    fireEvent.click(screen.getByText('simular-cadastro'))
    // nada navegou (a OS não foi abandonada) e o veículo novo foi escolhido
    expect(visit).not.toHaveBeenCalled()
    expect(setData).toHaveBeenCalledWith('vehicle_id', '55')
    // e já está na lista da busca
    expect(screen.getByRole('list', { name: 'Veículos encontrados' }).textContent).toContain('NOV0A00')
  })

  it('UC-OCR-09 · sem a lista de tipos, segue o link para o cadastro completo', () => {
    render(<ServiceOrdersCreate {...({ vehicles: [], statuses: {} } as never)} />)
    expect(screen.queryByTestId('os-cadastrar-veiculo')).toBeNull()
    expect(screen.getByRole('link', { name: 'Cadastrar veículo novo' }).getAttribute('href')).toBe('/oficina-auto/veiculos/create')
  })
})

describe('OficinaAuto/ServiceOrders/Create · chegada pela Agenda', () => {
  it('UC-OAG-04 · nasce com o veículo e o motivo da entrada, e diz de onde veio', () => {
    render(<ServiceOrdersCreate {...({ ...props, agendamento: ENTRADA } as never)} />)
    expect(screen.getByText(/Entrada marcada para 22\/12 às 14:00/)).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Trocar o veículo TST1A23' })).toBeTruthy()
    expect((screen.getByLabelText(/^Relato( obrigatório)?$/) as HTMLTextAreaElement).value).toBe('Troca de lona')
  })

  it('UC-OAG-05 · entrada que não está mais aberta aparece no resumo de erros', () => {
    formState = { isDirty: true, errors: { agendamento_id: 'Este agendamento não está mais aberto.' } }
    render(<ServiceOrdersCreate {...({ ...props, agendamento: ENTRADA } as never)} />)
    expect(screen.getByTestId('resumo-de-erros').textContent).toContain('Agenda: Este agendamento não está mais aberto.')
  })
})
