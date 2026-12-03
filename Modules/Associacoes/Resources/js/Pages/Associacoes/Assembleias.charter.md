---
id: modules-associacoes-pages-associacoes-assembleias-charter
page: /associacoes/assembleias
component: Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias.tsx
owner: wagner
related_us: [US-ASSOC-025, US-ASSOC-032]
status: draft
last_validated: "2026-12-03"
parent_module: Associacoes
related_prototype: "n/a (herda PT-01 Lista com painel de detalhe; o layout aprovado por [W] chega depois — backend e contrato primeiro)"
related_adrs: [93, 358, 451, 464, 470]
alcance:
  rota: /associacoes/assembleias
  rota_nome: associacoes.assembleias
  permission: associacoes.access
  menu_hook: Modules/Associacoes/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: associacoes_module
tier: B
charter_version: 1
---

# Page Charter — /associacoes/assembleias (DRAFT · assembleias da associação)

> Nasce na ADR 0470. Cada associação é uma empresa (D0): a tela lista as assembleias da empresa, sem escolher associação. Chega-se pelo menu e pela ficha. Casos: [`Assembleias.casos.md`](Assembleias.casos.md).

## Mission

Convocar a assembleia, saber quem veio, provar o quórum e sair com a ata pronta para assinar e registrar.

## Goals — Features (faz)

- Lista das assembleias da associação, com tipo, data, local, situação e presentes — UC-ASSOCG-00.
- Convocar: ordinária ou extraordinária, data, local, pauta e data do edital — UC-ASSOCG-01.
- "Edital e aviso": Avisar por WhatsApp (só monta a mensagem e o link wa.me; o envio automático não existe e a tela diz isso) e Mostrar no portal da associada — UC-ASSOCG-11, UC-ASSOCG-12.
- Vazio com Convocar a primeira e aviso de quórum não atingido — UC-ASSOCG-13.
- Presença marcada entre as associadas ATIVAS da associação; quórum presentes/ativas — UC-ASSOCG-02.
- Registrar como realizada e gerar a ata em PDF, que vai para os documentos da associação — UC-ASSOCG-03.
- Cancelar; regras de situação — UC-ASSOCG-04.
- Só a empresa da sessão; permissão de edição — UC-ASSOCG-05, UC-ASSOCG-06.
- Nome da associada: a empresa da associação vê todos; a empresa legada com várias fichas mantém a máscara D5 até a migração — UC-ASSOCG-07, UC-ASSOCG-08.
- Breadcrumb de volta para a associação.

## Non-Goals — Features (NÃO faz)

- ❌ Votação eletrônica e assinatura digital da ata.
- ❌ Escrever as deliberações pela tela: a ata sai com o espaço para completar antes de assinar.

## UX Targets

- Cabe em 1280px sem scroll horizontal. Só tokens do Design System.

## Refs

- ADR 0451 (D4, D5) · ADR 0464 · ADR 0470 · ata DomPDF no idioma de `Modules/Direitos`