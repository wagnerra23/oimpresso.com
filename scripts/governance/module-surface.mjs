#!/usr/bin/env node
// @ts-check
/**
 * module-surface.mjs — GERADOR determinístico da "Superfície de código" de um módulo.
 *
 * A DOR (Wagner 2026-07-21): "não sei os arquivos de cada contexto, dificulta a busca
 * da IA". A resposta canônica NÃO é uma lista à mão no BRIEFING (apodrece — o distiller
 * `jana:distill-module-truth` recusa links por design + sobrescreve) nem um gate de
 * presença (§5 proibicoes). É DERIVAR da árvore, agrupado por PAPEL, num arquivo gerado
 * co-locado (`memory/requisitos/<Mod>/SUPERFICIE.md`) que a próxima geração recalcula.
 * "Derivado sobrevive; escrito+lembrado apodrece" (ADR 0256).
 *
 * ONDE ele mede: TODO arquivo em `Modules/<Mod>/**` + `resources/js/Pages/<Mod>/**`,
 * agrupado por papel quando reconhecido e preservado em "Demais arquivos" quando não.
 * Assim o inventário do contexto é completo sem fingir que âncoras cross-cutting fora
 * dessas raízes pertencem ao módulo; bridges em app/ e FSM seguem declaradas no SCOPE/BRIEFING.
 *
 * O que ele NÃO faz (delega): contagem de cobertura, nota, status por tela — donos são
 * `screen-coverage-map.mjs` + `casos-gate`. Aqui é só ONDE o código mora (ponteiro, não cópia).
 *
 * SEM data volátil no corpo: o frescor é provado por `--check` (conteúdo == árvore), não por
 * um timestamp que apodrece (§5 2026-07-17 — recibo é query re-rodável, não afirmação atemporal).
 *
 * Uso:
 *   node scripts/governance/module-surface.mjs <Mod>            (dry-run: imprime resumo)
 *   node scripts/governance/module-surface.mjs <Mod> --write    (grava memory/requisitos/<Mod>/SUPERFICIE.md)
 *   node scripts/governance/module-surface.mjs <Mod> --check    (CI: exit 1 se o gerado ≠ commitado = drift)
 *   node scripts/governance/module-surface.mjs --all [--write|--check]   (todos os Modules/*)
 *   node scripts/governance/module-surface.mjs --all --check --escopo-ref=<ref>
 *        (PR: reprova só drift em módulo TOCADO por <ref>...HEAD; drift herdado vira AVISO)
 *   node scripts/governance/module-surface.mjs --migracao       (fila Blade→Inertia; npm run migracao:report)
 *   node scripts/governance/module-surface.mjs --namespaces [--check]  (mapa módulo↔Pages DERIVADO dos renders)
 *
 * Refs: ADR 0256 (survival, fonte única gerada) · dor estado-da-arte 2026-07-21
 *       (memory/sessions/2026-07-21-arte-contexto-vivo-descoberta.md, Gap 2).
 */
import { readFileSync, writeFileSync, existsSync, statSync } from 'node:fs';
import { join } from 'node:path';
import { execFileSync } from 'node:child_process';
import { isPageScreenPath } from '../qa/page-path.mjs';

const ROOT = process.cwd();
const args = process.argv.slice(2);
const MODE = args.includes('--write') ? 'write' : args.includes('--check') ? 'check' : 'dry';
const ALL = args.includes('--all');
const MIGRACAO = args.includes('--migracao');
const NAMESPACES = args.includes('--namespaces');
const POS = args.filter((a) => !a.startsWith('--'));
// `--escopo-ref=<ref>` (forma com `=` de propósito: a forma separada faria o ref cair em POS).
const ESCOPO_ARG = args.find((a) => a.startsWith('--escopo-ref'));
const ESCOPO_REF = ESCOPO_ARG === undefined ? null : ESCOPO_ARG.slice('--escopo-ref='.length);
const CONTEXTO_GERAL = '_Geral';
const RAIZES_GERAIS = [
  'resources/js/Components',
  'resources/js/Layouts',
  'resources/views/components',
  'resources/views/layouts',
  'memory/requisitos/_DesignSystem/templates',
];

/** @type {string[] | null} */
let INVENTARIO_REPO = null;

/** Retorna grupos de paths que só diferem por casing — inválidos num checkout cross-platform. */
function colisoesDeCasing(paths) {
  const porFold = new Map();
  for (const path of paths) {
    const key = path.toLowerCase();
    const grupo = porFold.get(key) || [];
    grupo.push(path);
    porFold.set(key, grupo);
  }
  return [...porFold.values()].filter((grupo) => grupo.length > 1);
}

/**
 * Universo exato do checkout: índice Git + arquivos novos não ignorados, menos paths deletados.
 * O Git é a autoridade para casing; percorrer o filesystem fazia Windows colapsar `pt-BR`/`pt-br`
 * enquanto Linux via ambos, gerando um verde local falso.
 */
function inventarioRepo() {
  if (INVENTARIO_REPO) return INVENTARIO_REPO;
  const safeRoot = ROOT.replaceAll('\\', '/');
  let raw;
  try {
    raw = execFileSync(
      'git',
      ['-c', `safe.directory=${safeRoot}`, 'ls-files', '--cached', '--others', '--exclude-standard', '-z'],
      // maxBuffer: o default do Node (1 MiB) estourou em 2026-09-21 — a lista do repo inteiro
      // passou de 1.045.285 bytes (main) pra 1.067.765 no PR #7620 e saiu ENOBUFS.
      { cwd: ROOT, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 64 * 1024 * 1024 },
    );
  } catch (error) {
    const detalhe = error instanceof Error ? error.message : String(error);
    throw new Error(`[module-surface] não foi possível obter o inventário Git: ${detalhe}`);
  }
  const paths = [...new Set(raw.split('\0').filter(Boolean))]
    .filter((path) => existsSync(join(ROOT, path)))
    .sort();
  const colisoes = colisoesDeCasing(paths);
  if (colisoes.length) {
    const detalhe = colisoes.map((grupo) => grupo.join(' ⇄ ')).join('; ');
    throw new Error(`[module-surface] colisão de casing no índice Git: ${detalhe}`);
  }
  INVENTARIO_REPO = paths;
  return INVENTARIO_REPO;
}

/** Seleciona arquivos sob uma raiz sem depender da semântica de casing do sistema operacional. */
function pathsSobRaiz(paths, rel) {
  const raiz = rel.replaceAll('\\', '/').replace(/\/+$/, '');
  const prefixo = `${raiz}/`;
  return paths.filter((path) => path === raiz || path.startsWith(prefixo)).sort();
}

/**
 * Módulos CLASSE B — o código NÃO mora em `Modules/<Mod>/`, mora no núcleo UltimatePOS (`app/`).
 * Ex.: Venda (Sells) e Produto — forks do UltimatePOS, sem diretório modular homônimo. A MEMBERSHIP (quais arquivos
 * são do módulo) vem de uma SEMENTE CURADA e revisável no diff (não de "quem toca a tabela" —
 * medido 2026-07-21: `Transaction::` em 168 arquivos over-inclui Financeiro/Jana; decisão [W]).
 * `tabelas` = metadado-ÂNCORA declarado (estilo SCOPE.db_tables_owned), NÃO um derivador.
 * Cada prefixo é um arquivo exato OU um dir (walk recursivo). O PAPEL de cada membro é
 * classificado pelas mesmas regras de PAPEIS (que já aceitam o alternante `app/…`); como a
 * membership é a lista explícita, as regras largas `^app/…` só veem os membros declarados.
 */
