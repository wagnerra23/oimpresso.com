---
id: modules-associacoes-pages-associacoes-mapa-charter
page: /associacoes/mapa
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.tsx
related_prototype: "n/a (canvas aprovado por [W] em 2026-12-02 no artifact Associação: quadro PlatEntidades — fora do prototipo-ui)"
owner: wagner
related_us: [US-ASSOC-015, US-ASSOC-030]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_adrs: [93, 358, 451, 463, 469, 472]
alcance:
  rota: /associacoes/mapa
  rota_nome: associacoes.mapa
  permission: superadmin
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 2
---

# Page Charter — /associacoes/mapa (DRAFT · Plataforma · Entidades)

> Nasceu como "Mapeamento e tarefas" (#11766, [W] 2026-12-02). A ADR 0477 a transforma em **Plataforma · Entidades**: as 221 entidades do levantamento com a prioridade de contato, para o [W] decidir quem contatar primeiro. Casos: [`Mapa.casos.md`](Mapa.casos.md). Ficha de cada entidade: [`Entidade.charter.md`](Entidade.charter.md).

## Mission

Mostrar, na área da plataforma (só superadmin), as entidades mapeadas em ordem de prioridade de contato, com nível da pesquisa, alcance pelo MROSC e situação do contato.

## Goals — Features (faz)

- Coluna e ordenação por **prioridade** (`PrioridadeDaEntidade`): SC +4, PR/RS +2; CNPJ +2; CNPJ ≥ 1 ano +1, ≥ 3 anos +1; liderança +1; respondeu +4 ou mensagem enviada +1; grupo de homens +1; verificação +1 — UC-MAPA-02, UC-MAPA-04.
- Fora da fila, no fim e sem posição: não-associação, núcleo, federação, já na plataforma (ficha da rede ou cliente), CNPJ inativo, descartada e "não contatar" — UC-MAPA-03.
- KPIs como filtro (mapeadas, candidatas, já responderam, sem pesquisa), busca, estado, nível, ordenar por prioridade/estado/último contato.
- "Pesos da prioridade" mostra a conta; "Nova entidade" cadastra quem não veio no levantamento.
- Tarefas da plataforma na segunda aba; importar o export do Gerente sem apagar o que a plataforma anotou — UC-MAPA-05.
- Planilha da pesquisa entra pelo `associacoes:importar-pesquisa-sc` (dry-run por padrão) — UC-MAPA-06.

## Non-Goals — Features (NÃO faz)

- ❌ Não publica nada no site.
- ❌ Não guarda o arquivo importado.
- ❌ Pesos editáveis pela tela (ficam fixos pela ADR 0477).

## UX Targets

- Cabe em 1280px sem scroll horizontal; abas do módulo pelo `ModuleTabs` (ghosts do DataController); breadcrumb Plataforma › Entidades. Só tokens do Design System; nota ≥ 9,75 contra o canvas PlatEntidades.
- PT-BR em todo label; nenhum dado de associada (ADR 0451 D5). Liderança e contato são internos.

## Refs

- `Modules/Associacoes/Http/Controllers/RedePrivadaController.php`
- `Modules/Associacoes/Services/EntidadesDaPlataforma.php`, `PrioridadeDaEntidade.php`, `AlcanceMrosc.php`, `ImportarGerente.php`, `ImportarPesquisaSc.php`
- ADR 0477 · ADR 0469 · ADR 0093
