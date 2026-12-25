#!/usr/bin/env node
// @ts-check
/**
 * catalog-graph.mjs — GERADOR determinístico do GRAFO TIPADO de módulos.
 *
 * A DOR (grade catálogo/IDP 7,0, memory/sessions/2026-07-21-grade-catalogo-aprendizado-vs-mercado.md,
 * chip #2): o `memory/requisitos/<X>/SCOPE.md` é o descritor por módulo (estilo Backstage `catalog-info.yaml`),
 * mas hoje é markdown lido por humano/IA — NÃO um grafo tipado consultável. Backstage/Cortex/Port
 * são graph-native (`dependsOn`/`providesApi`/`partOf`), o que deixa perguntar "que módulo quebra se
 * a tabela X (ou o módulo Y) mudar". Este gerador DERIVA as arestas dos SCOPE.md e emite um
 * `catalog.json` consultável (nós + arestas tipadas).
 *
 * DOUTRINA (ADR 0256): derivado sobrevive; escrito+lembrado apodrece. O grafo é 100% recalculado
 * dos SCOPE.md, SUPERFICIE.md Classe B e do frontmatter de memory/decisions/*.md (linhagem ADR→ADR)
 * — nada à mão. NÃO INVENTA relação que as fontes não declaram:
 * campos estruturados do frontmatter (`depends_on`, `db_tables_owned`/`db_tables_consumed`/`db_tables_legacy_views`,
 * `related_adrs`/`charter_adr`, `url_prefixes`, `contains`, e os cross-refs `→ Modules/X` que vivem
 * DENTRO de `not_contains` + `drift_alerts.pertence_a`). Prosa do corpo markdown é ignorada de
 * propósito (não é declaração — é narrativa, e não-uniforme).
 *
 * SEM data volátil no corpo (igual `module-surface.mjs`): o frescor é provado por `--check`
 * (committed == regerado), não por timestamp que apodrece (§5 2026-07-17 — recibo é query
 * re-rodável, não afirmação atemporal). Logo o JSON é byte-determinístico.
 *
 * ENFORCEMENT: o dono é `governance/required-checks-baseline.json` — não este cabeçalho. Fato datado:
 * nasceu advisory em 2026-07 (ADR 0314/0275, "required = só Tier-0") e o job `catalog.json == SCOPEs
 * + Classes B` foi PROMOVIDO a required em 2026-08-05 (ADR 0370, 6 mordidas medidas). Logo `--check`
 * vermelho (drift OU aresta pendurada) hoje BLOQUEIA — consulte o baseline, não a memória.
 *
 * O que ele NÃO faz (delega): superfície de código por papel é do `module-surface.mjs`; cobertura/nota
 * de tela é do `screen-coverage`/`casos-gate`. Aqui é só o GRAFO de fronteiras entre módulos.
 *
 * Uso:
 *   node scripts/governance/catalog-graph.mjs            (dry-run: resumo + diagnósticos, exit 0)
 *   node scripts/governance/catalog-graph.mjs --write    (grava memory/governance/catalog.json)
 *   node scripts/governance/catalog-graph.mjs --check     (CI advisory: exit 1 se DRIFT ou aresta pendurada)
 *   node scripts/governance/catalog-graph.mjs --json      (imprime o catalog.json no stdout, não grava)
 *   node scripts/governance/catalog-graph.mjs --mermaid   (VISTA: diagrama de fluxo entre módulos, stdout)
 *   node scripts/governance/catalog-graph.mjs --mermaid --focus=Financeiro   (vizinhança de 1 salto)
 *   node scripts/governance/catalog-graph.mjs --acoplamento  (ADVISORY: fronteira REAL (import) vs DECLARADA; exit 0 sempre)
 *
 * Refs: ADR 0256 (survival, fonte única gerada) · ADR 0314/0275 (advisory-primeiro) ·
 *       grade 2026-07-21 (chip #2 "arestas tipadas no catálogo") · irmão `module-surface.mjs`.
 */
