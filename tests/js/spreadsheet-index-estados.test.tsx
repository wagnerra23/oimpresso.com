/**
 * Planilhas (lista) — estados e acessibilidade da árvore e do menu de ações.
 *
 * @covers-us UC-PLAN-11 UC-PLAN-12 UC-PLAN-24 UC-PLAN-25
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

import { router } from '@inertiajs/react'
import SpreadsheetIndex from '@/Pages/Spreadsheet/Index'

const sem = { usuarios: 0, funcoes: 0, tarefas: 0 }
const planilha = (id: number, nome: string, pasta_id: number | null, minha: boolean, compartilhada = sem) => ({
  id, nome, pasta_id, atualizada_em: null, criada_por: minha ? null : 'Colega Teste', minha, compartilhada,
})

afterEach(() => { cleanup(); vi.mocked(router.post).mockReset() })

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
    expect(screen.getByRole('button', { name: /^Financeiro/ }).getAttribute('aria-expanded')).toBe('true')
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

  const financeiro = [{ id: 7, nome: 'Financeiro' }]
  type Opcoes = { onStart?: () => void; onError?: (e: Record<string, string>) => void }

  it('UC-PLAN-24 · renomear abre com o nome atual e manda folder_id; "Sem pasta" não tem o botão', () => {
    render(<SpreadsheetIndex podeCriar pastas={financeiro} planilhas={[]} />)
    expect(screen.queryByRole('button', { name: 'Renomear a pasta Sem pasta' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Renomear a pasta Financeiro' }))
    const campo = screen.getByLabelText('Nome da pasta') as HTMLInputElement
    expect(campo.value).toBe('Financeiro')
    const salvar = screen.getByRole('button', { name: 'Salvar nome' }) as HTMLButtonElement
    expect(salvar.disabled).toBe(true)
    fireEvent.change(campo, { target: { value: '  Financeiro 2027 ' } })
    // A 1ª requisição fica em andamento: o segundo clique não manda outra.
    vi.mocked(router.post).mockImplementation((_u, _d, o) => (o as Opcoes).onStart?.())
    fireEvent.click(salvar)
    fireEvent.click(salvar)
    expect(router.post).toHaveBeenCalledTimes(1)
    expect(vi.mocked(router.post).mock.calls[0].slice(0, 2)).toEqual(['/spreadsheet/add-folder', { name: 'Financeiro 2027', folder_id: 7 }])
  })

  it('UC-PLAN-24 · quem só lê não vê "Renomear"', () => {
    render(<SpreadsheetIndex podeCriar={false} pastas={financeiro} planilhas={[]} />)
    expect(screen.queryByRole('button', { name: /Renomear/ })).toBeNull()
  })

  it('UC-PLAN-24 · nova pasta não manda folder_id, e o erro da rota aparece no diálogo', () => {
    render(<SpreadsheetIndex podeCriar pastas={financeiro} planilhas={[]} />)
    fireEvent.click(screen.getByRole('button', { name: 'Nova pasta' }))
    fireEvent.change(screen.getByLabelText('Nome da pasta'), { target: { value: 'Compras' } })
    vi.mocked(router.post).mockImplementation((_u, _d, o) => (o as Opcoes).onError?.({ name: 'Nome recusado.' }))
    fireEvent.click(screen.getByRole('button', { name: 'Criar pasta' }))
    expect(vi.mocked(router.post).mock.calls[0][1]).toEqual({ name: 'Compras' })
    expect(screen.getByRole('alert').textContent).toBe('Nome recusado.')
  })

  it('UC-PLAN-25 · da pasta, "Sem pasta" é destino e vai como 0; a pasta atual não aparece', () => {
    render(<SpreadsheetIndex podeCriar pastas={financeiro} planilhas={[planilha(1, 'Caixa do mês', 7, true)]} />)
    fireEvent.click(within(abrirMenu('Caixa do mês')).getByRole('menuitem', { name: 'Mover para outra pasta…' }))
    expect(screen.getAllByRole('radio').map((r) => r.textContent)).toEqual(['Sem pasta'])
    fireEvent.click(screen.getByRole('radio', { name: 'Sem pasta' }))
    fireEvent.click(screen.getByRole('button', { name: 'Mover' }))
    expect(vi.mocked(router.post).mock.calls[0].slice(0, 2)).toEqual(['/spreadsheet/move-to-folder', { spreadsheet_id: 1, move_to_folder: 0 }])
  })

  it('UC-PLAN-25 · sem pasta: "Sem pasta" não é oferecida de novo', () => {
    render(<SpreadsheetIndex podeCriar pastas={financeiro} planilhas={[planilha(2, 'Rascunho', null, true)]} />)
    fireEvent.click(within(abrirMenu('Rascunho')).getByRole('menuitem', { name: 'Mover para outra pasta…' }))
    expect(screen.getAllByRole('radio').map((r) => r.textContent)).toEqual(['Financeiro'])
  })
})
