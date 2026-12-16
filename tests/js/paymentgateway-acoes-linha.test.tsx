// @covers-us UC-PGSET-13
// Gateways de pagamento · ações da linha e "Testar todos".
//
// Antes (scorecard 2026-07-05, gap Affordance): o botão de testar a conexão e o "Mais ações" de
// cada linha não tinham onClick, e o "Testar todos" disparava o teste sem mostrar resultado.
// Agora: o teste da linha chama a rota daquele gateway, os dois testes dizem o resultado num aviso,
// e o "Mais ações" abre um menu que leva às abas do drawer e ao ativar/desativar.

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

const { reload, toast } = vi.hoisted(() => ({
  reload: vi.fn(),
  toast: { success: vi.fn(), error: vi.fn(), info: vi.fn() },
}))

vi.mock('@inertiajs/react', () => ({
  router: { reload: (...a: unknown[]) => reload(...a), visit: vi.fn(), post: vi.fn() },
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}))
vi.mock('sonner', () => ({ toast }))
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }))
vi.mock('../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/DrawerGateway', () => ({
  default: ({ gateway, initialTab }: { gateway: { nome: string }; initialTab?: string }) => (
    <div role="dialog" aria-label={`drawer ${gateway.nome}`} data-tab={initialTab} />
  ),
}))

import Index from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index'

const gw = (id: number, nome: string, ativo = true) => ({
  id, driver: 'inter', nome, ambiente: 'production' as const, ativo, account_id: null,
  last_check: null, health: 'ok' as const, latencia: null, created_at: null, warn: null,
})

const props = {
  gateways: [gw(7, 'Inter matriz'), gw(9, 'Inter filial', false)],
  accounts: [],
  kpis: { ativos: 1, total: 2, fail: 0, cobs_hoje: 0 },
  today: '2026-12-16',
  nfeCertificadoAtivo: null,
}

const fetchMock = vi.fn()

beforeEach(() => {
  vi.stubGlobal('fetch', fetchMock)
})
afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
  fetchMock.mockReset(); reload.mockReset()
  toast.success.mockReset(); toast.error.mockReset(); toast.info.mockReset()
})

const resposta = (body: unknown, ok = true) => Promise.resolve({ ok, status: ok ? 200 : 500, json: () => Promise.resolve(body) })

const abrirMenu = (nome: string) => {
  const gatilho = screen.getByRole('button', { name: `Mais ações do ${nome}` })
  fireEvent.keyDown(gatilho, { key: 'Enter' })
}

describe('Gateways · ações da linha', () => {
  it('o teste da linha chama a rota daquele gateway e avisa que a conexão está OK', async () => {
    fetchMock.mockReturnValueOnce(resposta({ credential_id: 7, status: 'ok', latency_ms: 120, message: null }))
    render(<Index {...props} />)

    fireEvent.click(screen.getByRole('button', { name: 'Testar a conexão do Inter matriz' }))

    await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Inter matriz: conexão OK'))
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/settings/payment-gateways/7/health-check')
    expect(fetchMock.mock.calls[0]?.[1]).toMatchObject({ method: 'POST' })
    expect(reload).toHaveBeenCalledWith({ only: ['gateways', 'kpis'] })
  })

  it('quando o banco não responde, o aviso é de erro e traz a mensagem do banco', async () => {
    fetchMock.mockReturnValueOnce(resposta({ credential_id: 7, status: 'down', latency_ms: null, message: 'timeout após 10s' }))
    render(<Index {...props} />)

    fireEvent.click(screen.getByRole('button', { name: 'Testar a conexão do Inter matriz' }))

    await waitFor(() => expect(toast.error).toHaveBeenCalled())
    expect(toast.error.mock.calls[0]?.[0]).toBe('Inter matriz: banco não respondeu')
    expect(toast.error.mock.calls[0]?.[1]).toEqual({ description: 'Inter matriz: timeout após 10s' })
    expect(toast.success).not.toHaveBeenCalled()
  })

  it('"Testar todos" mostra que está testando, trava os botões e resume o resultado', async () => {
    let solta: (v: unknown) => void = () => {}
    fetchMock.mockReturnValueOnce(new Promise(r => { solta = r }))
    render(<Index {...props} />)

    fireEvent.click(screen.getByRole('button', { name: 'Testar todos' }))
    expect(screen.getByRole('button', { name: 'Testando…' })).toHaveProperty('disabled', true)
    expect(screen.getByRole('button', { name: 'Testar a conexão do Inter matriz' })).toHaveProperty('disabled', true)
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/settings/payment-gateways/health-check')

    await act(async () => {
      solta({ ok: true, status: 200, json: () => Promise.resolve({ results: [
        { credential_id: 7, status: 'ok', latency_ms: 90, message: null },
        { credential_id: 9, status: 'degraded', latency_ms: 4000, message: null },
      ] }) })
    })

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Inter filial: conexão lenta ou instável', expect.anything()))
    expect(screen.getByRole('button', { name: 'Testar todos' })).toHaveProperty('disabled', false)
  })

  it('falha de rede vira aviso de erro, não silêncio', async () => {
    fetchMock.mockReturnValueOnce(Promise.reject(new Error('offline')))
    render(<Index {...props} />)

    fireEvent.click(screen.getByRole('button', { name: 'Testar todos' }))

    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Não foi possível testar agora.', expect.anything()))
    expect(reload).not.toHaveBeenCalled()
  })

  it('"Mais ações" abre o menu e "Saúde da conexão" abre o drawer na aba Health', async () => {
    render(<Index {...props} />)

    abrirMenu('Inter matriz')
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Saúde da conexão' }))

    const drawer = await screen.findByRole('dialog', { name: 'drawer Inter matriz' })
    expect(drawer.getAttribute('data-tab')).toBe('health')
  })

  it('o menu oferece desativar o gateway ativo e ativar o inativo', async () => {
    render(<Index {...props} />)

    abrirMenu('Inter matriz')
    expect(await screen.findByRole('menuitem', { name: 'Desativar gateway' })).toBeTruthy()
    fireEvent.keyDown(document.activeElement ?? document.body, { key: 'Escape' })

    await waitFor(() => expect(screen.queryByRole('menuitem', { name: 'Desativar gateway' })).toBeNull())
    abrirMenu('Inter filial')
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Ativar gateway' }))
    expect(await screen.findByRole('dialog', { name: 'Confirmar ativação' })).toBeTruthy()
  })

  it('"Desativar gateway" pede confirmação antes de desativar (Trust L3)', async () => {
    render(<Index {...props} />)

    abrirMenu('Inter matriz')
    fireEvent.click(await screen.findByRole('menuitem', { name: 'Desativar gateway' }))

    expect(await screen.findByRole('dialog', { name: 'Confirmar desativação' })).toBeTruthy()
    expect(fetchMock).not.toHaveBeenCalled()
  })
})
