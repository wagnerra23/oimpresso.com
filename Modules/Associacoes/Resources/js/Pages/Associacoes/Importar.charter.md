---
id: modules-associacoes-pages-associacoes-importar-charter
page: /associacoes/associados/importar
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Importar.tsx
owner: wagner
related_us: [US-ASSOC-028]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_prototype: "n/a — PR U1 ([W] 2026-12-02): desenhada no Design System, revisada na grade U1-10"
related_adrs: [93, 451, 475]
alcance:
  rota: /associacoes/associados/importar
  rota_nome: associacoes.associados.importar
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/associados/importar (DRAFT · importar associados)

> PR U1 · U1-04. Casos: [`Importar.casos.md`](Importar.casos.md).

## Mission

Trazer a lista que a associação já tem — planilha ou grupo do WhatsApp — em poucos minutos, sem duplicar ninguém e sem dar aceite por ninguém.

## Goals — Features (faz)

- Planilha .xlsx/.csv com modelo pronto para baixar, ou lista colada do WhatsApp — UC-IMPORT-01, UC-IMPORT-02.
- Prévia ANTES de gravar: quem entra, quem já está nos contatos (entra sem duplicar), quem já é associado, repetidos na lista e linhas com problema — UC-IMPORT-01.
- Gravar refaz a conferência no servidor; cada importado fica com o aceite pendente até confirmar pelo portal — UC-IMPORT-01.
- Conferir e importar exigem `associacoes.editar` — UC-IMPORT-02.

## Non-Goals — Features (NÃO faz)

- ❌ Guardar o arquivo no servidor.
- ❌ Importar CPF, dado de saúde ou aceite.

## UX Targets

- Celular primeiro (toque de 44 px; escolher arquivo é um alvo grande). Duzentas pessoas em menos de 1 minuto.

## Refs

- `Modules/Associacoes/Services/ImportarAssociados.php` · `ImportarAssociadosController.php` · ADR 0451 D5 · ADR 0475

## Alcance — notas

- Menu: aba Importar associados (ghost do item Associação), além do botão em Associados e do passo 2 do Início.
- Permissão: abrir exige associacoes.access (AssociacoesLiberado); conferir e importar exigem associacoes.editar (ou superadmin), checado no ImportarAssociadosController.
