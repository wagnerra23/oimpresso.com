/**
 * Planilhas (lista) — estados e acessibilidade da árvore e do menu de ações.
 *
 * @covers-us UC-PLAN-11 UC-PLAN-12
 *
 * Auditoria Spreadsheet 2026-12-22, lote 4 (PR 4.4).
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react'

// O `<Deferred>` real espera o partial reload; aqui ele mostra o fallback enquanto as props não chegam.
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  router: { post: vi.fn(), reload: vi.fn() },
  usePage: () => ({ props: {}, url: '/spreadsheet/sheets' }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Components/PageHeader', () => ({
  PageHeader: ({ title, actions }: { title: string; actions?: React.ReactNode }) => (
    <header><h1>{title}</h1>{actions}</header>
  ),
}))

import SpreadsheetIndex from '@/Pages/Spreadsheet/Index'

const sem = { usuarios: 0, funcoes: 0, tarefas: 0 }
const planilha = (id: number, nome: string, pasta_id: number | null, minha: boolean, compartilhada = sem) => ({
  id, nome, pasta_id, atualizada_em: null, criada_por: minha ? null : 'Colega Teste', minha, compartilhada,
})

afterEach(() => cleanup())

const abrirMenu = (nome: string) => {
  const gatilho = screen.getByRole('button', { name: `Ações de ${nome}` })
  fireEvent.keyDown(gatilho, { key: 'Enter' })
  return screen.getByRole('menu')
}

describe('Spreadsheet/Index', () => {
  it('UC-PLAN-11 · todas as pastas e "Sem pasta" abrem abertas', () => {
    render(
      <SpreadsheetIndex
        podeCriar
        pastas={[{ id: 7, nome: 'Financeiro' }]}
        planilhas={[planilha(1, 'Caixa do mês', 7, true), planilha(2, 'Rascunho', null, true)]}
      />,
    )
    expect(screen.getByRole('button', { name: /Financeiro/ }).getAttribute('aria-expanded')).toBe('true')
    expect(screen.getByRole('button', { name: /Sem pasta/ }).getAttribute('aria-expanded')).toBe('true')
    expect(screen.getAllByTestId('planilha')).toHaveLength(2)
  })

  it('UC-PLAN-11 · sem as props adiadas, o esqueleto da árvore é anunciado', async () => {
    vi.resetModules()
    vi.doMock('@inertiajs/react', () => ({
      Head: () => null,
      Deferred: ({ fallback }: { fallback: React.ReactNode }) => <>{fallback}</>,
      router: { post: vi.fn(), reload: vi.fn() },
      usePage: () => ({ props: {}, url: '/spreadsheet/sheets' }),
    }))
    const { default: Tela } = await import('@/Pages/Spreadsheet/Index')
    render(<Tela podeCriar />)
    const esqueleto = screen.getByTestId('arvore-carregando')
    expect(esqueleto.getAttribute('role')).toBe('status')
    expect(esqueleto.getAttribute('aria-label')).toBe('Carregando planilhas')
    vi.doUnmock('@inertiajs/react')
  })

  it('UC-PLAN-12 · recebida: o menu diz "— só quem criou" e desabilita', () => {
    render(<SpreadsheetIndex podeCriar={false} pastas={[]} planilhas={[planilha(3, 'Recebida', null, false)]} />)
    const menu = abrirMenu('Recebida')
    for (const rotulo of ['Compartilhar — só quem criou', 'Mover — só quem criou', 'Excluir — só quem criou']) {
      expect(within(menu).getByRole('menuitem', { name: rotulo }).getAttribute('aria-disabled')).toBe('true')
    }
  })

  it('UC-PLAN-12 · minha compartilhada: excluir avisa que quem depende perde o acesso', () => {
    render(
      <SpreadsheetIndex
        podeCriar
        pastas={[]}
        planilhas={[planilha(4, 'Minha', null, true, { usuarios: 2, funcoes: 0, tarefas: 0 })]}
      />,
    )
    const menu = abrirMenu('Minha')
    fireEvent.click(within(menu).getByRole('menuitem', { name: 'Excluir planilha' }))
    expect(screen.getByTestId('excluir-aviso-compartilhada').textContent).toContain('perde o acesso na hora')
  })

  it('UC-PLAN-12 · minha sem compartilhamento: excluir não mostra o aviso', () => {
    render(<SpreadsheetIndex podeCriar pastas={[]} planilhas={[planilha(5, 'Só minha', null, true)]} />)
    const menu = abrirMenu('Só minha')
    fireEvent.click(within(menu).getByRole('menuitem', { name: 'Excluir planilha' }))
    expect(screen.queryByTestId('excluir-aviso-compartilhada')).toBeNull()
  })
})
