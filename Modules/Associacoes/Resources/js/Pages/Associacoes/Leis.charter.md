---
id: modules-associacoes-pages-associacoes-leis-charter
page: /associacoes/leis
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Leis.tsx
related_prototype: "n/a (prévia aprovada pelo [W] em 2026-12-02: dossie-agfesc.png)"
owner: wagner
status: draft
last_validated: "2026-12-02"
parent_module: Associacoes
related_adrs: [93, 451, 463]
alcance:
  rota: /associacoes/leis
  rota_nome: associacoes.leis
  permission: superadmin
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/leis (DRAFT · biblioteca de leis)

> Nasce do pedido do [W] em 2026-12-02 ("gerente de associações na parte admin, privado"). Casos: [`Leis.casos.md`](Leis.casos.md).

## Mission

Cadastrar cada lei uma vez: ela aparece no dossiê de toda associação da mesma cidade ou UF e, marcada, no site em /direitos/leis.

## Goals — Features (faz)

- Lista com filtro por nível e busca
- Cadastrar, editar e tirar lei
- Trazer as leis que já estavam no site
- Marcar "publicar no site"

## Non-Goals — Features (NÃO faz)

- Não publica lei sem conferência no texto oficial (a marcação é manual)

## UX Targets

- PT-BR em todo label; nenhum dado pessoal de associada (ADR 0451 D5).
- Leitura em uma tela; abas em vez de páginas separadas.

## Refs

- `Modules/Associacoes/Http/Controllers/DossieController.php`, `RedePrivadaController.php`
- `Modules/Associacoes/Services/BibliotecaDeLeis.php`, `ImportarGerente.php`
