/**
 * OficinaAuto/AprovacaoPublica — aviso da tela pública (UC-OAP-11 e UC-OAP-12).
 *
 * O `flash` compartilhado sempre vem como objeto com as chaves nulas, então testar só
 * "existe flash" desenhava uma faixa vazia em toda abertura do link.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'

let flash: Record<string, string | null> = { success: null, error: null, info: null }

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  usePage: () => ({ props: { flash } }),
  useForm: () => ({
    data: { pin: '', decisao: '' },
    setData: vi.fn(),
    transform: vi.fn(),
    post: vi.fn(),
    processing: false,
    errors: {},
    reset: vi.fn(),
  }),
}))

import AprovacaoPublica from '@/Pages/OficinaAuto/AprovacaoPublica'

afterEach(() => {
  cleanup()
  flash = { success: null, error: null, info: null }
})

const os = {
  id: 7,
  numero: '7',
  order_type: 'mecanica',
  status: 'orcamento',
  entered_at: '2026-06-09',
  expected_completion: '2026-06-10',
  vehicle: { plate: 'TEST-001' },
}

const base = { erro: null, mensagem: null, token: 't', os, orcamento: null, tentativasRestantes: 5 }

describe('AprovacaoPublica · aviso', () => {
  it('UC-OAP-11 · sem mensagem não desenha a faixa', () => {
    const { container } = render(<AprovacaoPublica {...(base as never)} />)
    expect(container.querySelector('[data-testid="aprovacao-aviso"]')).toBeNull()
  })

  it('UC-OAP-11 · PIN errado aparece na tela', () => {
    flash = { success: null, error: 'PIN inválido. Você tem 4 tentativa(s) restante(s).', info: null }
    render(<AprovacaoPublica {...(base as never)} />)
    expect(screen.getByText(/PIN inválido/)).toBeTruthy()
    // Erro interrompe o leitor de tela: sem role=alert o cliente cego não sabe que errou.
    expect(screen.getByRole('alert').textContent).toMatch(/PIN inválido/)
  })

  it('UC-OAP-12 · aprovou: mostra a confirmação em vez de link inválido', () => {
    flash = { success: 'Aprovação registrada!', error: null, info: null }
    render(<AprovacaoPublica {...(base as never)} erro="link_invalido" os={null} />)
    expect(screen.getByText('Aprovação registrada!')).toBeTruthy()
    expect(screen.queryByText('Link inválido')).toBeNull()
  })

  it('UC-OAP-11 · link realmente inválido continua dizendo isso', () => {
    render(<AprovacaoPublica {...(base as never)} erro="link_invalido" os={null} />)
    expect(screen.getByText('Link inválido')).toBeTruthy()
  })

  it('UC-OAP-13 · PIN esgotado: a tela diz que travou e o que fazer', () => {
    render(<AprovacaoPublica {...(base as never)} tentativasRestantes={0} />)
    const travado = screen.getByTestId('aprovacao-pin-travado')
    expect(travado.getAttribute('role')).toBe('alert')
    expect(travado.textContent).toMatch(/novo link/)
    expect((screen.getByLabelText('PIN de 4 dígitos') as HTMLInputElement).disabled).toBe(true)
  })

  it('UC-OAP-13 · com tentativas sobrando não mostra o aviso de travado', () => {
    render(<AprovacaoPublica {...(base as never)} tentativasRestantes={3} />)
    expect(screen.queryByTestId('aprovacao-pin-travado')).toBeNull()
    expect(screen.getByText('3 tentativa(s) restante(s)')).toBeTruthy()
  })
})
