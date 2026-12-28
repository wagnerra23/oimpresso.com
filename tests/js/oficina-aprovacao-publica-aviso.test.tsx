/**
 * OficinaAuto/AprovacaoPublica — aviso da tela pública (UC-OAP-11 e UC-OAP-12).
 *
 * O `flash` compartilhado sempre vem como objeto com as chaves nulas, então testar só
 * "existe flash" desenhava uma faixa vazia em toda abertura do link.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'

let enviado: object = {}
let flash: Record<string, string | null> = { success: null, error: null, info: null }

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  usePage: () => ({ props: { flash } }),
  useForm: () => ({
    data: { pin: '', decisao: '' },
    setData: vi.fn(),
    transform: (f: (d: object) => object) => { enviado = f({ pin: '', decisao: '' }) },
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

  it('UC-OAP-14 · aprova só o que ficou marcado, e item de segurança pede quem está ciente', () => {
    const item = (id: number, descricao: string, valor_total: number, seguranca = false) => ({ id, tipo: 'peca', descricao, quantidade: 1, valor_unitario: valor_total, valor_total, seguranca, condicao: null })
    const orcamento = { por_item: true, itens: [item(1, 'Pastilha', 100, true), item(2, 'Limpador', 40)], total: 140 }
    render(<AprovacaoPublica {...(base as never)} orcamento={orcamento} />)
    fireEvent.click(screen.getByRole('checkbox', { name: 'Fazer: Limpador' }))
    expect(screen.getByText('Total do que você marcou').parentElement?.textContent).toContain('100,00')
    fireEvent.click(screen.getByRole('button', { name: /Aprovar os marcados/ }))
    expect(enviado).toMatchObject({ decisao: 'aprovar', itens: [1], ciencia: null })
    fireEvent.click(screen.getByRole('checkbox', { name: 'Fazer: Limpador' }))
    fireEvent.click(screen.getByRole('checkbox', { name: 'Fazer: Pastilha' }))
    expect((screen.getByRole('button', { name: /Aprovar os marcados/ }) as HTMLButtonElement).disabled).toBe(true)
    fireEvent.change(screen.getByLabelText('Seu nome'), { target: { value: 'Zé' } })
    fireEvent.click(screen.getByRole('button', { name: /Aprovar os marcados/ }))
    expect(enviado).toMatchObject({ itens: [2], ciencia: 'Zé' })
  })

  it('UC-OAP-14 · com a função desligada não há o que marcar', () => {
    render(<AprovacaoPublica {...(base as never)} orcamento={{ itens: [{ tipo: 'peca', descricao: 'Pastilha', quantidade: 1, valor_unitario: 100, valor_total: 100 }], total: 100 }} />)
    expect(screen.queryByRole('checkbox')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: /Aprovar orçamento/ }))
    expect(enviado).not.toHaveProperty('itens')
  })
})
