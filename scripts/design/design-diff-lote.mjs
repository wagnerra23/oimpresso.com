#!/usr/bin/env node
// @ts-check
/**
 * design-diff-lote.mjs — DRIVER que transforma "ancorada" em "comparada por SONDA", em lote.
 *
 * Origem: item 4 autorizado por [W] em 2026-09-06 (branch `claude/recibos-ci-em-massa`).
 * O `application-report.json` tinha 62 telas em `anchored` — fonte e alvo conhecidos, comparação
 * nenhuma — e a comparação por sonda vinha sendo feita UMA tela por vez, à mão, colando a sonda
 * em duas abas do Chrome. Este arquivo faz o MESMO gesto, com a MESMA sonda, para N telas, e
 * grava o resultado como dado — sem escrever prosa.
 *
 * ── O QUE É ────────────────────────────────────────────────────────────────────────────
 *   Instrumento de MEDIÇÃO sob demanda. Para cada tela selecionada:
 *     (a) renderiza o PROTÓTIPO do espelho (`prototipo-ui/cowork/Wagner/oimpresso.com.html`, servido por
 *         http local; o shell roteia pelo `localStorage["oimpresso.route"]`, e o token da rota é
 *         DERIVADO da tabela `if (route === "x") content = <window.YPage/>` do `app.jsx`, cruzada
 *         com o `window.YPage =` que o `-page.jsx` da âncora define) e injeta a sonda canônica
 *         (`design-diff.mjs --probe`) → `governance/design/targets/medidas/<Mod--Tela>/design.json`;
 *     (b) renderiza o VIVO em `--base-url` (default `http://127.0.0.1:8000`, o app que o
 *         `visual-regression.yml` sobe), logado pela rota env-guarded `/_visreg-login/{id}?to=<rota>`
 *         que o CI já usa (routes/web.php — inexistente em produção), injeta a MESMA sonda →
 *         `prod.json`. A rota da tela viva vem do `page:` do charter ao lado do `.tsx`;
 *     (c) roda `design-diff.mjs --compare prod.json design.json --json --check [--contrato]`
 *         (PROD PRIMEIRO — a ordem é contrato do dono, e ele morde se inverter) e grava
 *         `resultado.json` + uma linha em `governance/design/targets/medidas/RESUMO.md`.
 *
 * ── O QUE **NÃO** É (lê antes de ligar em qualquer lugar) ──────────────────────────────
 *   • NÃO é gate. Não há workflow, hook nem exit que bloqueie merge. A comparação prod×proto
 *     por render pareado NÃO-HERMÉTICO como gate de CI está MORTA (§5 2026-07-09 "render-diff
 *     prod×proto em CI"; lápide canônica ADR 0290). O que é permitido — e é só isto que este
 *     arquivo faz — é MEDIR e REGISTRAR (LC-06: comparação é MEDIDA, nunca no olho).
 *   • NÃO substitui o `status.mjs --mark-compared`: pela D-3 da ADR 0384, `compared` exige um
 *     `*.map.json` relacionando fonte e alvo. Este driver produz o par de snapshots + veredito
 *     por dimensão; o mapa semântico continua sendo trabalho de quem aplica a tela.
 *   • NÃO tem sonda própria. A sonda é a do dono (`design-diff.mjs --probe`, por subprocesso —
 *     o módulo é CLI-only e importá-lo dispara o CLI). O que este arquivo acrescenta é a
 *     ORQUESTRAÇÃO (seleção · rota do shell · login · loop · resumo), que o dono não cobre.
 *   • NÃO afirma "igual" sozinho: quando o `--check` do dono sai 2 (NÃO MEDI), isso é registrado
 *     como veredito, não engolido. (Até 2026-10-23 o 2 também vinha do frescor do espelho contra
 *     o Cowork; esse guarda saiu com a ADR 0438 — a fonte do protótipo é o git.)
 *
 * ── COMO RODAR ─────────────────────────────────────────────────────────────────────────
 *   node scripts/design/design-diff-lote.mjs --selftest            # partes puras, hermético
 *   node scripts/design/design-diff-lote.mjs --dry                 # imprime o PLANO (sem browser)
 *   node scripts/design/design-diff-lote.mjs --dry --tela Compras/Index
 *   node scripts/design/design-diff-lote.mjs                       # todas as `anchored` c/ âncora resolvível
 *   node scripts/design/design-diff-lote.mjs --tela Compras/Index --base-url http://127.0.0.1:8000
 *   node scripts/design/design-diff-lote.mjs --tema dark           # força o mesmo tema nos 2 lados
 *   node scripts/design/design-diff-lote.mjs --tema ambos          # claro e escuro numa rodada: <Tela>/<tema>/ e RESUMO-<tema>.md
 *     (aplica as TRÊS marcas do tema — html e .cockpit — e espera a transição acabar antes de medir)
 *   node scripts/design/design-diff-lote.mjs --lado design --tela superadmin/Negocios/Index
 *     só o protótipo (sem app vivo, sem login); `--lado prod` = só o vivo. Um lado só NÃO compara:
 *     o resultado.json registra o lado e o sha do arquivo gravado.
 *
 *   Rota do protótipo POR TELA (A-LOTE, 2026-10-06): a tabela `ROTAS` da âncora (`"tok": { page:
 *   "Mod/Tela" }`) ganha da rota do grupo. Duas telas do mesmo módulo no MESMO token saem do plano
 *   (estático); duas com `design.json` byte-idêntico saem do resultado com exit 2 (medido).
 *
 *   Pré-requisitos do render (o `--dry` e o `--selftest` NÃO precisam de nenhum):
 *     · `npm ci` + `npm run e2e:install` (playwright + chromium);
 *     · o app vivo no ar em `--base-url`, com `.env` não-produção (a rota `/_visreg-login` só
 *       existe fora de produção — é o mesmo boot do `visual-regression.yml`: migrate + seeds
 *       `Visreg*` + `npm run build:inertia` + `php artisan serve`);
 *     · rede para o shell do Cowork: o `oimpresso.com.html` carrega React/Babel/Tailwind de CDN.
 *   Alvo em STAGING: a rota existe lá desde 2026-09-08, mas exige segredo (`?t=…`) porque o host
 *   é público na internet. Exporte `VISREG_LOGIN_TOKEN` com o valor do `.env` do staging — sem ele
 *   a rota responde 404 e o login cai em /login (o erro abaixo diz isso). Em `local`/`testing` a
 *   env não existe e nada muda.
 *   Login sem senha: `--user-id N` (default 1, o admin que o `VisregTenantSeeder` cria). Se o app
 *   alvo não expõe `/_visreg-login`, passe a sessão por env `DESIGN_DIFF_COOKIE="nome=valor"`
 *   (cookie de sessão já autenticada, obtido por quem tem acesso — NUNCA credencial em arquivo).
 *
 *   Overrides por tela (opcional, JSON — configuração, não prosa):
 *     governance/design/targets/roles/<Mod--Tela>.json
 *       { "token": "cmp-pedidos",                       // rota do shell, quando a derivação falha
 *         "storage": { "oimpresso.vendas.sub": "caixa" }, // SUB-VISÃO: chaves extras de localStorage
 *                                                         // gravadas junto da rota (ex.: Sells/Caixa/Index
 *                                                         // = route=vendas + sub "caixa" do VendasModule)
 *         "roles": { "prod": {...}, "design": {...} },  // __DD_ROLES por lado (papel → seletor)
 *         "shell": { "prod": {...}, "design": {...} },  // __SB_ROLES por lado
 *         "contrato": "governance/design/contracts/x.contract.json" }
 *
 * ── LIMITES CONHECIDOS (medidos, não supostos) ─────────────────────────────────────────
 *   1. LOGIN DO VIVO — depende de `/_visreg-login` (env-guarded) ou do cookie por env. Produção
 *      real fica FORA: lá a rota não existe e a sessão é interativa (ADR 0315 no eixo design;
 *      aqui o mesmo princípio no eixo app).
 *   2. FONTE DO DESIGN — o lado design é o espelho `prototipo-ui/cowork/Wagner/`, que desde a
 *      ADR 0438 (2026-10-23) É a fonte do protótipo. O `--dry` deixou de imprimir frescor contra
 *      o Cowork vivo: não há mais Cowork contra o qual medir.
 *   3. ROTA DO SHELL — a derivação cobre `route === "x"` exato, o `window.X =` do próprio arquivo
 *      da âncora, o basename (`vendas-page.jsx` → `vendas`) e o adaptador de prefixo
 *      (`PG_XPage` → `XPage`). Mockup roteado SÓ por prefixo (`cmp-*`, `est-*`) sem token exato
 *      sai como "sem rota derivável" → override. Medido no `--dry` de 2026-09-06: 1 de 62
 *      (`Sells/Create`, cujo charter tampouco declara fonte).
 *   4. IDENTIDADE DA VIEW (D0) — só quando existe `governance/design/contracts/*.contract.json` com
 *      `tela` igual ao id da tela E com `copy[]` preenchida em alguma seção (ver
 *      `contratoProvaIdentidade`: esqueleto sem copy não prova identidade, e aceitá-lo faria do
 *      D0 um teste de presença de arquivo). Sem contrato, a âncora compartilhada (ex.:
 *      `repair-page.jsx` serve 7 telas) pode renderizar OUTRA view e o veredito sai plausível.
 *      O `--dry` marca.
 *   5. PAPÉIS (`__DD_ROLES`) — os defaults são heurísticos por lado (KpiCard canon na prod,
 *      classes `-stat`/`.kpi` no protótipo). Papel que não casa elemento sai SEM-DADO no dono,
 *      nunca "igual". Ajuste por tela no override.
 *   6. ROTA PARAMETRIZADA — `page:` com `{id}` não tem instância derivável; sai do lote com
 *      motivo, e entra só por `--tela X --url /rota/concreta`.
 *   7. Duplicação DECLARADA (§5 2026-08-02): `esperarEstavel`/`servir` reimplementam o que
 *      `scripts/design-sync/alvo.mjs` já tem — aquele módulo executa `main()` no import e não é
 *      importável. Unificar é PR próprio do dono, não deste.
 *
 * Exit: 0 = tudo medido, sem bug · 1 = medido e ≥1 DIVERGE(bug) · 2 = ≥1 tela NÃO MEDIDA.
 */

