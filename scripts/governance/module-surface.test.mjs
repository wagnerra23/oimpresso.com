// @ts-check
/**
 * module-surface.test.mjs — self-test do gerador de Superfície de código.
 * Roda: node --test scripts/governance/module-surface.test.mjs
 * Testa a LÓGICA PURA (classificação por papel + montagem determinística), não a árvore
 * viva (que muda) — assim o teste não apodrece junto com o repo.
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import {
  PAPEIS,
  coletar,
  montar,
  CORE_APP_MODULES,
  PAGES_NS,
  nsDoModulo,
  RAIZES_GERAIS,
  isSurfaceRequired,
  manifestExigeSuperficie,
  colisoesDeCasing,
  pathsSobRaiz,
  raizesDoModulo,
  modulosAfetados,
} from './module-surface.mjs';

/** Primeira regra de PAPEIS que casa (mesma ordem do gerador). */
function classify(path) {
  const g = PAPEIS.find((p) => p.re.test(path) && (!p.aceita || p.aceita(path)));
  return g ? g.rot : null;
}

test('classifica cada arquivo no papel certo (1ª regra que casa vence)', () => {
  assert.equal(classify('Modules/Financeiro/Http/Controllers/CaixaController.php'), 'Controllers');
  assert.equal(classify('Modules/Financeiro/Http/Requests/StoreX.php'), 'Requests (validação)');
  assert.equal(classify('Modules/Financeiro/Services/TituloService.php'), 'Services');
  assert.equal(classify('Modules/Financeiro/Models/Concerns/HasX.php'), 'Models / Entities');
  assert.equal(classify('Modules/Financeiro/Observers/TituloObserver.php'), 'Observers');
  assert.equal(classify('Modules/Financeiro/Database/Migrations/2026_x.php'), 'Migrations (schema)');
  assert.equal(classify('Modules/Financeiro/Console/Commands/BackfillX.php'), 'Console / Commands');
  assert.equal(classify('resources/js/Pages/Financeiro/Unificado/Index.tsx'), 'Telas (Inertia/React)');
  assert.equal(classify('resources/js/Pages/Financeiro/Index.charter.md'), 'Charters (lei da tela)');
  assert.equal(classify('resources/js/Pages/Financeiro/Index.casos.md'), 'Casos (contrato UC)');
  assert.equal(classify('Modules/Financeiro/Tests/Feature/XTest.php'), 'Testes (Pest)');
});

test('charter/casos .md NÃO caem em Telas (ordem das regras protege)', () => {
  // .charter.md e .casos.md são .md, não .tsx — a regra de Telas é /\.tsx$/, então não colidem.
  assert.notEqual(classify('resources/js/Pages/Financeiro/Index.charter.md'), 'Telas (Inertia/React)');
});

test('componentes co-localizados ficam no índice, mas NÃO são classificados como telas', () => {
  assert.equal(classify('resources/js/Pages/Financeiro/components/Filtro.tsx'), 'Componentes / apoio de tela');
  assert.equal(classify('resources/js/Pages/Financeiro/Unificado/_components/Card.tsx'), 'Componentes / apoio de tela');
  assert.equal(classify('resources/js/Pages/Financeiro/hooks/useSaldo.tsx'), 'Componentes / apoio de tela');
  assert.equal(classify('resources/js/Pages/Financeiro/Unificado/Index.tsx'), 'Telas (Inertia/React)');
});

test('CLASSE B: paths do core app/ classificam no papel certo', () => {
  assert.equal(classify('app/Http/Controllers/SellController.php'), 'Controllers');
  assert.equal(classify('app/Http/Requests/StoreSell.php'), 'Requests (validação)');
  assert.equal(classify('app/Utils/TransactionUtil.php'), 'Motor (Utils/Domínio)');
  assert.equal(classify('app/Domain/Fsm/Support/FsmAuthorizationFlag.php'), 'Motor (Utils/Domínio)');
  assert.equal(classify('app/Transaction.php'), 'Models / Entities');
  assert.equal(classify('resources/views/sale_pos/create.blade.php'), 'Views (Blade)');
});

