/**
 * Repair/Show — a timeline mostra o histórico que o servidor manda, e o painel de etapas é real.
 *
 * @covers-us UC-RSHW-07 UC-RSHW-08 UC-RSHW-09
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, render, screen } from '@testing-library/react'

vi.mock('@inertiajs/react', () => ({
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => children,
}))
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}))
vi.mock('@/Pages/Sells/_components/FsmActionPanel', () => ({
  default: ({ saleId }: { saleId: number }) => <div data-testid="fsm-panel">painel {saleId}</div>,
}))

import RepairShow from '@/Pages/Repair/Show'

const sell = {
  id: 31,
  invoice_no: 'V0031',
  transaction_date: null,
  repair_due_date: null,
  contact_id: null,
  contact_name: 'Cliente Teste',
  final_total: 0,
  final_total_formatted: null,
  payment_status: null,
  status: { id: null, name: 'Em reparo', color: 'blue' },
  device_model_name: null,
  serial_no: null,
  defects: null,
  warranty_name: null,
  sell_lines: [],
  payments: [],
}
const base = { sell, payment_types: {}, order_taxes: null, warranty_expires_in: null, is_warranty_enabled: false, checklists: [] }

afterEach(() => cleanup())

describe('Repair/Show', () => {
  it('UC-RSHW-07 · a timeline lista as atividades que chegam do servidor', () => {
    render(
      <RepairShow
        {...({
          ...base,
          fsm: { enabled: false, sale_id: 31 },
          activities: [{ id: 1, description: 'Status alterado', causer: 'Ana', created_at: '2026-12-01T10:00:00-03:00' }],
        } as never)}
      />,
    )
    const tl = screen.getByTestId('repair-show-timeline')
    expect(tl.textContent).toContain('Status alterado')
    expect(tl.textContent).toContain('Ana')
    expect(screen.queryByText('Sem atividades')).toBeNull()
  })

  it('UC-RSHW-07 · sem atividades, o vazio continua explicando', () => {
    render(<RepairShow {...({ ...base, fsm: { enabled: false, sale_id: 31 }, activities: [] } as never)} />)
    expect(screen.getByText('Sem atividades')).toBeTruthy()
  })

  it('UC-RSHW-08 · com a flag do painel ligada, o painel de etapas da venda é o real', () => {
    render(<RepairShow {...({ ...base, fsm: { enabled: true, sale_id: 31 }, activities: [] } as never)} />)
    expect(screen.getByTestId('fsm-panel').textContent).toBe('painel 31')
    expect(screen.queryByText(/iteração futura/)).toBeNull()
  })

  it('UC-RSHW-09 · situação e forma de pagamento aparecem em PT-BR, pelo rótulo que o servidor manda', () => {
    const comPagamento = {
      ...base,
      sell: { ...sell, payment_status: 'due', payments: [{ id: 1, method: 'cash', amount: 1, paid_on: '' }] },
      payment_types: { cash: 'Dinheiro' },
    }
    render(<RepairShow {...({ ...comPagamento, fsm: { enabled: false, sale_id: 31 }, activities: [] } as never)} />)
    expect(screen.getByText('Em aberto')).toBeTruthy()
    expect(screen.getByText('Dinheiro')).toBeTruthy()
    expect(screen.queryByText('due')).toBeNull()
    expect(screen.queryByText('cash')).toBeNull()
  })

  it('UC-RSHW-08 · com a flag desligada, não há painel', () => {
    render(<RepairShow {...({ ...base, fsm: { enabled: false, sale_id: 31 }, activities: [] } as never)} />)
    expect(screen.queryByTestId('fsm-panel')).toBeNull()
  })
})
