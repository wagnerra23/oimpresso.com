/**
 * Essentials/Documents/Index — coluna Tamanho (onda F-backend, 2026-12-14).
 *
 * UC-EDOC-05: o `size_bytes` que o controller lê do disco aparece em B/KB/MB com vírgula
 * decimal; `null` (arquivo ausente) vira "—", nunca "0 B". Memorando não tem a coluna.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...rest }: { children: React.ReactNode; href: string }) => (
    <a href={href} {...rest}>{children}</a>
  ),
  router: { delete: vi.fn(), get: vi.fn(), post: vi.fn(), visit: vi.fn() },
  usePage: () => ({ props: {}, url: '/essentials/document' }),
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData: vi.fn(),
    errors: {},
    processing: false,
    clearErrors: vi.fn(),
    post: vi.fn(),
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
vi.mock('@/Components/shared/SubNav', () => ({ default: () => null }))

import DocumentsIndex from '@/Pages/Essentials/Documents/Index'

afterEach(() => cleanup())

const doc = (id: number, display_name: string, size_bytes: number | null) => ({
  id,
  name: `1700000000_${display_name}`,
  display_name,
  description: null,
  type: 'document' as const,
  user_id: 1,
  is_mine: true,
  shared_by: '',
  created_at: '2026-12-14 10:00',
  size_bytes,
})

describe('UC-EDOC-05 · coluna Tamanho', () => {
  it('UC-EDOC-05 · mostra B, KB e MB em pt-BR e travessão quando o arquivo não está no disco', () => {
    render(
      <DocumentsIndex
        documents={[
          doc(1, 'nota.txt', 512),
          doc(2, 'planilha.xlsx', 2048),
          doc(3, 'catalogo.pdf', 1572864),
          doc(4, 'sumiu.pdf', null),
        ]}
        memos={[]}
        initialTab="documents"
        me={1}
      />,
    )
    expect(screen.getByRole('columnheader', { name: 'Tamanho' })).toBeTruthy()
    const celulas = document.querySelectorAll('[data-contract="tamanho"]')
    expect(Array.from(celulas).map((c) => c.textContent)).toEqual(['512 B', '2 KB', '1,5 MB', '—'])
  })

  it('UC-EDOC-05 · aba Memos não tem coluna Tamanho', () => {
    render(<DocumentsIndex documents={[]} memos={[]} initialTab="memos" me={1} />)
    expect(screen.queryByRole('columnheader', { name: 'Tamanho' })).toBeNull()
  })
})
