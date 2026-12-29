/**
 * OficinaAuto — a OS diz o que cobrou, e a etapa que cobra confirma antes.
 *
 * @covers-us UC-OSH-27 UC-OSH-28
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { visit: vi.fn(), reload: vi.fn() },
}))
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }))

import { CobrancaOficina } from '@/Pages/OficinaAuto/ServiceOrders/_components/CobrancaOficina'
import ServiceOrderStageGate from '@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderStageGate'

const base = { concluida: true, entregue: false, tem_cliente: true }
const gate = (cobranca: unknown, falta: unknown[] = []) => ({
  service_order_id: 7, in_pipeline: true, stage: { key: 'em_execucao', name: 'Em execução', color: null },
  forward_action: { key: 'concluir_servico', label: 'Concluir serviço', is_critical: true, target_stage: null, cobranca },
  requirements: falta, blocking_unmet: falta.length, total: falta.length, done: 0, satisfied: falta.length === 0, can_override: false,
})
/** Checklist servido por fetch; devolve o spy para contar os POST. */
function comGate(cobranca: unknown, falta: unknown[] = []) {
  const spy = vi.fn().mockResolvedValue({ ok: true, status: 200, json: async () => gate(cobranca, falta) })
  vi.stubGlobal('fetch', spy)
  render(<ServiceOrderStageGate serviceOrderId={7} enabled />)
  return () => spy.mock.calls.filter((c) => (c[1] as RequestInit | undefined)?.method === 'POST').length
}

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

describe('OS · cobrança', () => {
  it('UC-OSH-27 · em aberto mostra o valor e o link do título; restrita não mostra nenhum dos dois', () => {
    const { rerender } = render(
      <CobrancaOficina cobranca={{ ...base, situacao: 'aberta', titulo: 'R0009', valor: 660, aberto: 660, href: '/financeiro/unificado?busca=R0009' }} />,
    )
    expect(document.body.textContent).toMatch(/R\$\s660,00\sa receber/)
    expect(screen.getByRole('link', { name: /R0009 no Financeiro/ }).getAttribute('href')).toBe('/financeiro/unificado?busca=R0009')
    rerender(<CobrancaOficina cobranca={{ ...base, situacao: 'restrita' }} />)
    expect(screen.queryByRole('link')).toBeNull()
    expect(screen.getByText(/Só quem vê contas a receber/)).toBeTruthy()
  })

  it('UC-OSH-27 · sem venda por falta de cliente diz o motivo', () => {
    render(<CobrancaOficina cobranca={{ ...base, tem_cliente: false, situacao: 'sem_venda' }} />)
    expect(screen.getByText(/concluída sem cliente/)).toBeTruthy()
  })

  it('UC-OSH-28 · etapa que cobra só executa depois de confirmar valor e cliente', async () => {
    const posts = comGate({ cliente: 'Cliente Teste', valor: 660 })
    fireEvent.click(await screen.findByRole('button', { name: /Concluir serviço/ }))
    const dialogo = screen.getByRole('alertdialog')
    expect(dialogo.textContent).toMatch(/660,00 para Cliente Teste/)
    expect(posts()).toBe(0)
    fireEvent.click(screen.getByRole('button', { name: 'Concluir serviço e cobrar' }))
    await waitFor(() => expect(posts()).toBe(1))
  })

  it('UC-OSH-28 · sem cliente trava e leva a Editar OS; etapa que não cobra segue direto', async () => {
    comGate({ cliente: null, valor: 660 }, [{ key: 'cliente', label: 'Cliente informado na OS', type: 'auto', ok: false, blocking: true }])
    const travado = await screen.findByRole<HTMLButtonElement>('button', { name: 'Concluir serviço' })
    expect(travado.disabled).toBe(true)
    expect(screen.getByRole('heading', { name: 'Falta 1 item para concluir o serviço' })).toBeTruthy()
    expect(screen.queryByRole('button', { name: /mesmo assim/ })).toBeNull()
    expect(screen.getByRole('link', { name: /Informar o cliente/ }).getAttribute('href')).toBe('/oficina-auto/ordens-servico/7/edit')
    cleanup()
    const posts = comGate(null)
    fireEvent.click(await screen.findByRole('button', { name: /Concluir serviço/ }))
    await waitFor(() => expect(posts()).toBe(1))
    expect(screen.queryByRole('alertdialog')).toBeNull()
  })
})
