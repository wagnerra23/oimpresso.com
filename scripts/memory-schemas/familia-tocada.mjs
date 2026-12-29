#!/usr/bin/env node
// familia-tocada.mjs: algum arquivo da lista é da família deste glob? Decide se o job da matriz do
// memory-schema-gate precisa instalar o validador.
//
// Uso: node scripts/memory-schemas/familia-tocada.mjs --glob "<glob>" --lista changed-files.txt
// Imprime `tocada=true|false` (formato do GITHUB_OUTPUT).
//
// POR QUE EXISTE (medido 2026-12-22): os 9 jobs da matriz gastavam 42 a 60 s em `npm install` em
// todo push, e em 60 PRs só 35 dos 540 pares PR x família tinham arquivo a validar. O install vinha antes
// da pergunta. A regra é a MESMA do validador (o `regex` de familias.json), sem dependência de npm.
// Dúvida responde true: glob desconhecido roda o validador, como antes.

import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const FAMILIAS = join(dirname(fileURLToPath(import.meta.url)), 'familias.json');

export function tocada(glob, arquivos, familias) {
  const f = familias.find((x) => x.glob === glob);
  if (!f) return true;
  const rx = new RegExp(f.regex);
  return arquivos.some((a) => rx.test(a));
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const arg = (k) => { const i = process.argv.indexOf(k); return i >= 0 ? process.argv[i + 1] : undefined; };
  const glob = arg('--glob'); const lista = arg('--lista');
  if (!glob || !lista) { console.error('uso: familia-tocada.mjs --glob <glob> --lista <arquivo>'); process.exit(2); }
  const arquivos = readFileSync(lista, 'utf8').split(/\r?\n/).filter(Boolean);
  console.log(`tocada=${tocada(glob, arquivos, JSON.parse(readFileSync(FAMILIAS, 'utf8')).familias)}`);
}
