/**
 * @covers-us US-COPI-155
 * Conectar meu Claude: UC-CLAUDE-01, 03 e 05 em Pages/Jana/ConectarClaude.casos.md.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react'

const reload = vi.hoisted(() => vi.fn())
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  router: { reload },
}))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }))

import ConectarClaude from '@/Pages/Jana/ConectarClaude'

const usada = { id: 7, nome: 'Escritório', usado_em: new Date(Date.now() - 2 * 3_600_000).toISOString(), vale_ate: '2027-06-20' }
const nova = { id: 8, nome: 'Notebook', usado_em: null, vale_ate: null }
const f = vi.fn()

beforeEach(() => {
  reload.mockClear()
  f.mockReset()
  vi.stubGlobal('fetch', f)
  URL.createObjectURL = vi.fn(() => 'blob:x')
  URL.revokeObjectURL = vi.fn()
})
afterEach(() => { cleanup(); vi.unstubAllGlobals(); vi.restoreAllMocks() })

describe('Conectar meu Claude', () => {
  it('UC-CLAUDE-01: sem nome pede um e não chama o servidor', () => {
    render(<ConectarClaude conexoes={[]} maximo={5} />)
    expect(screen.getByText('Nenhum computador conectado')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Conectar computador' }))
    fireEvent.click(screen.getByRole('button', { name: 'Baixar conexão' }))
    expect(screen.getByRole('alert').textContent).toBe('Dê um nome para reconhecer depois.')
    expect(f).not.toHaveBeenCalled()
  })

  it('UC-CLAUDE-01: com nome baixa o arquivo com o nome que o servidor deu e atualiza a lista', async () => {
    let arquivo = ''
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) { arquivo = this.download })
    f.mockResolvedValue(new Response('zip', { headers: { 'Content-Disposition': 'attachment; filename="oimpresso-balcao.dxt"' } }))
    render(<ConectarClaude conexoes={[]} maximo={5} />)
    fireEvent.click(screen.getByRole('button', { name: 'Conectar computador' }))
    fireEvent.change(screen.getByLabelText('Nome deste computador'), { target: { value: ' Balcão ' } })
    fireEvent.click(screen.getByRole('button', { name: 'Baixar conexão' }))
    expect(await screen.findByText(/Arquivo baixado\./)).toBeTruthy()
    expect(f.mock.calls[0][0]).toBe('/ia/conectar-claude')
    expect(JSON.parse(f.mock.calls[0][1].body)).toEqual({ nome: 'Balcão' })
    expect(arquivo).toBe('oimpresso-balcao.dxt')
    expect(reload).toHaveBeenCalledWith({ only: ['conexoes'] })
  })

  it('UC-CLAUDE-05: a recusa do servidor aparece ao lado do campo e nada é baixado', async () => {
    f.mockResolvedValue(new Response(JSON.stringify({ message: 'Desligue uma conexão antes de criar outra.' }), { status: 422 }))
    render(<ConectarClaude conexoes={[]} maximo={5} />)
    fireEvent.click(screen.getByRole('button', { name: 'Conectar computador' }))
    fireEvent.change(screen.getByLabelText('Nome deste computador'), { target: { value: 'Sexto' } })
    fireEvent.click(screen.getByRole('button', { name: 'Baixar conexão' }))
    expect((await screen.findByRole('alert')).textContent).toBe('Desligue uma conexão antes de criar outra.')
    expect(URL.createObjectURL).not.toHaveBeenCalled()
  })

  it('UC-CLAUDE-03: desligar pede confirmação e só então chama o servidor, naquela conexão', async () => {
    f.mockResolvedValue(new Response('{"ok":true}'))
    render(<ConectarClaude conexoes={[usada, nova]} maximo={5} />)
    expect(screen.getByText('Usado há 2 horas, vale até 20/06/2027')).toBeTruthy()
    expect(screen.getByText('Aguardando a primeira pergunta')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Desligar Escritório' }))
    expect(f).not.toHaveBeenCalled()
    fireEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Desligar' }))
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1))
    expect(f.mock.calls[0][0]).toBe('/ia/conectar-claude/7')
    expect(f.mock.calls[0][1].method).toBe('DELETE')
  })
})
