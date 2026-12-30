---
slug: kb-runbook-kb-index-v2
title: "KB — Runbook da tela /kb (kb/Index.v2, tri-pane)"
type: runbook
module: KB
tela: kb/Index.v2
page: /kb
component: resources/js/Pages/kb/Index.v2.tsx
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - 0039-ui-chat-cockpit-padrao
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
  - 0150-kb-unificado-grafo-conhecimento-modulo-ia-central
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# KB — Runbook da tela /kb (kb/Index.v2, tri-pane)

> **F1 PLAN do MWART** ([ADR 0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md)) da tela que está
> viva. Desde 2026-12-17 ([W]: *"Fica a v2"*, decisão D2) `/kb` serve `kb/Index.v2`; `/kb/v2` e `/sops` são 302 para
> `/kb`. O RUNBOOK anterior ([RUNBOOK-kb-index.md](RUNBOOK-kb-index.md)) é da tela antiga e está arquivado.
>
> Lei da tela: [Index.v2.charter.md](../../../resources/js/Pages/kb/Index.v2.charter.md). Contrato executável:
> [Index.v2.casos.md](../../../resources/js/Pages/kb/Index.v2.casos.md). Desenho: protótipo
> `prototipo-ui/cowork/Wagner/kb-page.jsx` (+ satélites `kb-paths.jsx`, `kb-trouble-lib.jsx`, `kb-extras.jsx`).
> Fluxo: [SDD-tela-kb-unificado-v1.0.md](SDD-tela-kb-unificado-v1.0.md).
>
> ⚠️ **O hook `block-mwart-violation` não enxerga esta tela.** O regex dele exige `<Tela>.tsx` sem ponto no nome, e
> `Index.v2.tsx` não casa: `parsePagePath('resources/js/Pages/kb/Index.v2.tsx')` devolve `null` (medido 2026-12-22).
> Este RUNBOOK existe pela F1, não porque o hook o exija. Ele está declarado no charter em `related_runbook:` para o
> `screen:files` achar.

## 0. Estado final esperado

| verificação | como conferir |
|---|---|
| `/kb` responde 200 e renderiza `kb/Index.v2` | UC-KBV2-01/02 (`Modules/KB/Tests/Feature/KbIndexV2ContractTest.php`) |
| Nenhum nó de outra empresa no payload | UC-KBV2-05 (controle positivo + negativo, 98×99) |
| Trilhas e Troubleshooter mostram dado da empresa, nunca exemplo | PR 1.2 deste lote (abaixo) |
| Nenhum botão diz "feito" sem gravar | charter §6 Anti-hook, PR 1.3 |
| Lateral sem categoria vazia | charter §6 NOVO-B, PR 1.3 |
| "Buscando em «empresa»" ao lado da busca | charter §2-bis NOVO-A, PR 1.3 |
| 1280px sem rolagem horizontal; axe sem violação séria | PR 1.4 (Pest 4 Browser) |

## 1. Objetivo

Leitor dos documentos da empresa em três colunas — categorias, lista, documento aberto — com busca e `⌘K`.
Persona principal Wagner/governança (1440px); secundária Larissa/balcão (1280px). A tela é **leitura**: os
documentos canônicos vêm do git pelo `KbBridgeFromMcpJob`, e editar aqui criaria duas verdades (charter §5).

## 2. Pré-condições

- Módulo `KB` instalado e `kb_module` no pacote da empresa (`DataController@modifyAdminMenu`).
- Usuário com `superadmin` ou `jana.mcp.memory.manage` para ver o item de menu; `kb.write` libera re-verificar.
- Com `kb.niveis_de_acesso` ligada na empresa, `kb.view` ou `documentacao.interno.ver` também abre, só para leitura. Conferir e ligar: `php artisan kb:niveis --business=N` (depois `--ligar --apply`; volta com `--desligar --apply`). Sem `kb_module` no pacote, o comando não liga.
- Rotas em `Modules/KB/Http/routes.php`: `kb.index` (`GET /kb` → `KbController@indexV2`), `kb.nodes.show`
  (corpo do nó), `kb.nodes.reverify` (`POST /kb/nodes/{slug}/reverify`), `kb.paths.*`, `kb.dt.*` (árvores de decisão).
- Tabelas: `kb_nodes`, `kb_categories`, `kb_subcategories`, `kb_paths`, `kb_decision_trees` — todas com
  `business_id` e escopo global ([ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)).

## 3. Passo-a-passo (o lote 1 de 2026-12-22, em 4 PRs)

1. **PR 1.1 — este RUNBOOK** + `related_runbook:` no charter. Só documentação.
2. **PR 1.2 — dados reais de trilhas e troubleshooter.** `KbController@indexV2` passa a mandar `paths` e
   `decision_trees` do escopo da empresa como `Inertia::defer(...)`
   ([RUNBOOK-inertia-defer-pattern](../_DesignSystem/RUNBOOK-inertia-defer-pattern.md)). A Page para de cair em
   `MOCK_PATHS`/`MOCK_TROUBLESHOOTERS` quando o controller respondeu; sem dado, estado vazio honesto.
3. **PR 1.3 — sem sucesso falso nem botão morto.** Re-verificar chama `kb.nodes.reverify`; voto e anexar à OS
   ficam escondidos até existir backend; "Perguntar ao KB", "Novo SOP" e os atalhos `a`/`n` ficam desligados até a
   decisão B9 (quais vistas do protótipo entram); lateral filtra categoria vazia; rótulo "Buscando em".