const CORE_APP_MODULES = {
  Sells: {
    prefixos: [
      'app/Http/Controllers/SellController.php',
      'app/Http/Controllers/SellPosController.php',
      'app/Http/Controllers/SellReturnController.php',
      'app/Http/Controllers/SellAuditController.php',
      'app/Http/Controllers/SellCommissionSplitController.php',
      'app/Http/Controllers/SellTranscriptPdfController.php',
      // SellingPriceGroupController NÃO — é domínio Produto (tabela de preço), não Venda.
      'app/Utils/TransactionUtil.php', // o motor da venda
      'app/Domain/Fsm',                // pipeline FSM (compartilhado com Repair — pode duplicar, honesto)
      'app/Transaction.php',
      'app/TransactionSellLine.php',
      'app/TransactionPayment.php',
      'resources/views/sale_pos',      // POS legado (Blade)
      'resources/views/sell',
    ],
    tabelas: ['transactions', 'transaction_sell_lines', 'transaction_payments'],
  },
  /**
   * Cliente — HÍBRIDO, e por isso estava saindo errado (achado do `anti-ghost ratchet`
   * no PR #4870, 2026-07-27). O gerador assumia `Modules/<Mod>` a partir do nome em
   * `memory/requisitos/`, e `Modules/Cliente` **não existe** — o resultado era um
   * `SUPERFICIE.md` com **0 arquivos** e um texto afirmando um diretório fantasma.
   *
   * O código do domínio Cliente mora em DOIS lugares: o núcleo UltimatePOS
   * (`ContactController`, `app/Contact.php`) e o módulo `Modules/Crm` — cujo nome
   * diverge do nome do requisito. Declarar aqui resolve as duas coisas de uma vez:
   * o texto passa a ser o da CLASSE B ("sem diretório modular homônimo", que é
   * verdade) e os arquivos voltam a ser listados.
   */
  Cliente: {
    prefixos: [
      'app/Http/Controllers/ContactController.php',   // 3.558 LOC — o controller do domínio
      'app/Contact.php',                              // ⚠️ SEM global scope (medido: addGlobalScope = 0)
      'app/CustomerGroup.php',
      'Modules/Crm',                                  // o módulo existe, com OUTRO nome
      // Blades do contato. O dual-render por flag existe (`config/mwart.php`, chaves
      // MWART_CLIENTE_INDEX/CREATE/SHOW/EDIT) — mas QUANTAS ainda são servidas é do
      // `blade-migration-census` (escopo `core`), não deste comentário. O "25 Blades
      // VIVAS" que estava aqui era número escrito à mão: medido em 2026-08-09,
      // `git ls-files -- 'resources/views/contact/**'` devolve 23, e boa parte é
      // partial (`partials/`, `contact_*_info`), que não é tela servida (§5 2026-07-17).
      'resources/views/contact',
    ],
    tabelas: ['contacts', 'customer_groups'],
  },
  Produto: {
    prefixos: [
      // Controllers do domínio Produto no core (sem Modules/Produto homônimo).
      'app/Http/Controllers/ProductController.php',
      'app/Http/Controllers/VariationTemplateController.php',
      'app/Http/Controllers/BrandController.php',
      'app/Http/Controllers/UnitController.php',
      'app/Http/Controllers/BarcodeController.php',
      'app/Http/Controllers/LabelsController.php',
      'app/Http/Controllers/ImportProductsController.php',
      'app/Http/Controllers/SellingPriceGroupController.php', // tabela de preço = Produto (o seed de Sells defere isto pra cá)
      // TaxonomyController + Category.php NÃO — compartilhados com Despesa (category_type product|expense); fora do seed.
      'app/Utils/ProductUtil.php',        // o motor do produto (espelha TransactionUtil pra Sells)
      'app/Product.php',
      'app/ProductVariation.php',
      'app/Variation.php',
      'app/VariationTemplate.php',
      'app/VariationValueTemplate.php',
      'app/VariationGroupPrice.php',      // tabela de preço por grupo (§5 proibicoes 2026-07-16)
      'app/VariationLocationDetails.php', // estoque por variação/local
      'app/SellingPriceGroup.php',
      'app/Barcode.php',
      'app/Brands.php',
      'app/Unit.php',
      'app/ProductRack.php',
      'resources/views/product',          // telas legadas (Blade)
      'resources/views/brand',
      'resources/views/import_products',
      'resources/views/labels',
      'resources/views/selling_price_group',
      // Telas Inertia (resources/js/Pages/Produto) já entram pelo walk automático de coletar().
    ],
    tabelas: ['products', 'variations', 'product_variations', 'variation_location_details'],
  },
};

/**
 * Namespace Inertia ≠ nome do diretório do módulo (declaração curada, revisável no diff).
 * Alguns módulos rendem as telas sob um NAMESPACE (`Inertia::render('ads/Admin/…')`) cujo
 * casing/nome não bate com `Modules/<Mod>/` — ex.: Modules/ADS ↔ resources/js/Pages/ads.
 * NÃO é bug: o namespace é o que o Vite resolve; renomear o dir quebraria o render.
 * Sem este mapa, `walk('resources/js/Pages/ADS')` daria [] no Linux (case-sensitive) e
 * varreria o dir minúsculo no Windows (case-insensitive) → DRIFT cross-plataforma + telas
 * órfãs do índice. O mapa dá o dir REAL → determinístico nos dois SO + telas incluídas.
 * Só entra aqui quando o namespace REALMENTE difere do nome do módulo (não repetir o óbvio
 * Financeiro→Financeiro). O valor aceita STRING (1 namespace) ou ARRAY (o módulo rende em
 * mais de um — ex. Whatsapp, que rende 9× sob `Atendimento` e 3× sob `Whatsapp`).
 *
 * ⚠️ Este mapa NÃO se confere por leitura nem por data. A frase que estava aqui —
 * "Verificado 2026-07-21 nos Inertia::render(...)" — é afirmação atemporal que apodrece no
 * primeiro render novo (§5 proibicoes 2026-07-17: recibo é query re-rodável, não data escrita).
 * O recibo agora é comando: `node scripts/governance/module-surface.mjs --namespaces [--check]`
 * DERIVA os namespaces dos renders reais e acusa o que este mapa não cobre.
 */
