---
id: modules-associacoes-pages-associacoes-dossie-charter
page: /associacoes/{id}/dossie
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.tsx
related_prototype: "n/a (prévia aprovada pelo [W] em 2026-12-02: dossie-agfesc.png)"
owner: wagner
status: draft
last_validated: "2026-12-02"
parent_module: Associacoes
related_adrs: [93, 451, 463]
alcance:
  rota: /associacoes/{id}/dossie
  rota_nome: associacoes.dossie
  permission: superadmin ou associação com plano premium
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/{id}/dossie (DRAFT · dossiê privado da associação)

> Nasce do pedido do [W] em 2026-12-02 ("gerente de associações na parte admin, privado"). Casos: [`Dossie.casos.md`](Dossie.casos.md).

## Mission

Mostrar numa tela tudo o que a rede sabe de uma associação: leis que valem para ela, verbas que já pode pedir, documentos, projetos e emendas, e a parte interna.

## Goals — Features (faz)

- Abas: Visão geral, Leis, Verbas possíveis, Documentos e certidões, Projetos e emendas, Interno
- Prazos do MROSC (1, 2 e 3 anos de CNPJ) e prontidão das oportunidades
- Plano da associação (sem plano, Associação, Premium) definido pelo administrador
- Administrador do sistema abre todas; associação Premium abre só a dela; Interno só o administrador

## Non-Goals — Features (NÃO faz)

- Não edita documentos (ficam na ficha)
- Não mostra associadas nem dado de saúde

## UX Targets

- PT-BR em todo label; nenhum dado pessoal de associada (ADR 0451 D5).
- Leitura em uma tela; abas em vez de páginas separadas.

## Refs

- `Modules/Associacoes/Http/Controllers/DossieController.php`, `RedePrivadaController.php`
- `Modules/Associacoes/Services/BibliotecaDeLeis.php`, `ImportarGerente.php`