import { readFileSync, writeFileSync, mkdirSync, existsSync, readdirSync, statSync, createReadStream } from 'node:fs';
import { createServer } from 'node:http';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { join, resolve, dirname, basename, extname, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { frontmatter } from './_lib-charter.mjs';
import { dsRuntimeRelPath } from './ds-runtime-path.mjs';

const argv = process.argv.slice(2);
const flag = (n) => argv.includes(n);
const val = (n, d = null) => { const i = argv.indexOf(n); return i >= 0 && argv[i + 1] && !argv[i + 1].startsWith('--') ? argv[i + 1] : d; };

const HERE = dirname(fileURLToPath(import.meta.url));            // prototipo-ui/
const ROOT = resolve(HERE, '../..');
// `--espelho <dir>`: o lado design e o espelho DAQUELE dono, nao sempre o do Wagner.
// Nasceu em 2026-09-22. A familia Fabricacao ancorou no handoff do Felipe (#7696) e este
// driver ficou CEGO nas 5 telas, por duas vias que a constante fixa causava: `frescorDaFonte`
// devolvia `'fora do espelho'` (o `relative(COWORK_DIR, abs)` sai com `..`) e `servirEspelho`
// 404ava o mockup (ele guarda a raiz de proposito -- ver o selftest `nao sai da raiz`).
// Default INALTERADO: sem a flag, segue `Wagner`. Medido antes de ligar: `cowork/Felipe` e
// auto-contido para o shell (`oimpresso.com.html` + `app.jsx` + `styles.css` + os
// `manufacturing-*`); os 64 arquivos que so existem no Wagner sao docs `COLAR-NO-CODE-*.md`.
const COWORK_DIR = resolve(ROOT, val('--espelho', 'prototipo-ui/cowork/Wagner'));
const SHELL_HTML = 'oimpresso.com.html';
const APP_JSX = join(COWORK_DIR, 'app.jsx');
const DESIGN_DIFF = join(HERE, 'design-diff.mjs');
const REPORT = join(ROOT, 'scripts', 'design-sync', 'state', 'application-report.json');
const DIR_MEDIDAS = resolve(HERE, '../../governance/design/targets/medidas');
const DIR_ROLES = resolve(HERE, '../../governance/design/targets/roles');
const DIR_CONTRATO = resolve(HERE, '../../governance/design/contracts');
const RESUMO = join(DIR_MEDIDAS, 'RESUMO.md');
const LOGIN_PATH = '/_visreg-login';

/* ═══════════════════════════════════════════════════════════════════════════════════════
 * PARTE PURA — selecionável, derivável, testável sem browser
 * ═════════════════════════════════════════════════════════════════════════════════════ */

/** `resources/js/Pages/Compras/Index.tsx` → `Compras/Index`; módulo nWidart idem após `/Pages/`. */
export function idDaTela(target) {
  const t = String(target || '').replace(/\\/g, '/');
  const i = t.lastIndexOf('/Pages/');
  if (i < 0) return null;
  return t.slice(i + '/Pages/'.length).replace(/\.tsx$/i, '');
}

/** `Compras/Index` → `Compras--Index` (nome de pasta em `alvos/medidas/`). */
export function slugDaTela(id) {
  return String(id || '').replace(/\//g, '--').replace(/[^A-Za-z0-9_.-]/g, '-');
}

/** Charter canônico: ao lado do `.tsx`, mesmo nome. */
export function charterDe(target) {
  return String(target || '').replace(/\.tsx$/i, '.charter.md');
}

/**
 * `page:` do charter → rota viva. Parametrizada (`{id}`, `:id`) não tem instância derivável.
 *
 * O `page:` é escrito por gente e às vezes carrega prosa depois da rota: "/cliente (canon) ·
 * /contacts (legacy …)", "/kb/nodes  # drawer concept", "n/a — componente do Shell". Até
 * 2026-10-13 o campo inteiro virava URL, e o lote mediu uma página que não era a tela: o
 * `Cliente/Index` saiu DIVERGE (bug) e o `User/Perfil` saiu IGUAL, os dois sobre URL de texto
 * (2 de 79 resultados). A rota é o 1º caminho no INÍCIO do campo, até espaço, `·`, `(` ou `#`;
 * campo que não começa com `/` não tem rota.
 */
export function rotaViva(page) {
  const texto = String(page || '').trim().replace(/^["'`]|["'`]$/g, '');
  const m = texto.match(/^\/[^\s·(#]*/);
  if (!m) return { rota: null, parametrizada: false };
  return { rota: m[0], parametrizada: /[{:*]/.test(m[0]) };
}

/**
 * Telas do application-report que entram no lote: `lifecycleState === 'anchored'`.
 * `filtro` aceita `Mod/Tela`, o path do `.tsx`, ou sufixo de qualquer um dos dois.
 */
export function selecionarTelas(report, filtro = null, opts = {}) {
  const screens = Array.isArray(report?.screens) ? report.screens : [];
  const f = filtro ? String(filtro).replace(/\\/g, '/').replace(/\.tsx$/i, '') : null;
  return screens
    // `anchored` = ainda nao comparada, e e a fila NATURAL deste driver. `compared` sai por
    // desenho -- mas RE-MEDIR tela ja comparada e legitimo quando a ancora dela MUDOU (#7696)
    // ou quando a medicao anterior saiu invalida (ex.: `sameTheme:false`). Opt-in por
    // `--incluir-comparadas`; sem a flag o comportamento e byte-a-byte o de antes.
    .filter((s) => s && (opts.incluirComparadas ? ['anchored', 'compared'] : ['anchored']).includes(s.lifecycleState) && s.target)
    .filter((s) => {
      if (!f) return true;
      const id = idDaTela(s.target) || '';
      const alvo = String(s.target).replace(/\.tsx$/i, '');
      return id === f || alvo === f || id.endsWith('/' + f) || alvo.endsWith('/' + f);
    })
    .map((s) => ({ source: s.source, target: s.target, module: s.module, id: idDaTela(s.target) }))
    .sort((a, b) => String(a.target).localeCompare(String(b.target)));
}

/**
 * Tabela de rotas do shell, DERIVADA do `app.jsx`:
 *   `if (route === "backup") content = <window.BackupPage .../>`
 *   `if (route === "fila" || route === "acabamento") content = <window.ProducaoPage />`
 *   `if (typeof route === "string" && route.indexOf("cmp-") === 0) content = <window.ComprasExtrasPage .../>`
 * Devolve [{ componente, tokens[], prefixos[] }]. Não é lista escrita à mão (ADR 0256).
 */
export function mapaRotasDoShell(appSrc) {
  const out = [];
  const re = /if \(([^\n]*?)\)\s*content = <window\.([A-Za-z0-9_]+)/g;
  for (const m of String(appSrc || '').matchAll(re)) {
    const cond = m[1], componente = m[2];
    // `(?<!typeof )`: sem isto, `typeof route === "string"` vira token "string" (pego no selftest).
    const tokens = [...cond.matchAll(/(?<!typeof )route === "([^"]+)"/g)].map((x) => x[1]);
    const lista = cond.match(/\[((?:"[^"]+",?\s*)+)\]\.indexOf\(route\)/);
    if (lista) for (const x of lista[1].matchAll(/"([^"]+)"/g)) tokens.push(x[1]);
    const prefixos = [...cond.matchAll(/route\.indexOf\("([^"]+)"\) === 0/g)].map((x) => x[1]);
    if (tokens.length || prefixos.length) out.push({ componente, tokens, prefixos });
  }
  return out;
}

/**
 * Nomes que um `.jsx` do espelho publica em `window` — pelas DUAS formas que o espelho usa:
 *   (a) `window.X = …`                     — atribuição direta
 *   (b) `Object.assign(window, { X, Y })`  — publicação em bloco (shorthand ou `X: valor`)
 *
 * ⚠️ A forma (b) era INVISÍVEL até 2026-09-18, e o custo foi medido: das 134 telas do
 * `RESUMO.md`, **64 saíam `NÃO MEDI · sem rota derivável`** — entre elas as **7 da Jana**,
 * cujo `jana-merge.jsx:1140` publica exatamente assim (`Object.assign(window, { JanaPage, … })`)
 * enquanto o `app.jsx:779` **monta** a tela (`if (route === "chat") … <window.JanaPage/>`).
 * Provado por controle positivo antes do conserto (§5 2026-08-01): `definicoesDoMockup` devolvia
 * `["matchMedia"]` para o `jana-merge.jsx` e 8 nomes para o `app.jsx` — a função rodava, só não
 * enxergava a forma. Medido no espelho: **16** dos 199 `.jsx` publicam SÓ por `Object.assign`,
 * e 5 usam as duas.
 *
 * Isto NÃO alarga o critério de decisão: `tokenDoMockup` segue cruzando os nomes com as rotas
 * REAIS do shell (`r.componente`), então um nome publicado que o shell não roteia continua sem
 * token. O conserto amplia o que se ENXERGA, não o que se aceita.
 */
export function definicoesDoMockup(src) {
  const s = String(src || '');
  const nomes = [...s.matchAll(/window\.([A-Za-z0-9_]+)\s*=/g)].map((m) => m[1]);
  for (const bloco of s.matchAll(/Object\.assign\(\s*window\s*,\s*\{([^}]*)\}/g)) {
    for (const parte of String(bloco[1]).split(',')) {
      // `X` (shorthand) ou `X: valor` — a CHAVE é o que vira `window.X`
      const m = /^\s*([A-Za-z_$][A-Za-z0-9_$]*)\s*(?::|$)/.exec(parte);
      if (m) nomes.push(m[1]);
    }
  }
  return [...new Set(nomes)];
}

/**
 * Token de rota do shell para a âncora `source`.
 *   1. componente definido no PRÓPRIO arquivo da âncora e roteado por token exato;
 *   2. basename sem `-page.jsx` que seja token exato (ex.: `vendas-page.jsx` → `vendas`, roteado
 *      por `VendasModule`, que vive em outro arquivo);
 *   3. componente do shell servido por ADAPTADOR de prefixo — o arquivo define `PG_XPage` e o
 *      shell roteia `<window.XPage>` (pg-shell-adapters.jsx re-exporta). Só prefixo `MAIÚSCULAS_`,
 *      nunca sufixo solto (`VendaBladePage` NÃO casa `BladePage`);
 *   4. nada → `null` (override em `alvos/roles/<slug>.json` ou "sem rota derivável").
 */
export function tokenDoMockup(source, { rotas, mockupSrc }) {
  const defs = new Set(definicoesDoMockup(mockupSrc));
  for (const r of rotas) {
    if (defs.has(r.componente) && r.tokens.length) return { token: r.tokens[0], via: `window.${r.componente}` };
  }
  const base = basename(String(source || '')).replace(/-page\.jsx$/i, '').replace(/\.jsx$/i, '');
  for (const r of rotas) if (r.tokens.includes(base)) return { token: base, via: 'basename' };
  for (const r of rotas) {
    const adaptado = [...defs].find((d) => new RegExp(`^[A-Z0-9]+_${r.componente}$`).test(d));
    if (adaptado && r.tokens.length) return { token: r.tokens[0], via: `window.${adaptado} → adaptador → window.${r.componente}` };
  }
  const soPrefixo = [...rotas].find((r) => defs.has(r.componente) && r.prefixos.length);
  if (soPrefixo) return { token: null, via: `só prefixo ${soPrefixo.prefixos.join('|')}* (window.${soPrefixo.componente}) — declare o token no override` };
  return { token: null, via: 'sem rota derivável' };
}

/**
 * Rota POR TELA declarada pelo próprio protótipo: a tabela `const ROTAS = { "tok": { page: "Mod/Tela", … } }`
 * do `-page.jsx` (hoje só o `repair-page.jsx`, thread 00 do playbook Repair). Devolve `Map page → token`
 * (o primeiro token de cada page), ou `null` quando a âncora não tem a tabela.
 *
 * Nasceu na thread A-LOTE do playbook Placar (2026-10-06). Sem isto o lote abria a rota do GRUPO
 * (`repair`, `superadmin`, `officeimpresso`) para toda tela da âncora e gravou o MESMO `design.json`
 * em Repair (6), Officeimpresso Logs (2) e Superadmin (4) — medido no `_saida-A1` do Superadmin.
 */
export function rotasDaAncora(src) {
  const s = String(src || '');
  const ini = s.search(/\bconst ROTAS\s*=\s*\{/);
  if (ini < 0) return null;
  const fim = s.indexOf('\n};', ini);
  const bloco = s.slice(ini, fim < 0 ? undefined : fim);
  const mapa = new Map();
  for (const m of bloco.matchAll(/"([^"]+)"\s*:\s*\{\s*page:\s*"([^"]+)"/g)) if (!mapa.has(m[2])) mapa.set(m[2], m[1]);
  return mapa;
}

/**
 * Token do shell para UMA tela. Ordem: override → `ROTAS` da âncora (por `page`) → derivação do
 * `app.jsx` (`tokenDoMockup`). Âncora COM `ROTAS` mas sem a `page` desta tela devolve `null`:
 * cair na rota do grupo seria repetir o defeito que a tabela existe para evitar.
 */
export function tokenDaTela(tela, { rotas, mockupSrc, override = {} }) {
  // `sem_vista` (2026-11-18): a tela declara no charter um protótipo multi-vista que NÃO tem vista
  // para ela (Officeimpresso/Empresa/Show). Sem isto ela caía na rota do grupo e colidia com a irmã
  // que É dona daquela vista, travando a medição das duas. Token nulo: sai NÃO MEDI com o motivo e
  // não colide (colisoesDeRota ignora nulo). Ganha do `token` de propósito: é decisão, não derivação.
  if (typeof override.sem_vista === 'string' && override.sem_vista.trim()) return { token: null, via: `sem vista no protótipo — ${override.sem_vista.trim()}` };
  if (override.token) return { token: override.token, via: 'override' };
  const tab = rotasDaAncora(mockupSrc);
  if (tab && tab.size) {
    const tok = tab.get(tela.id);
    return tok ? { token: tok, via: `ROTAS da âncora (page ${tela.id})` } : { token: null, via: `ROTAS da âncora não lista page ${tela.id}` };
  }
  return tokenDoMockup(tela.source, { rotas, mockupSrc });
}

/**
 * `storage` do override (2026-11-04): chaves EXTRAS de `localStorage` gravadas junto da rota, para a
 * tela que vive como SUB-VISÃO de um módulo do protótipo (`Sells/Caixa/Index` = `route=vendas` +
 * `oimpresso.vendas.sub=caixa`, lido pelo `VendasModule` de `vendas-extras.jsx`). Devolve os pares
 * ordenados por chave (a ordem não muda a vista). `oimpresso.route` é recusada: a rota é o `token`.
 */
export function storageDoOverride(override) {
  const st = override && override.storage;
  if (st == null) return [];
  if (typeof st !== 'object' || Array.isArray(st)) throw new Error('`storage` do override tem de ser objeto chave → valor');
  const pares = Object.entries(st);
  for (const [k, v] of pares) {
    if (k === 'oimpresso.route') throw new Error('`storage` não declara `oimpresso.route` — a rota é o `token` do override');
    if (typeof v !== 'string') throw new Error(`\`storage.${k}\` tem de ser string (localStorage só guarda texto)`);
  }
  return pares.sort(([a], [b]) => (a < b ? -1 : a > b ? 1 : 0));
}

/** Chave da VISTA que o shell abre: o token mais as chaves extras de `localStorage`. */
export function chaveDaVista(token, storage = []) {
  return token ? token + (storage.length ? ' + ' + storage.map(([k, v]) => `${k}=${v}`).join(' + ') : '') : null;
}

/**
 * Sanidade ESTÁTICA: telas distintas que abrem a MESMA vista do shell (token + `storage`) vão medir
 * a mesma coisa. `itens = [{ id, token, storage? }]` → `Map id → { token, com: [ids] }`, com `token`
 * = a chave da vista. Token nulo não colide.
 */
export function colisoesDeRota(itens) {
  const por = new Map();
  for (const i of itens || []) {
    const k = i && chaveDaVista(i.token, i.storage || []);
    if (!k) continue;
    if (!por.has(k)) por.set(k, new Set());
    por.get(k).add(i.id);
  }
  const out = new Map();
  for (const [token, ids] of por) {
    if (ids.size < 2) continue;
    for (const id of ids) out.set(id, { token, com: [...ids].filter((x) => x !== id) });
  }
  return out;
}

/**
 * Sanidade MEDIDA: duas telas diferentes do mesmo módulo com `design.json` de hash igual não foram
 * medidas — foram a mesma vista duas vezes. `itens = [{ id, module, sha }]` → `Map id → [ids]`.
 */
export function colisoesDeHash(itens) {
  const por = new Map();
  for (const i of itens || []) {
    if (!i || !i.sha) continue;
    const k = `${i.module}#${i.sha}`;
    if (!por.has(k)) por.set(k, new Set());
    por.get(k).add(i.id);
  }
  const out = new Map();
  for (const ids of por.values()) if (ids.size > 1) for (const id of ids) out.set(id, [...ids].filter((x) => x !== id));
  return out;
}

/** `--lado design|prod|ambos` (default `ambos`). Valor fora da lista = `null` (o CLI sai 2). */
/**
 * `--tema` (2026-12-01): light|dark (ou claro|escuro), uma lista por vírgula ou `ambos`.
 * Sem a flag → [null] (não força tema, como antes). Valor fora da lista → null (o CLI sai 2).
 */
export function temasDe(v) {
  if (v === undefined || v === null || v === '') return [null];
  const mapa = { light: 'light', claro: 'light', dark: 'dark', escuro: 'dark' };
  const bruto = String(v).trim().toLowerCase();
  const partes = bruto === 'ambos' ? ['light', 'dark'] : bruto.split(',').map((x) => x.trim()).filter(Boolean);
  const out = [];
  for (const parte of partes) { const t = mapa[parte]; if (!t) return null; if (!out.includes(t)) out.push(t); }
  return out.length ? out : null;
}

/**
 * As TRÊS marcas do tema da aplicação (useTheme.ts applyClass): classe `dark` e `data-theme` no
 * html, e `data-theme` em todo `.cockpit` interno. Até 2026-12-01 o lote marcava só o html, e na
 * produção o `.cockpit` ficava no tema anterior: fundo escuro com título na cor do claro, que a
 * sonda acusa como tema pela metade (NÃO MEDI). Recebe o `document` para rodar no browser e no
 * selftest.
 */
export function aplicarMarcasTema(doc, t) {
  const h = doc.documentElement;
  h.setAttribute('data-theme', t);
  h.classList.toggle('dark', t === 'dark');
  for (const c of doc.querySelectorAll('.cockpit')) if (c !== h) c.setAttribute('data-theme', t);
}

export function ladoDe(v) {
  const l = v == null ? 'ambos' : String(v);
  return ['design', 'prod', 'ambos'].includes(l) ? l : null;
}

/** Contrato de tela (D0) cujo `tela` é o id — `contratos = [{ path, tela }]`. */
export function contratoDe(id, contratos) {
  const c = (contratos || []).find((x) => x && x.tela === id);
  return c ? c.path : null;
}

/**
 * Um contrato só PROVA identidade se alguma seção carrega `copy[]` — a copy literal é o que
 * distingue esta view de outra servida pela MESMA âncora, que é o inteiro propósito do D0.
 * O esqueleto que o `gerar-contrato.mjs` emite nasce com `secoes[]` e `copy` VAZIO de propósito
 * (o docblock dele: "o humano depois preenche copy[]"), então aceitá-lo aqui transformaria o D0
 * num teste de PRESENÇA DE ARQUIVO — bastaria gerar esqueletos em massa pra silenciar o aviso
 * sem provar nada (o verde vazio do §5 2026-08-04, e a família presence-gate da LC-11).
 *
 * MEDIDO em 2026-09-18 nos 36 contratos do repo: 34 têm copy (130 de 148 seções) e 2 são
 * esqueleto — `essentials-metas` e `patrimonio-index`. O aperto custa 2, e os 2 são
 * genuinamente não-provados: não é falso-positivo, é dívida que estava invisível.
 */
export function contratoProvaIdentidade(j) {
  if (!j || typeof j.tela !== 'string') return false;
  const secoes = Array.isArray(j.secoes) ? j.secoes : [];
  return secoes.some((s) => Array.isArray(s && s.copy) && s.copy.some((c) => typeof c === 'string' && c.trim()));
}

/** Lê `governance/design/contracts/*.contract.json` → [{ path, tela }] (ilegível ou sem copy = ignorado, não inventa). */
export function lerContratos(dir = DIR_CONTRATO) {
  if (!existsSync(dir)) return [];
  const out = [];
  for (const f of readdirSync(dir)) {
    if (!/\.contract\.json$/.test(f) || f.startsWith('EXEMPLO')) continue;
    try {
      const j = JSON.parse(readFileSync(join(dir, f), 'utf8'));
      if (contratoProvaIdentidade(j)) out.push({ path: relative(ROOT, join(dir, f)).replace(/\\/g, '/'), tela: j.tela });
    } catch { /* contrato ilegível não vira identidade */ }
  }
  return out;
}

/**
 * Interpreta a saída de `design-diff --compare … --json --check`.
 *   rc 0 → IGUAL (0 bug)
 *   rc 1 → DIVERGE (bug)
 *   rc 2 + JSON → NÃO MEDI com relatório (o dono recusa carimbar "igual": shell/canário/D0)
 *   rc 2 sem JSON → NÃO MEDI (lados trocados / identidade da view não provada / arquivo ruim)
 * Nunca colapsa "não medi" em estado da tela (§5 2026-07-29).
 *
 * `escopo: 'drawer'` lê a saída de `--check-drawer`: rc 1 é `DIVERGE (a classificar)`, não bug,
 * e gaveta sem linha DRAWER ou com SEM-DADO é NÃO MEDI mesmo com relatório.
 */
export function interpretarCompare({ status, stdout, stderr }, { escopo = 'tela' } = {}) {
  let res = null;
  const s = String(stdout || '');
  const i = s.indexOf('{');
  if (i >= 0) { try { res = JSON.parse(s.slice(i)); } catch { res = null; } }
  const porDim = {};
  if (res && Array.isArray(res.rows)) {
    for (const r of res.rows) {
      const d = porDim[r.dim] || (porDim[r.dim] = { diverge: 0, bug: 0, semDado: 0, igual: 0 });
      const v = String(r.veredito || '');
      if (v.startsWith('DIVERGE')) { d.diverge++; if (v === 'DIVERGE (bug)') d.bug++; }
      else if (v === 'SEM-DADO') d.semDado++;
      else if (v === 'IGUAL') d.igual++;
    }
  }
  const err = String(stderr || '').replace(/\s+/g, ' ').trim();
  let veredito, motivo = '';
  const dw = res && Array.isArray(res.rows) ? res.rows.filter((r) => r.dim === 'DRAWER') : [];
  const dwSemDado = dw.find((r) => r.veredito === 'SEM-DADO');
  if (escopo === 'drawer' && res && (!dw.length || dwSemDado)) { veredito = 'NÃO MEDI'; motivo = dwSemDado ? `${dwSemDado.campo}: ${dwSemDado.detalhe || ''}` : 'nenhuma gaveta nos snapshots'; }
  else if (escopo === 'drawer' && status === 1 && res) veredito = 'DIVERGE (a classificar)';
  else if (status === 0 && res) veredito = 'IGUAL';
  else if (status === 1 && res) veredito = 'DIVERGE (bug)';
  else if (status === 2 && res) { veredito = 'NÃO MEDI'; motivo = err.slice(0, 220) || 'design-diff saiu 2 com relatório'; }
  else if (status === 2) { veredito = 'NÃO MEDI'; motivo = err.slice(0, 220) || 'design-diff saiu 2 sem relatório'; }
  else { veredito = 'ERRO'; motivo = (err || `rc=${status}`).slice(0, 220); }
  return {
    rc: status, veredito, motivo,
    bugs: res ? Number(res.bugs || 0) : null,
    shell: res ? Number(res.shell || 0) : null,
    drawer: res ? Number(res.drawer || 0) : null,
    sameTheme: res ? !!res.sameTheme : null,
    porDim, rows: res ? res.rows : null,
  };
}

const DIMS = ['D2', 'D4', 'D6', 'D8', 'D9', 'SHELL', 'DRAWER'];
const celulaDim = (d) => (!d ? '—' : d.bug ? `${d.bug} bug` : d.diverge ? `${d.diverge} div` : d.semDado && !d.igual ? 'sem-dado' : 'ok');

/** RESUMO.md — derivado. Regerar, nunca editar. */
export function gerarResumo(resultados, meta = {}) {
  const linhas = [
    '# Medidas design × vivo — RESUMO (DERIVADO)',
    '',
    `> Gerado por \`scripts/design/design-diff-lote.mjs\` em ${meta.geradoEm || new Date().toISOString()}. **Não edite à mão** — re-rode o comando.`,
    `> Base viva: \`${meta.baseUrl || '—'}\` · bundle: \`${meta.bundle || '—'}\` · telas: ${resultados.length}.`,
    '> Isto NÃO é gate. `IGUAL` = o dono (`design-diff --check`) mediu e não achou bug; `NÃO MEDI` = ele recusou carimbar (motivo na última coluna).',
    '',
    '| Tela | Fonte | Rota shell | Veredito | bugs | shell | ' + DIMS.join(' | ') + ' | Motivo |',
    '|---|---|---|---|---|---|' + DIMS.map(() => '---').join('|') + '|---|',
  ];
  for (const r of resultados) {
    const c = r.compare || {};
    linhas.push([
      r.id, basename(r.source || ''), r.token || '—', c.veredito || r.veredito || '—',
      c.bugs == null ? '—' : c.bugs, c.shell == null ? '—' : c.shell,
      ...DIMS.map((d) => celulaDim(c.porDim && c.porDim[d])),
      (c.motivo || r.motivo || '').replace(/\|/g, '/'),
    ].map((x) => `| ${x} `).join('') + '|');
  }
  const cont = {};
  for (const r of resultados) { const v = (r.compare && r.compare.veredito) || r.veredito || '—'; cont[v] = (cont[v] || 0) + 1; }
  linhas.push('', '## Contagem por veredito', '');
  for (const [k, v] of Object.entries(cont).sort()) linhas.push(`- ${k}: ${v}`);
  linhas.push('');
  return linhas.join('\n');
}

/* ── papéis default por lado (heurísticos; override por tela em alvos/roles/<slug>.json) ── */
export const ROLES_PADRAO = {
  prod: {
    kpi: '.rounded-xl.border.bg-card.p-4.shadow-sm, [data-kpi], .fin-stat',
    title: 'h1',
    primary: 'button.cw-btn-primary, a.cw-btn-primary, button[data-primary], .btn-primary',
    filterControls: '[data-filterbar] > *, .filterbar > *',
    tableRow: 'main table tbody tr',
  },
  design: {
    kpi: '.kpi, .os-stat, .fin-stat, .cr-stat, .jc-kpis > *, .mp-kpi',
    title: 'h1',
    primary: '.btn.primary, button.primary, .cw-btn-primary',
    filterControls: '.filterbar > *, .os-filters > *, .toolbar > *',
    tableRow: 'main table tbody tr',
  },
};

/** Mapa de papéis do SHELL, lido do dono (`design-diff --shell-roles`) — nunca copiado à mão. */
export function extrairShellRoles(stdout) {
  const out = {};
  for (const m of String(stdout || '').matchAll(/\/\* (PROD|DESIGN) \*\/\s*window\.__SB_ROLES = (\{[\s\S]*?\});/g)) {
    try { out[m[1].toLowerCase()] = JSON.parse(m[2]); } catch { /* bloco ilegível = sem papel */ }
  }
  return out;
}

/** A sonda canônica vem do DONO por subprocesso (contrato público `--probe`). */
export function sondaCanonica() {
  const r = spawnSync(process.execPath, [DESIGN_DIFF, '--probe'], { encoding: 'utf8' });
  if (r.status !== 0 || !r.stdout || r.stdout.length < 100) {
    throw Object.assign(new Error(`design-diff --probe não respondeu: rc=${r.status} ${(r.stderr || '').slice(0, 200)}`), { naoMedi: true });
  }
  return r.stdout;
}

export function shellRolesDoDono() {
  const r = spawnSync(process.execPath, [DESIGN_DIFF, '--shell-roles'], { encoding: 'utf8' });
  return r.status === 0 ? extrairShellRoles(r.stdout) : {};
}

/** Override por tela (JSON) — ausente = `{}`; ilegível = erro, não silêncio. */
export function lerOverride(slug, dir = DIR_ROLES) {
  const p = join(dir, `${slug}.json`);
  if (!existsSync(p)) return {};
  return JSON.parse(readFileSync(p, 'utf8'));
}

/**
 * Passo `abrir` do override (2026-10-19). A gaveta (drawer/Sheet) só existe DEPOIS do clique,
 * nos dois lados — a produção desmonta o Sheet fechado, o protótipo só monta com estado aberto.
 *   "abrir": { "prod": "<seletor a clicar>", "design": "<seletor>",
 *              "espera": "<seletor que prova que abriu>" | { "prod": "...", "design": "..." } }
 * ou por lado: "prod": { "clicar": "...", "espera": "..." }.
 * Sem `espera` o passo é RECUSADO: sem prova de que abriu, a página fechada passaria por medida
 * da gaveta. Lado sem passo → null (aquele lado não clica nada).
 */
export function passoAbrir(override, lado) {
  const a = override && override.abrir;
  if (!a) return null;
  const v = a[lado];
  if (v == null) return null;
  const clicar = typeof v === 'string' ? v : v && v.clicar;
  const espera = (v && typeof v === 'object' && v.espera) || (typeof a.espera === 'string' ? a.espera : a.espera && a.espera[lado]);
  if (!clicar || typeof clicar !== 'string') throw new Error(`abrir.${lado}: falta o seletor a clicar`);
  if (!espera || typeof espera !== 'string') throw new Error(`abrir.${lado}: falta \`espera\` — sem prova de que abriu, a página fechada passaria por medida da gaveta`);
  return { clicar, espera };
}

/* ═══════════════════════════════════════════════════════════════════════════════════════
 * PLANO — o que o lote VAI fazer, tela a tela (é o que `--dry` imprime)
 * ═════════════════════════════════════════════════════════════════════════════════════ */
export async function montarPlano({ filtro = null, urlForcada = null, baseUrl, lado = 'ambos' }) {
  const report = JSON.parse(readFileSync(REPORT, 'utf8'));
  const telas = selecionarTelas(report, filtro, { incluirComparadas: flag('--incluir-comparadas') });
  const rotas = mapaRotasDoShell(readFileSync(APP_JSX, 'utf8'));
  const contratos = lerContratos();
  const { resolveAncora, caminhoDaAncora, ehDeclaracaoNa } = await import('./ancora.mjs');
  const ancoraDe = async (target) => {
    const r = await resolveAncora(target, { repoRoot: ROOT, stagingDir: COWORK_DIR });
    let ancora = null, declarouNa = false;
    if (r.ok) {
      for (const a of r.ancoras) {
        if (ehDeclaracaoNa(a.valor)) { declarouNa = true; continue; }
        const c = caminhoDaAncora(a.valor, a.raiz || ROOT);
        if (c && existsSync(resolve(a.raiz || ROOT, c))) { ancora = relative(ROOT, resolve(a.raiz || ROOT, c)).replace(/\\/g, '/'); break; }
      }
    }
    return { r, ancora, declarouNa };
  };
  const tokenDe = (t, ancora, override) => {
    const mockupPath = ancora ? join(ROOT, ancora) : join(COWORK_DIR, basename(t.source));
    const mockupSrc = existsSync(mockupPath) ? readFileSync(mockupPath, 'utf8') : '';
    return tokenDaTela(t, { rotas, mockupSrc, override });
  };
  const plano = [];
  for (const t of telas) {
    const slug = slugDaTela(t.id);
    const item = { ...t, slug, dir: relative(ROOT, join(DIR_MEDIDAS, slug)).replace(/\\/g, '/'), problemas: [], problemasDesign: [], problemasProd: [] };
    // `l` diz qual lado o problema impede: com `--lado design` a rota viva não importa, e vice-versa.
    const prob = (l, msg) => { item.problemas.push(msg); if (l !== 'prod') item.problemasDesign.push(msg); if (l !== 'design') item.problemasProd.push(msg); };
    const override = lerOverride(slug);
    // charter → rota viva
    const ch = join(ROOT, charterDe(t.target));
    if (!existsSync(ch)) prob('ambos', 'sem charter ao lado do .tsx');
    const fm = existsSync(ch) ? frontmatter(readFileSync(ch, 'utf8')) : {};
    const rv = rotaViva(urlForcada || fm.page);
    item.rota = rv.rota;
    if (!rv.rota) prob('prod', 'charter sem `page:` — rota viva desconhecida');
    else if (rv.parametrizada) prob('prod', `rota parametrizada (${rv.rota}) — passe --tela X --url /rota/concreta`);
    // âncora resolvível pelo ancora.mjs (com o espelho como staging)
    const { r, ancora, declarouNa } = await ancoraDe(t.target);
    item.ancora = ancora;
    if (!ancora) {
      // Três ausências DIFERENTES — colapsá-las esconde qual é (§5 2026-07-29):
      prob('design', !r.ok ? 'sem charter resolvível pelo ancora.mjs'
        : declarouNa ? 'charter declara `n/a` (nasce do DS) — sem âncora POR DECISÃO; o report lista como anchored, o charter não'
        : !r.ancoras.length ? 'charter sem related_prototype/bundle_source — nada a renderizar do lado design'
        : 'âncora do charter não resolve em arquivo');
    }
    // token do shell — POR TELA (ROTAS da âncora) antes da rota do grupo
    const tk = tokenDe(t, ancora, override);
    item.token = tk.token; item.tokenVia = tk.via;
    if (!tk.token) prob('design', `rota do shell: ${tk.via}`);
    try { item.storage = storageDoOverride(override); } catch (e) { item.storage = []; prob('design', e.message); }
    // identidade (D0)
    item.contrato = override.contrato || contratoDe(t.id, contratos);
    if (!item.contrato) item.avisoD0 = 'sem contrato — identidade da view NÃO provada (âncora pode servir outra tela)';
    item.roles = { prod: { ...ROLES_PADRAO.prod, ...(override.roles?.prod || {}) }, design: { ...ROLES_PADRAO.design, ...(override.roles?.design || {}) } };
    item.shellOverride = override.shell || null;
    // GAVETA: com `abrir` no override, a tela ganha uma SEGUNDA medida, com a gaveta aberta, em
    // `<slug>/gaveta/`. A medida da página fechada não muda — se a gaveta não abrir (no CI pode
    // não haver ordem semeada), só a dela sai NÃO MEDI. Papéis: `roles.<lado>.drawer`.
    try {
      const ab = { prod: passoAbrir(override, 'prod'), design: passoAbrir(override, 'design') };
      item.abrir = ab.prod || ab.design ? ab : null;
    } catch (e) { item.abrir = null; item.abrirErro = e.message; }
    item.urlViva = item.rota ? `${baseUrl}${item.rota}` : null;
    plano.push(item);
  }
  // Sanidade estática: compara o token de cada tela com o das IRMÃS do mesmo módulo — inclusive as
  // que o `--tela` deixou de fora e as já `compared`, porque é contra elas que o design.json colidiria.
  const modulos = new Set(plano.map((p) => p.module));
  const irmas = [];
  for (const s of selecionarTelas(report, null, { incluirComparadas: true })) {
    if (!modulos.has(s.module) || plano.some((p) => p.id === s.id)) continue;
    const { ancora } = await ancoraDe(s.target);
    if (!ancora) continue; // sem âncora a irmã nunca renderiza — não é parceira de colisão
    const ov = lerOverride(slugDaTela(s.id));
    let storage = [];
    try { storage = storageDoOverride(ov); } catch { /* a irmã sai NÃO MEDI pela própria linha do plano */ }
    irmas.push({ id: s.id, token: tokenDe(s, ancora, ov).token, storage });
  }
  const colisoes = colisoesDeRota([...plano.map((p) => ({ id: p.id, token: p.ancora ? p.token : null, storage: p.storage })), ...irmas]);
  for (const p of plano) {
    const c = colisoes.get(p.id);
    if (!c) continue;
    const msg = `rota do GRUPO: route=${c.token} também abre ${c.com.join(', ')} — o design.json sairia igual (declare \`ROTAS\` na âncora, o token ou o \`storage\` da sub-visão no override)`;
    p.problemas.push(msg); p.problemasDesign.push(msg);
  }
  for (const p of plano) {
    const pend = lado === 'design' ? p.problemasDesign : lado === 'prod' ? p.problemasProd : p.problemas;
    p.executavel = pend.length === 0;
  }
  return { plano, bundle: report?.bundle?.id || null, totalAnchored: telas.length };
}

function imprimirPlano({ plano, bundle, totalAnchored }, { baseUrl }) {
  console.log(`PLANO design-diff-lote — ${plano.length} tela(s) anchored selecionada(s) · bundle ${bundle ? bundle.slice(0, 12) : '—'} · vivo em ${baseUrl}\n`);
  for (const p of plano) {
    console.log(`${p.executavel ? '●' : '○'} ${p.id}`);
    console.log(`    fonte    ${p.source}${p.ancora && p.ancora !== 'prototipo-ui/cowork/Wagner/' + basename(p.source) ? `  (âncora: ${p.ancora})` : ''}`);
    console.log(`    shell    ${p.token ? `route=${chaveDaVista(p.token, p.storage || [])} (${p.tokenVia}${p.storage?.length ? ' + storage do override' : ''})` : `— ${p.tokenVia || ''}`}`);
    console.log(`    vivo     ${p.urlViva || '—'}`);
    console.log(`    D0       ${p.contrato || p.avisoD0}`);
    console.log(`    grava    ${p.dir}/{design,prod,resultado}.json`);
    if (p.abrir) console.log(`    gaveta   abre (prod: ${p.abrir.prod ? p.abrir.prod.clicar : '—'} · design: ${p.abrir.design ? p.abrir.design.clicar : '—'}) → ${p.dir}/gaveta/`);
    if (p.abrirErro) console.log(`    ✗ gaveta: ${p.abrirErro}`);
    for (const pr of p.problemas) console.log(`    ✗ ${pr}`);
  }
  const exec = plano.filter((p) => p.executavel).length;
  const semD0 = plano.filter((p) => !p.contrato).length;
  console.log(`\nexecutáveis: ${exec}/${plano.length} · sem rota derivável: ${plano.filter((p) => !p.token).length} · rota parametrizada/sem rota viva: ${plano.filter((p) => !p.rota || rotaViva(p.rota).parametrizada).length}`);
  console.log(`sem contrato D0: ${semD0}`);
  console.log('(nada foi gravado — --dry)');
}

/* ═══════════════════════════════════════════════════════════════════════════════════════
 * RENDER — precisa de playwright + app vivo + rede (fica separado; `--dry` nunca entra aqui)
 * ═════════════════════════════════════════════════════════════════════════════════════ */
const MIME = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.jsx': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.woff2': 'font/woff2', '.woff': 'font/woff', '.svg': 'image/svg+xml', '.png': 'image/png', '.jpg': 'image/jpeg' };

/** Servidor estático do espelho (o shell carrega `x.jsx?v=…` por caminho relativo). */
export function servirEspelho(dir = COWORK_DIR, porta = 0) {
  const raiz = resolve(dir);
  const raizDs = resolve(ROOT, 'prototipo-ui/design-system');
  const srv = createServer((req, res) => {
    const p = decodeURIComponent(String(req.url || '/').split('?')[0]);
    // ADR 0401 E2: o shell referencia `_ds/<slug>/X` (DS bound). O prefixo
    // `/design-system/` era a forma do shell reescrito pelo #7224, revertido pelo #7261 —
    // fica aceito por compatibilidade. A regra de caminho e do `dsRuntimeRelPath`.
    let dsRel = null;
    if (p.startsWith('/_ds/')) {
      try { dsRel = dsRuntimeRelPath(p.slice(1)); } catch { dsRel = null; }
      if (dsRel === null) { res.writeHead(404); res.end('404'); return; }
    } else if (p === '/design-system' || p.startsWith('/design-system/')) {
      dsRel = p.slice('/design-system'.length).replace(/^\//, '');
    }
    const base = dsRel !== null ? raizDs : raiz;
    const relativo = dsRel !== null ? '/' + dsRel : (p === '/' ? '/' + SHELL_HTML : p);
    const abs = resolve(base, '.' + relativo);
    if (!abs.startsWith(base) || !existsSync(abs) || !statSync(abs).isFile()) { res.writeHead(404); res.end('404'); return; }
    res.writeHead(200, { 'content-type': MIME[extname(abs).toLowerCase()] || 'application/octet-stream', 'cache-control': 'no-store' });
    createReadStream(abs).pipe(res);
  });
  return new Promise((ok, ko) => {
    srv.on('error', ko);
    srv.listen(porta, '127.0.0.1', () => ok({ porta: /** @type {any} */ (srv.address()).port, fechar: () => new Promise((r) => { srv.closeAllConnections?.(); srv.close(() => r(null)); }) }));
  });
}

async function esperarEstavel(page, { sinal = null, leituras = 25, passo = 200 } = {}) {
  await page.waitForLoadState('domcontentloaded');
  if (sinal) await page.waitForFunction(sinal, null, { timeout: 15000 }).catch(() => {});
  let anterior = -1;
  for (let i = 0; i < leituras; i++) {
    const atual = await page.evaluate(() => document.querySelectorAll('*').length);
    if (atual === anterior && atual > 0) return atual;
    anterior = atual;
    await page.waitForTimeout(passo);
  }
  throw Object.assign(new Error('DOM não estabilizou — a medida seria retrato de meio-caminho (§5 2026-08-24)'), { naoMedi: true });
}

async function abrirBrowser() {
  let chromium;
  try { ({ chromium } = await import('playwright')); }
  catch { try { ({ chromium } = await import('@playwright/test')); } catch { throw Object.assign(new Error('playwright indisponível — `npm ci` + `npm run e2e:install`'), { naoMedi: true }); } }
  try { return await chromium.launch(); }
  catch (e) { throw Object.assign(new Error(`chromium não instalado: ${String(e.message).slice(0, 160)}`), { naoMedi: true }); }
}

/** Clica e espera a prova de que abriu. Não abriu ⇒ NÃO MEDI, nunca "igual por omissão". */
async function executarAbrir(page, passo) {
  if (!passo) return null;
  const alvo = page.locator(passo.clicar).first();
  try { await alvo.waitFor({ state: 'visible', timeout: 15000 }); }
  catch { throw Object.assign(new Error(`abrir: nada visível casa "${passo.clicar}" — não há o que clicar`), { naoMedi: true }); }
  await alvo.click();
  try { await page.waitForSelector(passo.espera, { state: 'visible', timeout: 15000 }); }
  catch { throw Object.assign(new Error(`abrir: cliquei em "${passo.clicar}" e "${passo.espera}" não apareceu em 15s — a gaveta não abriu`), { naoMedi: true }); }
  // A prova de que abriu pode chegar antes do conteúdo (a produção busca o detalhe por partial
  // reload, com esqueleto): sem estabilizar, a sonda fotografaria o meio do caminho.
  await esperarEstavel(page);
  return passo;
}

async function medirLado(page, { probe, roles, shell, tema }) {
  if (tema) {
    await page.evaluate(([src, t]) => (new Function('return ' + src)())(document, t), [aplicarMarcasTema.toString(), tema]);
    // Espera a TRANSIÇÃO de tema acabar, em vez de 300ms fixos: medido em 01/12/2026, a troca
    // para o escuro ainda corria depois disso e o retrato saía com cor do meio do caminho.
    try {
      await page.waitForFunction(() => !document.getAnimations
        || !document.getAnimations().some((a) => a.playState === 'running' && a.constructor && a.constructor.name === 'CSSTransition'), null, { timeout: 5000 });
    } catch { throw Object.assign(new Error(`tema ${tema}: a transição não terminou em 5s`), { naoMedi: true }); }
  }
  await page.evaluate(({ r, s }) => { window.__DD_ROLES = r; if (s) window.__SB_ROLES = s; }, { r: roles, s: shell || null });
  // A sonda é síncrona e lê document.fonts no instante: sem esperar, fonte ainda baixando sai
  // como "carregando" (NÃO MEDI). Teto de 10s — fonte que não chega nisso é a que deu 404.
  await page.evaluate(() => (document.fonts ? Promise.race([document.fonts.ready, new Promise((ok) => setTimeout(ok, 10000))]) : null)).catch(() => {});
  return page.evaluate(probe);
}

async function renderDesign(browser, { porta, token, storage = [], idEsperado, probe, roles, shell, tema, abrir = null }) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  try {
    await ctx.addInitScript(({ t, st }) => { try { localStorage.setItem('oimpresso.route', t); for (const [k, v] of st) localStorage.setItem(k, v); } catch { /* sem storage */ } }, { t: token, st: storage });
    const page = await ctx.newPage();
    await page.goto(`http://127.0.0.1:${porta}/${SHELL_HTML}`, { waitUntil: 'domcontentloaded' });
    await esperarEstavel(page, { sinal: () => window.__oiLazyDone === true });
    const rotaAtiva = await page.evaluate(() => { try { return localStorage.getItem('oimpresso.route'); } catch { return null; } });
    if (rotaAtiva !== token) throw Object.assign(new Error(`o shell não ficou em route=${token} (ficou em ${rotaAtiva})`), { naoMedi: true });
    // Sub-visão: o módulo regrava a própria chave ao montar — se não ficou no valor pedido, abriu outra.
    const lidas = await page.evaluate((ks) => ks.map((k) => { try { return localStorage.getItem(k); } catch { return null; } }), storage.map(([k]) => k));
    const fora = storage.map(([k, v], i) => (lidas[i] === v ? null : `${k}=${v} (ficou ${lidas[i]})`)).filter(Boolean);
    if (fora.length) throw Object.assign(new Error(`o shell não ficou na sub-visão: ${fora.join(', ')}`), { naoMedi: true });
    // Vista que se declara (`data-page`) tem de ser ESTA tela — senão a rota abriu outra.
    const dp = await page.evaluate(() => document.querySelector('[data-page]')?.getAttribute('data-page') || null);
    if (dp && idEsperado && dp !== idEsperado) throw Object.assign(new Error(`a vista declara data-page="${dp}", não ${idEsperado}`), { naoMedi: true });
    await executarAbrir(page, abrir);
    return await medirLado(page, { probe, roles, shell, tema });
  } finally { await ctx.close(); }
}

async function renderVivo(browser, { baseUrl, rota, userId, cookie, probe, roles, shell, tema, abrir = null }) {
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  try {
    const page = await ctx.newPage();
    if (cookie) {
      const [name, ...rest] = String(cookie).split('=');
      await ctx.addCookies([{ name: name.trim(), value: rest.join('='), url: baseUrl }]);
      await page.goto(`${baseUrl}${rota}`, { waitUntil: 'domcontentloaded' });
    } else {
      // `&t=` só é exigido quando o alvo roda em `staging` (rota pública na internet —
      // routes/web.php). Em `local`/`testing` a env não existe e a URL sai igual à de antes.
      const segredo = process.env.VISREG_LOGIN_TOKEN || '';
      const qs = `?to=${encodeURIComponent(rota)}` + (segredo ? `&t=${encodeURIComponent(segredo)}` : '');
      await page.goto(`${baseUrl}${LOGIN_PATH}/${userId}${qs}`, { waitUntil: 'domcontentloaded' });
    }
    await page.waitForLoadState('networkidle').catch(() => {});
    await esperarEstavel(page);
    const url = page.url();
    if (/\/login(?:[/?#]|$)/.test(url)) throw Object.assign(new Error(`login falhou — caiu em ${url} (sem /_visreg-login no alvo? passe DESIGN_DIFF_COOKIE)`), { naoMedi: true });
    const componente = await page.evaluate(() => { try { return JSON.parse(document.getElementById('app')?.getAttribute('data-page') || 'null')?.component || null; } catch { return null; } });
    await executarAbrir(page, abrir);
    const snap = await medirLado(page, { probe, roles, shell, tema });
    return { snap, meta: { urlFinal: url, componenteInertia: componente } };
  } finally { await ctx.close(); }
}

function compararTela(dir, contrato, escopo = 'tela') {
  const args = [DESIGN_DIFF, '--compare', join(dir, 'prod.json'), join(dir, 'design.json'), '--json', escopo === 'drawer' ? '--check-drawer' : '--check'];
  if (contrato) args.push('--contrato', join(ROOT, contrato));
  const r = spawnSync(process.execPath, args, { encoding: 'utf8', cwd: ROOT });
  return interpretarCompare({ status: r.status, stdout: r.stdout, stderr: r.stderr }, { escopo });
}

/** A página FECHADA não leva os papéis da gaveta — senão ganharia uma linha "gaveta fechada". */
export const semGaveta = (roles) => { const { drawer, ...resto } = roles || {}; return resto; };

/**
 * A SEGUNDA medida da tela: gaveta aberta, só com `title` (referência dos tokens) e `drawer`.
 * Grava em `<slug>/gaveta/` e compara com `--check-drawer`. Shell e papéis da página ficam fora:
 * já saíram na medida da página fechada, e repeti-los aqui duplicaria cada divergência.
 */
async function medirGaveta(p, { lado, fazDesign, fazProd, browser, espelho, probe, baseUrl, userId, cookie, tema, sha, sufixo = null }) {
  const dirG = sufixo ? join(DIR_MEDIDAS, p.slug, sufixo, 'gaveta') : join(DIR_MEDIDAS, p.slug, 'gaveta');
  const g = { id: `${p.id} · gaveta`, module: p.module, source: p.source, target: p.target, token: p.token, lado, contrato: p.contrato || null, compare: null, veredito: null, motivo: '', medido: false, gaveta: true, dirAbs: dirG };
  if (p.abrirErro) { g.veredito = 'NÃO MEDI'; g.motivo = p.abrirErro; console.log(`○ ${g.id} — NÃO MEDI: ${g.motivo}`); return g; }
  mkdirSync(dirG, { recursive: true });
  g.tentado = true;
  const soGaveta = (r) => ({ title: r.title, drawer: r.drawer });
  try {
    if (fazDesign) {
      const d = await renderDesign(browser, { porta: espelho.porta, token: p.token, storage: p.storage || [], idEsperado: p.id, probe, roles: soGaveta(p.roles.design), shell: null, tema, abrir: p.abrir.design });
      const txt = JSON.stringify(d, null, 2) + '\n';
      writeFileSync(join(dirG, 'design.json'), txt);
      g.designSha = sha(txt);
    }
    if (fazProd) {
      const { snap, meta } = await renderVivo(browser, { baseUrl, rota: p.rota, userId, cookie, probe, roles: soGaveta(p.roles.prod), shell: null, tema, abrir: p.abrir.prod });
      const txt = JSON.stringify(snap, null, 2) + '\n';
      writeFileSync(join(dirG, 'prod.json'), txt);
      g.prodSha = sha(txt);
      g.meta = meta;
    }
    g.medido = true;
    if (fazDesign && fazProd) {
      g.compare = compararTela(dirG, null, 'drawer');
      const ig = (g.compare.rows || []).find((r) => r.campo === 'drawer.iguais');
      console.log(`${g.compare.rc === 0 ? '●' : g.compare.rc === 1 ? '▲' : '⚠'} ${g.id} — ${g.compare.veredito}${ig ? ` · ${ig.prod} iguais` : ''}${g.compare.motivo ? ` — ${g.compare.motivo}` : ''}`);
    } else {
      g.veredito = `MEDIDO · só ${lado} (sem comparação)`;
      console.log(`● ${g.id} — ${g.veredito}`);
    }
  } catch (e) {
    g.veredito = e.naoMedi ? 'NÃO MEDI' : 'ERRO';
    g.motivo = String(e.message).slice(0, 220);
    console.log(`○ ${g.id} — ${g.veredito}: ${g.motivo}`);
  }
  return g;
}

async function rodarLote(planoObj, { baseUrl, userId, cookie, tema, lado = 'ambos', sufixo = null }) {
  const { plano, bundle } = planoObj;
  const fazDesign = lado !== 'prod', fazProd = lado !== 'design';
  const probe = sondaCanonica();
  const shellPadrao = shellRolesDoDono();
  const browser = await abrirBrowser();
  const espelho = fazDesign ? await servirEspelho() : null;
  const resultados = [];
  const sha = (txt) => createHash('sha256').update(txt).digest('hex');
  try {
    for (const p of plano) {
      const dir = sufixo ? join(DIR_MEDIDAS, p.slug, sufixo) : join(DIR_MEDIDAS, p.slug);
      const item = { id: p.id, module: p.module, source: p.source, target: p.target, token: p.token, lado, contrato: p.contrato || null, compare: null, veredito: null, motivo: '', medido: false, dirAbs: dir };
      if (!p.executavel) { item.veredito = 'NÃO MEDI'; item.motivo = (lado === 'design' ? p.problemasDesign : lado === 'prod' ? p.problemasProd : p.problemas).join('; '); resultados.push(item); console.log(`○ ${p.id} — ${item.motivo}`); continue; }
      mkdirSync(dir, { recursive: true });
      item.tentado = true;
      const shell = { prod: p.shellOverride?.prod || shellPadrao.prod || null, design: p.shellOverride?.design || shellPadrao.design || null };
      try {
        if (fazDesign) {
          const design = await renderDesign(browser, { porta: espelho.porta, token: p.token, storage: p.storage || [], idEsperado: p.id, probe, roles: semGaveta(p.roles.design), shell: shell.design, tema });
          const txt = JSON.stringify(design, null, 2) + '\n';
          writeFileSync(join(dir, 'design.json'), txt);
          item.designSha = sha(txt);
        }
        if (fazProd) {
          const { snap: prod, meta } = await renderVivo(browser, { baseUrl, rota: p.rota, userId, cookie, probe, roles: semGaveta(p.roles.prod), shell: shell.prod, tema });
          const txt = JSON.stringify(prod, null, 2) + '\n';
          writeFileSync(join(dir, 'prod.json'), txt);
          item.prodSha = sha(txt);
          item.meta = meta;
        }
        item.medido = true;
        if (fazDesign && fazProd) {
          item.compare = compararTela(dir, p.contrato);
          console.log(`${item.compare.rc === 0 ? '●' : item.compare.rc === 1 ? '✗' : '⚠'} ${p.id} — ${item.compare.veredito}${item.compare.bugs != null ? ` · bugs=${item.compare.bugs} shell=${item.compare.shell}` : ''}${item.compare.motivo ? ` — ${item.compare.motivo}` : ''}`);
        } else {
          // Um lado só: o arquivo do OUTRO lado em disco não é deste run — sem comparação, e o
          // resultado.json diz isso em vez de descrever um par que não foi medido junto (_saida-A1 §4).
          item.veredito = `MEDIDO · só ${lado} (sem comparação)`;
          console.log(`● ${p.id} — ${item.veredito} · sha ${(item.designSha || item.prodSha).slice(0, 12)}`);
        }
      } catch (e) {
        item.veredito = e.naoMedi ? 'NÃO MEDI' : 'ERRO';
        item.motivo = String(e.message).slice(0, 220);
        console.log(`○ ${p.id} — ${item.veredito}: ${item.motivo}`);
      }
      resultados.push(item);
      if (p.abrir || p.abrirErro) resultados.push(await medirGaveta(p, { lado, fazDesign, fazProd, browser, espelho, probe, baseUrl, userId, cookie, tema, sha, sufixo }));
    }
  } finally {
    await browser.close();
    if (espelho) await espelho.fechar();
  }
  // Sanidade MEDIDA (A-LOTE): duas telas do mesmo módulo com o mesmo design.json = não medi nenhuma.
  // (a gaveta é outro ESTADO da mesma tela, não outra tela — fica fora da colisão)
  const iguais = colisoesDeHash(resultados.filter((r) => r.medido && !r.gaveta).map((r) => ({ id: r.id, module: r.module, sha: r.designSha })));
  for (const r of resultados) {
    const com = iguais.get(r.id);
    if (!com) continue;
    r.medido = false; r.compare = null; r.veredito = 'NÃO MEDI';
    r.motivo = `design.json byte-idêntico ao de ${com.join(', ')} — a rota abriu a mesma vista`;
    console.log(`○ ${r.id} — NÃO MEDI: ${r.motivo}`);
  }
  for (const r of resultados) {
    if (!r.tentado) continue;
    const { tentado, ...registro } = r;
    const { dirAbs, ...semDir } = registro;
    writeFileSync(join(dirAbs, 'resultado.json'), JSON.stringify({ ...semDir, medidoEm: new Date().toISOString(), baseUrl: fazProd ? baseUrl : null, bundle }, null, 2) + '\n');
  }
  mkdirSync(DIR_MEDIDAS, { recursive: true });
  const resumoArq = sufixo ? join(DIR_MEDIDAS, `RESUMO-${sufixo}.md`) : RESUMO;
  writeFileSync(resumoArq, gerarResumo(resultados, { baseUrl, bundle, geradoEm: new Date().toISOString() }));
  console.log(`\nRESUMO: ${relative(ROOT, resumoArq).replace(/\\/g, '/')}`);
  const naoMedi = resultados.filter((r) => !r.medido || r.compare && (r.compare.veredito === 'NÃO MEDI' || r.compare.rc === 2 && !r.compare.rows)).length;
  // Gaveta divergente é `a classificar`, não bug: não muda o exit 1 do lote.
  const bugs = resultados.filter((r) => r.compare && r.compare.rc === 1 && !r.gaveta).length;
  return naoMedi ? 2 : bugs ? 1 : 0;
}

/* ═══════════════════════════════════════════════════════════════════════════════════════
 * SELFTEST — hermético (fixtures em memória + tmp), sem browser, sem app vivo
 * ═════════════════════════════════════════════════════════════════════════════════════ */
async function selftest() {
  const checks = [];
  const ok = (nome, cond, detalhe = '') => checks.push({ nome, ok: !!cond, detalhe });

  ok('idDaTela: núcleo', idDaTela('resources/js/Pages/Compras/Index.tsx') === 'Compras/Index');
  ok('idDaTela: módulo nWidart', idDaTela('Modules/Forja/Resources/js/Pages/Forja/Trabalho/Index.tsx') === 'Forja/Trabalho/Index');
  ok('idDaTela: sem /Pages/ → null', idDaTela('resources/js/Components/x.tsx') === null);
  ok('slugDaTela: / vira --', slugDaTela('Forja/Trabalho/Index') === 'Forja--Trabalho--Index');
  ok('charterDe: ao lado do .tsx', charterDe('resources/js/Pages/Backup/Index.tsx') === 'resources/js/Pages/Backup/Index.charter.md');
  ok('rotaViva: rota simples', JSON.stringify(rotaViva('/compras')) === '{"rota":"/compras","parametrizada":false}');
  ok('rotaViva: {id} é parametrizada', rotaViva('/oficina-auto/os/{id}').parametrizada === true);
  ok('rotaViva: vazio → null', rotaViva('').rota === null);
  // 2026-10-13: prosa depois da rota não entra na URL (o lote mediu página errada com ela).
  ok('rotaViva: prosa depois da rota fica fora', rotaViva("/cliente (canon) · /contacts (legacy dual-render via config('x'))").rota === '/cliente');
  ok('rotaViva: comentário # fica fora', rotaViva('/kb/nodes  # drawer concept').rota === '/kb/nodes');
  ok('rotaViva: 2 rotas com · → a 1ª', rotaViva('/import-products · /import-opening-stock').rota === '/import-products');
  ok('rotaViva: parametrizada com prosa', rotaViva('/cliente/{id} (canon) · /contacts/{id}').parametrizada === true);
  ok('rotaViva: "n/a — …" não é rota', rotaViva('n/a — componente do Shell').rota === null);
  ok('rotaViva: entre aspas', rotaViva('"/compras"').rota === '/compras');

  const report = { screens: [
    { source: 'a-page.jsx', target: 'resources/js/Pages/A/Index.tsx', module: 'A', lifecycleState: 'anchored' },
    { source: 'b-page.jsx', target: 'resources/js/Pages/B/Index.tsx', module: 'B', lifecycleState: 'applied' },
    { source: 'c-page.jsx', target: 'Modules/C/Resources/js/Pages/C/Sub/Index.tsx', module: 'C', lifecycleState: 'anchored' },
  ] };
  const sel = selecionarTelas(report).map((t) => t.id).sort().join();
  ok('selecionarTelas: só anchored (applied fica fora), núcleo + módulo', sel === 'A/Index,C/Sub/Index', sel);
  ok('selecionarTelas: filtro Mod/Tela', selecionarTelas(report, 'A/Index').length === 1 && selecionarTelas(report, 'A/Index')[0].id === 'A/Index');
  ok('selecionarTelas: filtro por sufixo de módulo', selecionarTelas(report, 'Sub/Index')[0]?.id === 'C/Sub/Index');
  ok('selecionarTelas: filtro que não casa → vazio', selecionarTelas(report, 'Z/Index').length === 0);

  const appFx = [
    'if (route === "backup") content = <window.BackupPage destino={x} />;else',
    'if (route === "fila" || route === "acabamento" || route === "expedicao") content = <window.ProducaoPage />;else',
    'if (route === "vendas") content = <window.VendasModule />;else',
    'if (typeof route === "string" && route.indexOf("cmp-") === 0) content = <window.ComprasExtrasPage view={route} />;else',
    'if (typeof route === "string" && ["fin-receber", "fin-pagar"].indexOf(route) >= 0) content = <window.FinanceiroLegadoPage view={route} />;else',
    'if (route === "repair" || (typeof route === "string" && route.indexOf("rep-") === 0)) content = <window.RepairPage view={route} />;else',
  ].join('\n');
  const rotas = mapaRotasDoShell(appFx);
  const porComp = Object.fromEntries(rotas.map((r) => [r.componente, r]));
  ok('mapaRotasDoShell: token exato', porComp.BackupPage?.tokens.join() === 'backup');
  ok('mapaRotasDoShell: vários tokens no OR', porComp.ProducaoPage?.tokens.join() === 'fila,acabamento,expedicao');
  ok('mapaRotasDoShell: só prefixo', porComp.ComprasExtrasPage?.tokens.length === 0 && porComp.ComprasExtrasPage?.prefixos.join() === 'cmp-');
  ok('mapaRotasDoShell: lista .indexOf(route)', porComp.FinanceiroLegadoPage?.tokens.join() === 'fin-receber,fin-pagar');
  ok('mapaRotasDoShell: token + prefixo juntos', porComp.RepairPage?.tokens.join() === 'repair' && porComp.RepairPage?.prefixos.join() === 'rep-');
  ok('definicoesDoMockup: pega window.X = e deduplica', definicoesDoMockup('window.BackupPage = () => 1; window.BackupPage = 2; window.Util = {}').join() === 'BackupPage,Util');
  // BITE-TEST do conserto de 2026-09-18 — a forma (b) cegava 64 de 134 telas, incl. as 7 da Jana.
  // Reverter o `definicoesDoMockup` pra só `window.X =` derruba os 3 asserts abaixo.
  ok('definicoesDoMockup: pega Object.assign(window, {…}) shorthand (o caso da Jana)',
    definicoesDoMockup('Object.assign(window, { JanaPage, JmTabs, JmMemoria });').join() === 'JanaPage,JmTabs,JmMemoria');
  ok('definicoesDoMockup: pega `X: valor` dentro do Object.assign',
    definicoesDoMockup('Object.assign(window, { APage: foo, BPage: () => 1 });').join() === 'APage,BPage');
  ok('definicoesDoMockup: as DUAS formas no mesmo arquivo, sem duplicar',
    definicoesDoMockup('window.APage = 1; Object.assign(window, { APage, BPage });').join() === 'APage,BPage');
  // CONTROLE NEGATIVO: `Object.assign` em OUTRO alvo não publica em window (seria FP).
  ok('definicoesDoMockup: CONTROLE — Object.assign(outroAlvo, …) NÃO conta',
    definicoesDoMockup('Object.assign(opts, { NaoEhPagina });').length === 0);
  ok('tokenDoMockup: pelo componente definido no arquivo', JSON.stringify(tokenDoMockup('backup-page.jsx', { rotas, mockupSrc: 'window.BackupPage = () => null;' })) === '{"token":"backup","via":"window.BackupPage"}');
  ok('tokenDoMockup: fallback basename (vendas-page → vendas, componente em OUTRO arquivo)', tokenDoMockup('vendas-page.jsx', { rotas, mockupSrc: 'window.VendasListPage = 1;' }).token === 'vendas');
  const soPref = tokenDoMockup('compras-extras.jsx', { rotas, mockupSrc: 'window.ComprasExtrasPage = 1;' });
  ok('tokenDoMockup: só prefixo NÃO inventa token', soPref.token === null && /prefixo cmp-/.test(soPref.via));
  ok('tokenDoMockup: nada → null com motivo', tokenDoMockup('zzz-page.jsx', { rotas, mockupSrc: '' }).via === 'sem rota derivável');
  const rotasPg = [...rotas, { componente: 'PaymentGatewaysPage', tokens: ['payment-gateways'], prefixos: [] }, { componente: 'BladePage', tokens: ['blade'], prefixos: [] }];
  ok('tokenDoMockup: adaptador de prefixo (PG_XPage → XPage)', tokenDoMockup('pg-payment-gateways-page.jsx', { rotas: rotasPg, mockupSrc: 'window.PG_PaymentGatewaysPage = 1;' }).token === 'payment-gateways');
  ok('CONTROLE adaptador: sufixo solto NÃO casa (VendaBladePage ≠ BladePage)', tokenDoMockup('venda-blade.jsx', { rotas: rotasPg, mockupSrc: 'window.VendaBladePage = 1;' }).token === null);
  // contra o app.jsx REAL: as duas formas que o lote precisa cobrir hoje
  const rotasReais = mapaRotasDoShell(readFileSync(APP_JSX, 'utf8'));
  ok('app.jsx real: backup-page.jsx → route=backup', tokenDoMockup('backup-page.jsx', { rotas: rotasReais, mockupSrc: readFileSync(join(COWORK_DIR, 'backup-page.jsx'), 'utf8') }).token === 'backup');
  ok('app.jsx real: vendas-page.jsx → route=vendas (por basename)', tokenDoMockup('vendas-page.jsx', { rotas: rotasReais, mockupSrc: readFileSync(join(COWORK_DIR, 'vendas-page.jsx'), 'utf8') }).token === 'vendas');
  ok('app.jsx real: ≥ 60 rotas derivadas', rotasReais.length >= 60, `n=${rotasReais.length}`);
  ok('app.jsx real: nenhum token "string" (typeof route === "string" não é rota)', !rotasReais.some((r) => r.tokens.includes('string')));
  ok('app.jsx real: pg-payment-gateways-page.jsx → payment-gateways (via adaptador)', tokenDoMockup('pg-payment-gateways-page.jsx', { rotas: rotasReais, mockupSrc: readFileSync(join(COWORK_DIR, 'pg-payment-gateways-page.jsx'), 'utf8') }).token === 'payment-gateways');

  // A-LOTE (2026-10-06): rota POR TELA, sanidade de rota e de hash, `--lado`.
  const rotasFx = 'const X = 1;\nconst ROTAS = {\n  "repair": { page: "R/Dash", aba: "p" },\n  "rep-painel": { page: "R/Dash" },\n  "rep-lista": { page: "R/Index", aba: "l" },\n};\nconst Y = { "fora": { page: "R/Fora" } };';
  const tabFx = rotasDaAncora(rotasFx);
  ok('rotasDaAncora: page → primeiro token', tabFx.get('R/Dash') === 'repair' && tabFx.get('R/Index') === 'rep-lista');
  ok('rotasDaAncora: não lê fora do bloco ROTAS', !tabFx.has('R/Fora'));
  ok('rotasDaAncora: âncora sem ROTAS → null', rotasDaAncora('window.SuperadminPage = 1;') === null);
  const rotasGrupo = [{ componente: 'SuperadminPage', tokens: ['superadmin', 'sa-negocios'], prefixos: [] }];
  ok('tokenDaTela: ROTAS ganha da rota do grupo', tokenDaTela({ id: 'R/Index', source: 'r-page.jsx' }, { rotas: [{ componente: 'RPage', tokens: ['repair'], prefixos: [] }], mockupSrc: 'window.RPage = 1;\n' + rotasFx }).token === 'rep-lista');
  ok('tokenDaTela MORDE: ROTAS sem a page desta tela → null (não cai no grupo)', tokenDaTela({ id: 'R/Outra', source: 'r-page.jsx' }, { rotas: [{ componente: 'RPage', tokens: ['repair'], prefixos: [] }], mockupSrc: 'window.RPage = 1;\n' + rotasFx }).token === null);
  ok('tokenDaTela: sem_vista → null com o motivo (não cai no grupo)', (() => { const r = tokenDaTela({ id: 'superadmin/Negocios/Index', source: 'superadmin-page.jsx' }, { rotas: rotasGrupo, mockupSrc: 'window.SuperadminPage = 1;', override: { sem_vista: 'motivo X' } }); return r.token === null && r.via.includes('motivo X'); })());
  ok('tokenDaTela MORDE: sem_vista vazio não desliga a derivação', tokenDaTela({ id: 'superadmin/Negocios/Index', source: 'superadmin-page.jsx' }, { rotas: rotasGrupo, mockupSrc: 'window.SuperadminPage = 1;', override: { sem_vista: '  ' } }).token === 'superadmin');
  ok('tokenDaTela: override ganha de tudo', tokenDaTela({ id: 'R/Index', source: 'r-page.jsx' }, { rotas: [], mockupSrc: rotasFx, override: { token: 'x' } }).token === 'x');
  ok('tokenDaTela: sem ROTAS → derivação do app.jsx (rota do grupo)', tokenDaTela({ id: 'superadmin/Negocios/Index', source: 'superadmin-page.jsx' }, { rotas: rotasGrupo, mockupSrc: 'window.SuperadminPage = 1;' }).token === 'superadmin');
  const colR = colisoesDeRota([{ id: 'S/A', token: 'superadmin' }, { id: 'S/B', token: 'superadmin' }, { id: 'S/C', token: 'sa-c' }, { id: 'S/D', token: null }]);
  ok('colisoesDeRota MORDE: duas telas no mesmo token', colR.get('S/A')?.com.join() === 'S/B' && colR.get('S/B')?.token === 'superadmin');
  ok('colisoesDeRota CONTROLE: token próprio e token nulo não colidem', !colR.has('S/C') && !colR.has('S/D'));
  ok('colisoesDeRota: mesma tela repetida não colide consigo', colisoesDeRota([{ id: 'S/A', token: 't' }, { id: 'S/A', token: 't' }]).size === 0);
  // SUB-VISÃO (2026-11-04): Sells/Caixa/Index = route=vendas + oimpresso.vendas.sub=caixa.
  const stCaixa = storageDoOverride({ storage: { 'oimpresso.vendas.sub': 'caixa' } });
  const colSub = colisoesDeRota([{ id: 'Sells/Index', token: 'vendas' }, { id: 'Sells/Caixa/Index', token: 'vendas', storage: stCaixa }]);
  ok('colisoesDeRota: sub-visão (token + storage) não colide com a lista do mesmo token', colSub.size === 0);
  const colSub2 = colisoesDeRota([{ id: 'V/A', token: 'vendas', storage: stCaixa }, { id: 'V/B', token: 'vendas', storage: storageDoOverride({ storage: { 'oimpresso.vendas.sub': 'caixa' } }) }]);
  ok('colisoesDeRota MORDE: duas telas na MESMA sub-visão colidem', colSub2.get('V/A')?.token === 'vendas + oimpresso.vendas.sub=caixa');
  ok('storageDoOverride: sem storage → [] · pares ordenados por chave', storageDoOverride({}).length === 0 && storageDoOverride({ storage: { b: '1', a: '2' } }).map(([k]) => k).join() === 'a,b');
  const recusa = (o) => { try { storageDoOverride(o); return false; } catch { return true; } };
  ok('storageDoOverride MORDE: oimpresso.route, valor não-string e array são recusados',
    recusa({ storage: { 'oimpresso.route': 'x' } }) && recusa({ storage: { k: 1 } }) && recusa({ storage: ['k'] }));
  const ovCaixa = lerOverride('Sells--Caixa--Index');
  ok('override real: Sells/Caixa/Index abre a sub "caixa" do VendasModule', chaveDaVista('vendas', storageDoOverride(ovCaixa)) === 'vendas + oimpresso.vendas.sub=caixa');
  ok('espelho real: VendasModule aceita "caixa" como sub persistida',
    /ALLOWED = \[[^\]]*"caixa"/.test(readFileSync(join(COWORK_DIR, 'vendas-extras.jsx'), 'utf8')));
  const colH = colisoesDeHash([{ id: 'M/A', module: 'M', sha: 'h1' }, { id: 'M/B', module: 'M', sha: 'h1' }, { id: 'M/C', module: 'M', sha: 'h2' }, { id: 'N/A', module: 'N', sha: 'h2' }]);
  ok('colisoesDeHash MORDE: mesmo módulo, mesmo sha', colH.get('M/A')?.join() === 'M/B' && colH.has('M/B'));
  ok('colisoesDeHash CONTROLE: sha diferente, ou outro módulo, não colide', !colH.has('M/C') && !colH.has('N/A'));
  ok('ladoDe: default ambos · aceita design/prod', ladoDe(null) === 'ambos' && ladoDe('design') === 'design' && ladoDe('prod') === 'prod');
  ok('ladoDe MORDE: valor fora da lista → null', ladoDe('vivo') === null);
  ok('temasDe: sem flag → [null] (não força tema)', JSON.stringify(temasDe(null)) === '[null]');
  ok('temasDe: ambos · claro,escuro · dark', JSON.stringify(temasDe('ambos')) === '["light","dark"]' && JSON.stringify(temasDe('claro, escuro')) === '["light","dark"]' && JSON.stringify(temasDe('dark')) === '["dark"]');
  ok('temasDe: repetido conta uma vez', JSON.stringify(temasDe('dark,escuro')) === '["dark"]');
  ok('temasDe MORDE: valor fora da lista → null', temasDe('sepia') === null && temasDe('light,sepia') === null);
  {
    // Documento mínimo: o html e um .cockpit interno, como na produção.
    const fazEl = () => { const a = {}, cls = new Set(); return { a, cls, setAttribute: (k, v) => { a[k] = v; }, classList: { toggle: (c, on) => (on ? cls.add(c) : cls.delete(c)) } }; };
    const html = fazEl(), cockpit = fazEl();
    const doc = { documentElement: html, querySelectorAll: (sel) => (sel === '.cockpit' ? [cockpit] : []) };
    aplicarMarcasTema(doc, 'dark');
    const tres = html.a['data-theme'] === 'dark' && html.cls.has('dark') && cockpit.a['data-theme'] === 'dark';
    aplicarMarcasTema(doc, 'light');
    const volta = html.a['data-theme'] === 'light' && !html.cls.has('dark') && cockpit.a['data-theme'] === 'light';
    ok('aplicarMarcasTema: as TRÊS marcas (classe e data-theme no html, data-theme no .cockpit)', tres);
    ok('aplicarMarcasTema: volta ao claro tirando a classe dark', volta);
    // Controle: o comportamento antigo (só o html) deixa o .cockpit no tema anterior.
    const html2 = fazEl(), cockpit2 = fazEl();
    html2.setAttribute('data-theme', 'dark'); html2.classList.toggle('dark', true);
    ok('aplicarMarcasTema CONTROLE: marcar só o html deixa o .cockpit sem tema', cockpit2.a['data-theme'] === undefined);
    // Roda pelo mesmo caminho do browser (toString + new Function), que é como o medirLado a usa.
    const html3 = fazEl(), cockpit3 = fazEl();
    (new Function('return ' + aplicarMarcasTema.toString())())({ documentElement: html3, querySelectorAll: () => [cockpit3] }, 'dark');
    ok('aplicarMarcasTema: funciona serializada (toString + new Function)', cockpit3.a['data-theme'] === 'dark' && html3.cls.has('dark'));
  }
  const repSrc = readFileSync(join(COWORK_DIR, 'repair-page.jsx'), 'utf8');
  const repTab = rotasDaAncora(repSrc);
  ok('espelho real: repair-page.jsx tem ROTAS por tela', !!repTab && repTab.get('Repair/Index') === 'rep-reparos' && repTab.get('Repair/Status/Index') === 'rep-status');
  ok('espelho real: as 6 telas medidas do Repair abrem 6 rotas distintas',
    new Set(['Repair/Dashboard/Index', 'Repair/DeviceModels/Index', 'Repair/Index', 'Repair/JobSheet/Index', 'Repair/ProducaoOficina/Index', 'Repair/Status/Index'].map((p) => repTab.get(p))).size === 6);

  ok('contratoDe: casa pelo campo tela',contratoDe('Backup/Index', [{ path: 'x.json', tela: 'Backup/Index' }]) === 'x.json');
  ok('contratoDe: sem casamento → null (não inventa D0)', contratoDe('Q/Index', [{ path: 'x.json', tela: 'Backup/Index' }]) === null);
  const contratosReais = lerContratos();
  ok('lerContratos real: Backup/Index tem contrato', contratoDe('Backup/Index', contratosReais) === 'governance/design/contracts/backup.contract.json');

  // D0 exige COPY, não só arquivo. Sem estes 4, gerar esqueleto em massa silenciaria o aviso
  // sem provar identidade — e o `gerar-contrato.mjs` emite exatamente esse esqueleto.
  ok('D0: contrato com copy prova identidade',
    contratoProvaIdentidade({ tela: 'X/Index', secoes: [{ id: 'topo', copy: ['Backup'] }] }) === true);
  ok('D0 MORDE: esqueleto (secoes sem copy) NÃO prova',
    contratoProvaIdentidade({ tela: 'X/Index', secoes: [{ id: 'topo' }, { id: 'lista', copy: [] }] }) === false);
  ok('D0 MORDE: copy só de espaço em branco NÃO prova',
    contratoProvaIdentidade({ tela: 'X/Index', secoes: [{ id: 'topo', copy: ['   ', ''] }] }) === false);
  ok('D0: sem secoes → não prova (e não estoura)',
    contratoProvaIdentidade({ tela: 'X/Index' }) === false);
  // CONTROLE NEGATIVO: o aperto não pode derrubar o caso bom que já existia acima.
  ok('D0 controle: os 2 esqueletos do repo saíram, o resto ficou',
    contratosReais.length > 0 && !contratosReais.some((c) => /essentials-metas|patrimonio-index/.test(c.path)));

  const jsonOk = JSON.stringify({ bugs: 0, shell: 0, sameTheme: true, rows: [{ dim: 'D2', veredito: 'IGUAL' }, { dim: 'D4', veredito: 'SEM-DADO' }] });
  const jsonBug = JSON.stringify({ bugs: 2, shell: 1, sameTheme: true, rows: [{ dim: 'D8', veredito: 'DIVERGE (bug)' }, { dim: 'D8', veredito: 'DIVERGE (bug)' }, { dim: 'SHELL', veredito: 'DIVERGE (a classificar)' }] });
  const c0 = interpretarCompare({ status: 0, stdout: jsonOk, stderr: '' });
  ok('interpretarCompare: rc0 → IGUAL, bugs 0, D2 igual, D4 sem-dado', c0.veredito === 'IGUAL' && c0.bugs === 0 && c0.porDim.D2.igual === 1 && c0.porDim.D4.semDado === 1);
  const c1 = interpretarCompare({ status: 1, stdout: jsonBug, stderr: '' });
  ok('interpretarCompare: rc1 → DIVERGE (bug), conta por dim', c1.veredito === 'DIVERGE (bug)' && c1.porDim.D8.bug === 2 && c1.porDim.SHELL.diverge === 1 && c1.porDim.SHELL.bug === 0);
  const c2 = interpretarCompare({ status: 2, stdout: jsonOk, stderr: '⛔ NÃO MEDI — o lado design veio do espelho local' });
  ok('interpretarCompare: rc2 COM relatório → NÃO MEDI com motivo (não vira IGUAL)', c2.veredito === 'NÃO MEDI' && c2.bugs === 0 && /espelho local/.test(c2.motivo));
  const c2s = interpretarCompare({ status: 2, stdout: '', stderr: '⛔ LADOS TROCADOS' });
  ok('interpretarCompare: rc2 SEM relatório → NÃO MEDI com motivo', c2s.veredito === 'NÃO MEDI' && /LADOS TROCADOS/.test(c2s.motivo) && c2s.bugs === null);
  ok('interpretarCompare: rc inesperado → ERRO', interpretarCompare({ status: 137, stdout: '', stderr: '' }).veredito === 'ERRO');
  ok('interpretarCompare: JSON precedido de prosa ainda parseia', interpretarCompare({ status: 0, stdout: 'aviso\n' + jsonOk, stderr: '' }).bugs === 0);

  const resumo = gerarResumo([
    { id: 'A/Index', source: 'a-page.jsx', token: 'a', compare: c1 },
    { id: 'B/Index', source: 'b-page.jsx', token: null, veredito: 'NÃO MEDI', motivo: 'sem rota | derivável' },
  ], { baseUrl: 'http://x', bundle: 'abc', geradoEm: '2026-09-06T00:00:00Z' });
  ok('gerarResumo: linha por tela + veredito', /\| A\/Index \| a-page\.jsx \| a \| DIVERGE \(bug\) \| 2 \| 1 \|/.test(resumo));
  ok('gerarResumo: D8 mostra "2 bug" e SHELL "1 div"', /\| 2 bug \|/.test(resumo) && /\| 1 div \|/.test(resumo));
  ok('gerarResumo: tela não medida entra com motivo (pipe escapado)', /\| B\/Index \| b-page\.jsx \| — \| NÃO MEDI \|/.test(resumo) && /sem rota \/ derivável/.test(resumo));
  ok('gerarResumo: contagem por veredito', /- DIVERGE \(bug\): 1/.test(resumo) && /- NÃO MEDI: 1/.test(resumo));
  ok('gerarResumo: se declara DERIVADO e não-gate', /DERIVADO/.test(resumo) && /NÃO é gate/.test(resumo));

  // GAVETA (2026-10-19) — o passo `abrir`, o veredito no escopo dela e a coluna no RESUMO.
  ok('passoAbrir: forma curta (seletor por lado + espera única)',
    JSON.stringify(passoAbrir({ abrir: { prod: 'tr', design: 'li', espera: '[role=dialog]' } }, 'prod')) === '{"clicar":"tr","espera":"[role=dialog]"}');
  ok('passoAbrir: espera por lado', passoAbrir({ abrir: { design: 'li', espera: { prod: '.a', design: '.b' } } }, 'design').espera === '.b');
  ok('passoAbrir: forma longa { clicar, espera }', passoAbrir({ abrir: { prod: { clicar: 'tr', espera: '.d' } } }, 'prod').clicar === 'tr');
  ok('passoAbrir: lado sem passo → null; override sem abrir → null',
    passoAbrir({ abrir: { prod: 'tr', espera: '.d' } }, 'design') === null && passoAbrir({}, 'prod') === null);
  ok('passoAbrir MORDE: sem `espera` é RECUSADO (a página fechada passaria por gaveta)',
    (() => { try { passoAbrir({ abrir: { prod: 'tr' } }, 'prod'); return false; } catch (e) { return /espera/.test(e.message); } })());
  ok('semGaveta: tira só o papel drawer', JSON.stringify(semGaveta({ title: 'h1', drawer: { raiz: 'x' } })) === '{"title":"h1"}');
  const jDw = (rows, extra = {}) => JSON.stringify({ bugs: 0, shell: 0, drawer: rows.filter((r) => r.veredito === 'DIVERGE (a classificar)').length, sameTheme: true, rows, ...extra });
  const dwRuim = interpretarCompare({ status: 1, stdout: jDw([{ dim: 'DRAWER', campo: 'drawer.tokens.prod', veredito: 'DIVERGE (a classificar)' }, { dim: 'DRAWER', campo: 'drawer.iguais', prod: '8 de 9', veredito: 'IGUAL' }]), stderr: '' }, { escopo: 'drawer' });
  ok('interpretarCompare gaveta: rc1 → a classificar, nunca "bug"', dwRuim.veredito === 'DIVERGE (a classificar)' && dwRuim.drawer === 1 && dwRuim.porDim.DRAWER.bug === 0);
  const dwSemDado = interpretarCompare({ status: 2, stdout: jDw([{ dim: 'DRAWER', campo: 'drawer.presenca', veredito: 'SEM-DADO', detalhe: 'fechada' }]), stderr: '⛔ NÃO MEDI' }, { escopo: 'drawer' });
  ok('interpretarCompare gaveta MORDE: SEM-DADO com relatório é NÃO MEDI, não "frescor não provado"', dwSemDado.veredito === 'NÃO MEDI' && /presenca/.test(dwSemDado.motivo));
  ok('interpretarCompare gaveta: snapshot sem gaveta → NÃO MEDI', interpretarCompare({ status: 2, stdout: jDw([]), stderr: '' }, { escopo: 'drawer' }).veredito === 'NÃO MEDI');
  ok('interpretarCompare gaveta: rc0 com linha → IGUAL', interpretarCompare({ status: 0, stdout: jDw([{ dim: 'DRAWER', campo: 'drawer.iguais', prod: '9 de 9', veredito: 'IGUAL' }]), stderr: '' }, { escopo: 'drawer' }).veredito === 'IGUAL');
  ok('interpretarCompare CONTROLE: escopo tela não muda (rc1 segue bug)', interpretarCompare({ status: 1, stdout: jsonBug, stderr: '' }).veredito === 'DIVERGE (bug)');
  ok('gerarResumo: coluna DRAWER mostra a divergência da gaveta',
    /\| DRAWER \|/.test(gerarResumo([{ id: 'M/Index · gaveta', source: 'm.jsx', token: 'm', compare: dwRuim }])) && /\| 1 div \|/.test(gerarResumo([{ id: 'M/Index · gaveta', source: 'm.jsx', token: 'm', compare: dwRuim }])));
  const ovReal = lerOverride('Manufacturing--Index');
  ok('override real: Manufacturing/Index declara o passo abrir dos dois lados',
    !!passoAbrir(ovReal, 'prod') && !!passoAbrir(ovReal, 'design') && !!ovReal.roles?.prod?.drawer?.raiz && !!ovReal.roles?.design?.drawer?.raiz);

  const sr = extrairShellRoles('/* PROD */\nwindow.__SB_ROLES = {\n  "atalhoTopo": ".a"\n};\n\n/* DESIGN */\nwindow.__SB_ROLES = {\n  "atalhoTopo": ".b"\n};');
  ok('extrairShellRoles: lê os dois lados', sr.prod?.atalhoTopo === '.a' && sr.design?.atalhoTopo === '.b');
  const srReal = shellRolesDoDono();
  ok('shellRolesDoDono real: --shell-roles do design-diff parseia os 2 lados', !!srReal.prod?.atalhoTopo && !!srReal.design?.atalhoTopo);
  try { ok('sondaCanonica real: --probe do dono responde', sondaCanonica().length > 1000); } catch (e) { ok('sondaCanonica real', false, e.message); }

  // servidor do espelho — hermético num tmp com 2 arquivos
  const { mkdtempSync, rmSync } = await import('node:fs');
  const { tmpdir } = await import('node:os');
  const tmp = mkdtempSync(join(tmpdir(), 'ddl-'));
  writeFileSync(join(tmp, SHELL_HTML), '<!doctype html><title>fx</title>');
  writeFileSync(join(tmp, 'x.jsx'), 'window.X = 1;');
  const s = await servirEspelho(tmp);
  try {
    const r1 = await fetch(`http://127.0.0.1:${s.porta}/${SHELL_HTML}`);
    const r2 = await fetch(`http://127.0.0.1:${s.porta}/x.jsx?v=ab3`);
    const r3 = await fetch(`http://127.0.0.1:${s.porta}/nao-existe.jsx`);
    const r4 = await fetch(`http://127.0.0.1:${s.porta}/../design-diff-lote.mjs`);
    ok('servirEspelho: html 200 + mime', r1.status === 200 && /text\/html/.test(r1.headers.get('content-type') || ''));
    ok('servirEspelho: ?v= ignorado, jsx como script', r2.status === 200 && (await r2.text()) === 'window.X = 1;' && /javascript/.test(r2.headers.get('content-type') || ''));
    ok('servirEspelho: ausente → 404', r3.status === 404);
    ok('servirEspelho: não sai da raiz (../ → 404)', r4.status === 404);
  } finally { await s.fechar(); rmSync(tmp, { recursive: true, force: true }); }

  for (const c of checks) console.log(`${c.ok ? 'ok  ' : 'X   '}${c.nome}${c.detalhe ? ' — ' + c.detalhe : ''}`);
  const falhou = checks.filter((c) => !c.ok).length;
  console.log(`\n${checks.length - falhou}/${checks.length} ok · (partes puras — o render exige playwright + app vivo; veja --dry)`);
  return falhou ? 1 : 0;
}

/* ═══════════════════════════════════════════════════════════════════════════════════════
 * SELFTEST DA SONDA — com navegador (2026-10-19). O `--selftest` acima é hermético e sem
 * browser, então NÃO prova que a sonda mede: só que o comparador lê bem o que ela devolveria.
 * Este roda a sonda canônica (`design-diff --probe`) numa página-fixture e o passo `abrir` de
 * verdade. Exige playwright; sem ele sai 2 (NÃO MEDI), nunca 0.
 * ═════════════════════════════════════════════════════════════════════════════════════ */
const FIXTURE_GAVETA = (onde, abre = true) => `<!doctype html><html class="dark"><body>
<div class="cockpit" style="--border:oklch(.34 .008 240);--bg-2:oklch(.23 .006 240);--surface:oklch(.3 .008 240);--text:oklch(.94 .005 90);--text-dim:oklch(.72 .005 90);--text-mute:oklch(.67 .005 90);--accent:oklch(.7 .15 295);--font-sans:IBM Plex Sans,sans-serif;--font-mono:IBM Plex Mono,monospace">
<main><h1>Produção</h1><h2>Ordens de produção</h2><section>lista</section><table><tbody><tr><td><button id="abre">2024/0002</button></td></tr></tbody></table></main></div>
<script>
document.getElementById('abre').addEventListener('click', () => { if (!${abre}) return; setTimeout(() => {
  const d = document.createElement('aside');
  d.setAttribute('role', 'dialog'); d.setAttribute('data-contract', 'drawer');
  d.style.cssText = 'position:fixed;top:0;right:0;width:680px;height:100%;background:var(--surface);color:var(--text);font-family:var(--font-sans)';
  d.innerHTML = '<header><h2>2024/0002</h2></header><section style="border:1px solid var(--border);margin:12px"><h4>Custo</h4></section>';
  ${onde === 'dentro' ? "document.querySelector('.cockpit')" : 'document.body'}.appendChild(d);
}, 150); });
</script></body></html>`;

async function selftestSonda() {
  const checks = [];
  const ok = (nome, cond, detalhe = '') => checks.push({ nome, ok: !!cond, detalhe });
  let browser;
  try { browser = await abrirBrowser(); } catch (e) { console.log(`NÃO MEDI: ${e.message}`); return 2; }
  const probe = sondaCanonica();
  const PASSO = { clicar: '#abre', espera: '[data-contract=drawer] section' };
  // Seletores RELATIVOS de propósito: a página tem o seu h2 e a sua section antes da gaveta,
  // então só o escopo na raiz faz o título medido ser o da gaveta.
  const ROLES = { title: 'h1', drawer: { raiz: '[data-contract=drawer]', titulo: 'h2', secao: 'section' } };
  const medir = async (html, passo) => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    try {
      const page = await ctx.newPage();
      await page.setContent(html);
      let erro = null;
      try { await executarAbrir(page, passo); } catch (e) { erro = e; }
      const snap = await medirLado(page, { probe, roles: ROLES, shell: null, tema: null });
      return { snap, erro };
    } finally { await ctx.close(); }
  };
  const { mkdtempSync, rmSync } = await import('node:fs');
  const { tmpdir } = await import('node:os');
  const tmp = mkdtempSync(join(tmpdir(), 'ddl-sonda-'));
  try {
    const fora = await medir(FIXTURE_GAVETA('fora'), PASSO);
    const dentro = await medir(FIXTURE_GAVETA('dentro'), PASSO);
    const fechada = await medir(FIXTURE_GAVETA('dentro'), null);
    const naoAbre = await medir(FIXTURE_GAVETA('dentro', false), PASSO);
    const semAlvo = await medir(FIXTURE_GAVETA('dentro'), { clicar: '#nao-existe', espera: PASSO.espera });
    const dif = (s) => (s.roles.drawer && s.roles.drawer.tokens && s.roles.drawer.tokens.difereDaPagina) || [];
    ok('abrir: clica e espera a prova, sem erro', !fora.erro && !dentro.erro && fora.snap.roles.drawer.presente === true);
    ok('sonda MORDE: portal no <body> — tokens que a página resolve chegam vazios na gaveta',
      ['--border', '--surface', '--text', '--font-sans'].every((t) => dif(fora.snap).includes(t)), dif(fora.snap).join(' '));
    ok('sonda CONTROLE: gaveta dentro do .cockpit — nenhum token difere da página', dif(dentro.snap).length === 0, dif(dentro.snap).join(' '));
    ok('sonda: os papéis são buscados DENTRO da raiz (o h1 da página não vira título)', dentro.snap.roles.drawer.papeis.titulo.texto === '2024/0002');
    ok('sonda CONTROLE NEGATIVO: sem abrir, a gaveta sai presente:false (nunca medida vazia)', fechada.snap.roles.drawer.presente === false);
    ok('abrir MORDE: a prova não aparece → NÃO MEDI', !!naoAbre.erro && naoAbre.erro.naoMedi === true && /não apareceu/.test(naoAbre.erro.message));
    ok('abrir MORDE: nada a clicar → NÃO MEDI', !!semAlvo.erro && semAlvo.erro.naoMedi === true && /nada visível/.test(semAlvo.erro.message));
    // Ponta a ponta pelo CLI do dono (§5 2026-07-30): a mesma régua que o lote usa.
    const grava = (nome, s) => { const p = join(tmp, nome); writeFileSync(p, JSON.stringify(s)); return p; };
    const fFora = grava('fora.json', fora.snap), fDentro = grava('dentro.json', dentro.snap), fFechada = grava('fechada.json', fechada.snap);
    const cli = (a, b) => spawnSync(process.execPath, [DESIGN_DIFF, '--compare', a, b, '--check-drawer'], { encoding: 'utf8' });
    const rRuim = cli(fFora, fDentro), rBoa = cli(fDentro, fDentro), rFechada = cli(fFechada, fDentro);
    ok('CLI: fora × dentro + --check-drawer → exit 1, acusando o token do lado prod', rRuim.status === 1 && /drawer\.tokens\.prod/.test(rRuim.stdout), `rc=${rRuim.status}`);
    ok('CLI: dentro × dentro → exit 0', rBoa.status === 0, `rc=${rBoa.status} ${String(rBoa.stderr).slice(0, 120)}`);
    ok('CLI: gaveta fechada → exit 2 (não medi)', rFechada.status === 2, `rc=${rFechada.status}`);

    // TEMA (2026-12-01): o .cockpit interno tem de receber o tema junto com o html, e a medida
    // espera a transição de cor acabar. Página com transição de 400ms no título.
    const FIX_TEMA = '<html><head><style>'
      + '.cockpit h1{color:rgb(20, 20, 20);transition:color .4s}'
      + '.cockpit[data-theme=dark] h1{color:rgb(240, 240, 240)}'
      + '</style></head><body><main class="cockpit" data-theme="light"><h1>Título</h1></main></body></html>';
    const medirTema = async (antigo) => {
      const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
      try {
        const page = await ctx.newPage();
        await page.setContent(FIX_TEMA);
        if (!antigo) return await medirLado(page, { probe, roles: { title: 'h1' }, shell: null, tema: 'dark' });
        // Controle: o comportamento de antes (só o html, espera fixa curta).
        await page.evaluate(() => { document.documentElement.setAttribute('data-theme', 'dark'); document.documentElement.classList.toggle('dark', true); });
        await page.waitForTimeout(50);
        await page.evaluate(({ r }) => { window.__DD_ROLES = r; }, { r: { title: 'h1' } });
        return await page.evaluate(probe);
      } finally { await ctx.close(); }
    };
    const tNovo = await medirTema(false), tAntigo = await medirTema(true);
    ok('tema escuro: as três marcas chegam ao .cockpit interno',
      tNovo.tema && tNovo.tema.htmlDark === true && tNovo.tema.htmlDataTheme === 'dark' && tNovo.tema.cockpitDataTheme === 'dark',
      JSON.stringify(tNovo.tema && { d: tNovo.tema.htmlDark, h: tNovo.tema.htmlDataTheme, c: tNovo.tema.cockpitDataTheme }));
    ok('tema escuro: mede depois da transição (estável e já na cor do escuro)',
      tNovo.saude && tNovo.saude.instavel === false && tNovo.roles.title && tNovo.roles.title.color === 'rgb(240, 240, 240)',
      `instavel=${tNovo.saude && tNovo.saude.instavel} cor=${tNovo.roles.title && tNovo.roles.title.color}`);
    ok('tema CONTROLE: marcando só o html, o .cockpit fica no claro e o título não muda',
      tAntigo.tema && tAntigo.tema.cockpitDataTheme === 'light' && tAntigo.roles.title && tAntigo.roles.title.color === 'rgb(20, 20, 20)',
      `cockpit=${tAntigo.tema && tAntigo.tema.cockpitDataTheme} cor=${tAntigo.roles.title && tAntigo.roles.title.color}`);
  } finally {
    await browser.close();
    rmSync(tmp, { recursive: true, force: true });
  }
  for (const c of checks) console.log(`${c.ok ? 'ok  ' : 'X   '}${c.nome}${c.detalhe ? ' — ' + c.detalhe : ''}`);
  const falhou = checks.filter((c) => !c.ok).length;
  console.log(`\n${checks.length - falhou}/${checks.length} ok · sonda canônica num navegador real, página-fixture`);
  return falhou ? 1 : 0;
}

/* ═══════════════════════════════════════════════════════════════════════════════════════
 * CLI
 * ═════════════════════════════════════════════════════════════════════════════════════ */
async function main() {
  if (flag('--selftest-sonda')) return selftestSonda();
  if (flag('--selftest')) return selftest();
  const baseUrl = String(val('--base-url', 'http://127.0.0.1:8000')).replace(/\/+$/, '');
  const filtro = val('--tela');
  const urlForcada = val('--url');
  if (urlForcada && !filtro) { console.error('--url exige --tela (uma tela só)'); return 2; }
  const lado = ladoDe(val('--lado'));
  if (!lado) { console.error('--lado aceita design | prod | ambos'); return 2; }
  const planoObj = await montarPlano({ filtro, urlForcada, baseUrl, lado });
  if (!planoObj.plano.length) { console.error(`nenhuma tela anchored${filtro ? ` casa com "${filtro}"` : ''} no application-report`); return 2; }
  if (flag('--dry')) { imprimirPlano(planoObj, { baseUrl }); return 0; }
  const temas = temasDe(val('--tema'));
  if (!temas) { console.error('--tema aceita light | dark | claro | escuro, uma lista por vírgula, ou ambos'); return 2; }
  const base = { baseUrl, userId: Number(val('--user-id', '1')), cookie: process.env.DESIGN_DIFF_COOKIE || null, lado };
  if (temas.length === 1) return rodarLote(planoObj, { ...base, tema: temas[0] });
  // Vários temas: uma rodada por tema, cada um na sua subpasta (`<Tela>/<tema>/`) e no seu
  // `RESUMO-<tema>.md`. O exit é o pior dos temas: NÃO MEDI (2) > diverge (1) > igual (0).
  let pior = 0;
  for (const t of temas) {
    console.log(`\n══ tema ${t} ══`);
    const rc = await rodarLote(planoObj, { ...base, tema: t, sufixo: t });
    if (rc === 2 || (rc === 1 && pior === 0)) pior = rc;
  }
  return pior;
}

const invocadoDireto = process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url);
if (invocadoDireto) {
  // `process.exitCode`, não `process.exit()`: no Windows, sair com sockets do servidor/fetch ainda
  // fechando estoura `Assertion failed: !(handle->flags & UV_HANDLE_CLOSING)` (medido no selftest).
  main()
    .then((rc) => { process.exitCode = rc; })
    .catch((e) => { console.error(`${e.naoMedi ? 'NÃO MEDI' : 'FALHOU'}: ${e.message}`); process.exitCode = e.naoMedi ? 2 : 1; });
}
