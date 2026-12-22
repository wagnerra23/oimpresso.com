// Limites do preço do Novo produto (UC-PCAD-09 `[V0]`), provados por dois caminhos.
//
// Caminho 1, a tela: `precos.ts` faz a conta e monta os cinco campos que vão ao servidor.
// Caminho 2, a conta à mão: o número esperado de cada caso está escrito ao lado, calculado sem o
// código. O servidor lê esses mesmos textos no `CadastroProdutoContratoTest` (UC-PCAD-04), que
// fecha o terceiro lado (o que é gravado). REGRA MESTRE de valor (proibicoes.md): este arquivo só
// mede, não muda conta nenhuma.
import { describe, it, expect } from 'vitest'
import { parseDecimalPtBR } from '@/Lib/numberPtBR'
import {
  camposDePreco,
  margemDe,
  mudarCompra,
  mudarVenda,
  precoInicial,
} from '@/Pages/Produto/_components/formulario/precos'

describe('UC-PCAD-09 · limites do preço (tela × conta à mão)', () => {
  it('compra 0: o lucro fica 0 e nada vira NaN ou Infinity (QA-21)', () => {
    // À mão: sem compra não existe % sobre a compra. Venda 50 continua 50.
    expect(margemDe(0, 50)).toBe(0)
    const p = mudarVenda(mudarCompra(precoInicial(25), 0), 50)
    const campos = camposDePreco(p, 18)
    expect(campos).toEqual({
      single_dpp: '0',
      single_dpp_inc_tax: '0',
      profit_percent: '0',
      single_dsp: '50',
      single_dsp_inc_tax: '59', // 50 + 18% = 59,00
    })
    for (const v of Object.values(campos)) expect(v).not.toMatch(/NaN|Infinity/)
  })

  it('valor alto: 999.999.999,99 + 25% grava 1.249.999.999,99 (QA-23)', () => {
    // À mão: 999.999.999,99 × 1,25 = 1.249.999.999,9875 → 2 casas = 1.249.999.999,99.
    const campos = camposDePreco(mudarCompra(precoInicial(25), 999999999.99), 0)
    expect(campos.single_dpp).toBe('999999999,99')
    expect(campos.single_dsp).toBe('1249999999,99')
    // Sem ponto de milhar no envio: é o texto que o `num_uf` do servidor não tem como ler errado.
    expect(campos.single_dsp).not.toContain('.')
  })

  it('texto que não é número não vira preço na tela (QA-24)', () => {
    // Dois separadores decimais e letras: a tela recusa (NaN) e o campo volta ao valor anterior.
    expect(parseDecimalPtBR('12,3,4')).toBeNaN()
    expect(parseDecimalPtBR('abc')).toBeNaN()
    // Controle: o que é número continua sendo lido.
    expect(parseDecimalPtBR('1.234,56')).toBe(1234.56)
  })

  it('3ª casa decimal arredonda para 2 (QA-25)', () => {
    // À mão: 10,01 + 50% = 15,015 → meio para cima = 15,02.
    expect(camposDePreco(mudarCompra(precoInicial(50), 10.01), 0).single_dsp).toBe('15,02')
    // À mão: 10,01 + 33,33% = 13,346333 → 13,35.
    expect(camposDePreco(mudarCompra(precoInicial(33.33), 10.01), 0).single_dsp).toBe('13,35')
  })

  // Achado de 2026-12-22, sem regra: 0,67 + 50% = 1,005 exato. A conta à mão (meio para cima) dá
  // 1,01; a tela dá 1,00, igual ao Blade (`Math.round(1.005 * 100)` é 100, porque 1,005 em double
  // é 1,00499…). A diferença é de um centavo e só no meio exato. Qual vale é decisão do [W]; até
  // lá, nenhum dos dois lados vira teste.
  it.todo('meio centavo exato (0,67 + 50% = 1,005): tela e Blade 1,00 × conta à mão 1,01 — regra do [W]')
})
