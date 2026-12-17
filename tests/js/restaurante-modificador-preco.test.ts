/**
 * Modificadores — o preço que a gaveta mostra na edição volta ao servidor com o MESMO valor (regra mestre de valor).
 *
 * @covers-us UC-MODIF-06
 *
 * A gaveta recebe o preço do banco ("2.5000") e o mostra em pt-BR. Ao salvar sem mexer, reenvia esse texto, que o
 * servidor lê com Util::num_uf. Este teste trava a 1ª metade da ida e volta: a conversão não arredonda e sempre usa
 * VÍRGULA como decimal — com vírgula o num_uf lê decimal sem ambiguidade ("12,345" = 12,345; já "12.345" seria
 * doze mil). A 2ª metade (texto → valor gravado) está no ModificadoresContratoTest (UC-MODIF-05/06).
 */
import { describe, expect, it } from 'vitest'
import { precoParaTela } from '../../Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/_components/precoModificador'

describe('precoParaTela — preço do banco para o campo da gaveta', () => {
  it.each([
    ['2.5000', '2,5'],
    ['2.5500', '2,55'],
    ['12.3450', '12,345'],
    ['1234.5600', '1234,56'],
    ['25000.0000', '25000'],
    ['0.0000', '0'],
    ['0.1000', '0,1'],
  ])('%s vira %s', (banco, tela) => {
    expect(precoParaTela(banco)).toBe(tela)
  })

  it('nunca produz ponto (o ponto seria lido como milhar pelo num_uf quando seguido de 3 dígitos)', () => {
    for (const banco of ['12.3450', '1.0010', '999.9990']) expect(precoParaTela(banco)).not.toContain('.')
  })
})