const PAGES_NS = {
  // ⚰️ ADS e TeamMcp: chaves INERTES — os módulos foram removidos (ADR 0363, 2026-07-31), então
  // `listarModulos()` não os enumera e estas linhas nunca são consultadas. Preservadas como
  // registro de que o namespace existe e é de outro dono hoje (`ads` → ver aviso do --namespaces;
  // `team-mcp` → Forja, abaixo). Apagar aqui não muda comportamento; muda a legibilidade do porquê.
  ADS: 'ads',
  TeamMcp: 'team-mcp',
  Governance: 'governance',
  KB: 'kb',
  NFSe: 'Nfse',
  Superadmin: 'superadmin',
  // Forja herdou o namespace `team-mcp` — não por semelhança, por decisão [W] registrada em
  // 2026-07-31 ("MCP vai para forja"): a lápide `memory/requisitos/TeamMcp/SUPERFICIE.md` manda
  // ler `Forja/SUPERFICIE.md`, que até 2026-08-12 não listava NENHUMA das 23 telas — a lápide
  // apontava pra um destino que não entregava. 10 renders, dono único.
  Forja: ['Forja', 'team-mcp'],
  // PaymentGateway rende as telas de gateway sob `Settings/PaymentGateways/**`. A pasta
  // `Pages/Settings/` inteira contém SÓ esse subdir (12 arquivos, listagem completa conferida
  // em 2026-08-12) — atribuição sem over-inclusão.
  PaymentGateway: ['PaymentGateway', 'Settings'],
  // Whatsapp — o descasamento mais caro medido (2026-08-12): 9 dos 12 renders do módulo
  // apontam pra `Atendimento`, e o SUPERFICIE saía com 3 telas em vez de 29. O `--all --check`
  // ficava VERDE porque gerado e commitado compartilhavam o mesmo ponto cego.
  Whatsapp: ['Whatsapp', 'Atendimento'],
  // Compras rende três telas da loja de roupa (entrada por XML, qualidade e alçada) sob `Pages/Loja/**`. As outras telas de
  // `Loja` saem de app/Http/Controllers/Loja, que não é módulo: aqui elas aparecem junto (2026-12-24).
  Compras: ['Compras', 'Loja'],
  // AssetManagement rende o Patrimonio sob `Pages/Patrimonio/**` — pasta e modulo divergem
  // POR DECISAO [W], nao por descuido: a ADR 0394 (2026-09-08) fixou o endereco de UI do
  // Patrimonio como modulo proprio, enquanto o codigo PHP e os requisitos seguem em
  // `AssetManagement`. Nao existe `Modules/Patrimonio`. Sem esta linha o modulo nao enxerga
  // as proprias telas e o SUPERFICIE.md sai sem elas — o mesmo ponto cego que custou 26 telas
  // ao Whatsapp acima.
  AssetManagement: ['AssetManagement', 'Patrimonio'],
  // Cms — o painel do conteúdo do site mora em `Modules/Cms/Resources/js/Pages/Admin/**`
  // (thread Cms/01, 2026-09-23; o endereço é a prova do playbook). Dono único do namespace
  // `Admin` medido no dia: Cms×1. As telas públicas (`Site/**`) seguem multi-reivindicadas.
  Cms: ['Cms', 'Admin'],
  // Connector — a lista de API clients mora em `Modules/Connector/Resources/js/Pages/Api/**`
  // (thread Connector/04, 2026-10-01; o endereço é a prova do playbook). Dono único de `Api`
  // medido no dia: Connector×1.
  Connector: ['Connector', 'Api'],
};

/** Namespaces de Pages que este módulo reivindica (sempre array; homônimo é o default). */
function nsDoModulo(mod) {
  const decl = PAGES_NS[mod] ?? mod;
  return [...new Set(Array.isArray(decl) ? decl : [decl])];
}

/**
 * Papéis, na ordem de exibição. `listar:false` = role volumoso → mostra só o link de cada dir
 * (Tests não precisa listar 77 arquivos; o dono da cobertura é screen-coverage/casos-gate).
 * Cada regra casa por prefixo relativo à raiz do repo. 1ª regra que casa vence (ordem importa).
 * O alternante `app/…` cobre os módulos CLASSE B (só vê os membros da semente curada).
 */
const PAPEIS = [
  { rot: 'Componentes compartilhados (React)', re: /^resources\/js\/Components\/.*\.(?:jsx?|tsx?)$/, listar: true },
  { rot: 'Layouts herdados (React)', re: /^resources\/js\/Layouts\/.*\.(?:jsx?|tsx?)$/, listar: true },
  { rot: 'Componentes compartilhados (Blade)', re: /^resources\/views\/components\/.*\.blade\.php$/, listar: true },
  { rot: 'Layouts herdados (Blade)', re: /^resources\/views\/layouts\/.*\.blade\.php$/, listar: true },
  { rot: 'Templates de construção (Design System)', re: /^memory\/requisitos\/_DesignSystem\/templates\/.*\.md$/, listar: true },
  { rot: 'Controllers', re: /^(?:Modules\/[^/]+|app)\/Http\/Controllers\/.*\.php$/, listar: true },
  { rot: 'Requests (validação)', re: /^(?:Modules\/[^/]+|app)\/Http\/Requests\/.*\.php$/, listar: true },
  { rot: 'Middleware', re: /^(?:Modules\/[^/]+|app)\/Http\/Middleware\/.*\.php$/, listar: true },
  { rot: 'Services', re: /^Modules\/[^/]+\/Services\/.*\.php$/, listar: true },
  { rot: 'Motor (Utils/Domínio)', re: /^app\/(?:Utils|Domain)\/.*\.php$/, listar: true },
  { rot: 'Strategies', re: /^Modules\/[^/]+\/Strategies\/.*\.php$/, listar: true },
  { rot: 'Models / Entities', re: /^(?:Modules\/[^/]+\/(?:Models|Entities)\/.*|app\/[A-Z][A-Za-z0-9]*)\.php$/, listar: true },
  { rot: 'Observers', re: /^Modules\/[^/]+\/Observers\/.*\.php$/, listar: true },
  { rot: 'Jobs', re: /^Modules\/[^/]+\/Jobs\/.*\.php$/, listar: true },
  { rot: 'Events / Listeners', re: /^Modules\/[^/]+\/(Events|Listeners)\/.*\.php$/, listar: true },
  { rot: 'Console / Commands', re: /^Modules\/[^/]+\/Console\/.*\.php$/, listar: true },
  { rot: 'Providers', re: /^Modules\/[^/]+\/Providers\/.*\.php$/, listar: true },
  { rot: 'Rotas', re: /^Modules\/[^/]+\/Routes\/.*\.php$/, listar: true },
  { rot: 'Migrations (schema)', re: /^Modules\/[^/]+\/Database\/Migrations\/.*\.php$/, listar: true },
  { rot: 'Seeders', re: /^Modules\/[^/]+\/Database\/Seeders\/.*\.php$/, listar: true },
  { rot: 'Config', re: /^Modules\/[^/]+\/Config\/.*\.php$/, listar: true },
  // listar:true desde 2026-08-09. Era `false`, e o motivo do `false` NÃO se aplicava aqui:
  // a regra do papel volumoso (ver acima) é "o dono da cobertura é outro" — verdade pra
  // `Testes (Pest)` (screen-coverage/casos-gate), FALSA pra Blade, que não tem dono nenhum
  // listando por arquivo. Resultado: o índice imprimia "## Views (Blade) — 9" logo acima de
  // "## Telas (Inertia/React) — 4" e ninguém via QUAIS eram os 9. Volume não é objeção: este
  // mesmo doc já lista `Services` (91 na Jana) e `Console / Commands` (46).
  { rot: 'Views (Blade)', re: /^(?:Modules\/[^/]+\/Resources\/views|resources\/views)\/.*\.blade\.php$/, listar: true },
  // A raiz aceita o prefixo OPCIONAL `Modules/<X>/` — a tela pode morar no núcleo ou dentro do
  // módulo dono (migração iniciada 2026-08-12). Sem isso, tela migrada cairia em "Demais
  // arquivos": presente no total, invisível como tela. Quem decide se é tela segue sendo o
  // `isPageScreenPath` (`scripts/qa/page-path.mjs`), que descasca as duas raízes.
  // `[Rr]esources`: o núcleo usa `resources/` minúsculo e a convenção nWidart dos módulos é
  // `Resources/` MAIÚSCULO. Escrever só minúsculo aqui fazia a tela migrada cair em "Demais
  // arquivos" — presente no total, invisível como tela — e o `--all --check` NÃO acusava,
  // porque gerado e commitado compartilhavam o mesmo defeito. Quem pegou foi o BITE real.
  { rot: 'Telas (Inertia/React)', re: /^(?:Modules\/[^/]+\/)?[Rr]esources\/js\/Pages\/[^/]+\/.*\.tsx$/, aceita: isPageScreenPath, listar: true },
  { rot: 'Componentes / apoio de tela', re: /^(?:Modules\/[^/]+\/)?[Rr]esources\/js\/Pages\/[^/]+\/.*\.tsx$/, aceita: (f) => !isPageScreenPath(f), listar: true },
  { rot: 'Charters (lei da tela)', re: /^(?:Modules\/[^/]+\/)?[Rr]esources\/js\/Pages\/[^/]+\/.*\.charter\.md$/, listar: true },
  { rot: 'Casos (contrato UC)', re: /^(?:Modules\/[^/]+\/)?[Rr]esources\/js\/Pages\/[^/]+\/.*\.casos\.md$/, listar: true },
  { rot: 'Testes (Pest)', re: /^Modules\/[^/]+\/Tests\/.*\.php$/, listar: false },
];

