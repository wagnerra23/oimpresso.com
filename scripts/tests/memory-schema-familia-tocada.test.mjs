#!/usr/bin/env node
// O atalho do memory-schema-gate (scripts/memory-schemas/familia-tocada.mjs) nunca pode pular um
// arquivo que o validador leria. Prova sobre TODOS os arquivos versionados do repo, comparando com
// o glob do git (o mesmo formato da matriz), família por família.
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { tocada } from '../memory-schemas/familia-tocada.mjs';

let falhas = 0;
const ok = (c, m) => { console.log(`${c ? '  ok      ' : '  FALHOU  '}${m}`); if (!c) falhas++; };
const familias = JSON.parse(readFileSync('scripts/memory-schemas/familias.json', 'utf8')).familias;
const wf = readFileSync('.github/workflows/memory-schema-gate.yml', 'utf8').replace(/\r\n/g, '\n');
const git = (...a) => execFileSync('git', a, { encoding: 'utf8', maxBuffer: 1 << 28 }).split('\0').filter(Boolean);

// `git ls-files :(glob)` não expande {a,b}; expande aqui.
const expande = (g) => { const m = g.match(/^(.*?)\{([^}]+)\}(.*)$/); return m ? m[2].split(',').flatMap((x) => expande(m[1] + x + m[3])) : [g]; };
for (const f of familias) {
  const arquivos = git('ls-files', '-z', '--', ...expande(f.glob).map((g) => `:(glob)${g}`));
  const pulados = arquivos.filter((a) => !tocada(f.glob, [a], familias));
  ok(arquivos.length > 0 && pulados.length === 0, `${f.key}: ${arquivos.length} arquivos do glob, nenhum pulado${pulados.length ? ` [${pulados.slice(0, 3).join(', ')}]` : ''}`);
  ok(!tocada(f.glob, ['app/Http/Kernel.php', 'resources/js/Pages/X.tsx'], familias), `${f.key}: PR só de código pula o install`);
}
ok(tocada('glob/que/nao/existe', [], familias), 'glob desconhecido roda o validador (dúvida nunca pula)');
const globs = [...wf.matchAll(/^            glob: "(.+)"$/gm)].map((m) => m[1]);
ok(globs.length === familias.length && globs.every((g) => familias.some((f) => f.glob === g)), 'todo glob da matriz é conhecido');
ok(wf.indexOf('id: changed') < wf.indexOf('id: familia') && wf.indexOf('id: familia') < wf.indexOf('- name: Install AJV CLI'), 'a pergunta vem depois do diff e antes do install');
console.log(falhas ? `\n${falhas} falha(s)` : '\nOK');
process.exit(falhas ? 1 : 0);
