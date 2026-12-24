// @ts-check
/**
 * indice-de-citacao.test.mjs: o índice responde o mesmo que `corpus.includes(id)`.
 * Roda: node --test scripts/governance/indice-de-citacao.test.mjs
 */
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { indiceDeCitacao } from './lib/indice-de-citacao.mjs';

const CORPUS = `
it('UC-VENDA-01: grava', ...)   // cobre UC-VENDA-010 e uc-minusculo-3
describe("UC-FISC-7b") XUC-COLADO-02Y  UC-QUEBRA-
05 \`UC-CRASE-04\` _UC-SUB_LINHA-9 UC—TRAVESSAO—1  semhifen
`;

test('mesma resposta do includes, presente e ausente, inteiro e pedaço de outro id', () => {
  const citado = indiceDeCitacao(CORPUS);
  const ids = ['UC-VENDA-01', 'UC-VENDA-010', 'UC-VENDA-0', 'UC-VENDA-02', 'uc-minusculo-3', 'UC-MINUSCULO-3',
    'UC-FISC-7b', 'UC-FISC-7', 'UC-COLADO-02', 'UC-QUEBRA-05', 'UC-QUEBRA-', 'UC-CRASE-04', 'UC-SUB_LINHA-9',
    'UC—TRAVESSAO—1', 'semhifen', 'hifen', 'ausente', 'UC-', 'grava\'', '-01'];
  const resposta = ids.map((id) => [id, citado(id)]);
  assert.deepEqual(resposta, ids.map((id) => [id, CORPUS.includes(id)]));
  // controle: há sim e não na lista
  assert.ok(resposta.some(([, r]) => r) && resposta.some(([, r]) => !r));
});

test('corpus vazio não cita nada', () => {
  assert.equal(indiceDeCitacao('')('UC-X-01'), false);
});
