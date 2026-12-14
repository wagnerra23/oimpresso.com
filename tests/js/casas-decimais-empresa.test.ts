/**
 * UC-V425 — casas decimais por empresa na Venda V3 (Sells/CreateV3.casos.md).
 *
 * Quantidade segue `quantity_precision` (0 a 4) e o preço unitário `unit_price_precision`
 * (2 a 10). O banco guarda até 4 e 10 casas (UC-V424); totais são dinheiro e seguem com 2.
 *
 * Prova por dois caminhos: este vitest (formatação e envio) e o Pest
 * `CasasDecimaisPorEmpresaTest.php` (ajuste salvo, config da venda e casas da nota).
 */

import { describe, expect, it } from 'vitest';

import { CASAS_PADRAO, fmtQtd, fmtUnit, parseBR } from '@/Pages/Sells/_components/v3/numeros';
import { unitarioParaEnvio } from '@/Pages/Sells/_components/v3/gravacao-dominio';

describe('UC-V425 quantidade nas casas da empresa', () => {
  it('sem ajuste (2 casas) é igual ao de antes, inclusive o valor pequeno que viraria zero', () => {
    expect(fmtQtd(12.5)).toBe('12,50');
    expect(fmtQtd(0.05)).toBe('0,05');
    expect(fmtQtd(0.002)).toBe('0,0020');
    expect(fmtQtd(12.5, CASAS_PADRAO.quantidade)).toBe('12,50');
  });

  it('com 3 casas o m² não perde a terceira', () => {
    expect(fmtQtd(1.234, 3)).toBe('1,234');
    expect(parseBR(fmtQtd(1.2345, 3))).toBe(1.235);
  });

  it('com 0 casas mostra inteiro e só expande o que arredondaria para zero', () => {
    expect(fmtQtd(3, 0)).toBe('3');
    expect(fmtQtd(0.4, 0)).toBe('0,4000');
  });

  it('nunca passa de 4, o máximo do qCom da NF-e', () => {
    expect(fmtQtd(1.123456, 9)).toBe('1,1235');
  });
});

describe('UC-V425 preço unitário nas casas da empresa', () => {
  it('com 2 casas é igual ao fmtBR de antes', () => {
    expect(fmtUnit(68.9)).toBe('68,90');
    expect(fmtUnit(1234.567)).toBe('1.234,57');
  });

  it('com 10 casas guarda o unitário da nota de importação sem zeros sobrando', () => {
    expect(fmtUnit(12.3456789012, 10)).toBe('12,3456789012');
    expect(fmtUnit(5, 10)).toBe('5,00');
    expect(fmtUnit(5.1, 10)).toBe('5,10');
  });

  it('o texto mostrado volta ao mesmo número (o que a tela mostra é o que grava)', () => {
    expect(parseBR(fmtUnit(12.3456789012, 10))).toBe(12.3456789012);
    expect(parseBR(fmtUnit(1234.5678, 4))).toBe(1234.5678);
  });

  it('fora da faixa vai para a borda (2 a 10)', () => {
    expect(fmtUnit(1.23456789012345, 15)).toBe('1,2345678901');
    expect(fmtUnit(1.239, 0)).toBe('1,24');
  });
});

describe('UC-V424/V425 unitário no envio da edição', () => {
  it('não corta em 4 casas como o numeroParaEnvio', () => {
    expect(unitarioParaEnvio(12.3456789012)).toBe('12,3456789012');
  });

  it('mantém no mínimo 4 casas e vírgula decimal (o num_uf nunca lê milhar)', () => {
    expect(unitarioParaEnvio(5)).toBe('5,0000');
    expect(unitarioParaEnvio(1234.5)).toBe('1234,5000');
    expect(unitarioParaEnvio(Number.NaN)).toBe('0,0000');
  });
});