/** Walk determinístico sobre o inventário Git. Retorna paths relativos à raiz. */
function walk(rel) {
  return pathsSobRaiz(inventarioRepo(), rel);
}

/** Expande a semente CLASSE B: cada prefixo é arquivo exato OU dir (walk). Ignora inexistente. */
function expandirPrefixos(prefixos) {
  const out = [];
  for (const p of prefixos) {
    const abs = join(ROOT, p);
    if (!existsSync(abs)) continue;
    out.push(...(statSync(abs).isDirectory() ? walk(p) : [p]));
  }
  return out;
}

/**
 * Lista os módulos pro `--all`: dirs em Modules/ com module.json (CLASSE A) + as chaves de
 * CORE_APP_MODULES (CLASSE B, ex. Sells — não tem diretório modular homônimo, mas tem semente no core).
 */
function listarModulos() {
  const classeA = inventarioRepo()
    .map((path) => path.match(/^Modules\/([^/]+)\/module\.json$/)?.[1])
    .filter(Boolean);
  return [...new Set([...classeA, ...Object.keys(CORE_APP_MODULES), CONTEXTO_GERAL])].sort();
}

/**
 * Decide, a partir do manifesto (module.json parseado), se o módulo é VIVO e exige SUPERFICIE.
 * Em oimpresso a ativação é per-business (superadmin, ADR 0093) — `module.json.active` fica AUSENTE/0
 * em muitos módulos vivos em prod (Financeiro, NfeBrasil, Whatsapp, Fiscal, PaymentGateway, ADS...).
 * Usar SÓ `active===1` pulava 11 módulos ativos em SILÊNCIO no `--all --check` (§5 "no silent caps").
 * Critério: registrado (tem `providers`/`priority` declarados) e NÃO explicitamente desativado (`active===0`).
 */
function manifestExigeSuperficie(data) {
  if (data.active === 0 || data.active === false) return false;
  return (
    data.active === 1 ||
    data.active === true ||
    (Array.isArray(data.providers) && data.providers.length > 0) ||
    data.priority !== undefined
  );
}

/** Um módulo vivo (registrado e não desativado), Classe B ou _Geral deve ter SUPERFICIE. */
function isSurfaceRequired(mod) {
  if (mod === CONTEXTO_GERAL || CORE_APP_MODULES[mod]) return true;
  const manifest = join(ROOT, 'Modules', mod, 'module.json');
  if (!existsSync(manifest)) return false;
  try {
    return manifestExigeSuperficie(JSON.parse(readFileSync(manifest, 'utf8')));
  } catch {
    return true;
  }
}

/**
 * AS RAIZES de um módulo — fonte única de "que paths pertencem a este módulo". O `coletar`
 * anda por elas para montar a SUPERFICIE, e o hook `maquinas-inventario-no-commit` as usa para
 * decidir QUAIS SUPERFICIE um commit pode ter envelhecido. Separar as duas perguntas em dois
 * lugares seria a lista escrita à mão que apodrece — por isso as duas leem daqui.
 *   · `dirs`     — walk recursivo;
 *   · `prefixos` — semente CLASSE B (arquivo exato OU dir);
 *   · `exatos`   — arquivos avulsos que entram só se existirem (o SCOPE, ADR 0375).
 */
function raizesDoModulo(mod) {
  if (mod === CONTEXTO_GERAL) return { dirs: [...RAIZES_GERAIS], prefixos: [], exatos: [] };
  const core = CORE_APP_MODULES[mod];
  return {
    dirs: [`Modules/${mod}`, ...nsDoModulo(mod).map((ns) => `resources/js/Pages/${ns}`)],
    prefixos: core ? [...core.prefixos] : [],
    exatos: [`memory/requisitos/${mod}/SCOPE.md`],
  };
}

// Sem literal de barra invertida: ela colapsa quando o arquivo é escrito por heredoc (LC-26).
const BARRA_INVERTIDA = String.fromCharCode(92);

/** `path` cai sob `raiz` (igual a ela, ou dentro dela)? Por PREFIXO, então vale para arquivo apagado. */
function sobRaiz(path, raiz) {
  const r = String(raiz).split(BARRA_INVERTIDA).join('/').replace(/\/+$/, '');
  const p = String(path).split(BARRA_INVERTIDA).join('/');
  return p === r || p.startsWith(`${r}/`);
}

/**
 * Módulos cujas raízes contêm algum destes paths. Responde por PREFIXO (não por pertença no
 * índice) porque o chamador pergunta também sobre arquivo APAGADO, que já não está no índice.
 */
function modulosAfetados(paths) {
  const lista = (Array.isArray(paths) ? paths : []).map(String);
  if (!lista.length) return [];
  return listarModulos().filter((mod) => {
    const r = raizesDoModulo(mod);
    const raizes = [...r.dirs, ...r.prefixos, ...r.exatos];
    return lista.some((p) => raizes.some((raiz) => sobRaiz(p, raiz)));
  });
}

/**
 * Arquivos cuja mudança altera a SUPERFICIE de TODOS os módulos (o próprio gerador e o
 * classificador de tela que ele importa). PR que toca um deles responde por todos.
 */
const GERADOR_PATHS = ['scripts/governance/module-surface.mjs', 'scripts/qa/page-path.mjs'];

/**
 * Escopo do PR: quais módulos o diff pode ter feito drifar. Um módulo é TOCADO quando o diff
 * passa por uma raiz dele (`modulosAfetados`, por prefixo — vale para arquivo apagado) ou pelo
 * próprio `memory/requisitos/<Mod>/SUPERFICIE.md`. Tocar o gerador devolve `todos: true`.
 * Nada mais entra no conteúdo gerado (`coletar` só anda nas raízes; `montar` só lê o script),
 * então drift em módulo fora deste conjunto foi HERDADO da base, não introduzido pelo PR.
 */
function modulosTocados(paths) {
  const lista = (Array.isArray(paths) ? paths : []).map((p) => String(p).split(BARRA_INVERTIDA).join('/'));
  if (lista.some((p) => GERADOR_PATHS.includes(p))) return { todos: true, mods: new Set() };
  const mods = new Set(modulosAfetados(lista));
  for (const p of lista) {
    const m = /^memory\/requisitos\/([^/]+)\/SUPERFICIE\.md$/.exec(p);
    if (m) mods.add(m[1]);
  }
  return { todos: false, mods };
}