4. **PR 1.4 — teste de navegador + axe** em `tests/Browser`, citando os UC do `casos.md`.

Cada PR atualiza charter e casos no mesmo PR quando muda comportamento (regra de precedência, `proibicoes.md`).

## 4. Tokens CSS

- Layout e grade: `resources/css/kb.css` (`.kb-tri`, `.kb-side`, `.kb-list`, `.kb-reader`, `.kb-kbd`).
- Cor só por token semântico do DS: `text-muted-foreground`, `text-primary`, `border-border`, `bg-background`.
  Cor crua é dívida rastreada pelo `ui:lint` (UC-KBV2-09).
- Cabeçalho pelo canon `@/Components/PageHeader` (`leading`/`title`/`subtitle`/`actions`).

## 5. Estados visuais

| estado | o que aparece |
|---|---|
| carregando trilhas/troubleshooter (defer) | o botão abre o diálogo com "Carregando…" até a prop chegar |
| lista vazia | `NodeList` com "Nenhum documento" e ação de limpar filtros |
| trilhas/troubleshooter sem dado | diálogo com estado vazio que diz que a empresa ainda não tem trilha/árvore |
| nenhum nó aberto | `NodeReader` vazio com dica de navegação |
| ação com backend (re-verificar) | `toast.success` só depois da resposta 2xx; erro → `toast.error` |
| ação sem backend | não é renderizada (nunca toast de sucesso) |

## 6. Responsividade

Breakpoints em `kb.css`: `≤1500px` e `≤1280px` estreitam as colunas; `≤1024px` vira um painel por vez,
controlado por `data-mobile-view` (`cats` | `list` | `reader`). A 1280px não pode haver rolagem horizontal
(charter Goal 8).

## 7. Atalhos

| Tecla | Ação | Escopo | Listener |
|---|---|---|---|
| `⌘K`/`Ctrl+K` | abre a paleta | página | `_lib/useKbKeyboardNav.ts` |
| `/` | foca a busca | fora de campo | idem |
| `Esc` | fecha overlay; senão fecha o nó | página | idem |
| `j`/`↓`, `k`/`↑` | próximo/anterior nó | lista | idem |
| `Enter` | abre o primeiro nó | lista | idem |
| `b` | favorita o nó aberto | leitor | idem |
| `n`, `a` | composer / IA — **desligados até a B9** (não há diálogo) | — | idem |

## 8. Component contract

```ts
// resources/js/Pages/kb/_lib/types.ts — KbIndexProps (o que o controller manda)
interface KbIndexProps {
  filters: { q: string | null; category: string | null; subcategory: string | null; type: string | null };
  business: { id: number; name: string };      // rótulo "Buscando em" (NOVO-A)
  categories: KbCategory[];
  subcategories: KbSubcategory[];
  nodes: Paginator<KbNode>;
  paths?: KbPath[];                             // PR 1.2 — Inertia::defer
  decision_trees?: KbDecisionTree[];            // PR 1.2 — Inertia::defer
  can: { write: boolean; favorite: boolean; comment: boolean; ai_ask: boolean;
         graph_view: boolean; publish_path: boolean; publish_troubleshoot: boolean };
}
```

## 9. DoD

- [ ] `KbIndexV2ContractTest` verde na lane `kb-pest` (required), com tenant 98 e 99 (ADR 0358)
- [ ] Nenhum `MOCK_*` alcançável quando o controller respondeu
- [ ] Nenhum `toast.success` sem chamada de rede antes
- [ ] Nenhum botão que muda estado sem renderizar nada
- [ ] Lateral sem categoria de contagem zero ("Tudo" sempre visível)
- [ ] Rótulos do menu em PT-BR
- [ ] Charter e casos atualizados no mesmo PR da mudança
- [ ] `PRE-MERGE-UI` rodado; teste de navegador + axe verde
- [ ] Smoke com screenshot em produção depois do merge

## 10. Pegadinhas

1. `props.paths ?? MOCK_PATHS`: com `Inertia::defer` a prop chega `undefined` no primeiro render — distinguir
   "ainda carregando" de "sem dado" (não usar `??` para cair em exemplo).
2. `category_id` NULL na quase totalidade dos nós (charter §3): filtrar categoria vazia pode deixar só "Tudo".
   É o comportamento certo — não inventar categoria.
3. `KbNodeController@show` incrementa `reads_count`; abrir a **tela** segue sem escrita (UC-KBV2-03).
4. As rotas de árvore de decisão se chamam `kb.dt.*`, não `kb.decision-trees.*` (o charter do componente erra).
5. O teste de contrato antigo usa biz=1/99; teste novo usa 98×99 e nunca biz=4.
6. O hook de MWART não protege `Index.v2.tsx` (ver topo) — a disciplina de ler charter antes de editar é manual.

## 11. ADR de origem

- [0039](../../decisions/0039-ui-chat-cockpit-padrao.md) — layout Cockpit de três colunas.
- [0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) — `business_id` em toda consulta.
- [0104](../../decisions/0104-processo-mwart-canonico-unico-caminho.md) — processo MWART (este é o F1).
- [0150](../../decisions/0150-kb-unificado-grafo-conhecimento-modulo-ia-central.md) — KB unificado.
- [0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md) — teste no tenant 98.

**Última atualização:** 2026-12-22
