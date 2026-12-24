/**
 * Ponto/Mobile/Index (REP-P) — dois defeitos visuais achados no smoke em produção de 2026-09-29.
 *
 * 1. A nota "REP-P — o aparelho do colaborador" quebrava cada termo em negrito (GPS, relógio,
 *    geofence) numa linha: o AlertDescription é grid, e o texto estava solto dentro dele.
 * 2. A tela não tinha o container das outras telas do Ponto e ocupava a largura inteira da janela
 *    (header medido com 2300px de largura).
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { reload: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: {} }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div data-testid="shell">{children}</div>,
}))
vi.mock('@/Pages/Ponto/_shared/PontoAreaHeader', () => ({ default: () => null }))

import Mobile from '@/Pages/Ponto/Mobile/Index'

afterEach(() => cleanup())

const props = {
  colaborador: null,
  marcacoes_hoje: [],
  hoje: '2026-09-29',
  pode_ver_modulo: false,
  limites: { accuracy_max: 500, drift_max: 30 },
}

describe('REP-P · nota e container', () => {
  it('os termos em negrito da nota ficam dentro de um parágrafo (não viram linhas soltas do grid)', () => {
    render(<Mobile {...(props as never)} />)
    for (const termo of ['GPS', 'relógio', 'geofence']) {
      expect(screen.getByText(termo).parentElement?.tagName).toBe('P')
    }
  })

  it('a tela usa o container com largura máxima das outras telas do Ponto', () => {
    render(Mobile.layout(<Mobile {...(props as never)} />))
    const raiz = screen.getByTestId('shell').firstElementChild as HTMLElement
    expect(raiz.className).toContain('max-w-7xl')
    expect(raiz.className).toContain('mx-auto')
  })
})

// UC-REPP-24 — o estado vazio (usuário sem cadastro de ponto) não pode parecer tela quebrada:
// diz por quê, o que a tela faz e qual é o próximo passo de cada perfil. A regra (UC-REPP-04:
// sem cadastro não bate) não muda — nenhum botão de bater ponto aparece.
describe('REP-P · sem cadastro de ponto', () => {
  it('UC-REPP-24 · gestor sem cadastro vê o motivo e os atalhos para Colaboradores e para o Painel', () => {
    render(<Mobile {...({ ...props, pode_ver_modulo: true } as never)} />)
    expect(screen.getByText('Você ainda não está cadastrado no controle de ponto')).toBeTruthy()
    expect(screen.getByRole('link', { name: /Cadastrar em Colaboradores/ }).getAttribute('href')).toBe('/ponto/colaboradores')
    expect(screen.getByRole('link', { name: /Painel do Ponto/ }).getAttribute('href')).toBe('/ponto')
    expect(screen.queryByRole('button', { name: /Bater ponto/ })).toBeNull()
  })

  it('UC-REPP-24 · colaborador sem cadastro é orientado a pedir ao RH e pode recarregar', () => {
    render(<Mobile {...(props as never)} />)
    expect(screen.getByText(/Peça ao RH para cadastrar você/)).toBeTruthy()
    expect(screen.getByRole('button', { name: /recarregar/ })).toBeTruthy()
    expect(screen.queryByRole('link', { name: /Cadastrar em Colaboradores/ })).toBeNull()
    expect(screen.queryByRole('button', { name: /Bater ponto/ })).toBeNull()
  })

  it('UC-REPP-24 · o estado vazio vem antes da nota técnica do REP-P', () => {
    render(<Mobile {...(props as never)} />)
    const vazio = screen.getByText('Você ainda não está cadastrado no controle de ponto')
    const nota = screen.getByText('REP-P — o aparelho do colaborador')
    expect(vazio.compareDocumentPosition(nota) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })
})
