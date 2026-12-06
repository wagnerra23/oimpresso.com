/**
 * OficinaAuto/ServiceOrders/Create — recuperação de erro no drawer de abertura da OS.
 *
 * @covers-us UC-OCR-06 UC-OCR-07 UC-OCR-08
 *
 * São casos de TELA: o Pest prova o que o backend recusa, mas só o render prova que o atendente
 * vê o que errou e não perde o check-in ao fechar o drawer sem querer.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

const visit = vi.fn()
const post = vi.fn()
let formState: { isDirty: boolean; errors: Record<string, string> } = { isDirty: false, errors: {} }

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { visit: (...a: unknown[]) => visit(...a) },
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData: vi.fn(),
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

afterEach(() => {
  cleanup()
  formState = { isDirty: false, errors: {} }
  visit.mockReset()
  post.mockReset()
  vi.useRealTimers()
})

describe('OficinaAuto/ServiceOrders/Create · recuperação de erro', () => {
  it('UC-OCR-06 · fechar com o check-in começado pede confirmação e não navega', () => {
    formState = { isDirty: true, errors: {} }
    render(<ServiceOrdersCreate {...(props as never)} />)
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(screen.getByText('Descartar a OS em preparo?')).toBeTruthy()
    expect(visit).not.toHaveBeenCalled()
  })

  it('UC-OCR-06 · sem nada preenchido, Cancelar fecha direto', () => {
    vi.useFakeTimers()
    render(<ServiceOrdersCreate {...(props as never)} />)
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(screen.queryByText('Descartar a OS em preparo?')).toBeNull()
    vi.advanceTimersByTime(250)
    expect(visit).toHaveBeenCalledTimes(1)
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
    render(<ServiceOrdersCreate {...(props as never)} />)
    fireEvent.keyDown(screen.getByLabelText('Defeito / Observações'), { key: 'Enter', ctrlKey: true })
    expect(post).toHaveBeenCalledWith('/oficina-auto/ordens-servico')
  })
})
