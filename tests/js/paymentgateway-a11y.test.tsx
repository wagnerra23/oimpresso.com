// @covers-us UC-PGSET-14
// Gateways de pagamento · acessibilidade por teclado e leitor de tela.
//
// Antes (scorecard 2026-07-05, a11y_wcag 76): o liga/desliga da linha era `aria-pressed` com rótulo
// que mudava ("Ativo — clique pra desativar") e não dizia de qual gateway era; a coluna de ações tinha
// cabeçalho vazio; as abas do drawer não tinham painel nem setas; os diálogos não prendiam o Tab nem
// devolviam o foco ao botão que os abriu.
// axe em jsdom confere ARIA e estrutura, não contraste (color-contrast desligado de propósito).

import { afterEach, describe, expect, it, vi } from 'vitest'
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'
import axe from 'axe-core'

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), visit: vi.fn(), post: vi.fn() },
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}))
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() } }))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }))

import Index from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index'

const gw = (id: number, nome: string, ativo = true) => ({
  id, driver: 'inter', nome, ambiente: 'production' as const, ativo, account_id: null,
  last_check: null, health: 'degraded' as const, latencia: null, created_at: null, warn: 'mTLS vence em 10 dias',
})

const props = {
  gateways: [gw(7, 'Inter matriz'), gw(9, 'Inter filial', false)],
  accounts: [{ id: 1, name: 'Conta 1' }] as never,
  kpis: { ativos: 1, total: 2, fail: 1, cobs_hoje: 0 },
  today: '2026-12-16',
  nfeCertificadoAtivo: null,
}

// O AppShellV2 dá o <main> em produção; aqui o teste o põe para o axe não acusar "region" por falta dele.
const montar = () => render(<main><Index {...props} /></main>)

const violacoes = async () => {
  const r = await axe.run(document.body, { resultTypes: ['violations'], rules: { 'color-contrast': { enabled: false } } })
  return r.violations.map(v => `${v.id} (${v.nodes.length}x)`)
}

afterEach(() => { cleanup(); vi.useRealTimers() })

