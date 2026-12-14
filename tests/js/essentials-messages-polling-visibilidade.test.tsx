/**
 * Essentials/Messages/Index — custo do polling (onda F-backend, 2026-12-14).
 *
 * UC-EMSG-04: com a aba oculta o mural não consulta o servidor e não mantém relógio armado;
 * ao voltar a aba, busca na hora e volta a consultar no intervalo vindo do backend.
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, cleanup, render } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  router: { delete: vi.fn(), get: vi.fn(), post: vi.fn(), reload: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({
    data: inicial,
    setData: vi.fn(),
    errors: {},
    processing: false,
    clearErrors: vi.fn(),
    post: vi.fn(),
    delete: vi.fn(),
    reset: vi.fn(),
  }),
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))

import MessagesIndex from '@/Pages/Essentials/Messages/Index'

let visibilidade: DocumentVisibilityState = 'visible'
const fetchMock = vi.fn(async () => new Response(JSON.stringify({ messages: [] }), { status: 200 }))

beforeEach(() => {
  vi.useFakeTimers()
  visibilidade = 'visible'
  Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => visibilidade })
  fetchMock.mockClear()
  vi.stubGlobal('fetch', fetchMock)
})

afterEach(() => {
  cleanup()
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

const props = {
  messages: [],
  locations: [],
  can: { view: true, create: true },
  refreshInterval: 10,
  me: 1,
}

const chamadasPolling = () =>
  fetchMock.mock.calls.filter(([url]) => String(url).startsWith('/essentials/get-new-messages')).length

describe('UC-EMSG-04: polling para com a aba oculta', () => {
  it('UC-EMSG-04: aba visível consulta no intervalo do backend', async () => {
    render(<MessagesIndex {...props} />)
    await act(async () => { vi.advanceTimersByTime(30_000) })
    expect(chamadasPolling()).toBe(3)
  })

  it('UC-EMSG-04: aba oculta não consulta nada, e ao voltar busca na hora e rearma', async () => {
    visibilidade = 'hidden'
    render(<MessagesIndex {...props} />)
    await act(async () => { vi.advanceTimersByTime(60_000) })
    expect(chamadasPolling()).toBe(0)
    expect(vi.getTimerCount()).toBe(0)

    visibilidade = 'visible'
    await act(async () => { document.dispatchEvent(new Event('visibilitychange')) })
    expect(chamadasPolling()).toBe(1)

    await act(async () => { vi.advanceTimersByTime(10_000) })
    expect(chamadasPolling()).toBe(2)
  })

  it('UC-EMSG-04: esconder a aba no meio desarma o relógio', async () => {
    render(<MessagesIndex {...props} />)
    await act(async () => { vi.advanceTimersByTime(10_000) })
    expect(chamadasPolling()).toBe(1)

    visibilidade = 'hidden'
    await act(async () => { document.dispatchEvent(new Event('visibilitychange')) })
    await act(async () => { vi.advanceTimersByTime(60_000) })
    expect(chamadasPolling()).toBe(1)
  })
})