test('contexto _Geral classifica componentes, layouts e templates herdáveis', () => {
  assert.equal(classify('resources/js/Components/shared/PageHeader.tsx'), 'Componentes compartilhados (React)');
  assert.equal(classify('resources/js/Layouts/AppShellV2.tsx'), 'Layouts herdados (React)');
  assert.equal(classify('resources/views/components/flash.blade.php'), 'Componentes compartilhados (Blade)');
  assert.equal(classify('resources/views/layouts/app.blade.php'), 'Layouts herdados (Blade)');
  assert.equal(classify('memory/requisitos/_DesignSystem/templates/PageHeader-canon-v3-1.md'), 'Templates de construção (Design System)');
  assert.deepEqual(RAIZES_GERAIS, [
    'resources/js/Components',
    'resources/js/Layouts',
    'resources/views/components',
    'resources/views/layouts',
    'memory/requisitos/_DesignSystem/templates',
  ]);
});

test('montar() _Geral declara herança compartilhada sem autorizar reuso cego', () => {
  const grupos = [{ rot: 'Layouts herdados (React)', listar: true, files: ['resources/js/Layouts/AppShellV2.tsx'] }];
  const md = montar('_Geral', grupos, []);
  assert.match(md, /porta geral para componentes, layouts e templates herdáveis/);
  assert.match(md, /O que NÃO é.*autorização para importar/);
  assert.match(md, /reuse-index\.mjs/);
});

test('CLASSE B: regra larga app/ NÃO rouba um controller de módulo (Modules vence quando aplicável)', () => {
  // membership é a semente curada; mas a classificação por papel não deve confundir os dois mundos.
  assert.equal(classify('Modules/Financeiro/Http/Controllers/CaixaController.php'), 'Controllers');
  // um .php de raiz do app que não é model-like (tem subpasta) não cai em Models/Entities
  assert.equal(classify('app/Http/Middleware/Auth.php'), 'Middleware');
});

test('CORE_APP_MODULES.Sells declara semente + tabelas-âncora (não vazio)', () => {
  assert.ok(CORE_APP_MODULES.Sells);
  assert.ok(CORE_APP_MODULES.Sells.prefixos.length >= 5);
  assert.ok(CORE_APP_MODULES.Sells.tabelas.includes('transactions'));
  // a semente NÃO inclui SellingPriceGroupController (é domínio Produto)
  assert.ok(!CORE_APP_MODULES.Sells.prefixos.some((p) => p.includes('SellingPriceGroup')));
});

test('CORE_APP_MODULES.Produto declara semente curada + tabelas-âncora (Classe B)', () => {
  const p = CORE_APP_MODULES.Produto;
  assert.ok(p, 'Produto deve existir em CORE_APP_MODULES');
  assert.ok(p.prefixos.length >= 5);
  // núcleo: o motor + o model + o controller (o trio que a task cita)
  assert.ok(p.prefixos.includes('app/Utils/ProductUtil.php'));
  assert.ok(p.prefixos.includes('app/Product.php'));
  assert.ok(p.prefixos.includes('app/Http/Controllers/ProductController.php'));
  // tabela de preço vive no Produto (o seed de Sells defere SellingPriceGroup pra cá)
  assert.ok(p.prefixos.includes('app/Http/Controllers/SellingPriceGroupController.php'));
  // tabelas-âncora reais (products confirmado por migration)
  assert.ok(p.tabelas.includes('products'));
  assert.ok(p.tabelas.includes('variations'));
  // NÃO invade Venda (Transaction* é domínio Sells) nem o compartilhado Despesa (Taxonomy/Category)
  assert.ok(!p.prefixos.some((x) => x.includes('Transaction')));
  assert.ok(!p.prefixos.some((x) => x.includes('Taxonomy') || x.endsWith('app/Category.php')));
});

test('CLASSE B Produto: paths do core classificam no papel certo', () => {
  assert.equal(classify('app/Http/Controllers/ProductController.php'), 'Controllers');
  assert.equal(classify('app/Utils/ProductUtil.php'), 'Motor (Utils/Domínio)');
  assert.equal(classify('app/Product.php'), 'Models / Entities');
  assert.equal(classify('app/VariationGroupPrice.php'), 'Models / Entities');
  assert.equal(classify('resources/views/product/index.blade.php'), 'Views (Blade)');
});