describe('Gateways · acessibilidade', () => {
  it('lista, drawer em cada aba, assistente, confirmação e atalhos passam no axe sem violação', async () => {
    montar()
    expect(await violacoes()).toEqual([])

    fireEvent.click(screen.getByRole('button', { name: 'Configurar Inter matriz' }))
    for (const aba of ['Identificação', 'Credenciais', 'Webhook', 'Health', 'Histórico']) {
      fireEvent.click(screen.getByRole('tab', { name: aba }))
      expect(await violacoes(), `aba ${aba}`).toEqual([])
    }
    fireEvent.keyDown(document, { key: 'Escape' })

    fireEvent.click(screen.getByRole('button', { name: /Novo gateway/ }))
    expect(await violacoes(), 'assistente').toEqual([])
    fireEvent.keyDown(document, { key: 'Escape' })

    fireEvent.click(screen.getByRole('switch', { name: 'Inter matriz ativo' }))
    expect(await violacoes(), 'confirmação').toEqual([])
  })

  it('o liga/desliga é um switch que diz de qual gateway é e se está ligado', () => {
    montar()
    const ativo = screen.getByRole('switch', { name: 'Inter matriz ativo' })
    const inativo = screen.getByRole('switch', { name: 'Inter filial ativo' })
    expect(ativo.getAttribute('aria-checked')).toBe('true')
    expect(inativo.getAttribute('aria-checked')).toBe('false')
    expect(ativo.hasAttribute('aria-pressed')).toBe(false)
  })

  it('a coluna dos botões da linha tem cabeçalho "Ações" para o leitor de tela', () => {
    montar()
    expect(screen.getByRole('columnheader', { name: 'Ações' })).toBeTruthy()
  })

  it('as abas do drawer andam com as setas, Home e End, e controlam o painel', () => {
    montar()
    fireEvent.click(screen.getByRole('button', { name: 'Configurar Inter matriz' }))

    const primeira = screen.getByRole('tab', { name: 'Identificação' })
    expect(primeira.getAttribute('tabindex')).toBe('0')
    expect(screen.getByRole('tab', { name: 'Credenciais' }).getAttribute('tabindex')).toBe('-1')
    expect(screen.getByRole('tabpanel').getAttribute('aria-labelledby')).toBe(primeira.id)

    fireEvent.keyDown(primeira, { key: 'ArrowRight' })
    const credenciais = screen.getByRole('tab', { name: 'Credenciais' })
    expect(credenciais.getAttribute('aria-selected')).toBe('true')
    expect(document.activeElement).toBe(credenciais)
    expect(screen.getByRole('tabpanel').getAttribute('aria-labelledby')).toBe(credenciais.id)

    fireEvent.keyDown(credenciais, { key: 'End' })
    expect(screen.getByRole('tab', { name: 'Histórico' }).getAttribute('aria-selected')).toBe('true')
    fireEvent.keyDown(document.activeElement as HTMLElement, { key: 'ArrowRight' })
    expect(screen.getByRole('tab', { name: 'Identificação' }).getAttribute('aria-selected')).toBe('true')
    fireEvent.keyDown(document.activeElement as HTMLElement, { key: 'ArrowLeft' })
    expect(screen.getByRole('tab', { name: 'Histórico' }).getAttribute('aria-selected')).toBe('true')
  })

  it('o drawer recebe o foco, prende o Tab e devolve o foco ao botão que o abriu', async () => {
    montar()
    const abrir = screen.getByRole('button', { name: 'Configurar Inter matriz' })
    abrir.focus()
    fireEvent.click(abrir)

    const drawer = screen.getByRole('dialog', { name: 'Gateway Inter matriz' })
    expect(drawer.contains(document.activeElement)).toBe(true)

    const focaveis = drawer.querySelectorAll<HTMLElement>('button:not([disabled]):not([aria-hidden="true"]), input:not([disabled]), [tabindex="0"]')
    const ultimo = focaveis[focaveis.length - 1] as HTMLElement
    ultimo.focus()
    fireEvent.keyDown(ultimo, { key: 'Tab' })
    expect(drawer.contains(document.activeElement)).toBe(true)

    const primeiro = drawer.querySelector<HTMLElement>('button:not([aria-hidden="true"])') as HTMLElement
    primeiro.focus()
    fireEvent.keyDown(primeiro, { key: 'Tab', shiftKey: true })
    expect(drawer.contains(document.activeElement)).toBe(true)

    act(() => { fireEvent.keyDown(document, { key: 'Escape' }) })
    expect(screen.queryByRole('dialog', { name: 'Gateway Inter matriz' })).toBeNull()
    await waitFor(() => expect(document.activeElement).toBe(abrir))
  })

  it('a confirmação de desativar recebe o foco e o devolve ao switch ao cancelar', async () => {
    montar()
    const sw = screen.getByRole('switch', { name: 'Inter matriz ativo' })
    sw.focus()
    fireEvent.click(sw)

    const modal = screen.getByRole('dialog', { name: 'Confirmar desativação' })
    expect(modal.contains(document.activeElement)).toBe(true)

    act(() => { fireEvent.keyDown(document, { key: 'Escape' }) })
    expect(screen.queryByRole('dialog', { name: 'Confirmar desativação' })).toBeNull()
    await waitFor(() => expect(document.activeElement).toBe(sw))
  })

  it('UC-PGSET-15 com a confirmação por cima do drawer, cada Esc fecha uma camada', async () => {
    montar()
    fireEvent.click(screen.getByRole('button', { name: 'Configurar Inter matriz' }))
    fireEvent.click(screen.getByRole('switch', { name: 'Ativo' }))
    expect(await screen.findByRole('dialog', { name: 'Confirmar desativação' })).toBeTruthy()

    act(() => { fireEvent.keyDown(document, { key: 'Escape' }) })
    expect(screen.queryByRole('dialog', { name: 'Confirmar desativação' })).toBeNull()
    expect(await screen.findByRole('dialog', { name: 'Gateway Inter matriz' })).toBeTruthy()

    act(() => { fireEvent.keyDown(document, { key: 'Escape' }) })
    expect(screen.queryByRole('dialog')).toBeNull()
  })

  it('UC-PGSET-15 drawer, assistente e confirmação só usam cor que acompanha o tema e cabem no celular', async () => {
    montar()
    const corFixa = /(?:bg|text|border|ring)-(?:stone|gray|fuchsia)-\d|\[var\(--/
    const conferir = (nome: string) => {
      const d = screen.getByRole('dialog', { name: nome })
      const achados = [d, ...d.querySelectorAll('[class]')]
        .map(el => el.getAttribute('class') ?? '').filter(c => corFixa.test(c) && !/text-white/.test(c)) // selo do banco: cor da marca com letra branca
      expect(achados, nome).toEqual([])
      return d
    }
    fireEvent.click(screen.getByRole('button', { name: 'Configurar Inter matriz' }))
    for (const aba of ['Identificação', 'Credenciais', 'Webhook', 'Health', 'Histórico']) {
      fireEvent.click(screen.getByRole('tab', { name: aba }))
      expect(conferir('Gateway Inter matriz').className).toMatch(/(^| )w-full( |$)/)
    }
    act(() => { fireEvent.keyDown(document, { key: 'Escape' }) })

    fireEvent.click(screen.getByRole('button', { name: /Novo gateway/ }))
    const assistente = conferir('Novo gateway')
    expect(assistente.className).toMatch(/(^| )w-full( |$)/)
    expect(assistente.textContent).not.toMatch(/deprecated|Onda \d|settlement|driver nativo|REFERENCE/)
    act(() => { fireEvent.keyDown(document, { key: 'Escape' }) })

    fireEvent.click(screen.getByRole('switch', { name: 'Inter matriz ativo' }))
    conferir('Confirmar desativação')
  })
})
