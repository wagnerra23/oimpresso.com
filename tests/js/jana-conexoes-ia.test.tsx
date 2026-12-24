/**
 * @covers-us US-COPI-156
 * Conexões de IA: UC-CONIA-01, 02 e 03 em Pages/Jana/ConexoesIa.casos.md.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'

const reload = vi.hoisted(() => vi.fn())
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  router: { reload },
  usePage: () => ({ props: {}, url: '/superadmin/conexoes-ia' }),
}))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }))

vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }))

import { toast } from 'sonner'
import ConexoesIa from '@/Pages/Jana/ConexoesIa'
import { haQuanto } from '@/Pages/Jana/_shared/conexaoClaude'

const f = vi.fn()
const conexao = (id: number, nome: string, consultas: number) => ({ id, nome, pessoa: 'Ana Dona', usado_em: null, vale_ate: '2027-06-20', consultas })
const empresas = [
  { id: 98, nome: 'Gráfica Teste', equipe: false, conexoes: [conexao(1, 'Escritório', 1200), conexao(2, 'Notebook', 1)] },
  { id: 1, nome: 'Operadora', equipe: true, conexoes: [conexao(3, 'Claude Code', 5)] },
]

beforeEach(() => { vi.mocked(toast.success).mockClear(); vi.mocked(toast.error).mockClear(); reload.mockClear(); f.mockReset(); f.mockResolvedValue(new Response('{"cortadas":1}')); vi.stubGlobal('fetch', f) })
afterEach(() => { cleanup(); vi.unstubAllGlobals() })

const confirmar = () => fireEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Cortar acesso' }))

describe('Conexões de IA', () => {
  it('UC-CONIA-01: mostra cada empresa com a soma das consultas e quem conectou', () => {
    render(<ConexoesIa empresas={empresas} />)
    expect(screen.getByText('3 conexões ligadas em 2 empresas')).toBeTruthy()
    const cliente = within(screen.getByRole('region', { name: 'Gráfica Teste' }))
    expect(cliente.getByText('2 conexões, 1.201 consultas em 30 dias')).toBeTruthy()
    expect(cliente.getAllByText('Ana Dona. Nunca usado, vale até 20/06/2027')).toHaveLength(2)
    expect(cliente.getByText('1 consulta')).toBeTruthy()
  })

  it('UC-CONIA-01: sem nenhuma conexão explica onde o dono conecta', () => {
    render(<ConexoesIa empresas={[]} />)
    expect(screen.getByText('Ninguém conectou o Claude ainda')).toBeTruthy()
  })

  it('UC-CONIA-02: corta uma só depois de confirmar', async () => {
    render(<ConexoesIa empresas={empresas} />)
    fireEvent.click(screen.getByRole('button', { name: 'Cortar Notebook de Ana Dona' }))
    expect(f).not.toHaveBeenCalled()
    confirmar()
    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['empresas'] }))
    expect(f.mock.calls).toHaveLength(1)
    expect(f.mock.calls[0]?.[0]).toBe('/superadmin/conexoes-ia/2')
    expect(f.mock.calls[0]?.[1].method).toBe('DELETE')
  })

  it('UC-CONIA-03: corta todas da empresa cliente; na da equipe o botão não existe', async () => {
    render(<ConexoesIa empresas={empresas} />)
    expect(screen.queryByRole('button', { name: 'Cortar todas de Operadora' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Cortar todas de Gráfica Teste' }))
    confirmar()
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1))
    expect(f.mock.calls[0]?.[0]).toBe('/superadmin/conexoes-ia/empresa/98')
  })

  it('UC-CONIA-02: cancelar não corta nada', () => {
    render(<ConexoesIa empresas={empresas} />)
    fireEvent.click(screen.getByRole('button', { name: 'Cortar Notebook de Ana Dona' }))
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }))
    expect(screen.queryByRole('alertdialog')).toBeNull()
    expect(f).not.toHaveBeenCalled()
  })

  it.each([
    ['já cortada em outra aba (404)', () => Promise.resolve(new Response('{}', { status: 404 })), 'Não deu certo. Atualize a página e tente de novo.'],
    ['sessão vencida (419)', () => Promise.resolve(new Response('{}', { status: 419 })), 'Não deu certo. Atualize a página e tente de novo.'],
    ['recusa com motivo (422)', () => Promise.resolve(new Response('{"message":"Uma a uma."}', { status: 422 })), 'Uma a uma.'],
    ['sem rede', () => Promise.reject(new TypeError('rede')), 'Sem conexão com o servidor. Tente de novo.'],
  ])('UC-CONIA-02: %s avisa o erro, nunca o sucesso, e recarrega a lista', async (_nome, resposta, aviso) => {
    f.mockImplementation(resposta)
    render(<ConexoesIa empresas={empresas} />)
    fireEvent.click(screen.getByRole('button', { name: 'Cortar Notebook de Ana Dona' }))
    confirmar()
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith(aviso))
    expect(toast.success).not.toHaveBeenCalled()
    await waitFor(() => expect(reload).toHaveBeenCalledTimes(1))
  })

  it('UC-CONIA-03: quem não tem empresa só é cortado um a um', () => {
    render(<ConexoesIa empresas={[{ id: 0, nome: 'Sem empresa', equipe: false, conexoes: [conexao(9, 'Avulso', 0)] }]} />)
    expect(screen.queryByRole('button', { name: 'Cortar todas de Sem empresa' })).toBeNull()
    expect(screen.getByRole('button', { name: 'Cortar Avulso de Ana Dona' })).toBeTruthy()
  })

  it('UC-CONIA-01: conexão sem validade não mostra data', () => {
    render(<ConexoesIa empresas={[{ id: 98, nome: 'Gráfica Teste', equipe: false, conexoes: [{ ...conexao(1, 'Escritório', 0), vale_ate: null }] }]} />)
    expect(screen.getByText('1 conexão ligada em 1 empresa')).toBeTruthy()
    expect(screen.getByText('Ana Dona. Nunca usado')).toBeTruthy()
  })

  it.each([
    [0, 'agora há pouco'], [1, 'agora há pouco'], [2, 'há 2 minutos'], [59, 'há 59 minutos'], [60, 'há 1 hora'],
    [23 * 60, 'há 23 horas'], [24 * 60, 'há 1 dia'], [48 * 60, 'há 2 dias'], [-5, 'agora há pouco'],
  ])('UC-CONIA-01: último uso há %i min diz "%s"', (minutos, texto) => {
    expect(haQuanto(new Date(Date.now() - minutos * 60_000).toISOString())).toBe(texto)
  })
})
