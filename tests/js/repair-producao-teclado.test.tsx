/**
 * Repair/ProducaoOficina/Index — card operável por teclado com alternativa ao arrasto (WCAG 2.1.1 / 2.5.7)
 * e drawer sem conteúdo fictício. O mover por teclado usa o MESMO caminho do soltar (mesmo endpoint).
 *
 * @covers-us UC-RPOE-06 UC-RPOE-07
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react'

const post = vi.fn()
vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { post: (...a: unknown[]) => post(...a) },
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => <nav /> }))
vi.mock('@/Components/shared/VendaDerivadaCard', () => ({ default: () => <div /> }))

import ProducaoOficinaIndex from '@/Pages/Repair/ProducaoOficina/Index'

const card = (id: number, code: string) => ({
  id, code, item: 'Caminhão', brand: 'Volvo', executor: 'João', executor_initials: 'JO', eta: '14h',
})
const columns = [
  { id: 'recepcao', label: 'Recepção', tone: 'slate', cards: [card(1, 'OS-1')] },
  { id: 'diagnostico', label: 'Diagnóstico', tone: 'blue', cards: [] },
  { id: 'pecas', label: 'Aguardando peças', tone: 'amber', cards: [] },
  { id: 'execucao', label: 'Em execução', tone: 'violet', cards: [] },
  { id: 'pronto', label: 'Pronto', tone: 'emerald', cards: [] },
]
const props = {
  columns, totals: { os: 1, pending_approval: 0 }, data_source: 'live', slot_config: [], label_overrides: {},
}

afterEach(() => {
  cleanup()
  post.mockReset()
})

describe('Repair/ProducaoOficina/Index', () => {
  it('UC-RPOE-06 · o card entra no Tab, abre com Enter e Alt+→ move pela mesma rota do arrasto', () => {
    render(<ProducaoOficinaIndex {...(props as never)} />)
    const c = screen.getByRole('button', { name: /OS-1/ })
    expect(c.getAttribute('tabindex')).toBe('0')
    expect(c.getAttribute('aria-keyshortcuts')).toContain('Alt+ArrowRight')

    fireEvent.keyDown(c, { key: 'ArrowRight', altKey: true })
    expect(post).toHaveBeenCalledTimes(1)
    expect(post.mock.calls[0][0]).toBe('/repair/producao-oficina/1/move')
    expect(post.mock.calls[0][1]).toEqual({ column: 'diagnostico' })
    expect(screen.getByRole('status').textContent).toContain('OS-1 movida para Diagnóstico')

    // Na primeira coluna, Alt+← não move (controle negativo).
    post.mockReset()
    render(<ProducaoOficinaIndex {...(props as never)} />)
    const outro = screen.getAllByRole('button', { name: /OS-1/ }).at(-1)!
    fireEvent.keyDown(outro, { key: 'ArrowLeft', altKey: true })
    expect(post).not.toHaveBeenCalled()
  })

  it('UC-RPOE-07 · o drawer mostra só dados do card, leva à folha da OS e fecha no Esc', () => {
    render(<ProducaoOficinaIndex {...(props as never)} />)
    fireEvent.keyDown(screen.getByRole('button', { name: /OS-1/ }), { key: 'Enter' })
    const drawer = screen.getByRole('complementary', { name: 'Detalhes de OS-1' })
    expect(drawer.textContent).toContain('João')
    expect(drawer.textContent).not.toContain('barulho na suspensão')
    expect(within(drawer).getByRole('link', { name: /Abrir a folha da OS/ }).getAttribute('href')).toBe('/repair/job-sheet/1')
    expect(document.activeElement).toBe(within(drawer).getByRole('button', { name: 'Fechar detalhes' }))

    fireEvent.keyDown(window, { key: 'Escape' })
    expect(screen.queryByRole('complementary', { name: 'Detalhes de OS-1' })).toBeNull()
  })
})