test('montar() CLASSE B emite tabelas_dominio no frontmatter + nota de metadado-âncora', () => {
  const grupos = [{ rot: 'Controllers', listar: true, files: ['app/Http/Controllers/SellController.php'] }];
  const md = montar('Sells', grupos, []);
  assert.match(md, /tabelas_dominio: \["transactions"/);
  assert.match(md, /metadado-ÂNCORA declarado/);
  assert.match(md, /CLASSE B/);
});

test('montar() é determinístico (mesmo input → bytes idênticos)', () => {
  const grupos = [
    { rot: 'Controllers', listar: true, files: ['Modules/X/Http/Controllers/AController.php'] },
    { rot: 'Testes (Pest)', listar: false, files: ['Modules/X/Tests/Feature/AT.php', 'Modules/X/Tests/Feature/BT.php'] },
  ];
  const a = montar('X', grupos, []);
  const b = montar('X', grupos, []);
  assert.equal(a, b);
});

test('inventário Git preserva casing e seleciona somente a raiz pedida', () => {
  const paths = [
    'Modules/NfeBrasil/module.json',
    'Modules/NfeBrasil/Resources/lang/pt-BR/nfebrasil.php',
    'Modules/NfeBrasilExtra/module.json',
  ];
  assert.deepEqual(pathsSobRaiz(paths, 'Modules/NfeBrasil'), [
    'Modules/NfeBrasil/Resources/lang/pt-BR/nfebrasil.php',
    'Modules/NfeBrasil/module.json',
  ]);
});

test('BITE cross-platform: colisão pt-BR/pt-br é detectada antes de gerar drift', () => {
  const colisoes = colisoesDeCasing([
    'Modules/NfeBrasil/Resources/lang/pt-BR/nfebrasil.php',
    'Modules/NfeBrasil/Resources/lang/pt-br/nfebrasil.php',
    'Modules/NfeBrasil/module.json',
  ]);
  assert.deepEqual(colisoes, [[
    'Modules/NfeBrasil/Resources/lang/pt-BR/nfebrasil.php',
    'Modules/NfeBrasil/Resources/lang/pt-br/nfebrasil.php',
  ]]);
});

test('montar() carimba frontmatter gerado + título + papéis', () => {
  const grupos = [{ rot: 'Controllers', listar: true, files: ['Modules/X/Http/Controllers/AController.php'] }];
  const md = montar('X', grupos, []);
  assert.match(md, /^---\n/);
  assert.match(md, /authority: generated/);
  assert.match(md, /type: reference/);
  assert.match(md, /# 🗺️ Superfície de código — X/);
  assert.match(md, /^## Controllers$/m);
  assert.match(md, /\[AController\.php\]\(\.\.\/\.\.\/\.\.\/Modules\/X\/Http\/Controllers\/AController\.php\)/);
});

test('Demais arquivos lista tudo o que não tem papel próprio', () => {
  const grupos = [{ rot: 'Controllers', listar: true, files: ['Modules/X/Http/Controllers/AController.php'] }];
  const outros = ['Modules/X/module.json', 'memory/requisitos/X/README.md'];
  const md = montar('X', grupos, outros);
  assert.match(md, /^## Demais arquivos \(manifestos, docs, assets e misc\)$/m);
  assert.equal(md.split('\n').filter((l) => l.startsWith('- [')).length, 3); // nenhum arquivo some
  assert.match(md, /\[module\.json\]/);
  assert.match(md, /\[README\.md\]/);
});

test('BITE real: manifesto e SCOPE do módulo não somem do inventário completo', () => {
  const { outros } = coletar('Financeiro');
  assert.ok(outros.includes('Modules/Financeiro/module.json'));
  // ADR 0375: o SCOPE saiu de Modules/ pra memory/requisitos/ em 2026-08-10.
  // O BITE continua o mesmo — o SCOPE do modulo nao pode sumir do inventario —
  // so o endereco mudou. Manter o path antigo aqui seria o teste guardando um
  // lugar que nao existe mais (verde impossivel, nao cobertura).
  assert.ok(outros.includes('memory/requisitos/Financeiro/SCOPE.md'));
});

test('papel volumoso (listar:false) mostra o dir, NÃO lista arquivos', () => {
  const grupos = [{ rot: 'Testes (Pest)', listar: false, files: ['Modules/X/Tests/Feature/AT.php', 'Modules/X/Tests/Feature/BT.php'] }];
  const md = montar('X', grupos, []);
  assert.match(md, /^## Testes \(Pest\)$/m);
  assert.match(md, /^- \[Modules\/X\/Tests\/Feature\/\]/m);
  assert.doesNotMatch(md, /\[AT\.php\]/); // não lista os arquivos individuais
});

/**
 * BITE-TEST do ponteiro colapsado (consertado 2026-08-09).
 *
 * O montar() derivava o link de `files[0]` e imprimia a contagem de TODOS os arquivos —
 * então, sempre que o papel abrangia mais de um diretório, o ponteiro mentia. Quando isto
 * foi medido o defeito ainda alcançava `Views (Blade)`: a Jana lia "9 arquivos em
 * Resources/views/alertas/" com alertas/ contendo 2 dos 9, e o Cliente mandava para
 * Modules/Crm/Resources/views/booking/ uma contagem que incluía as 23 blades de
 * resources/views/contact. O Blade saiu deste caminho no #5502 (virou `listar:true`);
 * `Testes (Pest)` continua nele, e é a fixture usada aqui.
 *
 * O teste anterior não pegava porque a fixture tinha UM único diretório — o caso em que o
 * bug some por construção. Este exercita o caso multi-dir, que é onde ele vivia.
 */
test('papel volumoso com VÁRIOS dirs: cada dir com arquivo aparece uma vez, e só ele', () => {
  const grupos = [{
    rot: 'Testes (Pest)',
    listar: false,
    files: [
      'Modules/X/Tests/Feature/Ai/AT.php',
      'Modules/X/Tests/Feature/Ai/BT.php',
      'Modules/X/Tests/Feature/CT.php',
      'Modules/X/Tests/Unit/DT.php',
    ],
  }];
  const md = montar('X', grupos, []);
  // A regressão exata era o `files[0]`: só o dir do primeiro arquivo aparecia. Aqui os três
  // aparecem, uma vez cada, e nenhum a mais.
  assert.deepEqual([...md.matchAll(/^- \[(.+?)\/\]\(/gm)].map((m) => m[1]), [
    'Modules/X/Tests/Feature',
    'Modules/X/Tests/Feature/Ai',
    'Modules/X/Tests/Unit',
  ]);
  assert.doesNotMatch(md, /\[AT\.php\]/); // segue sem listar arquivo a arquivo
});

/**
 * BITE do motivo de não haver contador (2026-12-24): dois PRs que acrescentam arquivos em lugares
 * diferentes do mesmo módulo precisam se juntar sozinhos, e a junção precisa ser igual ao que o
 * gerador escreve, senão o `--check` obrigatório reprova o merge. Usa o merge real do git.
 */
test('BITE: dois PRs com arquivos em lugares diferentes juntam sem conflito e iguais ao gerado', () => {
  const c = (/** @type {string[]} */ ...n) => n.map((x) => `Modules/X/Http/Controllers/${x}Controller.php`);
  const grupos = (/** @type {string[]} */ ctrl, /** @type {string[]} */ testes) => [
    { rot: 'Controllers', listar: true, files: ctrl },
    { rot: 'Testes (Pest)', listar: false, files: testes },
  ];
  const t = ['Modules/X/Tests/Feature/AT.php'];
  const base = montar('X', grupos(c('A', 'C', 'E', 'G'), t), []);
  const pr1 = montar('X', grupos(c('A', 'B', 'C', 'E', 'G'), [...t, 'Modules/X/Tests/Feature/BT.php']), []);
  const pr2 = montar('X', grupos(c('A', 'C', 'E', 'F', 'G'), [...t, 'Modules/X/Tests/Feature/CT.php']), []);
  const dir = mkdtempSync(join(tmpdir(), 'surface-'));
  const [p1, pb, p2] = [['1', pr1], ['b', base], ['2', pr2]].map(([n, txt]) => {
    writeFileSync(join(dir, n), txt);
    return join(dir, n);
  });
  // `git merge-file` sai com o número de conflitos: qualquer um vira exceção aqui.
  const junto = execFileSync('git', ['merge-file', '-p', p1, pb, p2], { encoding: 'utf8' });
  assert.equal(junto, montar('X', grupos(c('A', 'B', 'C', 'E', 'F', 'G'), t), []));
});

test('PAGES_NS mapeia módulos cujo namespace Inertia difere do nome do módulo (só divergências)', () => {
  // Módulo PascalCase, namespace minúsculo.
  assert.equal(PAGES_NS.ADS, 'ads');
  assert.equal(PAGES_NS.Governance, 'governance');
  assert.equal(PAGES_NS.KB, 'kb');
  assert.equal(PAGES_NS.NFSe, 'Nfse');
  assert.equal(PAGES_NS.Superadmin, 'superadmin');
  // Só entra quem REALMENTE diverge — nunca a identidade óbvia (Financeiro→Financeiro).
  //
  // ⚠️ Este assert já foi `assert.notEqual(mod, ns)` direto sobre o valor. Quando PAGES_NS passou
  // a aceitar ARRAY, aquilo virou VERDE TRIVIAL: uma string nunca é igual a um array, então
  // `Whatsapp: ['Whatsapp','Atendimento']` passava sem que ninguém checasse a intenção
  // ("não repetir a identidade"). Normalizar ANTES de comparar é o que faz o assert medir de novo.
  for (const mod of Object.keys(PAGES_NS)) {
    const ns = nsDoModulo(mod);
    assert.ok(ns.length >= 1, `${mod}: namespace vazio`);
    assert.notDeepEqual(ns, [mod], `${mod}: identidade óbvia não entra no mapa`);
  }
  // Não invade módulos de casing igual (Sells/Financeiro/Produto NÃO estão no mapa).
  assert.equal(PAGES_NS.Financeiro, undefined);
  assert.equal(PAGES_NS.Sells, undefined);
});

test('nsDoModulo normaliza string e array; homônimo é o default', () => {
  assert.deepEqual(nsDoModulo('Financeiro'), ['Financeiro']); // não declarado → homônimo
  assert.deepEqual(nsDoModulo('KB'), ['kb']);                 // string → 1 namespace
  assert.deepEqual(nsDoModulo('Whatsapp'), ['Whatsapp', 'Atendimento']); // array → N
  assert.deepEqual(nsDoModulo('Forja'), ['Forja', 'team-mcp']);
  assert.deepEqual(nsDoModulo('PaymentGateway'), ['PaymentGateway', 'Settings']);
});

test('BITE real: módulo multi-namespace enxerga as telas dos DOIS namespaces', () => {
  // Regressão de 2026-08-12: o Whatsapp rende 9× sob `Atendimento` e 3× sob `Whatsapp`, mas o mapa
  // era 1:1 — o SUPERFICIE saía com 3 telas em vez de 29 e o `--all --check` ficava VERDE, porque
  // gerado e commitado tinham o MESMO ponto cego. Um gate que não pode ficar vermelho é carimbo.
  const { grupos } = coletar('Whatsapp');
  const telas = grupos.filter((g) => /Telas \(Inertia/.test(g.rot)).flatMap((g) => g.files);
  assert.ok(
    telas.some((f) => f.startsWith('Modules/Whatsapp/Resources/js/Pages/Atendimento/')),
    'nenhuma tela de Pages/Atendimento entrou na superfície do Whatsapp',
  );
  assert.ok(
    telas.some((f) => f.startsWith('resources/js/Pages/Whatsapp/')),
    'o namespace homônimo não pode sumir quando um segundo é declarado',
  );
});

test('montar() Classe A com namespace divergente declara o namespace real no corpo', () => {
  // ADS: telas vivem em resources/js/Pages/ads (namespace), não .../ADS (nome do módulo).
  const grupos = [{ rot: 'Telas (Inertia/React)', listar: true, files: ['resources/js/Pages/ads/Admin/Confidence.tsx'] }];
  const md = montar('ADS', grupos, []);
  assert.match(md, /resources\/js\/Pages\/ads\/\*\*/);
  assert.match(md, /namespace Inertia `ads`/);
  assert.match(md, /PAGES_NS/);
  // link da tela usa o path REAL (minúsculo), não o nome do módulo
  assert.match(md, /\[Confidence\.tsx\]\(\.\.\/\.\.\/\.\.\/resources\/js\/Pages\/ads\/Admin\/Confidence\.tsx\)/);
});

test('montar() Classe A com namespace IGUAL não injeta a nota de divergência', () => {
  const grupos = [{ rot: 'Telas (Inertia/React)', listar: true, files: ['resources/js/Pages/Financeiro/Unificado/Index.tsx'] }];
  const md = montar('Financeiro', grupos, []);
  assert.match(md, /resources\/js\/Pages\/Financeiro\/\*\*/);
  assert.doesNotMatch(md, /namespace Inertia/);
});

test('cobertura: módulos vivos, Classe B e _Geral são obrigatórios', () => {
  // Era `SRS` — removido na E5 da deprecação (ADR 0357, 2026-07-29). Trocado por
  // `Repair`, que tem a MESMA propriedade que fazia o SRS servir de fixture aqui
  // (`module.json.active = 1`), pra não trocar o ramo que este caso exercita.
  assert.equal(isSurfaceRequired('Repair'), true, 'Repair está active=1 e não pode ser pulado');
  assert.equal(isSurfaceRequired('Produto'), true);
  assert.equal(isSurfaceRequired('Sells'), true);
  assert.equal(isSurfaceRequired('_Geral'), true);
});

test('manifestExigeSuperficie: registrado exige; desativado (active:0) não — cobre o ramo false', () => {
  // ativo clássico
  assert.equal(manifestExigeSuperficie({ active: 1 }), true);
  assert.equal(manifestExigeSuperficie({ active: true }), true);
  // vivo em prod com active AUSENTE + priority/providers (o caso dos 11 — Financeiro, NfeBrasil, Whatsapp...).
  // A ativação em oimpresso é per-business (ADR 0093), então module.json.active fica ausente/0 em módulos vivos.
  assert.equal(manifestExigeSuperficie({ priority: 0, providers: ['X'] }), true);
  assert.equal(manifestExigeSuperficie({ providers: ['X'] }), true);
  // explicitamente desativado = pula (o ramo false que não era coberto antes)
  assert.equal(manifestExigeSuperficie({ active: 0, providers: ['X'] }), false);
  assert.equal(manifestExigeSuperficie({ active: false }), false);
  // manifesto sem sinal de registro = não exige
  assert.equal(manifestExigeSuperficie({}), false);
});

test('regressão silent-cap: módulo vivo em prod com active ausente (Financeiro) é obrigatório', () => {
  // Antes do fix, SÓ active===1 exigia → Financeiro/NfeBrasil/Whatsapp/Fiscal/PaymentGateway (active
  // ausente, ativação per-business ADR 0093) eram pulados no --all --check em silêncio (§5 no-silent-caps).
  assert.equal(isSurfaceRequired('Financeiro'), true);
});

test('raizesDoModulo: _Geral usa as raízes gerais; Classe B traz a semente; namespace divergente entra', () => {
  assert.deepEqual(raizesDoModulo('_Geral'), { dirs: [...RAIZES_GERAIS], prefixos: [], exatos: [] });
  const sells = raizesDoModulo('Sells');
  assert.ok(sells.prefixos.includes('app/Http/Controllers/SellController.php'));
  assert.ok(raizesDoModulo('AssetManagement').dirs.includes('resources/js/Pages/Patrimonio'));
  assert.deepEqual(raizesDoModulo('Repair').exatos, ['memory/requisitos/Repair/SCOPE.md']);
});

test('modulosAfetados: responde por PREFIXO — vale também para arquivo apagado (fora do índice)', () => {
  // O hook de commit pergunta sobre `git rm`: o path já saiu do índice, então pertença não serve.
  assert.deepEqual(modulosAfetados(['Modules/Repair/Esse/Arquivo/NaoExiste.php']), ['Repair']);
  assert.deepEqual(modulosAfetados(['resources/js/Pages/Patrimonio/Qualquer.tsx']), ['AssetManagement']);
  assert.ok(modulosAfetados(['app/Http/Controllers/SellController.php']).includes('Sells'));
  assert.deepEqual(modulosAfetados(['resources/js/Components/X.tsx']), ['_Geral']);
});

test('modulosAfetados: fora de qualquer raiz não afeta ninguém (controle negativo)', () => {
  assert.deepEqual(modulosAfetados(['README.md', 'memory/requisitos/Repair/SPEC.md']), []);
  assert.deepEqual(modulosAfetados([]), []);
  // Prefixo de NOME não é prefixo de pasta: `Modules/RepairX` não é `Modules/Repair`.
  assert.ok(!modulosAfetados(['Modules/RepairX/a.php']).includes('Repair'));
});
