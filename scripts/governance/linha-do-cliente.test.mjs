#!/usr/bin/env node
/**
 * linha-do-cliente.test — o aviso do GitHub lê a mensagem como o servidor lê, e só cobra de quem chega ao cliente.
 *
 * Uso: node scripts/governance/linha-do-cliente.test.mjs
 */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { conferir, LETRAS_POR_LINHA, linhasDa, LINHAS_POR_ENVIO } from './linha-do-cliente.mjs';

let n = 0;
const caso = (nome, f) => { f(); n += 1; console.log(`ok ${nome}`); };
const { casos } = JSON.parse(readFileSync(new URL('./linha-do-cliente.exemplos.json', import.meta.url), 'utf8'));
const php = readFileSync(new URL('../../Modules/Jana/Services/TaskRegistry/CorrecaoNoAr.php', import.meta.url), 'utf8');

for (const c of casos) {
  caso(`UC-DEV-181 exemplo: ${c.nome}`, () => assert.deepEqual(linhasDa(c.mensagem), { linhas: c.linhas, declara: c.declara }));
}
caso('UC-DEV-181 os limites são os do servidor', () => {
  assert.match(php, new RegExp(`LINHAS_POR_ENVIO = ${LINHAS_POR_ENVIO};`));
  assert.match(php, new RegExp(`LETRAS_POR_LINHA = ${LETRAS_POR_LINHA};`));
});
caso('UC-DEV-181 cobra de quem muda o sistema e deixa passar o que é só por dentro', () => {
  for (const t of ['fix(vendas): x', 'feat: x', 'perf(a+b): x', 'revert(x): desfaz #1', 'Ajuste sem tipo']) assert.equal(conferir(t, 'corpo').falta, true, t);
  for (const t of ['docs: x', 'test(rotas): x', 'ci(x): y', 'chore: x', 'build(x): y', 'refactor(x)!: y', 'style: z']) assert.equal(conferir(t, 'corpo').falta, false, t);
});
caso('UC-DEV-181 com a linha, com "o cliente não percebe" ou com "na tarefa", não cobra', () => {
  for (const l of ['Novidade: x', 'Corrigido: x', 'Novidade: o cliente não percebe', 'Novidade: na tarefa']) {
    const r = conferir('fix: x', `a\n\n${l}`);
    assert.deepEqual([r.falta, r.avisos], [false, []], l);
  }
});
caso('UC-DEV-181 avisa a linha comprida e o excesso sem dizer que falta', () => {
  const r = conferir('fix: x', `Corrigido: ${'é'.repeat(LETRAS_POR_LINHA + 1)}\n` + Array.from({ length: LINHAS_POR_ENVIO }, (_, i) => `Novidade: item ${i}`).join('\n'));
  assert.equal(r.falta, false);
  assert.equal(r.avisos.length, 2);
  assert.equal(conferir('fix: x', `Corrigido: ${'é'.repeat(LETRAS_POR_LINHA)}`).avisos.length, 0);
});
caso('UC-DEV-181 pela linha de comando: 0 diz, 3 falta, 2 não mediu', () => {
  const roda = (TITULO, input) => spawnSync(process.execPath, [fileURLToPath(new URL('./linha-do-cliente.mjs', import.meta.url))], { input, encoding: 'utf8', env: { ...process.env, TITULO } });
  const certo = roda('fix: x', 'Corrigido: o troco aparece no recibo');
  assert.equal(certo.status, 0);
  assert.match(certo.stdout, /- Corrigido: o troco aparece no recibo/);
  const falta = roda('fix: x', 'só o corpo');
  assert.equal(falta.status, 3);
  assert.match(falta.stdout, /^::warning title=Linha para o cliente::Falta a linha/m);
  assert.equal(roda('fix: x', '').status, 2);
  assert.equal(roda('', 'Corrigido: x').status, 2);
});
console.log(`\n${n} casos ok`);
