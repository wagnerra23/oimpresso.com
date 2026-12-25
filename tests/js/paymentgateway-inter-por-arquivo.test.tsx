// Inter por arquivo ([W] 2026-12-24): cadastro da conta e arquivo de envio com o lote.
//
// @covers-us UC-PGSET-17 · UC-PGCNAB-21
// Casos em Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/{Index,CnabRetorno}.casos.md.
import { afterEach, describe, expect, it, vi } from 'vitest'
import { cleanup, fireEvent, render, screen } from '@testing-library/react'
import axe from 'axe-core'

const { post } = vi.hoisted(() => ({ post: vi.fn() }))
vi.mock('@inertiajs/react', () => ({ router: { post } }))

import SheetNovoGateway from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/SheetNovoGateway'
import ArquivoDeEnvioInter, { type RemessaInter } from '../../Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/_components/ArquivoDeEnvioInter'

afterEach(() => { cleanup(); vi.clearAllMocks() })

const campo = (rotulo: string) => screen.getByText(rotulo).closest('label')!.querySelector('input')!
const preencher = (rotulo: string, value: string) => fireEvent.change(campo(rotulo), { target: { value } })

describe('UC-PGSET-17 · conta do Inter por arquivo', () => {
  it('UC-PGSET-17 · pede só a conta e a empresa, sem certificado, e cria em produção', () => {
    render(<SheetNovoGateway accounts={[]} onClose={() => {}} />)
    fireEvent.click(screen.getByText('Inter por arquivo'))
    fireEvent.click(screen.getByText('Avançar'))
    expect(screen.queryByText(/Certificado/)).toBeNull()
    expect(screen.queryByText('Client ID')).toBeNull()

    preencher('Número da conta', '123.456-7')
    preencher('Dígito da conta', '89')
    preencher('Nome da empresa', 'Empresa Ficticia')
    preencher('CNPJ', '00.000.000/0001-91') // pii-allowlist — fixture
    fireEvent.click(screen.getByText('Avançar'))
    fireEvent.click(screen.getByText('Criar gateway'))

    const [, fd] = post.mock.calls[0] as [string, FormData]
    expect(fd.get('gateway_key')).toBe('inter_cnab')
    expect(fd.get('ambiente')).toBe('production') // o banco não tem sandbox por arquivo
    expect(fd.get('config_json[conta]')).toBe('1234567')
    expect(fd.get('config_json[conta_dv]')).toBe('8')
    expect(fd.get('config_json[cedente_documento]')).toBe('00000000000191') // pii-allowlist — fixture
  })
})

const remessa = (extra: Partial<RemessaInter> = {}): RemessaInter => ({
  boletos: 2, baixas: 1, total_centavos: 76245, vencidos: 0,
  arquivos: ['0000004', '0000003', '0000002', '0000001'].map((n) => ({ nome: `CI400_001_${n}.REM`, gerado_em: '2031-03-01T13:00:00Z' })),
  ...extra,
})
const montar = (r: RemessaInter) => render(<main><ArquivoDeEnvioInter credentialId={7} remessa={r} /></main>)
const botao = () => screen.getByRole('button', { name: 'Gerar arquivo' }) as HTMLButtonElement

describe('UC-PGCNAB-21 · arquivo de envio do Inter', () => {
  it('UC-PGCNAB-21 · diz o que espera ir ao banco e baixa os arquivos gerados, sem violação axe', async () => {
    montar(remessa())
    expect((document.body.textContent ?? '').replace(/\u00a0/g, ' ')).toContain('2 boleto(s), R$ 762,45 e 1 cancelamento(s)')
    expect(screen.getAllByRole('link')).toHaveLength(3)
    expect(screen.getByRole('link', { name: 'Baixar CI400_001_0000004.REM' }).getAttribute('href'))
      .toBe('/settings/payment-gateways/7/remessa/CI400_001_0000004.REM')
    fireEvent.click(screen.getByText('Ver os anteriores'))
    expect(screen.getAllByRole('link')).toHaveLength(4)
    const r = await axe.run(document.body, { resultTypes: ['violations'], rules: { 'color-contrast': { enabled: false } } })
    expect(r.violations.map((v) => v.id)).toEqual([])
  })

  it('UC-PGCNAB-21 · gerar pede ao servidor uma vez; sem nada a enviar o botão fica desligado', () => {
    montar(remessa())
    fireEvent.click(botao())
    expect(post).toHaveBeenCalledTimes(1)
    expect(post.mock.calls[0][0]).toBe('/settings/payment-gateways/7/remessa')
    cleanup()
    montar(remessa({ boletos: 0, baixas: 0, total_centavos: 0, arquivos: [] }))
    expect(botao().disabled).toBe(true)
  })
})
