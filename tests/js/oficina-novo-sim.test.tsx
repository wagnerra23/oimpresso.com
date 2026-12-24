/**
 * OficinaAuto — item que entra depois do sim do cliente avisa na hora e na aba Aprovação.
 *
 * @covers-us UC-OBD-17
 *
 * O servidor derruba a aprovação; sem o aviso, a pessoa só descobriria ao tentar concluir a OS.
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react'

const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn(), info: vi.fn() }))
vi.mock('sonner', () => ({ toast }))

import ApprovalGateCard from '@/Pages/OficinaAuto/ServiceOrders/_components/ApprovalGateCard'
import ServiceOrderItemFormSheet from '@/Pages/OficinaAuto/ServiceOrders/_components/ServiceOrderItemFormSheet'
import { AVISO_NOVO_SIM } from '@/Pages/OficinaAuto/ServiceOrders/_components/avisoNovoSim'

afterEach(() => {
  cleanup()
  vi.clearAllMocks()
  vi.unstubAllGlobals()
})

async function gravarItem(precisa: boolean) {
  const fetchSpy = vi.fn(async () => ({ ok: true, status: 201, json: async () => ({ id: 1, precisa_nova_aprovacao: precisa }) }))
  vi.stubGlobal('fetch', fetchSpy)
  render(<ServiceOrderItemFormSheet serviceOrderId={7} item={null} open onOpenChange={vi.fn()} onSaved={vi.fn()} />)
  fireEvent.change(document.getElementById('item-descricao') as HTMLInputElement, { target: { value: 'Disco de freio' } })
  fireEvent.submit(document.querySelector('form') as HTMLFormElement)
  await waitFor(() => expect(toast.success).toHaveBeenCalledWith('Item adicionado.'))
}

const aprovacao = { state: 'none' as const, total: 0, requested_at: null, decided_at: null, decision: null }
const cartao = (mudou: boolean) =>
  render(<ApprovalGateCard approval={{ ...aprovacao, mudou }} cliente="Ana Exemplo" temVistoria encerrada={false} enviando={false} onEnviar={vi.fn()} />)

describe('Item depois do sim do cliente', () => {
  it('UC-OBD-17 · avisa ao gravar o item que pede outro sim', async () => {
    await gravarItem(true)
    expect(toast.info).toHaveBeenCalledWith(AVISO_NOVO_SIM)
  })

  it('UC-OBD-17 · item que não pede outro sim grava sem aviso', async () => {
    await gravarItem(false)
    expect(toast.info).not.toHaveBeenCalled()
  })

  it('UC-OBD-17 · a aba Aprovação diz que o orçamento mudou e oferece o botão', () => {
    cartao(true)
    expect(screen.getByText(/O orçamento mudou depois da aprovação/)).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Pedir aprovação' })).toBeTruthy()
  })

  it('UC-OBD-17 · orçamento nunca enviado segue com o texto de sempre', () => {
    cartao(false)
    expect(screen.getByText(/O orçamento ainda não foi enviado/)).toBeTruthy()
  })
})