import { readdirSync, readFileSync, writeFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { execFileSync } from 'node:child_process';

const ROOT = process.cwd();
const args = process.argv.slice(2);
const MODE = args.includes('--write') ? 'write' : args.includes('--check') ? 'check' : 'dry';
const PRINT_JSON = args.includes('--json');
const OUT_REL = 'memory/governance/catalog.json';

/** Tipos declarados (documentação viva do modelo — também vai no header do JSON). */
const NODE_TYPES = ['module', 'table', 'adr', 'component', 'api'];
const EDGE_TYPES = [
  'ownsTable',       // module → table        (db_tables_owned)
  'ownsLegacyView',  // module → table(view)  (db_tables_legacy_views)
  'consumesTable',   // module → table        (db_tables_consumed)
  'providesApi',     // module → api          (url_prefixes)
  'charteredByAdr',  // module → adr          (charter_adr)
  'governedByAdr',   // module → adr          (related_adrs)
  'hasComponent',    // module → component    (contains)
  'dependsOn',       // module → module       (fronteira declarada OU tabela consumida→dono)
  'delegatesTo',     // module → module       (not_contains "→ Modules/X" — fronteira declarada)
  'migratesTo',      // module → module       (drift_alerts.pertence_a "Modules/X")
  'supersedes',          // adr → adr         (frontmatter `supersedes` de memory/decisions/*.md)
  'supersedesPartially', // adr → adr         (`supersedes_partially` — emenda parcial, ADR 0317)
  'supersededBy',        // adr → adr         (`superseded_by` — declaração do lado sucedido)
];

// ─────────────────────────────────────────────────────────────────────────────
// Parser de frontmatter (flat: escalares + listas-de-string). Blocos aninhados
// (drift_alerts com `- controller:`) ficam como itens-string crus e são lidos à
// parte via regex. Suficiente pros campos que consumimos — sem dependência de YAML.
// ─────────────────────────────────────────────────────────────────────────────

/** Tira aspas simples/duplas de um valor escalar. */
function unquote(s) {
  const t = s.trim();
  if ((t.startsWith('"') && t.endsWith('"')) || (t.startsWith("'") && t.endsWith("'"))) {
    return t.slice(1, -1);
  }
  return t;
}

/**
 * @param {string} txt conteúdo do SCOPE.md
 * @returns {{ fields: Record<string, string|string[]>, raw: string }}
 *   fields: escalares como string, listas como string[] (comentários `#` e `[]` tratados).
 *   raw: o texto do frontmatter (pra regex de campos aninhados como pertence_a).
 */
function parseFrontmatter(txt) {
  const norm = txt.replace(/\r\n/g, '\n');
  if (!norm.startsWith('---\n')) return { fields: {}, raw: '' };
  const end = norm.indexOf('\n---', 4);
  const raw = end === -1 ? norm.slice(4) : norm.slice(4, end + 1);
  const lines = raw.split('\n');
  /** @type {Record<string, string|string[]>} */
  const fields = {};
  let key = null;
  /** @type {string[]|null} */
  let list = null;
  for (const line of lines) {
    // Item de lista: `  - valor` (ou `  # comentário` → pula). Só quando estamos num bloco.
    if (list && /^\s+-\s+/.test(line)) {
      list.push(unquote(line.replace(/^\s+-\s+/, '')));
      continue;
    }
    if (list && /^\s+#/.test(line)) continue; // comentário dentro do bloco de lista
    if (list && /^\s+\S/.test(line) && !/^[A-Za-z_]/.test(line)) continue; // sub-campo aninhado (drift_alerts) — ignora
    // Chave de topo: `chave: [valor]`
    const m = line.match(/^([A-Za-z_][A-Za-z0-9_]*):\s*(.*)$/);
    if (m) {
      key = m[1];
      const val = m[2].trim();
      if (val === '' ) {
        list = [];
        fields[key] = list;
      } else if (val === '[]') {
        list = null;
        fields[key] = [];
      } else {
        list = null;
        fields[key] = unquote(val);
      }
      continue;
    }
    // Linha de comentário de topo ou vazia entre chaves — encerra a lista corrente.
    if (/^\s*#/.test(line) || line.trim() === '') { /* mantém list p/ comentários intercalados */ }
  }
  return { fields, raw };
}

// ─────────────────────────────────────────────────────────────────────────────
// Extratores dos campos → tokens tipados (puros, testáveis).
// ─────────────────────────────────────────────────────────────────────────────

/** Nome do componente a partir de um item de `contains`: parte antes de ` — `/` – `/` - `/` (`. */
function componentNameFromContains(entry) {
  const s = String(entry).trim();
  const cut = s.search(/\s[—–-]\s|\s\(/);
  const name = (cut === -1 ? s : s.slice(0, cut)).trim();
  return name;
}

/** Descrição do componente (o resto depois do delimitador), ou '' se não houver. */
function componentDescFromContains(entry) {
  const s = String(entry).trim();
  const m = s.match(/\s[—–-]\s(.+)$/);
  return m ? m[1].trim() : '';
}

/**
 * Nomes de tabela "limpos" de um item de `db_tables_*`. Um item pode empacotar VÁRIAS tabelas
 * separadas por vírgula + anotação entre parênteses. Ex.:
 *   "mcp_cycles, mcp_tasks, mcp_decisions (lidos via procedure)" → ['mcp_cycles','mcp_tasks','mcp_decisions']
 *   "copiloto_metas (view)" → ['copiloto_metas']
 */
function tableNamesFrom(entry) {
  return String(entry)
    .split(',')
    .map((p) => (p.trim().match(/^[a-z_][a-z0-9_]*/) || [])[0])
    .filter(Boolean);
}

/** Prefixo de URL "limpo" de um item de `url_prefixes` (1º token, ex. `/jana/* (canônico)` → `/jana/*`). */
function apiPrefixFrom(entry) {
  const tok = String(entry).trim().split(/\s+/)[0];
  return tok.startsWith('/') ? tok : '';
}

/** Número de 4 dígitos de um slug/num de ADR (`0093-multi-tenant...` → `0093`; `0080` → `0080`). */
function adrNumFrom(v) {
  const m = String(v).match(/(\d{4})/);
  return m ? m[1] : '';
}

/** Todos os `Modules/X` referenciados num item de `not_contains` (ou string qualquer). */
function moduleRefsIn(entry) {
  const out = [];
  const re = /Modules\/([A-Z][A-Za-z0-9]+)/g;
  let m;
  while ((m = re.exec(String(entry)))) out.push(m[1]);
  return out;
}

/** Nota (o "porquê") de um item de not_contains: texto antes da seta `→`. */
function delegationNote(entry) {
  const s = String(entry);
  const i = s.indexOf('→');
  return (i === -1 ? s : s.slice(0, i)).trim();
}

/** Alvos `Modules/X` declarados em `drift_alerts[].pertence_a:` (via regex no raw do frontmatter). */
function migrateTargetsFromRaw(raw) {
  const out = [];
  const re = /pertence_a:\s*"?([^"\n]*)"?/g;
  let m;
  while ((m = re.exec(raw))) out.push(...moduleRefsIn(m[1]));
  return out;
}

// ─────────────────────────────────────────────────────────────────────────────
// Relações ADR→ADR (supersedes / supersedes_partially / superseded_by).
//
// POR QUE AQUI: a relação já é VALIDADA pelo dono (`adr-index-generate.mjs` pega
// supersessão dangling, alvo-não-marcado, órfã, double-supersede e "declarada só em
// prosa", dentro do required `Governance Gate`). O que faltava era ela ser PUBLICADA
// como dado — o grafo tinha 0 arestas adr→adr. Aqui só se DERIVA e se publica; a
// integridade continua sendo do dono, e este gerador NÃO re-declara aquelas regras.
//
// MEDIDO em 2026-08-11 sobre memory/decisions/ (380 arquivos):
//   supersedes 15 · supersedes_partially 48 · superseded_by 19 pares.
//   100% dos itens são declarados por SLUG INTEIRO (0 números crus) — por isso a
//   resolução aqui é por slug, não por número.
// FORA de propósito (medido, não presumido):
//   `related` 1602 pares → +192% de arestas num grafo de 834, semântica vaga e 11
//   alvos pendurados; inchava o grafo sem responder pergunta nova. `amends` 39 pares
//   NÃO está no schema de ADR (scripts/memory-schemas/adr.schema.json) — emitir seria
//   inventar tipo de aresta a partir de campo não-canônico.
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Itens CRUS (slug inteiro) de uma lista do frontmatter de ADR. Aceita inline
 * (`supersedes: [a, b]`) e bloco (`- "a"  # nota`).
 *
 * ⚠️ ORDEM DA LIMPEZA: tira o comentário `#` ANTES das aspas. O `rawItemsFrom` do
 * `adr-index-generate.mjs` faz o INVERSO (aspas → comentário), então um item escrito
 * `- "0189-slug"   # nota` volta de lá como `0189-slug"` — com a aspa presa. Isso é
 * artefato do parser, NÃO dado: medido em 2 itens de `superseded_by` (0182), que
 * parecem slug pendurado e não são. Aqui a ordem correta evita reproduzir o defeito.
 * (O defeito no dono é latente — hoje só o 0358 usa aquele caminho e é inline, sem
 * comentário. Corrigi-lo é intent separado, no arquivo dele.)
 *
 * @param {string} fm  frontmatter cru
 * @param {string} key nome do campo
 * @returns {string[]}
 */
function adrRelationItems(fm, key) {
  const clean = (s) => s.split('#')[0].trim().replace(/^['"]|['"]$/g, '').trim();
  const inline = fm.match(new RegExp(`^${key}:\\s*\\[([^\\]]*)\\]`, 'mi'));
  if (inline) return inline[1].split(',').map(clean).filter(Boolean);
  const block = fm.match(new RegExp(`^${key}:\\s*\\n((?:\\s*-\\s*.+\\n?)+)`, 'mi'));
  if (block) return block[1].split('\n').map((l) => clean(l.replace(/^\s*-\s*/, ''))).filter(Boolean);
  return [];
}

/**
 * Resolve um slug declarado → identidade de nó, SEM colapsar coisas diferentes.
 *
 * A regra de identidade (o ponto delicado): o id `adr:NNNN` só é usado quando o NÚMERO
 * é inequívoco. 13 números do repo têm 2 ADRs distintas (baseline curado em
 * `governance/adr-collisions-baseline.json`; o detector é do `adr-index-generate.mjs`,
 * que segue o dono — aqui NÃO se re-detecta colisão). Medido: 6 arestas têm ponta em
 * número colidido, e 2 delas apontam pra ADRs DIFERENTES que cairiam no MESMO
 * `adr:0180`. Emitir por número publicaria fato falso. Nesses casos o id é
 * `adr:<slug>`, que é preciso por construção (ADR 0274: o slug é quem desambigua).
 *
 * TOMBSTONE (ADR 0316): slug fora do disco mas no ledger de esquecimento é morte
 * LEGÍTIMA, não aresta pendurada — espelha `adr-index-generate.mjs` ("supersede de ADR
 * esquecida ≠ dangling"). Caso vivo: `0358 supersedes 0101-tests-business-id-1-nunca-cliente`.
 * Por número isso resolveria pra `0101-sistema-charter-capterra-governanca-escopo`, que
 * é OUTRA ADR, viva — o fato falso que esta função existe pra impedir.
 *
 * @param {string} slug              slug declarado (ex. "0093-multi-tenant-isolation-tier-0")
 * @param {{ knownSlugs: Set<string>, collidedNums?: Set<string>, tombstonedSlugs?: Set<string> }} idx
 * @returns {{ id: string, num: string, slug: string, exists: boolean, tombstoned: boolean } | null}
 */
export function resolveAdrTarget(slug, idx) {
  const s = String(slug || '').trim();
  const num = adrNumFrom(s);
  if (!num) return null;
  const known = idx.knownSlugs?.has(s) ?? false;
  const tombstoned = !known && (idx.tombstonedSlugs?.has(s) ?? false);
  // Número ambíguo (colidido) OU slug que não é um arquivo vivo → id qualificado pelo slug.
  const ambiguo = idx.collidedNums?.has(num) ?? false;
  const id = known && !ambiguo ? `adr:${num}` : `adr:${s}`;
  return { id, num, slug: s, exists: known, tombstoned };
}

/** Garante array (o parser devolve string se a lista tinha 1 valor inline, ou [] se vazia). */
function asList(v) {
  if (Array.isArray(v)) return v;
  if (v === undefined || v === null || v === '') return [];
  return [String(v)];
}

// ─────────────────────────────────────────────────────────────────────────────
// Leitura dos SCOPE.md → registros estruturados.
// ─────────────────────────────────────────────────────────────────────────────

/** Lista os módulos com SCOPE.md (dirs em Modules/), ordenado. */
function listScopeModules() {
  const dir = join(ROOT, 'Modules');
  if (!existsSync(dir)) return [];
  return readdirSync(dir)
    .filter((m) => existsSync(join(ROOT, 'memory', 'requisitos', m, 'SCOPE.md')))
    .sort();
}

/** Classes B derivadas dos SUPERFICIE.md gerados (Produto/Sells, sem SCOPE em Modules/). */
function listCoreClassBRecords() {
  const dir = join(ROOT, 'memory', 'requisitos');
  if (!existsSync(dir)) return [];
  return readdirSync(dir).sort().flatMap((module) => {
    const rel = `memory/requisitos/${module}/SUPERFICIE.md`;
    if (!existsSync(join(ROOT, rel))) return [];
    const txt = readFileSync(join(ROOT, rel), 'utf8');
    if (!/CLASSE B/.test(txt)) return [];
    return [{ module, path: rel, purpose: 'Domínio core UltimatePOS (Classe B)', trust: '', owner: '', permission_prefix: '',
      charter_adr: '', related_adrs: [], url_prefixes: [], contains: [], not_contains: [], depends_on: [],
      db_tables_owned: [], db_tables_consumed: [], db_tables_legacy_views: [], migrate_targets: [], catalog_kind: 'core-class-b' }];
  });
}

/** Números de ADR que EXISTEM em memory/decisions/ (pra checar aresta ADR pendurada). */
function knownAdrNumbers() {
  const dir = join(ROOT, 'memory/decisions');
  if (!existsSync(dir)) return new Set();
  return new Set(
    readdirSync(dir)
      .map((f) => (f.match(/^(\d{4})-.*\.md$/) || [])[1])
      .filter(Boolean),
  );
}

/**
 * Lê `memory/decisions/NNNN-*.md` → índice de identidade + relações declaradas.
 * Um passo de IO só; toda a decisão fica nas funções puras acima.
 * @returns {{ records: {num:string,slug:string,supersedes:string[],supersedes_partially:string[],superseded_by:string[]}[], slugs: Set<string>, collidedNums: Set<string> }}
 */
function readAdrIndex() {
  const dir = join(ROOT, 'memory/decisions');
  if (!existsSync(dir)) return { records: [], slugs: new Set(), collidedNums: new Set() };
  const records = [];
  const slugs = new Set();
  /** @type {Map<string, number>} */
  const perNum = new Map();
  for (const file of readdirSync(dir).sort()) {
    const m = file.match(/^(\d{4})-(.+)\.md$/);
    if (!m) continue;
    const [num, slug] = [m[1], `${m[1]}-${m[2]}`];
    slugs.add(slug);
    perNum.set(num, (perNum.get(num) || 0) + 1);
    const txt = readFileSync(join(dir, file), 'utf8');
    // Só o frontmatter: prosa do corpo é narrativa, não declaração (mesma doutrina dos SCOPE.md).
    const end = txt.startsWith('---') ? txt.indexOf('\n---', 3) : -1;
    const fm = end === -1 ? (txt.startsWith('---') ? txt : '') : txt.slice(0, end);
    records.push({
      num, slug,
      supersedes: adrRelationItems(fm, 'supersedes'),
      supersedes_partially: adrRelationItems(fm, 'supersedes_partially'),
      superseded_by: adrRelationItems(fm, 'superseded_by'),
    });
  }
  const collidedNums = new Set([...perNum].filter(([, c]) => c > 1).map(([n]) => n));
  return { records, slugs, collidedNums };
}

/**
 * Slugs de ADR TOMBADA (ADR 0316) — `governance/adr-tombstones.json` é o dono de
 * "esse número morreu, quando e por qual ADR"; aqui só se LÊ (§5: aponta pro dono,
 * não restateia). Ledger ausente/ilegível → set vazio, e aí a supersessão de ADR
 * esquecida volta a aparecer como pendurada (fail-safe idêntico ao do dono).
 * @returns {Set<string>}
 */
function loadAdrTombstoneSlugs() {
  const abs = join(ROOT, 'governance/adr-tombstones.json');
  if (!existsSync(abs)) return new Set();
  try {
    const j = JSON.parse(readFileSync(abs, 'utf8'));
    return new Set((j.tombstones ?? []).map((t) => String(t.slug || '').trim()).filter(Boolean));
  } catch {
    return new Set();
  }
}

/** Lê 1 SCOPE.md → registro { module, purpose, ... , contains[], not_contains[], tables }. */
function readScope(mod) {
  const rel = `memory/requisitos/${mod}/SCOPE.md`;
  const { fields, raw } = parseFrontmatter(readFileSync(join(ROOT, rel), 'utf8'));
  return {
    module: typeof fields.module === 'string' ? fields.module : mod,
    path: rel,
    purpose: typeof fields.purpose === 'string' ? fields.purpose : '',
    trust: typeof fields.trust_required === 'string' ? fields.trust_required : '',
    owner: typeof fields.owner === 'string' ? fields.owner : '',
    permission_prefix: typeof fields.permission_prefix === 'string' ? fields.permission_prefix : '',
    charter_adr: typeof fields.charter_adr === 'string' ? fields.charter_adr : '',
    related_adrs: asList(fields.related_adrs),
    url_prefixes: asList(fields.url_prefixes),
    contains: asList(fields.contains),
    not_contains: asList(fields.not_contains),
    depends_on: asList(fields.depends_on),
    db_tables_owned: asList(fields.db_tables_owned),
    db_tables_consumed: asList(fields.db_tables_consumed),
    db_tables_legacy_views: asList(fields.db_tables_legacy_views),
    migrate_targets: migrateTargetsFromRaw(raw),
  };
}

// ─────────────────────────────────────────────────────────────────────────────
// Construção do grafo (pura — recebe registros + set de ADRs conhecidos).
// ─────────────────────────────────────────────────────────────────────────────

/**
 * @param {ReturnType<typeof readScope>[]} records
 * @param {{ knownAdrs?: Set<string> }} [opts]
 */
function buildGraph(records, opts = {}) {
  const knownAdrs = opts.knownAdrs; // undefined = pula check de ADR pendurada
  const adrRel = opts.adrRelations; // undefined = nenhuma aresta adr→adr (comportamento antigo)
  const moduleSet = new Set(records.map((r) => r.module));

  /** @type {Map<string, any>} */
  const nodes = new Map();
  const edges = [];
  const ensure = (id, make) => { if (!nodes.has(id)) nodes.set(id, make()); return nodes.get(id); };
  const addEdge = (from, to, type, source, note) => {
    edges.push(note ? { from, to, type, source, note } : { from, to, type, source });
  };

  for (const r of records) {
    const mid = `module:${r.module}`;
    const moduleData = {
      id: mid, type: 'module', module: r.module, purpose: r.purpose,
      trust: r.trust, owner: r.owner, permission_prefix: r.permission_prefix,
      charter_adr: adrNumFrom(r.charter_adr), path: r.path,
      catalog_kind: r.catalog_kind || 'scope', catalog_status: 'catalogued',
    };
    Object.assign(ensure(mid, () => moduleData), moduleData);

    // tabelas próprias / views legadas / consumidas (1 item pode listar N tabelas)
    for (const t of r.db_tables_owned.flatMap(tableNamesFrom)) {
      const tid = `table:${t}`;
      const n = ensure(tid, () => ({ id: tid, type: 'table', name: t, owners: [], consumers: [], legacy_views: [] }));
      n.owners.push(r.module);
      addEdge(mid, tid, 'ownsTable', 'db_tables_owned');
    }
    for (const name of r.db_tables_legacy_views.flatMap(tableNamesFrom)) {
      const tid = `table:${name}`;
      const n = ensure(tid, () => ({ id: tid, type: 'table', name, owners: [], consumers: [], legacy_views: [] }));
      if (!n.legacy_views.includes(r.module)) n.legacy_views.push(r.module);
      addEdge(mid, tid, 'ownsLegacyView', 'db_tables_legacy_views');
    }
    for (const t of r.db_tables_consumed.flatMap(tableNamesFrom)) {
      const tid = `table:${t}`;
      const n = ensure(tid, () => ({ id: tid, type: 'table', name: t, owners: [], consumers: [], legacy_views: [] }));
      n.consumers.push(r.module);
      addEdge(mid, tid, 'consumesTable', 'db_tables_consumed');
    }

    // APIs (superfície de URL declarada)
    for (const p of r.url_prefixes) {
      const prefix = apiPrefixFrom(p);
      if (!prefix) continue;
      const aid = `api:${prefix}`;
      ensure(aid, () => ({ id: aid, type: 'api', prefix, providers: [] }));
      const an = nodes.get(aid);
      if (!an.providers.includes(r.module)) an.providers.push(r.module);
      addEdge(mid, aid, 'providesApi', 'url_prefixes');
    }

    // ADR do charter
    const charterNum = adrNumFrom(r.charter_adr);
    if (charterNum) {
      const nid = `adr:${charterNum}`;
      ensure(nid, () => ({ id: nid, type: 'adr', num: charterNum, slug: '', exists: knownAdrs ? knownAdrs.has(charterNum) : true }));
      addEdge(mid, nid, 'charteredByAdr', 'charter_adr');
    }
    // ADRs relacionadas (related_adrs) — guarda o slug completo no nó (1ª vez visto)
    for (const slug of r.related_adrs) {
      const num = adrNumFrom(slug);
      if (!num) continue;
      const nid = `adr:${num}`;
      const n = ensure(nid, () => ({ id: nid, type: 'adr', num, slug: '', exists: knownAdrs ? knownAdrs.has(num) : true }));
      // Só carimba o slug se ele for de fato um arquivo VIVO e o número for inequívoco.
      // Sem essa guarda, um SCOPE que cita ADR tombada/renomeada carimba o slug MORTO no
      // nó do número — que hoje pertence a OUTRA ADR viva. Era o caso real de `adr:0101`:
      // Fiscal/SCOPE.md cita `0101-tests-...` (tombada, ADR 0316) e o nó do 0101 vivo
      // (`0101-sistema-charter-...`) saía rotulado com o slug da morta. Sem índice de ADR
      // (testes sintéticos), mantém o comportamento antigo.
      const slugConfiavel = adrRel
        ? adrRel.slugs.has(String(slug).trim()) && !adrRel.collidedNums.has(num)
        : true;
      if (!n.slug && slugConfiavel && /\d{4}-[a-z0-9-]+/.test(String(slug))) n.slug = String(slug).trim();
      addEdge(mid, nid, 'governedByAdr', 'related_adrs');
    }
    // componentes (contains)
    for (const c of r.contains) {
      const name = componentNameFromContains(c);
      if (!name) continue;
      const cid = `component:${r.module}/${name}`;
      ensure(cid, () => ({ id: cid, type: 'component', module: r.module, name, desc: componentDescFromContains(c) }));
      addEdge(mid, cid, 'hasComponent', 'contains');
    }
    // fronteiras declaradas (not_contains → Modules/X)
    for (const nc of r.not_contains) {
      const note = delegationNote(nc);
      for (const target of moduleRefsIn(nc)) {
        if (target === r.module) continue; // self-ref não é aresta
        ensure(`module:${target}`, () => ({ id: `module:${target}`, type: 'module', module: target,
          purpose: '', trust: '', owner: '', permission_prefix: '', charter_adr: '', path: null,
          catalog_kind: 'referenced-only', catalog_status: 'referenced-only' }));
        addEdge(mid, `module:${target}`, 'delegatesTo', 'not_contains', note);
      }
    }
    // Dependência explícita. Aceita `Sells` ou `Modules/Sells`; diferente de
    // not_contains, declara consumo real sem fingir delegação de escopo.
    for (const declared of r.depends_on || []) {
      const target = String(declared).replace(/^Modules\//, '').trim();
      if (!target || target === r.module) continue;
      ensure(`module:${target}`, () => ({ id: `module:${target}`, type: 'module', module: target,
        purpose: '', trust: '', owner: '', permission_prefix: '', charter_adr: '', path: null,
        catalog_kind: 'referenced-only', catalog_status: 'referenced-only' }));
      addEdge(mid, `module:${target}`, 'dependsOn', 'depends_on');
    }
    // migrações planejadas (drift_alerts.pertence_a)
    for (const target of r.migrate_targets) {
      if (target === r.module) continue;
      ensure(`module:${target}`, () => ({ id: `module:${target}`, type: 'module', module: target,
        purpose: '', trust: '', owner: '', permission_prefix: '', charter_adr: '', path: null,
        catalog_kind: 'referenced-only', catalog_status: 'referenced-only' }));
      addEdge(mid, `module:${target}`, 'migratesTo', 'drift_alerts.pertence_a');
    }
  }

  // ── relações ADR→ADR (linhagem de decisão) ────────────────────────────────
  // Sem `adrRelations` o comportamento é idêntico ao de antes (nenhuma aresta adr→adr),
  // que é o que mantém os testes sintéticos de módulo válidos sem tocá-los.
  if (adrRel) {
    const idx = {
      knownSlugs: adrRel.slugs,
      collidedNums: adrRel.collidedNums,
      tombstonedSlugs: opts.tombstonedAdrSlugs || new Set(),
    };
    /** Cria/atualiza o nó de uma ponta. Só carimba `slug` quando o número é inequívoco. */
    const ensureAdrNode = (t) => {
      const n = ensure(t.id, () => {
        const base = { id: t.id, type: 'adr', num: t.num, slug: '', exists: t.exists };
        // `tombstoned` só aparece quando true: nó de ADR normal fica byte-idêntico ao de antes.
        if (t.tombstoned) base.tombstoned = true;
        return base;
      });
      if (!n.slug && t.exists && !idx.collidedNums.has(t.num)) n.slug = t.slug;
      return n;
    };
    // campo do frontmatter → tipo de aresta. `source` guarda o campo, igual às demais.
    const REL = [
      ['supersedes', 'supersedes'],
      ['supersedes_partially', 'supersedesPartially'],
      ['superseded_by', 'supersededBy'],
    ];
    for (const a of adrRel.records) {
      const from = resolveAdrTarget(a.slug, idx);
      if (!from) continue;
      for (const [field, edgeType] of REL) {
        for (const declared of a[field] || []) {
          const to = resolveAdrTarget(declared, idx);
          if (!to || to.id === from.id) continue; // self-ref não é aresta (medido: 0, guarda mesmo assim)
          ensureAdrNode(from);
          ensureAdrNode(to);
          addEdge(from.id, to.id, edgeType, field);
        }
      }
    }
  }

  // Relação estilo Backstage/Cortex: fronteira declarada e consumo de tabela viram
  // dependsOn explícito, preservando também a aresta-fonte auditável.
  for (const e of [...edges]) {
    if ((e.type === 'delegatesTo' || e.type === 'migratesTo') && e.from !== e.to) {
      addEdge(e.from, e.to, 'dependsOn', e.type, e.note || undefined);
    }
    if (e.type === 'consumesTable') {
      const table = nodes.get(e.to);
      for (const owner of table?.owners || []) {
        const target = `module:${owner}`;
        if (target !== e.from) addEdge(e.from, target, 'dependsOn', 'db_tables_consumed→db_tables_owned', table.name);
      }
    }
  }

  // ── diagnósticos (arestas penduradas + smells de tabela) ──────────────────
  for (const n of nodes.values()) {
    if (n.type === 'table') n.ownership_mode = n.owners.length > 1 ? 'shared-declared' : n.owners.length === 1 ? 'single' : 'unowned';
  }

  const diagnostics = {
    referenced_only_modules: [...nodes.values()]
      .filter((n) => n.type === 'module' && n.catalog_status === 'referenced-only')
      .map((n) => ({ module: n.module, reason: 'referenciado por SCOPE, sem descritor próprio' })),
    dangling_module_refs: [],
    // Com `adrRelations` a existência é decidida por SLUG (definitiva), então o
    // diagnóstico vale mesmo sem `knownAdrs` — que só cobre o eixo módulo→adr.
    dangling_adr_refs: (knownAdrs || adrRel)
      ? [...nodes.values()]
          // ADR TOMBADA (0316) não é pendurada: é morte legítima, com lápide curada em
          // governance/adr-tombstones.json. Mesma regra do adr-index-generate.mjs.
          .filter((n) => n.type === 'adr' && n.exists === false && !n.tombstoned)
          .flatMap((n) => edges.filter((e) => e.to === n.id).map((e) => ({ from: e.from, to: n.id, type: e.type, source: e.source })))
      : [],
    // Informativo (nunca fatal): quem sucede ADR já esquecida fisicamente.
    adr_supersession_of_tombstoned: [...nodes.values()]
      .filter((n) => n.type === 'adr' && n.tombstoned === true)
      .flatMap((n) => edges.filter((e) => e.to === n.id).map((e) => ({ from: e.from, to: n.id, type: e.type, source: e.source }))),
    consumed_tables_without_catalog_owner: [...nodes.values()]
      .filter((n) => n.type === 'table' && n.consumers.length > 0 && n.owners.length === 0 && n.legacy_views.length === 0)
      .map((n) => ({ table: n.name, consumers: [...n.consumers].sort() })),
    tables_owned_by_multiple: [...nodes.values()]
      .filter((n) => n.type === 'table' && n.owners.length > 1)
      .map((n) => ({ table: n.name, owners: [...n.owners].sort() })),
  };
  for (const k of Object.keys(diagnostics)) {
    diagnostics[k].sort((a, b) => JSON.stringify(a).localeCompare(JSON.stringify(b)));
  }

  return { nodes: [...nodes.values()], edges, diagnostics, moduleCount: moduleSet.size };
}

// ─────────────────────────────────────────────────────────────────────────────
// Serialização determinística.
// ─────────────────────────────────────────────────────────────────────────────

/** Ordena nós por id; arestas por (from, type, to, note). */
function sortGraph(graph) {
  const nodes = [...graph.nodes].sort((a, b) => a.id.localeCompare(b.id));
  // normaliza arrays internos dos nós (owners/consumers/providers/legacy_views) pra determinismo
  for (const n of nodes) {
    for (const f of ['owners', 'consumers', 'providers', 'legacy_views']) {
      if (Array.isArray(n[f])) n[f] = [...new Set(n[f])].sort();
    }
  }
  const edges = [...graph.edges].sort((a, b) =>
    (a.from + '|' + a.type + '|' + a.to + '|' + (a.note || '')).localeCompare(
      b.from + '|' + b.type + '|' + b.to + '|' + (b.note || ''),
    ),
  );
  return { nodes, edges };
}

/**
 * Totais do grafo. Saem no TERMINAL, não no catalog.json (2026-12-24): um total muda a cada nó
 * novo, então dois PRs que acrescentam coisas diferentes colidiam sempre no bloco `stats`.
 * Medido em 21-24/12: 47 de 49 conflitos do catalog.json eram só esse bloco. Ninguém o lia.
 */
function estatisticas(graph) {
  const { nodes, edges } = graph;
  const byEdgeType = {};
  for (const t of EDGE_TYPES) byEdgeType[t] = 0;
  for (const e of edges) byEdgeType[e.type] = (byEdgeType[e.type] || 0) + 1;
  const byNodeType = {};
  for (const t of NODE_TYPES) byNodeType[t] = 0;
  for (const n of nodes) byNodeType[n.type] = (byNodeType[n.type] || 0) + 1;
  const danglingTotal =
    graph.diagnostics.dangling_module_refs.length + graph.diagnostics.dangling_adr_refs.length;
  return {
    modules: graph.moduleCount,
    nodes: nodes.length,
    edges: edges.length,
    by_node_type: byNodeType,
    by_edge_type: byEdgeType,
    dangling: danglingTotal,
  };
}

/** Monta o objeto catalog (sem totais, ver `estatisticas`) em JSON determinístico + newline final. */
function serialize(graph) {
  const { nodes, edges } = sortGraph(graph);
  const catalog = {
    $generator: 'scripts/governance/catalog-graph.mjs',
    $doc: 'Grafo tipado DERIVADO dos memory/requisitos/*/SCOPE.md (ADR 0256). NÃO editar à mão — a próxima geração sobrescreve. Regenerar: node scripts/governance/catalog-graph.mjs --write',
    $enforcement: 'Quem é required é a branch protection — o dono é governance/required-checks-baseline.json. Nasceu advisory em 2026-07 (ADR 0314/0275) e foi promovido em 2026-08-05 (ADR 0370); este campo NÃO declara o estado atual, aponta pro dono (§5 2026-07-16).',
    node_types: NODE_TYPES,
    edge_types: EDGE_TYPES,
    nodes,
    edges,
    diagnostics: graph.diagnostics,
  };
  return JSON.stringify(catalog, null, 2) + '\n';
}

/** Consulta pequena e estável para IA/CLI: nó + relações de entrada/saída. */
function queryGraph(graph, term) {
  const q = String(term || '').toLowerCase();
  const node = graph.nodes.find((n) => n.id.toLowerCase() === q)
    || graph.nodes.find((n) => [n.module, n.name, n.prefix, n.num].filter(Boolean).some((v) => String(v).toLowerCase() === q));
  if (!node) return null;
  return {
    node,
    outgoing: graph.edges.filter((e) => e.from === node.id),
    incoming: graph.edges.filter((e) => e.to === node.id),
  };
}

// ─────────────────────────────────────────────────────────────────────────────
// Relatório de diagnósticos no console (dry/write/check).
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Tombstones de módulo curados em `governance/ghost-rename-map.json` (chave
 * `excluded`). Este arquivo é o DONO de "esse nome foi removido, quando e por
 * qual ADR" — aqui só se LÊ, nunca se re-declara (§5: aponta pro dono, não
 * restateia). Devolve `null` quando não deu pra ler, pra a mensagem poder dizer
 * que NÃO classificou em vez de chamar módulo morto de "fronteira futura".
 * @returns {Record<string, any> | null}
 */
function loadModuleTombstones() {
  const abs = join(ROOT, 'governance/ghost-rename-map.json');
  if (!existsSync(abs)) return null;
  try {
    const j = JSON.parse(readFileSync(abs, 'utf8'));
    const ex = j.excluded;
    return ex && typeof ex === 'object' && !Array.isArray(ex) ? ex : null;
  } catch {
    return null;
  }
}

/**
 * Separa os `referenced-only` em três baldes. O rótulo antigo dizia "fronteira
 * futura/legada" pros dois casos juntos — e a maioria são módulos MORTOS por ADR,
 * não fronteira. Puro de propósito: recebe a lista e o mapa, não lê disco.
 *
 * NÃO mexe em nó, aresta nem no catalog.json — é só como o diagnóstico se
 * apresenta. A classificação vem do tombstone curado, nunca de heurística de nome.
 *
 * @param {{module: string}[]} refOnly
 * @param {Record<string, any>} tombstones  `excluded` do ghost-rename-map
 */
export function classifyReferencedOnly(refOnly, tombstones) {
  const removidos = [], ambiguos = [], futuros = [];
  for (const r of refOnly ?? []) {
    const t = tombstones?.[r.module];
    if (!t) { futuros.push(r.module); continue; }
    // `removed_at` é o que QUALIFICA a morte (mesma régua do knowledge-drift):
    // tombstone sem data é fila humana, não fato consumado.
    if (t.removed_at) removidos.push({ module: r.module, adr: t.removed_by_adr || '', em: t.removed_at });
    else ambiguos.push(r.module);
  }
  return { removidos, ambiguos, futuros };
}

function reportDiagnostics(graph) {
  const d = graph.diagnostics;
  const dm = d.dangling_module_refs, da = d.dangling_adr_refs;
  const co = d.consumed_tables_without_catalog_owner, tm = d.tables_owned_by_multiple;
  const ro = d.referenced_only_modules || [];
  if (dm.length) {
    console.error(`🔴 ${dm.length} aresta(s) → módulo SEM SCOPE.md no catálogo (rename não-propagado, módulo CLASSE B do core, ou módulo futuro — ver a nota):`);
    for (const e of dm) console.error(`   ${e.from} --${e.type}--> ${e.to}  (${e.source}${e.note ? `: "${e.note}"` : ''})`);
  }
  if (da.length) {
    console.error(`🔴 ${da.length} aresta(s) → ADR INEXISTENTE em memory/decisions/:`);
    for (const e of da) console.error(`   ${e.from} --${e.type}--> ${e.to}  (${e.source})`);
  }
  if (tm.length) {
    console.error(`🟡 ${tm.length} tabela(s) com co-ownership declarado por 2+ módulos (claims preservados para revisão):`);
    for (const t of tm) console.error(`   ${t.table} → ${t.owners.join(', ')}`);
  }
  if (co.length) {
    console.log(`ℹ️  ${co.length} tabela(s) consumida(s) sem dono no catálogo (pode ser core UltimatePOS): ${co.map((t) => t.table).join(', ')}`);
  }
  const ts = d.adr_supersession_of_tombstoned || [];
  if (ts.length) {
    console.log(`ℹ️  ${ts.length} aresta(s) → ADR TOMBADA (ADR 0316 — morte legítima com lápide curada, NÃO é pendurada): ${ts.map((e) => `${e.from} --${e.type}--> ${e.to}`).join(' · ')}`);
  }
  if (ro.length) {
    const tomb = loadModuleTombstones();
    if (tomb === null) {
      console.log(`ℹ️  ${ro.length} módulo(s) referenced-only, NÃO classificados (ghost-rename-map.json ausente ou ilegível): ${ro.map((x) => x.module).join(', ')}`);
    } else {
      const { removidos, ambiguos, futuros } = classifyReferencedOnly(ro, tomb);
      if (removidos.length) console.log(`ℹ️  ${removidos.length} módulo(s) citado(s) mas REMOVIDO(s) — tombstone curado, não é fronteira: ${removidos.map((r) => `${r.module} (ADR ${r.adr || '—'}, ${r.em})`).join(' · ')}`);
      if (ambiguos.length) console.log(`ℹ️  ${ambiguos.length} módulo(s) citado(s) com tombstone SEM data (fila humana no ghost-rename-map): ${ambiguos.join(', ')}`);
      if (futuros.length) console.log(`ℹ️  ${futuros.length} módulo(s) referenced-only sem tombstone (fronteira futura, sem SCOPE próprio): ${futuros.join(', ')}`);
    }
  }
  if (!dm.length && !da.length && !tm.length) console.log('✅ integridade: nenhuma aresta pendurada nem conflito de ownership.');
  return dm.length + da.length; // "fatais" pro exit do --check
}

// ─────────────────────────────────────────────────────────────────────────────
// main
// ─────────────────────────────────────────────────────────────────────────────

/**
 * Arestas que compõem o FLUXO entre módulos. Deliberadamente um subconjunto:
 * `hasComponent` (419) e `governedByAdr`/`charteredByAdr` (135) são verdadeiras mas
 * viram cabelo — um diagrama que mostra tudo não mostra nada.
 */
const MERMAID_FLOW_EDGES = new Set(['dependsOn', 'delegatesTo', 'migratesTo']);
const MERMAID_ARROW = { dependsOn: '-->', delegatesTo: '-.->', migratesTo: '==>' };

/**
 * VISTA (não fonte) — renderiza o grafo já derivado como mermaid.
 *
 * POR QUE EXISTE: o `catalog.json` responde "quem depende de quem" mas só por `jq` —
 * o dado existe e ninguém consegue OLHAR. Isto não cria fonte nova nem doc paralelo
 * (lápide §5 2026-07-23): é o MESMO grafo, mesma derivação, outra saída.
 *
 * `--focus=<Modulo>` recorta a vizinhança de 1 salto, que é a pergunta que se faz de
 * verdade ("o que quebra se eu mexer no Financeiro?"). Sem foco, o grafo inteiro.
 */
export function toMermaid(graph, { focus = null } = {}) {
  const isMod = (id) => String(id).startsWith('module:');
  const nm = (id) => String(id).replace(/^module:/, '');

  let edges = graph.edges.filter((e) => MERMAID_FLOW_EDGES.has(e.type) && isMod(e.from) && isMod(e.to));
  if (focus) {
    const f = `module:${focus}`;
    if (!graph.nodes.some((n) => n.id === f)) return { erro: `módulo não está no grafo: ${focus}` };
    edges = edges.filter((e) => e.from === f || e.to === f);
  }

  const usados = new Set();
  for (const e of edges) { usados.add(nm(e.from)); usados.add(nm(e.to)); }

  const linhas = ['graph LR'];
  for (const m of [...usados].sort()) linhas.push(`  ${m}["${m}"]`);
  const vistas = new Set();
  for (const e of edges.slice().sort((a, b) => (a.from + a.to + a.type).localeCompare(b.from + b.to + b.type))) {
    const l = `  ${nm(e.from)} ${MERMAID_ARROW[e.type]} ${nm(e.to)}`;
    if (vistas.has(l)) continue; // 2 SCOPE.md podem declarar a mesma aresta
    vistas.add(l);
    linhas.push(l);
  }

  // Módulos SEM nenhuma aresta de fluxo — o silêncio também é informação.
  // SÓ faz sentido na vista GLOBAL: sob --focus, "fora do recorte" ≠ "sem aresta"
  // (eles TÊM arestas, só não com o módulo focado). Reportar ali seria o instrumento
  // respondendo uma pergunta PARECIDA com a feita — a classe LC-08.
  const ilhas = focus
    ? null
    : graph.nodes.filter((n) => n.type === 'module').map((n) => nm(n.id)).filter((m) => !usados.has(m)).sort();

  return { mermaid: linhas.join('\n'), modulos: usados.size, arestas: vistas.size, ilhas };
}

// ── ACOPLAMENTO DERIVADO (advisory) ─────────────────────────────────────────
// O grafo acima mede a fronteira DECLARADA (frontmatter escrito à mão). Este bloco
// mede a REAL (import no código) e reporta o delta. Medição 2026-08-12: dos 57 pares
// vivos em produção, só 16 estavam declarados (28%) — logo `depends_on` sozinho NÃO
// serve de inventário de fronteira, e um mutirão de backfill à mão só reinicia o
// relógio do apodrecimento (§5 2026-07-12). Aqui o fato é DERIVADO; o SCOPE segue
// dono da NORMA (`not_contains` = delegação declarada), que é decisão humana.
//
// CRITÉRIO e seu FP (medido antes de instalar, §5): só `use Modules\X\…` em linha de
// código. Docblock/comentário/string NÃO entram — 0 linhas de comentário casaram o
// padrão no corpus (o grep solto contava 116 pares; por import real são 41). O preço
// é ser PISO, não teto: container/facade/string, query crua em tabela alheia e
// `resources/js` ficam invisíveis. Advisory por desenho — exit 0 SEMPRE, nunca
// bloqueia merge (promoção a required é flip [W] com mordida provada, ADR 0336/0275).
const CAMADA_DADO = new Set(['Entities', 'Models']);
const CAMADA_COMPORTAMENTO = new Set(['Concerns', 'Scopes', 'Traits', 'Utils']);
const CAMADA_CONTRATO = new Set(['Contracts', 'Contract', 'Dto', 'DTO', 'Events', 'Exceptions', 'Repositories']);
/** Quantos módulos-origem distintos tornam um símbolo "cross-cutting" (derivado, não lista à mão). */
const LIMIAR_CROSS_CUTTING = 5;

/** Classifica o peso do acoplamento pela camada importada (pior camada vence). */
function pesoDaCamada(camada) {
  if (CAMADA_DADO.has(camada)) return 'dado';
  if (CAMADA_COMPORTAMENTO.has(camada)) return 'comportamento';
  if (CAMADA_CONTRATO.has(camada)) return 'contrato';
  return 'servico';
}
const ORDEM_PESO = { dado: 3, comportamento: 2, servico: 1, contrato: 0 };

/**
 * Extrai arestas REAIS de linhas `path:código` do git grep.
 * @param {string[]} linhas
 * @param {{modulosVivos:Set<string>, incluirTestes?:boolean}} opts
 */
function parseImportsCruzados(linhas, { modulosVivos, incluirTestes = false }) {
  const out = [];
  for (const linha of linhas) {
    const corte = linha.indexOf(':');
    if (corte < 0) continue;
    const path = linha.slice(0, corte);
    const code = linha.slice(corte + 1);
    if (!incluirTestes && /\/Tests?\//i.test(path)) continue;
    const src = (path.match(/^Modules\/([A-Za-z]+)\//) || [])[1];
    const m = code.match(/^\s*use\s+Modules[\\/]([A-Z][A-Za-z]+)[\\/](.+?);/);
    if (!src || !m) continue;
    const dst = m[1];
    if (dst === src || !modulosVivos.has(dst) || !modulosVivos.has(src)) continue;
    const partes = m[2].split(/[\\/]/);
    // `use Modules\X\Y\Sym as Alias;` — sem tirar o alias, o MESMO símbolo importado com
    // 2 apelidos vira 2 símbolos e o limiar cross-cutting conta errado (5 casos no corpus).
    const simbolo = partes[partes.length - 1].replace(/\s+as\s+\w+$/i, '').trim();
    // FQCN é a IDENTIDADE do símbolo (ver `simbolosCrossCutting`). O basename não serve:
    // dois módulos podem ter classes homônimas, e agrupá-las funde símbolos distintos.
    const fqcn = `Modules\\${dst}\\${[...partes.slice(0, -1), simbolo].join('\\')}`;
    // `grupo` = segmentos ENTRE a camada e o símbolo (`Entities\Mcp\McpTask` → `Mcp`).
    // É o que revela SUB-TEMA dentro de um par: sem ele, 83 imports de `Entities\Mcp` e
    // 11 de `Services\TaskRegistry` viram o mesmo indistinto "Forja → Jana".
    const grupo = partes.slice(1, -1).join('\\');
    out.push({ src, dst, camada: partes[0] || '?', grupo, simbolo, fqcn });
  }
  return out;
}

/**
 * Símbolos importados por ≥ limiar módulos distintos = primitiva cross-cutting (derivado).
 *
 * Agrupa por FQCN, NUNCA por nome curto: classes homônimas de módulos diferentes são
 * símbolos DIFERENTES, e somá-las infla o limiar. Defeito medido 2026-08-12 —
 * `Subscription` existe em `Modules\Superadmin\Entities` (4 importadores) E em
 * `Modules\RecurringBilling\Models` (1): somados por basename davam 5, cruzavam o corte
 * e eram eleitos "primitiva", sem nenhuma qualificar sozinha.
 */
function identidadeDoSimbolo(ref) {
  return ref.fqcn || `Modules\\${ref.dst}\\${ref.simbolo}`;
}

function simbolosCrossCutting(refs, limiar = LIMIAR_CROSS_CUTTING) {
  const porSimbolo = new Map();
  for (const r of refs) {
    const id = identidadeDoSimbolo(r);
    if (!porSimbolo.has(id)) porSimbolo.set(id, new Set());
    porSimbolo.get(id).add(r.src);
  }
  return new Set([...porSimbolo].filter(([, srcs]) => srcs.size >= limiar).map(([s]) => s));
}

/** Agrega refs em pares e confronta com as arestas declaradas do grafo. */
function compararFronteira(refs, graph, { limiar = LIMIAR_CROSS_CUTTING, modulosVivos = null } = {}) {
  const cross = simbolosCrossCutting(refs, limiar);
  const declaradas = new Map();
  for (const e of graph.edges) {
    if (e.type !== 'dependsOn' && e.type !== 'delegatesTo') continue;
    const f = e.from.replace(/^module:/, '');
    const t = e.to.replace(/^module:/, '');
    // Alvo REMOVIDO não é "fronteira sem import" — é tombstone, e já tem diagnóstica
    // curada própria (referenced-only). Contar aqui inflaria o número com ruído.
    if (modulosVivos && !modulosVivos.has(t)) continue;
    if (!declaradas.has(f)) declaradas.set(f, new Set());
    declaradas.get(f).add(t);
  }
  const pares = new Map();
  for (const r of refs) {
    const k = `${r.src}>${r.dst}`;
    let p = pares.get(k);
    if (!p) {
      p = { src: r.src, dst: r.dst, imports: 0, peso: 'contrato', simbolos: new Set(), grupos: new Map(), soPrimitiva: true };
      pares.set(k, p);
    }
    p.imports++;
    p.simbolos.add(r.simbolo);
    const gk = r.grupo ? `${r.camada}\\${r.grupo}` : (r.camada || '?');
    p.grupos.set(gk, (p.grupos.get(gk) || 0) + 1);
    if (!cross.has(identidadeDoSimbolo(r))) p.soPrimitiva = false;
    const w = pesoDaCamada(r.camada);
    if (ORDEM_PESO[w] > ORDEM_PESO[p.peso]) p.peso = w;
  }
  const lista = [...pares.values()].map((p) => {
    // O grupo DOMINANTE do par. `declarado` é binário POR PAR (`declaradas.get(src).has(dst)`),
    // então uma delegação verdadeira num tema absolve todo import do outro — e sem o grupo
    // não há como o leitor ver isso. Fato derivado, sem limiar: quem julga é humano.
    const top = [...p.grupos].sort((a, b) => b[1] - a[1] || a[0].localeCompare(b[0]))[0];
    return {
      ...p,
      simbolos: [...p.simbolos].sort(),
      grupoTop: top ? { nome: top[0], n: top[1] } : null,
      declarado: Boolean(declaradas.get(p.src)?.has(p.dst)),
    };
  });
  const naoDeclaradas = lista.filter((p) => !p.declarado);
  const reais = new Set(lista.map((p) => `${p.src}>${p.dst}`));
  const soDeclaradas = [];
  for (const [f, alvos] of declaradas) {
    for (const t of alvos) if (!reais.has(`${f}>${t}`)) soDeclaradas.push({ src: f, dst: t });
  }
  return {
    pares: lista.sort((a, b) => b.imports - a.imports || a.src.localeCompare(b.src)),
    confirmadas: lista.length - naoDeclaradas.length,
    naoDeclaradas,
    soDeclaradas,
    crossCutting: [...cross].sort(),
  };
}

// ── FRONTEIRA POR TABELA (advisory) ─────────────────────────────────────────
// Eixo que o import NÃO enxerga: `DB::table('x')` cru numa tabela de outro módulo.
// O dono é DERIVADO de quem faz `Schema::create('x')` na migration — não do
// `db_tables_owned` escrito à mão (que 1 módulo declara). Medição 2026-08-12: 340
// tabelas com dono derivado; 27 pares cross-module por query crua.
//
// AMBIGUIDADE ASSUMIDA: "quem criou a migration" ≠ "de quem é o conceito". O caso real
// é `failed_jobs` — tabela de INFRA do Laravel criada por uma migration do Whatsapp, o
// que faria Jana/Governance parecerem acoplados a Whatsapp. Resolvido pelo MESMO truque
// derivado dos símbolos (nunca lista à mão, §5 2026-06-30): tabela consultada por
// ≥ LIMIAR módulos distintos é INFRA COMPARTILHADA, não fronteira.
const LIMIAR_TABELA_COMPARTILHADA = 3;
const CORE = '(core)';

/**
 * Dono derivado da tabela: quem a cria na migration. Core (database/migrations) marcado.
 * DISPUTA é reportada, não resolvida em silêncio: quando 2+ módulos criam a MESMA tabela,
 * "first-wins" calado esconderia um conflito de ownership real (medido: 2 no corpus —
 * nfe_certificados e nfse_emissoes, NFSe vs NfeBrasil). A diagnóstica do grafo DECLARADO
 * diz "0 conflito"; ela olha o `db_tables_owned`, não a árvore.
 */
function derivarDonoDeTabela(linhasModulo, linhasCore = []) {
  const criadores = new Map();
  for (const l of linhasModulo) {
    const i = l.indexOf(':');
    const mod = (l.slice(0, i).match(/^Modules\/([A-Za-z]+)\//) || [])[1];
    const t = (l.slice(i + 1).match(/Schema::create\('([a-z0-9_]+)'/) || [])[1];
    if (!mod || !t) continue;
    if (!criadores.has(t)) criadores.set(t, new Set());
    criadores.get(t).add(mod);
  }
  const dono = new Map();
  const conflitos = [];
  for (const [t, mods] of criadores) {
    const lista = [...mods].sort();
    dono.set(t, lista[0]);
    if (lista.length > 1) conflitos.push({ tabela: t, modulos: lista });
  }
  for (const l of linhasCore) {
    const t = (l.match(/Schema::create\('([a-z0-9_]+)'/) || [])[1];
    if (t && !dono.has(t)) dono.set(t, CORE);
  }
  return { dono, conflitos: conflitos.sort((a, b) => a.tabela.localeCompare(b.tabela)) };
}

/**
 * Extrai toques crus cross-module em tabela alheia. Dois padrões, mesma pergunta:
 *
 *   `DB::table('x')`     — LÊ ou ESCREVE linha na tabela do outro          (via: 'query')
 *   `Schema::table('x')` — ALTERA a ESTRUTURA da tabela do outro           (via: 'alter')
 *
 * O ALTER entrou depois (2026-08-12) e é o sinal MAIS forte dos dois: adicionar coluna na
 * casa alheia é ownership, não uso. Ele era invisível aos dois eixos por construção — o dono
 * só sai de `Schema::create` e o consumo só saía de `DB::table` — e escondia um par que
 * NENHUMA baseline conhecia (`NfeBrasil>NFSe`, coluna nova em `nfse_emissoes`).
 *
 * Medido antes de instalar (§5: há 4 lápides de guard que reprovava o legítimo por não medir):
 * 237 ALTER na PRÓPRIA tabela · 61 em tabela CORE (excluídos pela regra que já existia) ·
 * 3 cross-module · 1 novo. Não é eixo novo nem baseline nova: mesmo dono, mesmo par, mesma
 * catraca.
 *
 * `DB::table($var)` continua contado à parte como NÃO RESOLVÍVEL — "não medi" ≠ "não há"
 * (§5 2026-07-29).
 */
function parseQueriesCruas(linhas, { donoDe, modulosVivos }) {
  const refs = [];
  let dinamico = 0, semDono = 0;
  for (const l of linhas) {
    const i = l.indexOf(':');
    if (i < 0) continue;
    const path = l.slice(0, i), code = l.slice(i + 1);
    if (/\/Tests?\//i.test(path)) continue;
    const src = (path.match(/^Modules\/([A-Za-z]+)\//) || [])[1];
    if (!src || !modulosVivos.has(src)) continue;
    const mQuery = code.match(/DB::table\('([a-z0-9_]+)'/);
    const mAlter = code.match(/Schema::table\('([a-z0-9_]+)'/);
    if (!mQuery && !mAlter) { if (/DB::table\(\s*\$/.test(code)) dinamico++; continue; }
    const via = mQuery ? 'query' : 'alter';
    const tabela = (mQuery || mAlter)[1];
    const dono = donoDe.get(tabela);
    if (!dono) { semDono++; continue; }
    if (dono === src || dono === CORE) continue; // própria tabela ou core UltimatePOS
    // Migration é append-only por construção: escrita que entra por lá NUNCA sai. Não é
    // motivo pra ignorar (medido: só 10% dos pares são só-migration), mas o leitor precisa
    // distinguir "o módulo faz isso todo dia" de "fez uma vez, em 2026-05".
    refs.push({ src, dono, tabela, via, emMigration: /\/Database\/Migrations\//i.test(path) });
  }
  return { refs, dinamico, semDono };
}

/** Tabelas lidas por ≥ limiar módulos distintos = infra compartilhada (derivado). */
function tabelasCompartilhadas(refs, limiar = LIMIAR_TABELA_COMPARTILHADA) {
  const porTabela = new Map();
  for (const r of refs) {
    if (!porTabela.has(r.tabela)) porTabela.set(r.tabela, new Set());
    porTabela.get(r.tabela).add(r.src);
  }
  return new Set([...porTabela].filter(([, s]) => s.size >= limiar).map(([t]) => t));
}

/** Agrega em pares src→dono, separando o que é infra compartilhada. */
function agruparFronteiraDeTabela(refs, { limiar = LIMIAR_TABELA_COMPARTILHADA } = {}) {
  const infra = tabelasCompartilhadas(refs, limiar);
  const pares = new Map();
  for (const r of refs) {
    if (infra.has(r.tabela)) continue;
    const k = `${r.src}>${r.dono}`;
    if (!pares.has(k)) pares.set(k, { src: r.src, dono: r.dono, n: 0, tabelas: new Set(), alter: 0, mig: 0, runtime: 0 });
    const o = pares.get(k);
    o.n++; o.tabelas.add(r.tabela);
    if (r.via === 'alter') o.alter++;
    if (r.emMigration) o.mig++; else o.runtime++;
  }
  return {
    pares: [...pares.values()]
      .map((o) => ({ ...o, tabelas: [...o.tabelas].sort() }))
      .sort((a, b) => b.n - a.n || a.src.localeCompare(b.src)),
    infra: [...infra].sort(),
  };
}

function reportFronteiraDeTabela(modulosVivos) {
  const { dono: donoDe, conflitos } = derivarDonoDeTabela(
    grepArvore(["Schema::create\\('"], 'Modules/*/Database/Migrations/*.php'),
    grepArvore(["Schema::create\\('"], 'database/migrations/*.php').map((l) => l.slice(l.indexOf(':') + 1)),
  );
  const { refs, dinamico, semDono } = parseQueriesCruas(
    grepArvore(['DB::table\\(', "Schema::table\\('"], 'Modules/*.php'),
    { donoDe, modulosVivos },
  );
  const r = agruparFronteiraDeTabela(refs);
  console.log('');
  console.log(
    `[catalog-graph] fronteira por TABELA (query crua): ${donoDe.size} tabelas com dono derivado · ` +
    `${r.pares.length} pares cross-module`,
  );
  if (r.infra.length) {
    console.log(`ℹ️  infra compartilhada (≥${LIMIAR_TABELA_COMPARTILHADA} módulos leem — não é fronteira): ${r.infra.join(', ')}`);
  }
  for (const c of conflitos) {
    console.log(`⚠️  ownership DISPUTADO: \`${c.tabela}\` criada por migration de ${c.modulos.join(' E ')} — dono atribuído: ${c.modulos[0]}`);
  }
  for (const p of r.pares) {
    // `mig=N runtime=M` separa "faz isso todo dia" de "fez uma vez em 2026-05"; `alter=N`
    // marca o toque na ESTRUTURA, que é ownership e não uso. Nenhum dos dois muda veredito
    // — mudam o que o leitor entende antes de decidir.
    const selo = [
      p.alter ? `alter=${p.alter}` : null,
      `mig=${p.mig} runtime=${p.runtime}`,
    ].filter(Boolean).join(' · ');
    console.log(`  ${p.src} → ${p.dono}  (${p.n} toques · ${selo}) ${p.tabelas.slice(0, 4).join(', ')}`);
  }
  console.log(
    `ℹ️  não resolvido (NÃO é zero): ${dinamico} \`DB::table($var)\` dinâmico · ` +
    `${semDono} em tabela sem migration localizada.`,
  );
  return r;
}

/**
 * Lê a árvore viva. Distingue "sem match" (rc=1, legítimo) de FALHA REAL (rc≠0/1) —
 * saída vazia de comando que quebrou não é evidência de ausência (§5 2026-07-31/08-01).
 */
function grepArvore(padroes, pathspec) {
  // `-e` explícito: padrão que comece com `-` seria lido como switch e o git sai rc=129
  // (visto na revisão com `->table\('`). Sem isso, o erro viraria exceção fora de hora.
  const args = ['grep', '-I', '-E', ...padroes.flatMap((p) => ['-e', p]), '--', pathspec];
  try {
    return execFileSync('git', args, { cwd: ROOT, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024 })
      .split('\n').filter(Boolean);
  } catch (err) {
    if (err && err.status === 1) return []; // sem ocorrência: legítimo
    throw new Error(`git grep falhou (status=${err && err.status}): ${err && err.message}`);
  }
}

function lerImportsDaArvore() {
  return grepArvore(['^\\s*use\\s+Modules.[A-Z][A-Za-z]+'], 'Modules/*.php');
}

function reportAcoplamento(graph) {
  const modulosVivos = new Set(readdirSync(join(ROOT, 'Modules')));
  const refs = parseImportsCruzados(lerImportsDaArvore(), { modulosVivos });
  const r = compararFronteira(refs, graph, { modulosVivos });
  const cobertura = r.pares.length ? ((r.confirmadas / r.pares.length) * 100).toFixed(1) : '—';
  console.log(
    `[catalog-graph] acoplamento REAL: ${r.pares.length} pares em produção · ` +
    `${r.confirmadas} declarados (${cobertura}%) · ${r.naoDeclaradas.length} NÃO declarados · ` +
    `${r.soDeclaradas.length} declarados sem import`,
  );
  if (r.crossCutting.length) {
    console.log(
      `ℹ️  primitiva cross-cutting (≥${LIMIAR_CROSS_CUTTING} módulos importam — não é fronteira, é alojamento): ` +
      r.crossCutting.join(', '),
    );
  }
  const negocio = r.naoDeclaradas.filter((p) => !p.soPrimitiva);
  const primitiva = r.naoDeclaradas.filter((p) => p.soPrimitiva);
  if (primitiva.length) {
    console.log(`ℹ️  ${primitiva.length} par(es) não-declarados são SÓ primitiva cross-cutting — 1 decisão, não ${primitiva.length}.`);
  }
  for (const p of negocio) {
    const selo = p.peso === 'dado' ? '⚠️ ' : '  ';
    console.log(`${selo}${p.src} → ${p.dst}  (${p.imports} imports · ${p.peso}) ${p.simbolos.slice(0, 3).join(', ')}`);
  }
  // Par DECLARADO não é dívida — mas também não pode ser INVISÍVEL, e até 2026-08-13 era:
  // este loop só imprimia os NÃO-declarados, e `confirmadas` era só um número no cabeçalho.
  // Como `declarado` é binário POR PAR, uma delegação verdadeira num tema absolve todo import
  // do outro. Medido no dia: `Forja → Jana` saiu declarado com 94 imports (as duas delegações
  // do `not_contains` do Forja descrevem "Skills governance" e "Chat IA", ~11 imports), e
  // 83 dos 94 eram `Entities\Mcp` — a plataforma que a ADR 0366 (aceita 2026-08-03) mandou
  // PRA Forja e ninguém tinha movido. A maior aresta do repo, fora do radar por 9 dias.
  // O canon já diz qual é o desenho certo: `allowlist_razoes` = "par fica VISÍVEL, isento de
  // morder". Aqui a visibilidade passa a valer pra toda declaração. NENHUM veredito muda:
  // a catraca segue lendo só `naoDeclaradas`, e o exit code é o mesmo.
  const declarados = r.pares.filter((p) => p.declarado);
  if (declarados.length) {
    console.log('');
    console.log(`ℹ️  ${declarados.length} par(es) DECLARADOS — fora da dívida, NÃO fora do radar (o volume e o grupo são o sinal):`);
    for (const p of declarados) {
      const g = p.grupoTop ? ` · maior grupo: ${p.grupoTop.nome} ${p.grupoTop.n}` : '';
      console.log(`   ${p.src} → ${p.dst}  (${p.imports} imports · ${p.peso}${g}) ${p.simbolos.slice(0, 3).join(', ')}`);
    }
  }
  const t = reportFronteiraDeTabela(modulosVivos);
  console.log('');
  console.log(
    `[catalog-graph] advisory — PISO, não teto: import (\`use\`) + query crua (\`DB::table\`) em ` +
    `Modules/**.php. Container/facade/Eloquent via Model alheio/resources/js ficam de fora.`,
  );
  return { ...r, tabela: t };
}

// ── CATRACA de acoplamento módulo→módulo (forward-only) ─────────────────────
// Espelha a `DependencyDirectionTest` (app/ ↛ Modules/), um nível abaixo: lá o eixo é
// núcleo→módulo, aqui é módulo→módulo. Mesma doutrina — a dívida de hoje é CONGELADA e
// a catraca morde só quem PIORA (ADR 0275 forward-only; backfill em massa de legado é
// anti-padrão registrado, §5 2026-07-12).
//
// POR QUE CATRACA E NÃO `depends_on` PREENCHIDO: o campo existe no SCOPE.md e é lido,
// mas só 1 de 32 módulos o declara. Preenchê-lo a partir do dado DERIVADO seria escrever
// à mão o fato que a máquina calcula — a doença que esta medição diagnosticou (28,1% de
// cobertura). Declaração serve pra NORMA (o que PODE), não pra FATO (o que É). A norma
// por par é decisão [W], e esta catraca não a antecipa: ela só impede dívida NOVA entrar
// calada enquanto a decisão não vem.
const COUPLING_BASELINE_REL = 'governance/module-coupling-baseline.json';

// EIXO 2 da mesma catraca: `DB::table('tabela_alheia')`. Ficou 1 dia sem catraca depois que
// o eixo `use` ganhou a dele, e é por aqui que passa o acoplamento mais caro medido —
// `Officeimpresso → Financeiro` faz INSERT direto em `fin_titulos` sem passar pelo `Titulo`
// (o business_id é setado à mão, então NÃO é vazamento de tenant; o que se perde são
// observers/LogsActivity/invariantes do dono). Baseline SEPARADA de propósito: são dívidas
// de natureza diferente e curar uma não pode mexer no congelamento da outra.
const TABLE_COUPLING_BASELINE_REL = 'governance/module-table-coupling-baseline.json';

/** Chave estável de um par. */
function chaveDoPar(p) {
  return `${p.src}>${p.dst}`;
}

/**
 * Normaliza par de TABELA (`{src, dono}`) na forma de par de IMPORT (`{src, dst}`).
 *
 * Existe pra os dois eixos compartilharem UMA comparação (`catracaAcoplamento`) em vez de
 * duas cópias que divergem no primeiro conserto — a régua da casa é estender o dono, não
 * abrir paralelo. Os testes da catraca cobrem os dois eixos por construção.
 */
function paresDeTabelaComoPares(paresTabela) {
  return (paresTabela || []).map((p) => ({ src: p.src, dst: p.dono, tabelas: p.tabelas, n: p.n }));
}

/**
 * Confronta os pares não-declarados com a baseline congelada.
 * @returns {{novos: string[], curados: string[], baseline: string[]}}
 */
function catracaAcoplamento(naoDeclaradas, baselineJson) {
  const isentos = new Set([...(baselineJson.grandfathered || []), ...(baselineJson.allowlist || [])]);
  const atuais = naoDeclaradas.map(chaveDoPar);
  const novos = atuais.filter((k) => !isentos.has(k)).sort();
  const vivos = new Set(atuais);
  const curados = (baselineJson.grandfathered || []).filter((k) => !vivos.has(k)).sort();
  return { novos, curados, baseline: baselineJson.grandfathered || [] };
}

function lerBaselineAcoplamento(rel = COUPLING_BASELINE_REL) {
  const abs = join(ROOT, rel);
  if (!existsSync(abs)) return null;
  return JSON.parse(readFileSync(abs, 'utf8'));
}

function main() {
  const mods = listScopeModules();
  if (!mods.length) {
    console.error('[catalog-graph] nenhum memory/requisitos/*/SCOPE.md encontrado — rode da raiz do repo.');
    process.exit(2);
  }
  const records = [...mods.map(readScope), ...listCoreClassBRecords()];
  const graph = buildGraph(records, {
    knownAdrs: knownAdrNumbers(),
    adrRelations: readAdrIndex(),
    tombstonedAdrSlugs: loadAdrTombstoneSlugs(),
  });
  const content = serialize(graph);
  const outAbs = join(ROOT, OUT_REL);

  if (PRINT_JSON) { process.stdout.write(content); return; }
  if (args.includes('--mermaid')) {
    const fi = args.findIndex((a) => a === '--focus' || a.startsWith('--focus='));
    const focus = fi < 0 ? null : (args[fi].includes('=') ? args[fi].split('=')[1] : args[fi + 1]);
    const v = toMermaid(graph, { focus: focus || null });
    if (v.erro) { console.error(`[catalog-graph] ${v.erro}`); process.exit(1); }
    process.stdout.write(v.mermaid + '\n');
    console.error(
      `[catalog-graph] vista mermaid: ${v.modulos} módulos · ${v.arestas} arestas de fluxo` +
      (focus ? ` (foco: ${focus}, 1 salto)` : '') +
      (v.ilhas && v.ilhas.length ? ` · ${v.ilhas.length} sem NENHUMA aresta de fluxo: ${v.ilhas.join(', ')}` : ''),
    );
    return;
  }
  const qi = args.indexOf('--query');
  if (qi >= 0) {
    const result = queryGraph(graph, args[qi + 1]);
    if (!result) { console.error(`[catalog-graph] nó não encontrado: ${args[qi + 1] || '(vazio)'}`); process.exit(1); }
    console.log(JSON.stringify(result, null, 2));
    return;
  }

  // Advisory: NÃO altera --check (required). Sai sempre 0, mesmo com fronteira não declarada.
  // Roda DENTRO de um job required, então não pode avermelhá-lo — mas também não pode
  // fingir verde quando não conseguiu medir: "não medi" ≠ "não há acoplamento" (§5 2026-07-29).
  if (args.includes('--acoplamento')) {
    let r = null;
    try {
      r = reportAcoplamento(graph);
    } catch (err) {
      console.log(`⚠️  [catalog-graph] acoplamento NÃO MEDIDO (${err && err.message}) — nenhum veredito sobre fronteira.`);
      // Não medi ≠ não há. Se pediram a catraca, ela FALHA em vez de passar calada
      // (§5 2026-07-29: instrumento não afirma verde quando não conseguiu medir).
      if (args.includes('--catraca')) {
        console.error('[catalog-graph] catraca: SEM VEREDITO — a medição falhou, não trate como verde.');
        process.exit(2);
      }
      return;
    }

    if (args.includes('--write-baseline')) {
      const conteudo = JSON.stringify({
        _doc: 'Baseline FORWARD-ONLY da catraca de acoplamento módulo→módulo (catalog-graph --acoplamento --catraca). CONGELA a dívida: par NOVO reprova; a lista só DESCE.',
        _regra: 'Declaração serve pra NORMA (o que PODE), não pra FATO (o que É) — por isso a catraca, e não `depends_on` preenchido a partir do derivado. A norma por par é decisão [W].',
        _medicao: 'node scripts/governance/catalog-graph.mjs --acoplamento (seção de import, pares NÃO declarados)',
        _regenerar: 'node scripts/governance/catalog-graph.mjs --acoplamento --write-baseline. Ao CURAR um par, remova a linha no MESMO PR — a catraca avisa (não reprova) quando há entrada já curada.',
        grandfathered: r.naoDeclaradas.map(chaveDoPar).sort(),
        allowlist: [],
        allowlist_razoes: {},
      }, null, 2) + '\n';
      writeFileSync(join(ROOT, COUPLING_BASELINE_REL), conteudo, 'utf8');
      console.log(`[catalog-graph] baseline de acoplamento gravada → ${COUPLING_BASELINE_REL} (${r.naoDeclaradas.length} pares)`);

      const paresTabela = paresDeTabelaComoPares(r.tabela && r.tabela.pares);
      const conteudoTabela = JSON.stringify({
        _doc: 'Baseline FORWARD-ONLY da catraca de acoplamento por TABELA (`DB::table` cru + `Schema::table` ALTER em tabela de outro módulo). Mesmo desenho da module-coupling-baseline: par NOVO reprova; a lista só DESCE.',
        _regra: 'Este eixo é o que o `use` NÃO enxerga. Dono da tabela é DERIVADO de quem faz `Schema::create` na migration, nunca do `db_tables_owned` escrito à mão. Tabela lida por ≥3 módulos é infra compartilhada e não conta como fronteira — limiar NÃO se baixa pra 3→2: medido em 2026-08-12, isso cegaria o detector em `fin_contas_bancarias` e `subscriptions` pra calar 1 falso-positivo.',
        _medicao: 'node scripts/governance/catalog-graph.mjs --acoplamento (seção "fronteira por TABELA"). O selo `alter=N` marca toque na ESTRUTURA (ownership, mais forte que uso); `mig=N runtime=M` separa "faz todo dia" de "fez uma vez".',
        _regenerar: 'node scripts/governance/catalog-graph.mjs --acoplamento --write-baseline (grava os DOIS eixos). Ao CURAR um par, remova a linha no MESMO PR — a catraca avisa (não reprova) quando há entrada já curada.',
        _piso: 'PISO, não teto: só `DB::table(\'literal\')`. `DB::table($var)`, Eloquent via Model alheio e SQL cru em string ficam invisíveis — o report diz quantos não resolveu.',
        grandfathered: paresTabela.map(chaveDoPar).sort(),
        allowlist: [],
        allowlist_razoes: {},
      }, null, 2) + '\n';
      writeFileSync(join(ROOT, TABLE_COUPLING_BASELINE_REL), conteudoTabela, 'utf8');
      console.log(`[catalog-graph] baseline de tabela gravada → ${TABLE_COUPLING_BASELINE_REL} (${paresTabela.length} pares)`);
      return;
    }

    if (args.includes('--catraca')) {
      // Os DOIS eixos são avaliados sempre, e o veredito é a UNIÃO: sair no primeiro que
      // reprova esconderia o outro até alguém consertar este. Cada mensagem NOMEIA o eixo —
      // catraca que só diz "reprovou" manda o autor caçar em qual das duas dívidas ele entrou.
      //
      // As OPÇÕES de saída são POR EIXO, e cada uma tem que ser honrada pelo código: o eixo
      // import isenta par declarado no `not_contains` (ele lê `naoDeclaradas`); o eixo tabela
      // NÃO — delegar escopo não torna aceitável escrever direto na tabela do dono, que é o
      // que perde observers/scope/invariantes. Até 2026-10-01 a mensagem oferecia o
      // `not_contains` aos dois eixos: no par Ponto>Financeiro (#8464) a declaração foi feita,
      // a catraca seguiu reprovando e só o allowlist resolveu. Bite-test do CLI no .test.mjs.
      const eixos = [
        {
          nome: 'import (`use`)', rel: COUPLING_BASELINE_REL, pares: r.naoDeclaradas,
          opcoes: [
            '(a) declarar a delegação no `not_contains` do SCOPE.md do módulo de ORIGEM;',
            '(b) inverter via contrato/evento;',
            '(c) se for dívida consciente, entrar em',
          ],
        },
        {
          nome: 'tabela (`DB::table`)', rel: TABLE_COUPLING_BASELINE_REL, pares: paresDeTabelaComoPares(r.tabela && r.tabela.pares),
          opcoes: [
            '(a) usar o Model do DONO em vez de `DB::table` (preserva observers/scope/invariantes',
            '    dele), ou inverter via contrato/evento — declarar delegação no SCOPE.md NÃO isenta este eixo;',
            '(b) se for dívida consciente, entrar em',
          ],
        },
      ];
      let reprovou = 0;
      for (const eixo of eixos) {
        const base = lerBaselineAcoplamento(eixo.rel);
        if (!base) {
          console.error(`[catalog-graph] catraca ${eixo.nome}: ${eixo.rel} não existe — rode --write-baseline.`);
          process.exit(2);
        }
        const { novos, curados } = catracaAcoplamento(eixo.pares, base);
        if (curados.length) {
          console.log(`ℹ️  catraca ${eixo.nome}: ${curados.length} par(es) da baseline JÁ FORAM CURADOS — remova do JSON: ${curados.join(', ')}`);
        }
        if (novos.length) {
          reprovou++;
          console.error(
            `[catalog-graph] catraca REPROVA no eixo ${eixo.nome}: ${novos.length} par(es) NOVOS módulo→módulo:\n  - ` +
            novos.join('\n  - ') +
            '\n  Opções: ' + eixo.opcoes.join('\n          ') +
            `\n              ${eixo.rel} > allowlist COM razão declarada.`,
          );
        } else {
          console.log(`[catalog-graph] catraca ${eixo.nome}: OK — nenhum par novo (baseline: ${(base.grandfathered || []).length}).`);
        }
      }
      if (reprovou) process.exit(1);
    }
    return;
  }

  const s = graph.diagnostics;
  console.log(
    `[catalog-graph] ${graph.moduleCount} módulos · ${graph.nodes.length} nós · ${graph.edges.length} arestas ` +
    `(pendurados: ${s.dangling_module_refs.length} módulo + ${s.dangling_adr_refs.length} ADR)`,
  );

  if (MODE === 'write') {
    writeFileSync(outAbs, content, 'utf8');
    console.log(`[catalog-graph] gravado → ${OUT_REL}`);
    reportDiagnostics(graph);
    return;
  }
  if (MODE === 'check') {
    const committed = existsSync(outAbs) ? readFileSync(outAbs, 'utf8') : null;
    const drift = committed !== content;
    if (committed === null) console.error(`[catalog-graph] ${OUT_REL} não existe — rode --write.`);
    else if (drift) console.error(`[catalog-graph] DRIFT: ${OUT_REL} desatualizado vs os SCOPE.md. Rode: node scripts/governance/catalog-graph.mjs --write`);
    else console.log(`[catalog-graph] freshness: OK (committed == regerado).`);
    const fatal = reportDiagnostics(graph);
    // advisory de nascença: exit 1 (visível/vermelho) se drift OU aresta pendurada — nunca bloqueia (não é required).
    if (drift || fatal > 0) process.exit(1);
    return;
  }
  // dry
  reportDiagnostics(graph);
  console.log(`[catalog-graph] dry-run — use --write pra gravar ${OUT_REL}, --check pra CI, --json pra imprimir.`);
}

if (import.meta.url === pathToFileURL(process.argv[1] || '').href) main();

export {
  parseFrontmatter,
  componentNameFromContains,
  componentDescFromContains,
  tableNamesFrom,
  apiPrefixFrom,
  adrNumFrom,
  moduleRefsIn,
  delegationNote,
  migrateTargetsFromRaw,
  adrRelationItems,
  buildGraph,
  serialize,
  estatisticas,
  sortGraph,
  queryGraph,
  listCoreClassBRecords,
  parseImportsCruzados,
  simbolosCrossCutting,
  compararFronteira,
  catracaAcoplamento,
  chaveDoPar,
  paresDeTabelaComoPares,
  pesoDaCamada,
  derivarDonoDeTabela,
  parseQueriesCruas,
  tabelasCompartilhadas,
  agruparFronteiraDeTabela,
  NODE_TYPES,
  EDGE_TYPES,
};
