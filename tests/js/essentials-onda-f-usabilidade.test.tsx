/**
 * Essentials (RH) — onda F de usabilidade (2026-12-14). Só apresentação: nenhum destes casos
 * mexe em prop, rota ou cálculo. Prova o que a tela MOSTRA com as props que já recebia.
 *
 * - Knowledge/Show: caminho Livro › Seção › Artigo, "Anterior/Próximo" na ordem do livro,
 *   vazio com ação ("Escrever o conteúdo"), índice com `aria-current` no nó aberto.
 * - Reminders/Index: agenda do mês filtrável por nome, vazio com ação.
 * - Holidays/Index: vazio diz o próximo passo (e distingue "sem cadastro" de "filtro vazio"),
 *   botões de ícone com nome acessível, data em dd/mm/aaaa.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...rest }: { children: React.ReactNode; href: string }) => (
    <a href={href} {...rest}>{children}</a>
  ),
  router: { delete: vi.fn(), get: vi.fn(), post: vi.fn(), visit: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData: vi.fn(),
    errors: {},
    processing: false,
    clearErrors: vi.fn(),
    post: vi.fn(),
    put: vi.fn(),
    reset: vi.fn(),
  }),
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Pages/Essentials/_components/EssentialsFalhaDeCarga', () => ({
  default: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}))

import KnowledgeShow from '@/Pages/Essentials/Knowledge/Show'
import RemindersIndex from '@/Pages/Essentials/Reminders/Index'
import HolidaysIndex from '@/Pages/Essentials/Holidays/Index'

afterEach(() => cleanup())

const livro = {
  id: 1,
  title: 'Manual da loja',
  content: null,
  kb_type: 'knowledge_base',
  share_with: 'public',
  children: [
    { id: 2, title: 'Caixa', content: null, kb_type: 'section', children: [
      { id: 3, title: 'Abrir o caixa', kb_type: 'article' },
      { id: 4, title: 'Fechar o caixa', kb_type: 'article' },
    ] },
    { id: 5, title: 'Estoque', content: null, kb_type: 'section', children: [] },
  ],
}

const artigo = (id: number, title: string, content: string | null) => ({
  id, title, content, kb_type: 'article', share_with: null, shared_users: [], created_by: 1, parent_id: 2,
})

describe('Knowledge/Show — leitura no contexto do livro', () => {
  it('mostra o caminho Livro › Seção › Artigo, com livro e seção clicáveis', () => {
    render(<KnowledgeShow item={artigo(3, 'Abrir o caixa', '<p>texto</p>')} book={livro} sectionId={2} articleId={3} />)
    const caminho = screen.getByRole('navigation', { name: 'Caminho no livro' })
    expect(within(caminho).getByRole('link', { name: 'Manual da loja' }).getAttribute('href')).toBe('/essentials/knowledge-base/1')
    expect(within(caminho).getByRole('link', { name: 'Caixa' }).getAttribute('href')).toBe('/essentials/knowledge-base/2')
  })

  it('"Anterior" e "Próximo" seguem a ordem do livro', () => {
    render(<KnowledgeShow item={artigo(4, 'Fechar o caixa', '<p>texto</p>')} book={livro} sectionId={2} articleId={4} />)
    const nav = screen.getByRole('navigation', { name: 'Navegar no livro' })
    expect(within(nav).getByRole('link', { name: /Anterior.*Abrir o caixa/ }).getAttribute('href')).toBe('/essentials/knowledge-base/3')
    expect(within(nav).getByRole('link', { name: /Próximo.*Estoque/ }).getAttribute('href')).toBe('/essentials/knowledge-base/5')
  })

  it('UC-EKBS-03 · Anterior e Próximo são pré-carregados ao montar', () => {
    render(<KnowledgeShow item={artigo(4, 'Fechar o caixa', '<p>texto</p>')} book={livro} sectionId={2} articleId={4} />)
    const nav = screen.getByRole('navigation', { name: 'Navegar no livro' })
    const anterior = within(nav).getByRole('link', { name: /Anterior.*Abrir o caixa/ })
    const proximo = within(nav).getByRole('link', { name: /Próximo.*Estoque/ })
    expect(anterior.getAttribute('prefetch')).toBe('mount')
    expect(proximo.getAttribute('prefetch')).toBe('mount')
    expect(anterior.getAttribute('cachefor')).toBe('1m')
  })

  it('marca o nó aberto com aria-current no índice', () => {
    render(<KnowledgeShow item={artigo(3, 'Abrir o caixa', '<p>texto</p>')} book={livro} sectionId={2} articleId={3} />)
    const indice = screen.getByRole('navigation', { name: 'Índice do livro Manual da loja' })
    const atual = within(indice).getByRole('link', { name: 'Abrir o caixa' })
    expect(atual.getAttribute('aria-current')).toBe('page')
  })

  it('artigo vazio oferece a ação de escrever, não só um aviso', () => {
    render(<KnowledgeShow item={artigo(3, 'Abrir o caixa', null)} book={livro} sectionId={2} articleId={3} />)
    expect(screen.getByText('Este artigo ainda está em branco.')).toBeTruthy()
    expect(screen.getByRole('link', { name: /Escrever o conteúdo/ }).getAttribute('href')).toBe('/essentials/knowledge-base/3/edit')
  })
})

describe('Reminders/Index — agenda do mês', () => {
  const hoje = new Date()
  const iso = `${hoje.getFullYear()}-${String(hoje.getMonth() + 1).padStart(2, '0')}-10`
  const repeats = [{ value: 'one_time', label: 'Uma vez' }, { value: 'every_day', label: 'Todo dia' }]

  it('lista os lembretes do mês e filtra pelo nome', () => {
    render(
      <RemindersIndex
        reminders={[
          { id: 1, name: 'Pagar aluguel', date: iso, time: '09:00', end_time: null, repeat: 'one_time' },
          { id: 2, name: 'Conferir vitrine', date: iso, time: '10:00', end_time: null, repeat: 'one_time' },
        ]}
        repeats={repeats}
      />,
    )
    const agenda = screen.getByRole('list', { name: /Lembretes de/ })
    expect(within(agenda).getByText('Pagar aluguel')).toBeTruthy()
    expect(within(agenda).getByText('Conferir vitrine')).toBeTruthy()

    fireEvent.change(screen.getByRole('searchbox', { name: 'Buscar lembrete pelo nome' }), { target: { value: 'vitrine' } })
    expect(within(agenda).queryByText('Pagar aluguel')).toBeNull()
    expect(within(agenda).getByText('Conferir vitrine')).toBeTruthy()
  })

  it('sem lembrete nenhum, o vazio traz o botão para criar o primeiro', () => {
    render(<RemindersIndex reminders={[]} repeats={repeats} />)
    expect(screen.getByRole('button', { name: /Criar o primeiro lembrete/ })).toBeTruthy()
  })
})

describe('Holidays/Index — vazio útil e ações com nome', () => {
  const semFiltro = { location_id: null, start_date: null, end_date: null }

  it('sem cadastro: quem administra recebe o botão de cadastrar o primeiro', () => {
    render(<HolidaysIndex holidays={[]} locations={[]} filtros={semFiltro} can_manage />)
    expect(screen.getByRole('button', { name: /Cadastrar o primeiro feriado/ })).toBeTruthy()
  })

  it('filtro sem resultado oferece limpar o filtro, não cadastrar', () => {
    render(
      <HolidaysIndex holidays={[]} locations={[]} filtros={{ location_id: null, start_date: '2035-01-01', end_date: '2035-01-31' }} can_manage />,
    )
    expect(screen.getByText('Nenhum feriado neste filtro.')).toBeTruthy()
    expect(screen.queryByRole('button', { name: /Cadastrar o primeiro feriado/ })).toBeNull()
  })

  it('data em dd/mm/aaaa e botões de ícone com o nome do feriado', () => {
    render(
      <HolidaysIndex
        holidays={[{ id: 7, name: 'Natal', start_date: '2035-12-25', end_date: '2035-12-25', days: 1, location_id: null, location_name: null, note: null }]}
        locations={[]}
        filtros={semFiltro}
        can_manage
      />,
    )
    expect(screen.getAllByText('25/12/2035').length).toBeGreaterThan(0)
    expect(screen.getAllByRole('button', { name: 'Editar Natal' }).length).toBeGreaterThan(0)
    expect(screen.getAllByRole('button', { name: 'Remover Natal' }).length).toBeGreaterThan(0)
  })
})
