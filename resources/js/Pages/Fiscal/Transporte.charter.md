---
page: /fiscal/transporte
component: resources/js/Pages/Fiscal/Transporte.tsx
owner: wagner
status: draft
parent_module: Fiscal
related_prototype: prototipo-ui/cowork/Wagner/fiscal-transporte.jsx
related_visual_comparison: memory/requisitos/Fiscal/fiscal-transporte-visual-comparison.md
related_us: [US-FISCAL-029]
alcance:
  rota: /fiscal/transporte
  rota_nome: fiscal.transporte        # name() da rota — é o que o guard procura
  permission: fiscal.access      # declarada em DataController::user_permissions
  menu_hook: Modules/Fiscal/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: fiscal_module              # superadmin_package
tier: B
charter_version: 1
---

# Page Charter — Fiscal/Transporte (DRAFT · PT-01 · atrás de flag)

> Forma do protótipo [`fiscal-transporte.jsx`](../../../../prototipo-ui/cowork/Wagner/fiscal-transporte.jsx)
> (ADR 0444, ADR 0438). Contrato: [Transporte.casos.md](Transporte.casos.md). Regra das notas candidatas:
> `Modules/NfeBrasil/Services/Transporte/TransporteRascunhoService.php`.

## Mission

Montar e guardar o MDF-e da carga própria que sai para fora do município, a partir das NF-e da entrega,
e o CT-e de quem presta o transporte, sem transmitir nada nesta fatia.

## Goals — Features (faz)

- Lista de MDF-e e de CT-e da empresa da sessão, com a situação de cada um.
- Aviso das NF-e autorizadas com entrega fora do município sem MDF-e, e o atalho para montar o MDF-e com elas.
- Gaveta "Novo MDF-e": notas da carga, percurso, veículo, condutor e peso bruto. Grava rascunho.
- Gaveta "Novo CT-e": remetente, destinatário, tomador, CFOP, municípios e carga. Grava rascunho.
- Valor e peso vão ao servidor com ponto decimal (regra de valor: nunca float ambíguo para o parser pt-BR).
- PT-BR em todo label/placeholder/mensagem.

## Non-Goals — Features (NÃO faz)

- ❌ Transmitir à SEFAZ, numerar, imprimir DAMDFE/DACTE, encerrar, cancelar ou incluir condutor: fatia de emissão.
- ❌ Aceitar nota de outra empresa, fora da janela de 30 dias ou já em MDF-e aberto: o servidor recusa.
- ❌ Somar o peso das notas no navegador: o peso bruto é digitado (a NF-e não guarda o peso hoje).
- ❌ Emitir CT-e tomado: o frete que a empresa paga chega por XML na aba Manifesto DF-e.
- ❌ Reaproveitar o `CteController` legado (ADR 0444 §3).

## UX Targets

- Cabe em 1280px sem scroll horizontal.
- Lista vazia mostra estado vazio com instrução, nunca tabela sem linha.

## Refs

- Padrão de Tela: PT-01 Lista dentro do FxShell do Fiscal.
- RUNBOOK: `memory/requisitos/Fiscal/RUNBOOK-transporte.md`.
