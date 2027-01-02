/**
 * O PR sem a linha para o cliente ganha aviso, e nada é barrado. O leitor inteiro é provado em
 * scripts/governance/linha-do-cliente.test.mjs; aqui fica a resposta que o workflow recebe.
 */
import { spawnSync } from 'node:child_process';
import { describe, expect, it } from 'vitest';

const ler = (titulo: string, mensagens: string) =>
  spawnSync(process.execPath, ['scripts/governance/linha-do-cliente.mjs'], { input: mensagens, encoding: 'utf8', env: { ...process.env, TITULO: titulo } });

describe('UC-DEV-181 · o PR que não diz o que o cliente vai ler', () => {
  it('UC-DEV-181 · sem a linha, responde 3 e escreve um aviso, não um erro', () => {
    const r = ler('fix(vendas): conserto', 'só o corpo');
    expect(r.status).toBe(3);
    expect(r.stdout).toMatch(/^::warning title=Linha para o cliente::Falta a linha/m);
    expect(r.stdout).not.toContain('::error');
  });

  it.each([
    ['com a linha', 'fix(vendas): conserto', 'Corrigido: o troco aparece no recibo'],
    ['o cliente não percebe', 'fix(vendas): conserto', 'Novidade: o cliente não percebe'],
    ['só por dentro', 'test(vendas): mais um', 'só o corpo'],
  ])('UC-DEV-181 · %s, não avisa', (_nome, titulo, mensagens) => {
    const r = ler(titulo, mensagens);
    expect(r.status).toBe(0);
    expect(r.stdout).not.toContain('::warning');
  });
});
