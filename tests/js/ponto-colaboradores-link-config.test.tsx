/**
 * Ponto/Colaboradores/Index — o atalho "Config" de cada linha leva à rota que existe.
 *
 * @covers-us UC-COLIDX-06
 *
 * O link apontava para `/ponto/colaboradores/{id}/edit`, mas a rota do módulo é `/editar`
 * (`Modules/Ponto/Http/routes.php`, nome `ponto.colaboradores.edit`). O gestor clicava em
 * "Config" e caía num 404. Este teste fixa o endereço do link; o par no Pest
 * (`ColaboradorContratoTest` UC-COLIDX-06) prova que esse mesmo endereço abre a tela.
 */
import { describe, expect, it, vi } from 'vitest'
import { render, screen } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...rest }: { children: React.ReactNode; href: string }) => (
    <a href={href} {...rest}>{children}</a>
  ),
  router: { get: vi.fn(), post: vi.fn() },
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Pages/Ponto/_shared/PontoSubNav', () => ({ default: () => null }))
vi.mock('@/Pages/Ponto/_shared/PontoAreaHeader', () => ({ default: () => null }))

import ColaboradoresIndex from '@/Pages/Ponto/Colaboradores/Index'

const linha = {
  id: 7,
  nome: 'Maria Andrade',
  email: null,
  matricula: '1007',
  cpf: null,
  pis: null,
  escala: 'Comercial 44h',
  controla_ponto: true,
  usa_banco_horas: false,
  saldo_banco_horas_minutos: 0,
  ultimo_ponto: null,
}

const props = {
  colaboradores: { data: [linha], links: [], current_page: 1, last_page: 1, total: 1, per_page: 20 },
  filtros: { search: '' },
  search: '',
}

describe('UC-COLIDX-06 · atalho "Config" da lista', () => {
  it('aponta para /ponto/colaboradores/{id}/editar, a rota que existe', () => {
    render(<ColaboradoresIndex {...(props as never)} />)

    const link = screen.getByRole('link', { name: 'Configurar ponto de Maria Andrade' })
    expect(link.getAttribute('href')).toBe('/ponto/colaboradores/7/editar')
  })
})
