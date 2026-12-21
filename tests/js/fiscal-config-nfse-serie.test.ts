/**
 * Card NFS-e de Fiscal › Configuração com a série antiga "RPS".
 *
 * @covers-us UC-FCFG-23
 *
 * - O formulário abre com "1" quando a série gravada não é número (o POST só aceita até 5 dígitos).
 * - Quando o salvar volta com erro de validação, o topo do card diz que nada foi salvo e qual campo travou.
 */
import { describe, expect, it } from 'vitest';
import { avisoErroNfse, serieDpsInicial } from '../../resources/js/Pages/Fiscal/_lib/nfse-config';

describe('UC-FCFG-23 · série da DPS antiga não trava o card NFS-e', () => {
  it.each([
    ['RPS', '1'],
    [null, '1'],
    [undefined, '1'],
    ['', '1'],
    ['123456', '1'],
    ['1', '1'],
    ['900', '900'],
    ['12345', '12345'],
  ])('série gravada %s abre como %s', (gravada, esperada) => {
    expect(serieDpsInicial(gravada as string | null | undefined)).toBe(esperada);
  });

  it('sem erro, não há aviso', () => {
    expect(avisoErroNfse({})).toBeNull();
    expect(avisoErroNfse({ serie_default: undefined })).toBeNull();
  });

  it('erro de validação vira aviso com o nome do campo', () => {
    expect(avisoErroNfse({ serie_default: 'A série da DPS é numérica (até 5 dígitos).' }))
      .toBe('Nada foi salvo. Corrija o campo: Série da DPS.');
    expect(avisoErroNfse({ serie_default: 'x', aliquota_simples_nacional: 'y' }))
      .toBe('Nada foi salvo. Corrija os campos: Série da DPS, Alíquota efetiva do Simples (%).');
  });
});
