---
id: requisitos-nutricao-runbook-prontuario
title: "RUNBOOK — Prontuário nutricional (`/nutricao/planos/{id}`)"
module: Nutricao
tela: Nutricao/Prontuario
owner: W
status: rascunho
last_validated: "2026-12-08"
preconditions:
  - "Pacote `nutricao_module` ativo na empresa e permissão `nutricao.access` no papel"
  - "Usuário nutricionista ativo na equipe do plano do LinhaCuidado; escrever e prescrever exigem CRN completo e conferido (ADR 0472)"
preconditions_short: pacote + nutricao.access + nutricionista da equipe do plano
steps:
  - "GET /nutricao/planos/{id} → ProntuarioController@show: registros, antropometria e o que as US seguintes acrescentarem"
  - "POST /nutricao/planos/{id}/registros e /antropometria → prontuário da Res. CFN 594/2017 (só-inclusão)"
  - "Rotas novas de cada US entram no bloco da US em Modules/Nutricao/Routes/web.php"
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# RUNBOOK — Prontuário nutricional (`/nutricao/planos/{id}`)

> **F1 do MWART** para a tela que já existe (nasceu em 2026-12-01 com as US-NUT-001/002/005, sem
> Blade legado). Passa a existir no lote das US-NUT-003/004/006 para as próximas edições da Page.
> Contrato de comportamento: [`Prontuario.casos.md`](../../../resources/js/Pages/Nutricao/Prontuario.casos.md).
> Lei da tela: [`Prontuario.charter.md`](../../../resources/js/Pages/Nutricao/Prontuario.charter.md).

## 1. Regras que a Page não pode quebrar

- O alcance vem do servidor: só o nutricionista da equipe do plano abre (fora → 404).
- Escrever e prescrever dependem de `perfil.pode_escrever`; a Page só esconde o formulário, quem barra é o servidor (403).
- Prontuário, medidas e planos são só-inclusão: corrigir é gravar outro.
- Sem cálculo de nutrientes enquanto a TACO não for liberada (`taco_liberada`).

## 2. Testes

`Modules/Nutricao/Tests/Feature/*ContratoTest.php`, lane `verticais-pest` (MySQL), tenant 98 contra 99.

## 3. Smoke

Abrir `/nutricao/planos/{id}` com uma nutricionista da equipe num tenant de teste e gravar o que a US entregou.
