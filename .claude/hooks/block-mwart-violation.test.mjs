#!/usr/bin/env node
// Teste do PORTE cross-plataforma block-mwart-violation.mjs (ex-.ps1). Cada caso deriva
// do CONTRATO canônico (ADR 0104 §F1/Enforcement + proibicoes.md §MWART: Page Inertia sem
// RUNBOOK-<tela-kebab>.md = caminho alternativo PROIBIDO), NÃO do output do .ps1 legado.
// Fixtures herméticas em tmpdir — roda em Linux/CI (o .ps1 nunca teve teste).
// Complementa scripts/governance/settings-automem-mwart-registration.test.mjs (REGISTRO).
//
// Rodar: node .claude/hooks/block-mwart-violation.test.mjs   (exit 0 = passa)

import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';
import { mkdtempSync, mkdirSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { decide, parsePagePath, toKebab, runbookStatus, charterRunbookExists, raizDoArquivo } from './block-mwart-violation.mjs';

const HOOK = join(dirname(fileURLToPath(import.meta.url)), 'block-mwart-violation.mjs');
let fails = 0;
const check = (name, cond) => { console.log((cond ? '[OK]   ' : '[FAIL] ') + name); if (!cond) fails++; };

// ── fixture: repo-root fake com F1 feita pra Sells/Index e NfeBrasil/NfceStatus ──
const root = mkdtempSync(join(tmpdir(), 'mwart-fixture-'));
mkdirSync(join(root, 'memory', 'requisitos', 'Sells'), { recursive: true });
writeFileSync(join(root, 'memory', 'requisitos', 'Sells', 'RUNBOOK-index.md'), '# F1 ok');
mkdirSync(join(root, 'memory', 'requisitos', 'nfebrasil'), { recursive: true }); // pasta lowercase de propósito
writeFileSync(join(root, 'memory', 'requisitos', 'nfebrasil', 'RUNBOOK-NFCE-STATUS.md'), '# F1 ok'); // case diverso de propósito

// ── fixture ANINHADA #1: RUNBOOK por ROTA/SUBDIR, sem charter (mecanismo puro) ────
// governance/ModuleGrades/Index.tsx → RUNBOOK-module-grades.md (kebab do subdir, NÃO 'index').
// Pasta 'Governance' (capital) vs modulo parseado 'governance' (lower) → prova case-insensitive.
mkdirSync(join(root, 'memory', 'requisitos', 'Governance'), { recursive: true });
writeFileSync(join(root, 'memory', 'requisitos', 'Governance', 'RUNBOOK-module-grades.md'), '# F1 ok');

// ── fixture ANINHADA #2: RUNBOOK de nome NÃO-convencional, resgatado pelo charter ─
// Kb/Artigos/Index.tsx: nem kebab(tela)='index' nem kebab(subdir)='artigos' batem;
// só o charter (runbook: ...RUNBOOK-base-de-conhecimento.md) resgata — e o arquivo EXISTE.
mkdirSync(join(root, 'memory', 'requisitos', 'Kb'), { recursive: true });
writeFileSync(join(root, 'memory', 'requisitos', 'Kb', 'RUNBOOK-base-de-conhecimento.md'), '# F1 ok');
mkdirSync(join(root, 'resources', 'js', 'Pages', 'Kb', 'Artigos'), { recursive: true });
writeFileSync(join(root, 'resources', 'js', 'Pages', 'Kb', 'Artigos', 'Index.charter.md'),
  '---\npage: /kb/artigos\nrunbook: memory/requisitos/Kb/RUNBOOK-base-de-conhecimento.md\n---\n# Charter');

// ── fixture ANINHADA #3 (CASO-ATAQUE): charter aponta runbook FANTASMA (não existe) ─
// Kb/Fantasma/Index.tsx: charter declara runbook: ...RUNBOOK-nao-existe.md que NÃO existe.
// Nenhum RUNBOOK convencional bate → o charter fantasma NÃO pode furar o gate → BLOQUEIA.
mkdirSync(join(root, 'resources', 'js', 'Pages', 'Kb', 'Fantasma'), { recursive: true });
writeFileSync(join(root, 'resources', 'js', 'Pages', 'Kb', 'Fantasma', 'Index.charter.md'),
  '---\npage: /kb/fantasma\nrunbook: memory/requisitos/Kb/RUNBOOK-nao-existe.md\n---\n# Charter mentiroso');

// ── fixture ANINHADA #4: chave CANÔNICA do schema (`related_runbook:`) ───────────
// charter.schema.json define `related_runbook` (não a curta `runbook`); medido 2026-07-27:
// 7 charters usam a do schema e 5 a curta. Ler só a curta cegava o resgate justamente pros
// charters que seguem o canon (caso real: Produto/BulkEdit). O arquivo EXISTE → resgata.
mkdirSync(join(root, 'resources', 'js', 'Pages', 'Kb', 'Canonico'), { recursive: true });
writeFileSync(join(root, 'resources', 'js', 'Pages', 'Kb', 'Canonico', 'Index.charter.md'),
  '---\npage: /kb/canonico\nrelated_runbook: memory/requisitos/Kb/RUNBOOK-base-de-conhecimento.md\n---\n# Charter');

// ── fixture ANINHADA #5 (CASO-ATAQUE da chave nova): `related_runbook:` FANTASMA ──
// Ampliar a leitura NÃO pode afrouxar o gate: a validação de existência vale igual.
mkdirSync(join(root, 'resources', 'js', 'Pages', 'Kb', 'CanonicoFantasma'), { recursive: true });
writeFileSync(join(root, 'resources', 'js', 'Pages', 'Kb', 'CanonicoFantasma', 'Index.charter.md'),
  '---\npage: /kb/canonico-fantasma\nrelated_runbook: memory/requisitos/Kb/RUNBOOK-nao-existe.md\n---\n# Charter mentiroso');

// ── fixture #6: convenção com PREFIXO DO MÓDULO (RUNBOOK-<mod>-<primario>.md) ────
// Convenção REAL do repo (RUNBOOK-compras-index.md, RUNBOOK-repair-index.md, os 7
// RUNBOOK-produto-*.md). Antes de 2026-08-11 o gate exigia `RUNBOOK-index.md` exato e
// bloqueava `Compras/Index` — que TEM runbook. Achado pelo confronto do hook-replay
// contra a porta viva `screen-coverage-map` (tela editada 10× no corpus real).
mkdirSync(join(root, 'memory', 'requisitos', 'Compras'), { recursive: true });
writeFileSync(join(root, 'memory', 'requisitos', 'Compras', 'RUNBOOK-compras-index.md'), '# F1 ok');
mkdirSync(join(root, 'memory', 'requisitos', 'Repair'), { recursive: true });
writeFileSync(join(root, 'memory', 'requisitos', 'Repair', 'RUNBOOK-repair-index.md'), '# F1 ok');

// ── BLOCK: F1 ausente (ADR 0104 — não há 2º caminho) ────────────────────────────
check('BLOCK: tela sem RUNBOOK (pasta existe)', decide('Edit', 'resources/js/Pages/Sells/Create.tsx', root) !== null);
check('BLOCK: módulo sem pasta de requisitos (F1 nunca rolou)', decide('Write', 'resources/js/Pages/Financeiro/Painel.tsx', root) !== null);
check('BLOCK: subpasta 1 nível sem RUNBOOK', decide('Edit', 'resources/js/Pages/Sells/Detalhe/Resumo.tsx', root) !== null);
check('BLOCK: path Windows backslash', decide('Edit', 'resources\\js\\Pages\\Sells\\Create.tssx'.replace('tssx', 'tsx'), root) !== null);
check('BLOCK: MultiEdit também', decide('MultiEdit', 'resources/js/Pages/Sells/Create.tsx', root) !== null);
// CASO-ATAQUE: charter aponta runbook FANTASMA → NÃO fura o gate (existência é validada)
check('BLOCK: charter aponta runbook inexistente (aninhada) → não fura o gate',
  decide('Edit', 'resources/js/Pages/Kb/Fantasma/Index.tsx', root) !== null);

// ── CONTROLE ANTI-CARIMBO do prefixo-de-módulo (é o assert que segura a régua) ────
// O prefixo vale SÓ pro kebab PRIMÁRIO. Se valesse pra todos os candidatos, TODA
// <Mod>/<Sub>/Index.tsx casaria RUNBOOK-<mod>-index.md e o gate viraria carimbo:
// medido em 2026-08-11, isso destravava 5 telas Repair distintas com o MESMO arquivo,
// reintroduzindo a ambiguidade que o #4648 tratou.
check('BLOCK: aninhada NAO herda RUNBOOK-<mod>-index.md do irmao flat (anti-carimbo)',
  decide('Edit', 'resources/js/Pages/Repair/Status/Index.tsx', root) !== null);
check('BLOCK: prefixo-modulo nao resgata tela sem runbook proprio (Compras/Create)',
  decide('Edit', 'resources/js/Pages/Compras/Create.tsx', root) !== null);
check('BLOCK: prefixo so casa o modulo CERTO (Sells nao herda de Compras)',
  decide('Edit', 'resources/js/Pages/Sells/Compras.tsx', root) !== null);

// ── ALLOW: F1 feita OU fora de escopo (exempções derivadas da regra) ─────────────
check('ALLOW: RUNBOOK existe (Sells/Index)', decide('Edit', 'resources/js/Pages/Sells/Index.tsx', root) === null);
check('ALLOW: lookup case-insensitive (pasta nfebrasil + RUNBOOK-NFCE-STATUS.md ← Linux não pode divergir do Windows)',
  decide('Edit', 'resources/js/Pages/NfeBrasil/NfceStatus.tsx', root) === null);
// BITE do fix 2026-08-11: sem o prefixo-de-módulo estas duas BLOQUEAVAM tendo RUNBOOK.
check('ALLOW: RUNBOOK-<mod>-<tela>.md resgata tela flat (Compras/Index — o FP achado pelo replay)',
  decide('Edit', 'resources/js/Pages/Compras/Index.tsx', root) === null);
check('ALLOW: mesma convencao noutro modulo (Repair/Index)',
  decide('Edit', 'resources/js/Pages/Repair/Index.tsx', root) === null);
// a perna direta do resolver, isolada do decide()
check('runbookStatus: prefixo-modulo so vale pro kebab PRIMARIO (4o param)',
  runbookStatus('Compras', ['index'], root, 'index') === 'ok'
  && runbookStatus('Compras', ['index'], root) === 'sem-runbook'
  && runbookStatus('Repair', ['index', 'status'], root, 'status') === 'sem-runbook');
// ANINHADA: RUNBOOK por rota/subdir (mecanismo #1) — o falso-positivo do PR #4648
check('ALLOW: tela aninhada com RUNBOOK-<subdir>.md (governance/ModuleGrades/Index.tsx)',
  decide('Edit', 'resources/js/Pages/governance/ModuleGrades/Index.tsx', root) === null);
// ANINHADA: RUNBOOK de nome não-convencional, resgatado pelo charter (mecanismo #2)
check('ALLOW: tela aninhada resgatada pelo runbook: do charter (Kb/Artigos/Index.tsx)',
  decide('Edit', 'resources/js/Pages/Kb/Artigos/Index.tsx', root) === null);
check('ALLOW: _components privado do módulo não é tela', decide('Edit', 'resources/js/Pages/Sells/_components/Grid.tsx', root) === null);
check('ALLOW: módulo _Showcase (preview)', decide('Edit', 'resources/js/Pages/_Showcase/Foo.tsx', root) === null);
check('ALLOW: helper _*.tsx não é tela', decide('Edit', 'resources/js/Pages/Sells/_helpers.tsx', root) === null);
check('ALLOW: App/Layout são shell, não tela', decide('Edit', 'resources/js/Pages/Sells/App.tsx', root) === null);
check('ALLOW: fora de Pages/ (Component)', decide('Edit', 'resources/js/Components/Button.tsx', root) === null);
check('ALLOW: Read não bloqueia', decide('Read', 'resources/js/Pages/Sells/Create.tsx', root) === null);
check('ALLOW: path vazio (fail-open)', decide('Edit', '', root) === null);

// ── unidades: kebab + parse + status (redundância de defesa) ─────────────────────
check('toKebab: NfceStatus → nfce-status', toKebab('NfceStatus') === 'nfce-status');
check('toKebab: Index → index', toKebab('Index') === 'index');
check('toKebab: ModuleGrades → module-grades', toKebab('ModuleGrades') === 'module-grades');
check('parsePagePath extrai módulo/subdir/tela (flat → subdir null)',
  JSON.stringify(parsePagePath('resources/js/Pages/Sells/Create.tsx')) === '{"modulo":"Sells","subdir":null,"tela":"Create","moduloNwidart":null}');
check('parsePagePath captura o subdir de tela aninhada',
  JSON.stringify(parsePagePath('resources/js/Pages/governance/ModuleGrades/Index.tsx')) === '{"modulo":"governance","subdir":"ModuleGrades","tela":"Index","moduloNwidart":null}');
check('runbookStatus: sem-pasta vs sem-runbook vs ok (string, back-compat)',
  runbookStatus('Ghost', 'x', root) === 'sem-pasta' &&
  runbookStatus('Sells', 'create', root) === 'sem-runbook' &&
  runbookStatus('Sells', 'index', root) === 'ok');
check('runbookStatus: array de candidatos casa qualquer um (por-rota resolve)',
  runbookStatus('Governance', ['index', 'module-grades'], root) === 'ok' &&
  runbookStatus('Governance', ['index'], root) === 'sem-runbook');
check('runbookStatus: root inexistente → ok (fail-open)', runbookStatus('Sells', 'index', join(root, 'nao-existe')) === 'ok');
check('charterRunbookExists: charter com runbook: válido → true (resgata)',
  charterRunbookExists('resources/js/Pages/Kb/Artigos/Index.tsx', root) === true);
check('charterRunbookExists: charter com runbook: FANTASMA → false (não resgata)',
  charterRunbookExists('resources/js/Pages/Kb/Fantasma/Index.tsx', root) === false);
check('charterRunbookExists: charter com related_runbook: (chave do schema) válido → true (resgata)',
  charterRunbookExists('resources/js/Pages/Kb/Canonico/Index.tsx', root) === true);
check('charterRunbookExists: related_runbook: FANTASMA → false (ampliar leitura não afrouxa)',
  charterRunbookExists('resources/js/Pages/Kb/CanonicoFantasma/Index.tsx', root) === false);
check('charterRunbookExists: sem charter ao lado → false',
  charterRunbookExists('resources/js/Pages/Sells/Create.tsx', root) === false);
// ── PATH ABSOLUTO (2026-08-18): o PreToolUse entrega ABSOLUTO, não relativo ──────────
// Até aqui as fixtures só passavam path RELATIVO, e o resgate por charter respondia
// `false` pra toda tela no Windows — `join(root, absoluto)` concatena e dá caminho
// inexistente. Suíte verde, mecanismo morto na plataforma do repo. Medido no caso real
// Cliente/Import (related_runbook válido, Edit bloqueado assim mesmo).
// O absoluto é CONSTRUÍDO com join() — literal 'D:/…' é absoluto no Windows e RELATIVO
// no POSIX, então um literal testaria coisas diferentes em cada lane (§5 2026-08-07).
check('charterRunbookExists: path ABSOLUTO da plataforma → true (resgata igual ao relativo)',
  charterRunbookExists(join(root, 'resources/js/Pages/Kb/Artigos/Index.tsx'), root) === true);
check('charterRunbookExists: ABSOLUTO com separadores normalizados → true',
  charterRunbookExists(join(root, 'resources/js/Pages/Kb/Artigos/Index.tsx').replace(/\\/g, '/'), root) === true);
check('charterRunbookExists: ABSOLUTO com runbook FANTASMA → false (absoluto não afrouxa)',
  charterRunbookExists(join(root, 'resources/js/Pages/Kb/Fantasma/Index.tsx'), root) === false);
check('charterRunbookExists: absoluto FORA da raiz → false (não inventa alvo fora do repo)',
  charterRunbookExists('/tmp/qualquer/Outro.tsx', root) === false);
// ── CONTROLE NEGATIVO (LC-15): a mensagem não pode OFERECER saída que o hook não implementa ─
// Até 2026-08-12 este assert EXIGIA a oferta ('/mwart-override' na mensagem) — ou seja, fixava
// em contrato de teste uma promessa falsa: o hook tem zero process.env e só sai por exit 2, e o
// '/mwart-override' é registro HUMANO no PR (mwart-process/SKILL.md §131), impossível de honrar
// num PreToolUse que dispara antes do PR existir. [W] chegou a decidir em cima da promessa
// (lápide §5 2026-08-08). O nome PODE aparecer — mas só na forma que NEGA o destravamento.
check('mensagem cita ADR 0104 + /cockpit-runbook e NÃO oferece escape (controle negativo)', (() => {
  const m = decide('Edit', 'resources/js/Pages/Sells/Create.tsx', root);
  const ofereceEscape = /Override:\s*comentar/i.test(m);          // a forma exata que era falsa
  const nomeiaOverride = /mwart-override/.test(m);
  const negaDestrave = /NÃO tem escape|não destrava/i.test(m);     // nomear a fronteira é OK
  return /ADR 0104/.test(m) && /cockpit-runbook/.test(m)
    && !ofereceEscape && (!nomeiaOverride || negaDestrave);
})());

// ── E2E: stdin JSON → exit code, cwd = fixture (prova wrapper + fail-open) ───────
function runHook(stdin) {
  return spawnSync(process.execPath, [HOOK], { input: stdin, encoding: 'utf8', cwd: root }).status;
}
const j = (tool, path) => JSON.stringify({ tool_name: tool, tool_input: { file_path: path } });
check('E2E: tela sem RUNBOOK → exit 2 (BLOQUEIA)', runHook(j('Edit', 'resources/js/Pages/Sells/Create.tsx')) === 2);
check('E2E: RUNBOOK existe → exit 0', runHook(j('Edit', 'resources/js/Pages/Sells/Index.tsx')) === 0);
check('E2E: tela aninhada c/ RUNBOOK-<subdir> → exit 0', runHook(j('Edit', 'resources/js/Pages/governance/ModuleGrades/Index.tsx')) === 0);
check('E2E: charter fantasma (aninhada) → exit 2 (BLOQUEIA)', runHook(j('Edit', 'resources/js/Pages/Kb/Fantasma/Index.tsx')) === 2);
check('E2E: charter com related_runbook: válido → exit 0 (resgata)', runHook(j('Edit', 'resources/js/Pages/Kb/Canonico/Index.tsx')) === 0);
check('E2E: related_runbook: fantasma → exit 2 (BLOQUEIA)', runHook(j('Edit', 'resources/js/Pages/Kb/CanonicoFantasma/Index.tsx')) === 2);
check('E2E: fora de escopo → exit 0', runHook(j('Edit', 'Modules/Jana/Services/Foo.php')) === 0);
check('E2E: stdin vazio → exit 0 (fail-open)', runHook('') === 0);
check('E2E: JSON inválido → exit 0 (fail-open, NUNCA trava sessão)', runHook('{lixo') === 0);

// ── raiz do ARQUIVO, não o cwd: o harness roda o hook com cwd = repo principal mesmo editando
//    num worktree (2026-10-01). RUNBOOK só no worktree tem de contar.
{
  // O "repo principal" do caso real TEM memory/requisitos/<Mod>/ — só não tem o RUNBOOK novo,
  // que mora no worktree. Sem a pasta, o hook antigo liberava tudo e o teste não provava nada.
  const outro = mkdtempSync(join(tmpdir(), 'mwart-cwd-'));
  mkdirSync(join(outro, 'memory', 'requisitos', 'Sells'), { recursive: true });
  const rodaEm = (arquivo, cwd) => spawnSync(process.execPath, [HOOK], { input: j('Write', arquivo), encoding: 'utf8', cwd }).status;
  check('BITE: cwd em outro repo, RUNBOOK no repo do arquivo → libera (exit 0)',
    rodaEm(join(root, 'resources', 'js', 'Pages', 'Sells', 'Index.tsx'), outro) === 0);
  check('CONTROLE: mesmo cwd alheio, tela sem RUNBOOK → bloqueia (exit 2)',
    rodaEm(join(root, 'resources', 'js', 'Pages', 'Sells', 'Create.tsx'), outro) === 2);
  check('raizDoArquivo: path relativo cai no fallback', raizDoArquivo('resources/js/Pages/X/Y.tsx', 'FB') === 'FB');
  rmSync(outro, { recursive: true, force: true });
}

// ── ÁRVORE DE MÓDULO: Modules/<Mod>/Resources/js/Pages/... (2026-12-22, auditoria Crm P03) ──
// Antes o regex só casava `resources/js/Pages` do núcleo: 93 telas de módulo passavam sem RUNBOOK.
{
  const M = (...p) => join(root, 'Modules', ...p);
  mkdirSync(join(root, 'memory', 'requisitos', 'Crm'), { recursive: true });
  writeFileSync(join(root, 'memory', 'requisitos', 'Crm', 'RUNBOOK-leads.md'), '# F1 ok');
  writeFileSync(join(root, 'memory', 'requisitos', 'Crm', 'RUNBOOK-cliente-index.md'), '# F1 ok');
  mkdirSync(join(root, 'memory', 'requisitos', 'Whatsapp'), { recursive: true });
  writeFileSync(join(root, 'memory', 'requisitos', 'Whatsapp', 'RUNBOOK-csat.md'), '# F1 ok');
  // Cliente: namespace sem RUNBOOK próprio, o charter declara o que mora em requisitos/Crm/.
  mkdirSync(M('Crm', 'Resources', 'js', 'Pages', 'Cliente', 'Lista'), { recursive: true });
  writeFileSync(M('Crm', 'Resources', 'js', 'Pages', 'Cliente', 'Lista', 'Index.charter.md'),
    '---\nrunbook: memory/requisitos/Crm/RUNBOOK-cliente-index.md\n---\n# Charter');
  const crm = 'Modules/Crm/Resources/js/Pages/Crm';
  check('parsePagePath: árvore de módulo captura moduloNwidart',
    JSON.stringify(parsePagePath(`${crm}/Leads/Index.tsx`)) === '{"modulo":"Crm","subdir":"Leads","tela":"Index","moduloNwidart":"Crm"}');
  check('parsePagePath: `resources` minúsculo em módulo também casa',
    parsePagePath('Modules/Crm/resources/js/Pages/Crm/Leads/Index.tsx')?.moduloNwidart === 'Crm');
  check('parsePagePath: _components de módulo segue exempt',
    parsePagePath(`${crm}/_components/Card.tsx`) === null && parsePagePath(`${crm}/Leads/_components/Card.tsx`) === null);
  check('BITE: tela de módulo SEM RUNBOOK → bloqueia (antes passava)', decide('Edit', `${crm}/Painel/Index.tsx`, root) !== null);
  check('CONTROLE: tela de módulo COM RUNBOOK por rota → libera', decide('Edit', `${crm}/Leads/Index.tsx`, root) === null);
  check('ALLOW: namespace ≠ módulo — RUNBOOK na pasta do módulo nWidart (Whatsapp→Atendimento)',
    decide('Edit', 'Modules/Whatsapp/Resources/js/Pages/Atendimento/Csat/Index.tsx', root) === null);
  check('BITE: namespace ≠ módulo sem RUNBOOK → bloqueia e aponta a pasta do módulo',
    /memory\/requisitos\/Whatsapp\/RUNBOOK-macros\.md/.test(decide('Edit', 'Modules/Whatsapp/Resources/js/Pages/Atendimento/Macros/Index.tsx', root) || ''));
  check('ALLOW: charter de módulo declara runbook: em OUTRA pasta (Cliente → requisitos/Crm)',
    decide('Edit', 'Modules/Crm/Resources/js/Pages/Cliente/Lista/Index.tsx', root) === null);
  check('raizDoArquivo: path absoluto de módulo acha a raiz do repo',
    raizDoArquivo(M('Crm', 'Resources', 'js', 'Pages', 'Crm', 'Leads', 'Index.tsx'), 'FB').replace(/\\/g, '/') === root.replace(/\\/g, '/'));
  check('E2E: tela de módulo sem RUNBOOK → exit 2', runHook(j('Write', M('Crm', 'Resources', 'js', 'Pages', 'Crm', 'Painel', 'Index.tsx'))) === 2);
  check('E2E: tela de módulo com RUNBOOK → exit 0', runHook(j('Write', M('Crm', 'Resources', 'js', 'Pages', 'Crm', 'Leads', 'Index.tsx'))) === 0);
}

rmSync(root, { recursive: true, force: true });

console.log(fails ? `\nSELFTEST FALHOU (${fails})` : '\nSELFTEST OK — porte .mjs enforça F1 RUNBOOK (ADR 0104) em Win/Mac/Linux, lookup case-insensitive, RUNBOOK por rota/subdir + resgate por charter validado (fantasma NÃO fura), exempções derivadas da regra; fail-open provado (E2E).');
process.exit(fails ? 1 : 0);
