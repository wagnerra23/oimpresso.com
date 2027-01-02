#!/usr/bin/env node
// linha-do-cliente.mjs — este PR diz ao cliente o que muda?
//
// O merge leva as mensagens dos commits para o main, e o servidor lê de lá a linha que entra no
// rascunho semanal das Novidades (Modules/Jana/Services/TaskRegistry/CorrecaoNoAr.php). Cada envio
// traz na mensagem de um commit, no começo da linha:
//   Novidade: o que ficou novo            Corrigido: o que foi consertado     (uma por mudança)
//   Novidade: o cliente não percebe       Novidade: na tarefa                 (sem linha aqui)
//   Novidade no #123: ...                 fala de um envio que já entrou sem linha
//
// Uso:  TITULO="fix(x): ..." node scripts/governance/linha-do-cliente.mjs < mensagens-dos-commits
//       git log origin/main..HEAD --format=%B | TITULO="..." node scripts/governance/linha-do-cliente.mjs
//
// Só avisa. Imprime o resumo do que o cliente vai ler. Exit: 0 = o PR diz · 3 = falta a linha ·
// outro = não mediu, que nunca vira "falta" nem "está certo".

import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

export const LINHAS_POR_ENVIO = 20;
export const LETRAS_POR_LINHA = 160;

/** Envio que, pelo próprio tipo no título, não chega a quem usa o sistema. */
const SO_POR_DENTRO = /^(docs|test|ci|chore|build|refactor|style)(\([^)]*\))?!?:/i;
const ROTULO = /^(?:\* )?(Novidade|Corrigido)(?: no #(\d+))?:[ \t]*(\S.*)$/gmu;
const SEM_LINHA = /^((o )?cliente n[ãa]o percebe(?![\p{L}\p{N}_]).*|na tarefa\.?)$/iu;

/** Lê a mensagem como o servidor lê; a diferença é que aqui a linha comprida não é cortada. */
export function linhasDa(mensagem) {
  const inteira = mensagem.replace(/\r?\n[ \t]+(?=\S)/g, ' ');
  const linhas = {};
  let declara = false;
  for (const [, tipo, pr, cru] of inteira.matchAll(ROTULO)) {
    const texto = cru.replace(/\s+/gu, ' ').trim();
    if (!pr) declara = true;
    if (SEM_LINHA.test(texto)) continue;
    const de = (linhas[pr ?? 0] ??= { novo: [], corrigido: [] });
    const onde = de[tipo === 'Novidade' ? 'novo' : 'corrigido'];
    if (!onde.includes(texto)) onde.push(texto);
  }
  return { linhas, declara };
}

/** @returns {{falta: boolean, avisos: string[], resumo: string}} */
export function conferir(titulo, mensagens) {
  const { linhas, declara } = linhasDa(mensagens);
  const avisos = [];
  const resumo = [];
  for (const [pr, { novo, corrigido }] of Object.entries(linhas)) {
    const todas = [...novo, ...corrigido];
    if (todas.length > LINHAS_POR_ENVIO) avisos.push(`São ${todas.length} linhas para o cliente; só as ${LINHAS_POR_ENVIO} primeiras entram nas Novidades. Junte as parecidas.`);
    const longas = todas.filter((l) => [...l].length > LETRAS_POR_LINHA).length;
    if (longas) avisos.push(`${longas} linha(s) passam de ${LETRAS_POR_LINHA} letras e serão cortadas nas Novidades.`);
    resumo.push(pr === '0' ? 'O cliente vai ler nas Novidades:' : `Sobre o #${pr}, o cliente vai ler nas Novidades:`);
    resumo.push(...novo.map((l) => `- Novo: ${l}`), ...corrigido.map((l) => `- Corrigido: ${l}`));
  }
  const falta = !declara && !SO_POR_DENTRO.test(titulo.trim());
  if (falta) avisos.push('Falta a linha para o cliente. Ponha na mensagem de um commit "Novidade: ..." ou "Corrigido: ..."; se ele não percebe a mudança, "Novidade: o cliente não percebe".');
  if (!resumo.length && !falta) resumo.push('Nada deste envio vai para as Novidades por aqui.');
  return { falta, avisos, resumo: resumo.join('\n') };
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
  const mensagens = readFileSync(0, 'utf8');
  if (!process.env.TITULO || !mensagens.trim()) {
    console.error('NÃO MEDI: faltou o título do PR ou a mensagem dos commits.');
    process.exit(2);
  }
  const r = conferir(process.env.TITULO, mensagens);
  for (const a of r.avisos) console.log(`::warning title=Linha para o cliente::${a}`);
  if (r.resumo) console.log(r.resumo);
  process.exit(r.falta ? 3 : 0);
}
