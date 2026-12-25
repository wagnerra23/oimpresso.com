import { describe, expect, it } from 'vitest'
import { reciboHtml, type TituloDoRecibo } from '@/Pages/Financeiro/Unificado/_lib/recibo'

/**
 * @covers-us US-FIN-020
 * UC-FBT-23: o recibo leva o nome da empresa que recebeu (antes saía "Comunicação Visual" para todas) e a data certa.
 */
const pago: TituloDoRecibo = { id: 7, numero: '101', kind: 'receivable', status: 'recebido', valor: 30, descricao: 'Mensalidade', contraparte: 'Rosa <Exemplo>', categoria: 'Mensalidades', vencimento: '2027-02-10', data_pagamento: '2027-02-09' }

describe('UC-FBT-23 · recibo do Financeiro', () => {
  it('leva a empresa, quem pagou e o dia do pagamento por extenso', () => {
    const h = reciboHtml(pago, 'Associação Demonstração')
    expect(h).toContain('Associação Demonstração')
    expect(h).not.toContain('Comunicação Visual')
    expect(h).toContain('9 de fevereiro de 2027')
    expect(h).toContain('Recebido de')
    expect(h).toContain('Rosa &lt;Exemplo&gt;')
    expect(h).toContain('30,00')
  })

  it('sem data de pagamento não inventa data', () => {
    expect(reciboHtml({ ...pago, data_pagamento: null }, 'X')).toContain('<td>—</td>')
    expect(reciboHtml({ ...pago, status: 'aberto' }, 'X')).toContain('10 de fevereiro de 2027')
  })

  it('mostra multa e juros, com o total, só no que já foi pago', () => {
    const h = reciboHtml({ ...pago, acrescimo_recebido: 1.5 }, 'X')
    expect(h).toContain('Multa e juros')
    expect(h).toContain('31,50')
    expect(reciboHtml({ ...pago, status: 'aberto', acrescimo_recebido: 1.5 }, 'X')).not.toContain('Multa e juros')
  })
})