/** Paths mudados em `<ref>...HEAD` (renome vira apagado + criado). Falha = exceção, nunca vazio. */
function caminhosDoPr(ref) {
  const safeRoot = ROOT.split(BARRA_INVERTIDA).join('/');
  const raw = execFileSync(
    'git',
    ['-c', `safe.directory=${safeRoot}`, 'diff', '--name-only', '--no-renames', '-z', `${ref}...HEAD`],
    { cwd: ROOT, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'], maxBuffer: 64 * 1024 * 1024 },
  );
  return raw.split(String.fromCharCode(0)).filter(Boolean);
}

/** Coleta os arquivos do módulo (código + telas) e agrupa por papel. */
function coletar(mod) {
  const { dirs, prefixos, exatos } = raizesDoModulo(mod);
  // As telas do módulo podem morar em DOIS lugares durante a migração para `Modules/<X>/`
  // (2026-08-12): ainda no núcleo (`resources/js/Pages/<ns>`) ou já dentro do módulo. Por isso
  // `dirs` traz as duas raízes — o inventário mostra o módulo INTEIRO nos dois estados.
  // ADR 0375: o SCOPE do modulo saiu de Modules/<X>/ pra memory/requisitos/<X>/ — entra em
  // `exatos` e só conta se existir.
  const files = [...new Set([
    ...dirs.flatMap((p) => walk(p)),
    ...expandirPrefixos(prefixos),
    ...exatos.filter((p) => existsSync(join(ROOT, p))),
  ])].sort();
  const grupos = PAPEIS.map((p) => ({ ...p, files: /** @type {string[]} */ ([]) }));
  const outros = [];
  for (const f of files) {
    const g = grupos.find((p) => p.re.test(f) && (!p.aceita || p.aceita(f)));
    if (g) g.files.push(f);
    // Nenhum arquivo some: manifesto, documentação local, assets, lang, .gitkeep e
    // extensões futuras ficam em "Demais arquivos" até ganhar papel próprio.
    else outros.push(f);
  }
  return { grupos, outros };
}

/** Path relativo de memory/requisitos/<Mod>/SUPERFICIE.md até um arquivo na raiz do repo. */
function linkDe(f) {
  return `../../../${f}`;
}

/** Monta o markdown determinístico da SUPERFICIE.md. */
function montar(mod, grupos, outros) {
  const core = CORE_APP_MODULES[mod];
  const pagesNs = nsDoModulo(mod); // namespaces Inertia reais (podem diferir do nome do módulo)
  const nsDiverge = pagesNs.length > 1 || pagesNs[0] !== mod;
  const nsRaizes = pagesNs.map((ns) => '`resources/js/Pages/' + ns + '/**`').join(' + ');
  const L = [];
  L.push('---');
  L.push(`name: "SUPERFÍCIE — ${mod}"`);
  L.push(`description: "Índice GERADO dos artefatos do módulo ${mod} reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."`);
  L.push('type: reference');
  L.push('authority: generated');
  L.push('lifecycle: ativo');
  L.push(`module: ${mod}`);
  if (core?.tabelas?.length) L.push(`tabelas_dominio: [${core.tabelas.map((t) => `"${t}"`).join(', ')}]`);
  L.push('---');
  L.push('');
  L.push(`# 🗺️ Superfície de código — ${mod}`);
  L.push('');
  L.push(`> ⚙️ **Gerado por máquina** (\`scripts/governance/module-surface.mjs\`). NÃO edite à mão — a próxima geração sobrescreve.`);
  L.push(`> Regenerar: \`node scripts/governance/module-surface.mjs ${mod} --write\`. Validar frescor: \`--check\` (exit 1 se a árvore mudou e isto não foi regenerado).`);
  L.push('>');
  if (mod === CONTEXTO_GERAL) {
    L.push('> **O que isto é:** a porta geral para componentes, layouts e templates herdáveis por mais de um módulo. A lista é derivada das raízes compartilhadas declaradas em `module-surface.mjs::RAIZES_GERAIS`. **O que NÃO é:** autorização para importar qualquer item sem verificar contrato, status e consumidores; para decidir reuso, consulte também `node scripts/reuse-index.mjs "<símbolo ou intenção>"` e o registry do Design System.');
  } else if (core) {
    L.push('> **O que isto é:** o módulo `' + mod + '` é CLASSE B — o código mora no núcleo UltimatePOS (`app/`), sem diretório modular homônimo. A membership vem de uma **semente curada** de paths do core declarada em `module-surface.mjs::CORE_APP_MODULES` (revisável no diff) + `resources/js/Pages/' + mod + '/**`. **O que NÃO é:** cobertura/nota/status (donos: `screen-coverage-map.mjs` + `casos-gate`) nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve). As **tabelas do domínio** (`' + core.tabelas.join('`, `') + '`) são metadado-ÂNCORA declarado, **não** o derivador (derivar por tabela over-inclui — medido 2026-07-21).');
  } else {
    L.push('> **O que isto é:** o inventário completo das raízes `Modules/' + mod + '/**` + ' + nsRaizes + (nsDiverge ? ' (namespace' + (pagesNs.length > 1 ? 's' : '') + ' Inertia `' + pagesNs.join('`, `') + '`, declarado' + (pagesNs.length > 1 ? 's' : '') + ' em `module-surface.mjs::PAGES_NS` porque difere' + (pagesNs.length > 1 ? 'm' : '') + ' do nome do módulo `' + mod + '` — confira com `--namespaces`)' : '') + ', separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).');
  }
  L.push('');
  // SEM CONTADOR, de propósito (2026-12-24). Total, contagem por papel e contagem por diretório
  // mudam em toda linha que qualquer PR do módulo acrescenta, então dois PRs que ligam arquivos
  // DIFERENTES colidiam sempre na mesma linha de número. Medido em 21-24/12, refazendo cada envio
  // de PR contra cada merge: 193 dos 349 conflitos eram só em arquivo gerado, e 121 dos 130 daqui
  // somem sem o número. A lista, que é o que o `--check` protege, segue inteira. O número sai no
  // terminal (`processar`).
  for (const g of grupos) {
    if (!g.files.length) continue;
    L.push(`## ${g.rot}`);
    L.push('');
    if (g.listar) {
      for (const f of g.files) {
        const nome = f.split('/').pop();
        L.push(`- [${nome}](${linkDe(f)})`);
      }
    } else {
      // Role volumoso: um item por DIRETÓRIO (sem contagem, ver acima).
      //
      // ⚠️ Antes isto era `g.files[0]` — o dir do PRIMEIRO arquivo, com a contagem de TODOS.
      // O ponteiro mentia sempre que o papel abrangia mais de um diretório. Medido em
      // 2026-08-09, quando o defeito ainda alcançava também `Views (Blade)`: a Jana lia
      // "9 arquivos em Resources/views/alertas/" com alertas/ contendo 2 dos 9, e o
      // Cliente mandava para Modules/Crm/Resources/views/booking/ uma contagem que
      // incluía as 23 blades de resources/views/contact.
      //
      // Hoje o único papel que passa por aqui é `Testes (Pest)` — o `Views (Blade)` virou
      // `listar:true` no #5502, e por um motivo que NÃO vale para os testes: Blade não
      // tinha dono nenhum listando por arquivo, enquanto a cobertura dos testes é do
      // `screen-coverage`/`casos-gate`. Então o agrupamento por dir continua sendo a forma
      // certa aqui: não despeja 77 arquivos de teste e, ao contrário do `files[0]`, cada
      // linha aponta para onde os arquivos daquele diretório realmente estão.
      const dirs = new Set(g.files.map((f) => f.split('/').slice(0, -1).join('/')));
      for (const dir of [...dirs].sort()) L.push(`- [${dir}/](${linkDe(dir)})`);
      L.push(`- _Cobertura destes arquivos é do \`casos-gate\`/\`screen-coverage\`, não deste índice._`);
    }
    L.push('');
  }
  if (outros.length) {
    L.push('## Demais arquivos (manifestos, docs, assets e misc)');
    L.push('');
    for (const f of outros) L.push(`- [${f.split('/').pop()}](${linkDe(f)})`);
    L.push('');
  }
  return L.join('\n').trimEnd() + '\n';
}

/** Processa 1 módulo. Retorna {mod, total, drift}. */
function processar(mod) {
  const { grupos, outros } = coletar(mod);
  const total = grupos.reduce((n, g) => n + g.files.length, 0) + outros.length;
  if (total === 0 && outros.length === 0) {
    console.error(`[module-surface] módulo "${mod}" não encontrado ou vazio (Modules/${mod} inexistente?).`);
    return { mod, total, drift: false, missing: true };
  }
  const content = montar(mod, grupos, outros);
  const out = `memory/requisitos/${mod}/SUPERFICIE.md`;
  const outAbs = join(ROOT, out);

  if (MODE === 'write') {
    writeFileSync(outAbs, content, 'utf8');
    console.log(`[module-surface] ${mod}: ${total} arquivos → ${out} (gravado)`);
    return { mod, total, drift: false };
  }
  if (MODE === 'check') {
    const atual = existsSync(outAbs) ? readFileSync(outAbs, 'utf8') : null;
    // --all --check: só guarda módulos que JÁ optaram (têm SUPERFICIE.md commitado). Módulo
    // sem o arquivo = não-opt-in → pula (não é drift). Check de módulo explícito sem arquivo = drift.
    if (atual === null && ALL && !isSurfaceRequired(mod)) {
      return { mod, total, drift: false, skipped: true };
    }
    const drift = atual !== content;
    if (drift) {
      console.error(`[module-surface] DRIFT em ${mod}: ${out} está desatualizado vs a árvore. Rode: node scripts/governance/module-surface.mjs ${mod} --write`);
    } else {
      console.log(`[module-surface] ${mod}: OK (${total} arquivos, sem drift)`);
    }
    return { mod, total, drift };
  }
  // dry
  console.log(`[module-surface] ${mod}: ${total} arquivos em ${grupos.filter((g) => g.files.length).length} papéis (dry-run — use --write pra gravar)`);
  for (const g of grupos) if (g.files.length) console.log(`  - ${g.rot}: ${g.files.length}`);
  return { mod, total, drift: false };
}

// ── modo --migracao: fila Blade→Inertia (ADITIVO — não toca write/check) ──────
/**
 * Responde "quanto falta migrar, por módulo", juntando três donos SEM remedir nenhum:
 *
 *   servido  ← `blade-migration-census.mjs` (dono do eixo ENDPOINT, ADR 0277)
 *   blade/telas ← `coletar()` daqui        (dono do eixo ARQUIVO)
 *   decisão  ← campo curado `migracao_ui:` do SCOPE.md (só LÊ, nunca escreve)
 *
 * ⚠️ HISTÓRIA — este modo já existiu e foi DELETADO por acidente. Nasceu no #5246
 * (a0ad38d9472, 2026-08-03) e sumiu no #5327 (2738cd84a3c, 2026-08-06), um rebase do
 * #5069 sobre o main que trouxe junto a versão anterior deste arquivo. O `package.json`
 * NÃO foi tocado, então `npm run migracao:report` ficou órfão apontando pro vazio — e
 * 17 SCOPE.md seguiram declarando `migracao_ui: "… fila em module-surface --migracao"`.
 * Ficou 3 dias morto saindo `exit 2` com a mensagem de "Uso:". O refutador daquele PR
 * chegou a pegar o campo `migracao_ui` sumido de um SCOPE.md e restaurou; o MODO inteiro
 * passou despercebido porque nada o exercitava.
 *
 * ⚠️ POR QUE O CONTADOR PRÓPRIO NÃO VOLTOU: a versão de 08-03 contava `return view(`
 * por CALL-SITE em qualquer `.php` do módulo e reportava 263. O census conta ENDPOINT de
 * rota e reporta 231 nos mesmos módulos. Restaurar o contador antigo devolveria um
 * segundo medidor do mesmo eixo, discordando do dono (§5 proibicoes 2026-07-09). E o
 * eixo certo é o do census: a ADR 0277 define "migrado" como *route* Blade morta ou 302,
 * não como ausência de call-site. Híbrido soma em `servido` porque, enquanto os dois
 * caminhos coexistem, a ADR 0277 §1 não conta a função como migrada.
 */
function decisaoMigracao(mod) {
  const f = join(ROOT, 'memory', 'requisitos', mod, 'SCOPE.md');
  if (!existsSync(f)) return '—';
  const m = readFileSync(f, 'utf8').match(/^migracao_ui:\s*(.+)$/m);
  return m ? m[1].trim().replace(/^["']|["']$/g, '') : '—';
}

/**
 * Endpoints que ainda servem Blade, por escopo — via a porta que o census DECLARA para
 * consumo (`--resumo-json`, a mesma que o `BladeMigrationSentinelCommand` usa).
 * Chamado por processo, não por import: o census roda no top-level SEM main guard, então
 * importá-lo dispararia o CLI inteiro (a armadilha de §5 2026-08-07).
 * Devolve `null` quando NÃO conseguiu medir — o chamador é proibido de ler isso como zero.
 */
function servidoPorEscopo() {
  try {
    const raw = execFileSync(
      process.execPath,
      [join(ROOT, 'scripts/governance/blade-migration-census.mjs'), '--resumo-json'],
      { cwd: ROOT, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] },
    );
    const data = JSON.parse(raw);
    const porEscopo = new Map();
    for (const [esc, a] of Object.entries(data.por_escopo || {})) {
      porEscopo.set(esc, (a.blade || 0) + (a.hibrido || 0));
    }
    return porEscopo;
  } catch (error) {
    console.error(`[module-surface] censo indisponível: ${error instanceof Error ? error.message : String(error)}`);
    return null;
  }
}

function relatorioMigracao() {
  const servido = servidoPorEscopo();
  if (!servido) {
    // Cegueira total: sem o dono do eixo `servido` não há fila a ordenar, e um relatório
    // que imprimisse 0 estaria AFIRMANDO "nada serve Blade" sem ter medido (§5 2026-07-29).
    console.error('\n[module-surface] ⛔ NADA foi medido — o censo de endpoints não respondeu.');
    console.error('  Rode `node scripts/governance/blade-migration-census.mjs --report` para ver o erro real.');
    console.error('  Este relatório NÃO afirma "0 Blade servido" quando não conseguiu perguntar.\n');
    process.exit(1);
  }
  const mods = (ALL || !POS.length) ? listarModulos() : POS;
  const linhas = [];
  const semDirModular = [];
  for (const mod of mods) {
    if (!existsSync(join(ROOT, 'Modules', mod))) {
      if (mod !== CONTEXTO_GERAL) semDirModular.push(mod);
      continue;
    }
    const { grupos } = coletar(mod);
    const conta = (re) => grupos.filter((g) => re.test(g.rot)).reduce((n, g) => n + g.files.length, 0);
    const blade = conta(/Blade/i);
    const telas = conta(/Telas \(Inertia/i);
    const srv = servido.get(mod) ?? 0;
    let estado;
    if (srv === 0 && telas > 0) estado = 'migrado';
    else if (srv === 0 && telas === 0) estado = 'sem-ui';
    else if (telas === 0) estado = 'nao-comecou';
    else estado = 'parcial';
    linhas.push({ mod, blade, telas, srv, estado, decisao: decisaoMigracao(mod) });
  }
  // Ordena por trabalho REAL (endpoint servido), não por nº de arquivos.
  linhas.sort((a, b) => b.srv - a.srv || b.blade - a.blade);
  console.log('\n=== Migração Blade → Inertia · fila derivada ===\n');
  console.log('  servido = ENDPOINTS que entregam Blade (+híbridos) — `blade-migration-census`, dono do eixo');
  console.log('  blade   = ARQUIVOS .blade.php — superestima (partial/resíduo não é rota)');
  console.log('  telas   = ARQUIVOS de tela Inertia/React');
  console.log('  decisão = campo curado `migracao_ui:` do SCOPE.md (— = não declarado)\n');
  console.log('  MÓDULO                 servido  blade  telas  estado        decisão');
  console.log('  ' + '─'.repeat(76));
  for (const l of linhas) {
    console.log(
      '  ' + l.mod.padEnd(22) + String(l.srv).padStart(7) + String(l.blade).padStart(7) +
      String(l.telas).padStart(7) + '  ' + l.estado.padEnd(13) + l.decisao,
    );
  }
  const tot = linhas.reduce((a, l) => a + l.srv, 0);
  const porEstado = linhas.reduce((a, l) => { a[l.estado] = (a[l.estado] || 0) + 1; return a; }, {});
  console.log(`\n  TOTAL endpoints Blade nos módulos: ${tot}`);
  console.log('  Módulos por estado: ' + Object.entries(porEstado).map(([k, v]) => `${k}=${v}`).join(' · '));
  const semDecisao = linhas.filter((l) => l.decisao === '—').length;
  if (semDecisao) console.log(`  ⚠️  ${semDecisao} módulo(s) sem \`migracao_ui:\` declarado no SCOPE.md`);
  // §5 "no silent caps": Classe B (Sells/Cliente/Produto) não tem Modules/<Mod> e o censo
  // os contabiliza dentro de `core`. Some da fila — mas NUNCA em silêncio.
  if (semDirModular.length) {
    console.log(`  ⚠️  fora da fila (Classe B, sem Modules/<Mod> — o censo os conta em \`core\`): ${semDirModular.join(', ')}`);
  }
  const core = servido.get('core') ?? 0;
  console.log(`\n  ⚠️  O NÚCLEO não entra nesta fila e é a maior fatia: ${core} endpoints Blade em core`);
  console.log('      (contra os ' + tot + ' dos módulos). Ver: node scripts/governance/blade-migration-census.mjs --report\n');
}

/**
 * DERIVA o mapa `módulo → namespace de Pages` dos renders REAIS do código PHP.
 *
 * Por que derivar em vez de manter a lista à mão: `PAGES_NS` é declaração curada, e declaração
 * curada apodrece calada — o `Whatsapp → Atendimento` ficou fora dela e o `--all --check` seguiu
 * VERDE, porque gerado e commitado compartilhavam o mesmo ponto cego (medido 2026-08-12).
 * Um mapa que se confere sozinho é derivado; um que se confere por data escrita é lembrado
 * (ADR 0256). Aqui a fonte são os literais que o Vite de fato resolve.
 *
 * As DUAS formas de render contam — `Inertia::render('X/…')` (232 hoje) e o helper `inertia('X/…')`
 * (2 hoje, em `routes/web.php`). Medir só a primeira daria `Tarefas`/`_Showcase` como órfãs, que é
 * conclusão falsa tirada de detector incompleto.
 *
 * Ignora `Tests/` — e o filtro é NECESSÁRIO, não cosmético: medido em 2026-08-12, os arquivos de
 * teste rendem 6 namespaces sintéticos que não existem (`__Synthetic`, `SelftestAnchor`,
 * `RhFixture`, `Comp`, `Mod`, `X`) e que entrariam no relatório como se fossem telas.
 * Controle positivo ao mexer nisto: rodar a varredura com e sem o filtro e conferir que a
 * diferença é SÓ fixture — nenhum namespace REAL pode sair (em 2026-08-12 os 12 namespaces reais
 * citados em teste apareciam todos também em código de produção, então o filtro não perdeu nada).
 */
function derivarNamespaces() {
  const RE_RENDER = /Inertia::render\(\s*'([^']+)'/g;
  const RE_HELPER = /(?<![\w:>$])inertia\(\s*'([^']+)'/g;
  const phps = inventarioRepo().filter(
    (p) => p.endsWith('.php')
      && /^(?:Modules\/|app\/|routes\/)/.test(p)
      && !/(?:^|\/)[Tt]ests\//.test(p),
  );
  /** @type {Map<string, Map<string, number>>} ns → (dono → contagem) */
  const porNs = new Map();
  for (const p of phps) {
    const dono = p.match(/^Modules\/([^/]+)\//)?.[1] ?? 'core';
    let src;
    try { src = readFileSync(join(ROOT, p), 'utf8'); } catch { continue; }
    for (const re of [RE_RENDER, RE_HELPER]) {
      re.lastIndex = 0;
      for (const m of src.matchAll(re)) {
        const ns = m[1].split('/')[0];
        if (!ns) continue;
        const donos = porNs.get(ns) ?? new Map();
        donos.set(dono, (donos.get(dono) ?? 0) + 1);
        porNs.set(ns, donos);
      }
    }
  }
  return porNs;
}

/**
 * Relata a tabela derivada e confronta com `PAGES_NS`.
 * FALHA (exit 1 com --check) só no caso INEQUÍVOCO: namespace com dono ÚNICO, não reivindicado
 * por nenhum outro módulo, ausente do mapa daquele módulo — ali a atribuição é mecânica.
 * Namespace com mais de um dono vira AVISO: a quem ele pertence é decisão [W], não do script
 * (atribuir no olho seria escolher a dedo, a família de guard que o §5 já matou 4×).
 */
/**
 * FRONTEIRA — namespaces com mais de um dono que já foram DECIDIDOS por [W].
 *
 * A regra é a mesma do `ALLOWED_DIRS` do components-tree-guard: multi-dono é permitido e
 * **caro de propósito** — exige uma entrada aqui, com o motivo, no mesmo PR. Assim a exceção
 * aparece no diff e alguém pergunta "por quê", em vez de virar aviso perpétuo que ninguém lê.
 *
 * O que este mapa NÃO faz: escolher dono. Atribuir no olho é a família de guard que o §5 já
 * matou 4× (allowlist-de-pasta · `@scope` · vocabulário · `toHaveKey`). Ele só exige que a
 * decisão **exista e esteja escrita** — quem decide é [W].
 */
const MULTI_DONO_DECIDIDO = {
  Site: 'Cms é dono do conteúdo institucional (Home/Blogs/BlogPost/Page); Pricing é do Superadmin (tela de planos); Login/Register ficam no NÚCLEO por serem Auth, não conteúdo. Divisão por natureza da tela. ELIMINÁVEL: o namespace é só o nome do componente Inertia, então separar (ex.: `Planos/Index` pro Superadmin) não toca URL, nome de rota nem permission — é decisão de arrumação, não bloqueio técnico.',
  ads: 'Forja (Projects/ProjectShow/Tools/TeamScopes) + KB (Graph). ELIMINÁVEL, e a razão que esta linha carregava antes estava ERRADA: eu afirmei que a ADR 0363 impedia renomear. Ela congela quatro superfícies — URLs `/ads/admin/*`, nomes de rota `ads.admin.*`, permissions `ads.admin.skills.*` e `ads_module` — e o namespace do componente NÃO é nenhuma delas. Medido: a tela do KB já responde por `kb.graph.page` (`/kb/graph`), com controller em `Modules/KB`; só o nome do componente ficou `ads`.',
};

function relatorioNamespaces() {
  const porNs = derivarNamespaces();
  const modulos = new Set(listarModulos());
  const reivindicado = new Map(); // ns → módulo que o declara em PAGES_NS
  for (const mod of modulos) for (const ns of nsDoModulo(mod)) if (!reivindicado.has(ns)) reivindicado.set(ns, mod);

  const faltando = [];
  const ambiguos = [];
  console.log('\n  namespace            renderizado por (contagem)                  mapa');
  console.log('  ' + '─'.repeat(84));
  for (const ns of [...porNs.keys()].sort()) {
    const donos = [...porNs.get(ns)].sort((a, b) => b[1] - a[1]);
    const donosTxt = donos.map(([d, n]) => `${d}×${n}`).join(' ');
    const cobertoPor = [...modulos].filter((m) => nsDoModulo(m).includes(ns));
    const donosMod = donos.filter(([d]) => d !== 'core').map(([d]) => d);
    let estado;
    if (cobertoPor.length) estado = `✓ ${cobertoPor.join(', ')}`;
    else if (donosMod.length === 1 && !reivindicado.has(ns)) { estado = '✗ FALTA'; faltando.push([ns, donosMod[0], donosTxt]); }
    else if (donosMod.length) { estado = '⚠ multi/reivindicado'; ambiguos.push([ns, donosTxt]); }
    else estado = '· core (sem módulo)';
    console.log(`  ${ns.padEnd(20)} ${donosTxt.padEnd(44)} ${estado}`);
  }
  // §5 "no silent caps": pasta de Pages que ninguém renderiza NÃO some do relatório.
  const semRender = pathsSobRaiz(inventarioRepo(), 'resources/js/Pages')
    .map((p) => p.split('/')[3]).filter(Boolean);
  const orfas = [...new Set(semRender)].filter((d) => !porNs.has(d)).sort();
  if (orfas.length) console.log(`\n  ⚠️  pasta(s) em Pages/ sem NENHUM render apontando: ${orfas.join(', ')}`);
  // Multi-dono se separa em DOIS baldes: o que já foi decidido (com motivo escrito) e o que
  // ninguém decidiu ainda. O 1º é informação; o 2º é fronteira nova aberta em silêncio.
  const decididos = ambiguos.filter(([ns]) => MULTI_DONO_DECIDIDO[ns]);
  const indecisos = ambiguos.filter(([ns]) => !MULTI_DONO_DECIDIDO[ns]);
  if (decididos.length) {
    console.log('\n  ℹ️  namespace multi-dono com decisão DECLARADA:');
    for (const [ns, d] of decididos) console.log(`      ${ns}: ${d}\n         └─ ${MULTI_DONO_DECIDIDO[ns]}`);
  }
  if (faltando.length) {
    console.error('\n  ✗ namespace(s) com dono ÚNICO fora do PAGES_NS — o módulo não enxerga as próprias telas:');
    for (const [ns, mod, d] of faltando) console.error(`      ${ns} (${d}) → declare em PAGES_NS: ${mod}: ['${mod}', '${ns}']`);
    console.error('');
  }
  if (indecisos.length) {
    console.error('\n  ✗ namespace(s) com MAIS DE UM dono e SEM decisão declarada:');
    for (const [ns, d] of indecisos) console.error(`      ${ns}: ${d}`);
    console.error('\n    Uma tela passou a ser servida por 2+ módulos e ninguém disse a quem ela pertence.');
    console.error('    Este script NÃO escolhe dono — escolher no olho é a família de guard que o §5 já');
    console.error('    matou 4×. Leve a [W] e registre a decisão em MULTI_DONO_DECIDIDO (module-surface.mjs),');
    console.error('    com o motivo, no mesmo PR — a exceção tem que aparecer no diff.\n');
  }
  if (faltando.length || indecisos.length) return 1;
  console.log('\n  ✓ todo namespace com dono único está coberto pelo PAGES_NS, e todo multi-dono tem decisão declarada.\n');
  return 0;
}

// ── main (só quando executado direto, não em import de teste) ───────────────────
import { pathToFileURL } from 'node:url';
function main() {
  if (MIGRACAO) { relatorioMigracao(); return; }
  if (NAMESPACES) { const rc = relatorioNamespaces(); if (MODE === 'check' && rc) process.exit(1); return; }
  const alvos = ALL ? listarModulos() : POS;
  if (!alvos.length) {
    console.error('Uso: node scripts/governance/module-surface.mjs <Mod> [--write|--check]  |  --all [--write|--check]');
    process.exit(2);
  }
  // Escopo de PR: fail-CLOSED em tudo que não for "drift em módulo que o PR não tocou".
  let escopo = null;
  if (ESCOPO_REF !== null) {
    if (!ALL || MODE !== 'check' || !ESCOPO_REF) {
      console.error('[module-surface] --escopo-ref=<ref> só vale com --all --check e ref não-vazio.');
      process.exit(2);
    }
    try {
      escopo = modulosTocados(caminhosDoPr(ESCOPO_REF));
    } catch (error) {
      // Sem diff não há escopo — e escopo vazio reprovaria NADA. Sai 2 (não-medi), nunca 0.
      const detalhe = error instanceof Error ? error.message.split('\n')[0] : String(error);
      console.error(`[module-surface] não foi possível calcular o diff ${ESCOPO_REF}...HEAD: ${detalhe}`);
      process.exit(2);
    }
    const desc = escopo.todos ? 'TODOS (o PR toca o gerador)' : [...escopo.mods].sort().join(', ') || '(nenhum)';
    console.log(`[module-surface] escopo do PR (${ESCOPO_REF}...HEAD): módulos tocados = ${desc}`);
  }
  let driftCount = 0;
  const skipped = [];
  const herdados = [];
  for (const mod of alvos) {
    const r = processar(mod);
    if (r.drift) {
      if (escopo && !escopo.todos && !escopo.mods.has(mod)) herdados.push(mod);
      else driftCount++;
    }
    if (r.skipped) skipped.push(mod);
  }
  if (herdados.length) {
    const msg = `drift HERDADO da base em módulo(s) que este PR não toca: ${herdados.join(', ')} — não reprova o PR; quem conserta é um PR que regenere (node scripts/governance/module-surface.mjs <Mod> --write).`;
    console.log(process.env.GITHUB_ACTIONS ? `::warning title=SUPERFICIE herdada::${msg}` : `[module-surface] AVISO: ${msg}`);
  }
  // §5 "no silent caps": o --all pode pular módulo não-required sem SUPERFICIE — mas NUNCA em silêncio.
  if (MODE === 'check' && skipped.length) {
    console.error(`[module-surface] ⚠️ ${skipped.length} módulo(s) pulado(s) no --all (não-required, sem SUPERFICIE): ${skipped.join(', ')}`);
  }
  if (MODE === 'check' && driftCount > 0) process.exit(1);
}

if (import.meta.url === pathToFileURL(process.argv[1] || '').href) main();

export {
  PAPEIS,
  coletar,
  montar,
  CORE_APP_MODULES,
  PAGES_NS,
  nsDoModulo,
  RAIZES_GERAIS,
  CONTEXTO_GERAL,
  isSurfaceRequired,
  manifestExigeSuperficie,
  colisoesDeCasing,
  pathsSobRaiz,
  raizesDoModulo,
  modulosAfetados,
  modulosTocados,
  listarModulos,
};
