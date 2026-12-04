---
page: /juridico/relatorio
component: resources/js/Pages/Juridico/Relatorio.tsx
owner: wagner
status: draft
parent_module: Juridico
related_prototype: prototipo-ui/cowork/Wagner/prototipos/associacoes/EmpJuridicoRelatorio.dc.html
alcance:
  rota: /juridico/relatorio
  rota_nome: juridico.relatorio        # name() da rota — é o que o guard procura
  permission: juridico.relatorio      # declarada em DataController::user_permissions
  menu_hook: Modules/Juridico/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: juridico_module              # superadmin_package
tier: B
related_us: [US-JURIDICO-008]
charter_version: 1
---

# Page Charter — Juridico/Relatorio (DRAFT · herda PT-01)

> Herda o Padrão de Tela **PT-01 Lista** (UI-0013). Fonte visual: o protótipo
> [EmpJuridicoRelatorio.dc.html](../../../../prototipo-ui/cowork/Wagner/prototipos/associacoes/EmpJuridicoRelatorio.dc.html).
> Sobe de `draft` → `live` com screenshot aprovado por Wagner.

## Mission

Mostrar à associação quantos casos o Jurídico abriu no ano, por tipo e por resultado, sem identificar ninguém
(ADR 0461 · US-JURIDICO-008 · LGPD art. 11).

## Goals — Features (faz)

- Tabela tipo de caso × Abertos (novo + em andamento) · Deferidos · Negados · Encerrados sem resultado · Total, por ano de abertura
- Contagem de 1 a 4 aparece como "< 5"; se só uma célula da linha foi suprimida e o total da linha aparece, a segunda menor célula não-zero vira "oculto" (supressão complementar)
- Segmentado de ano; exportar CSV do mesmo array, com registro em `jr_acessos` (`relatorio_exportado`)
- Só casos que nasceram da autorização do associado (`origem = associacao`); casos do modo escritório não entram
- O resultado vem do caso encerrado pelo advogado (`jr_casos.resultado`: deferido · negado · sem_resultado)

## Non-Goals — Features (NÃO faz)

- ❌ Nome, CPF, id, data exata, advogado, CID ou qualquer texto que o advogado escreve no caso
- ❌ Total por coluna ou total geral (deixaria deduzir a célula suprimida pela outra direção)
- ❌ Abrir caso a partir do relatório

## UX Targets

- Cabe em 1280px sem scroll horizontal
- A contagem é deferida (Inertia::defer): a tela abre com o esqueleto

## Divergências declaradas do protótipo

- O protótipo mostra "casos no ano" no cabeçalho: é um total geral, e com ele a linha suprimida volta pela subtração. Não entra.
- O protótipo mostra "< 5" também na célula da supressão complementar; aqui ela aparece "oculto", porque pode valer 5 ou mais e "< 5" seria falso.

## Refs

- Casos: [Relatorio.casos.md](Relatorio.casos.md) · Caixa: [Index.charter.md](Index.charter.md)
- ADR 0461 · SPEC US-JURIDICO-008
