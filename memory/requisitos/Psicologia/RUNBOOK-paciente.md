---
id: requisitos-psicologia-runbook-paciente
title: "RUNBOOK — Prontuário psicológico (`/psicologia/planos/{id}`)"
module: Psicologia
tela: Psicologia/Paciente
owner: W
status: rascunho
last_validated: "2026-12-08"
preconditions:
  - "Pacote `psicologia_module` ativo na empresa e permissão `psicologia.access` no papel"
  - "Perfil CRP do usuário em `psi_psicologos`"
  - "Usuário psicólogo ativo na equipe do plano do LinhaCuidado (escrever exige o CRP conferido — ADR 0472) ou autorizado pelo autor (só lê)"
preconditions_short: pacote + psicologia.access + perfil CRP + equipe do plano
steps:
  - "GET /psicologia/planos/{id} → PacienteController@show: registros visíveis (autor + autorizados), evoluções publicadas, escalas, log"
  - "POST /psicologia/planos/{id}/registros → registro privado cifrado (só-inclusão)"
  - "POST /psicologia/planos/{id}/evolucoes → evolução para a equipe, só com confirmação"
  - "POST /psicologia/planos/{id}/escalas → aplicação de escala; escore e alerta calculados no Model"
  - "GET /psicologia/planos/{id}/exportar → texto para o paciente, sem cache"
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# RUNBOOK — Prontuário psicológico (`/psicologia/planos/{id}`)

> **F1 do MWART** para a tela que já existe (nasceu em 2026-12-01 com as US-PSI-001/002/003, sem
> Blade legado). Este documento passa a existir na US-PSI-004 para as próximas edições da Page.
> Contrato de comportamento: [`Paciente.casos.md`](../../../resources/js/Pages/Psicologia/Paciente.casos.md).
> Lei da tela: [`Paciente.charter.md`](../../../resources/js/Pages/Psicologia/Paciente.charter.md).

## 1. O que a tela faz

Duas áreas que nunca se misturam: o **registro privado** (Res. CFP 001/2009, cifrado com a chave da
empresa, lido só pelo autor e por quem ele autorizar) e a **evolução para a equipe** (texto curto
publicado de propósito). Desde a US-PSI-004, a área **Escalas** grava PHQ-9, GAD-7 e PCS por pontos
de item e mostra um gráfico por escala.

## 2. Regras que a Page não pode quebrar

- A Page não recebe nem calcula conteúdo privado de outro autor: o servidor já filtra.
- Escore e alerta vêm do servidor. O alerta do item 9 do PHQ-9 só chega quando quem olha é o autor
  da aplicação — a Page só exibe o que receber.
- Nenhum texto de item de escala é embutido: só "Item N" e os pontos.
- O HADS não aparece enquanto a licença não for confirmada (`psicologia.escalas.hads.ativa = false` no config do módulo).

## 3. Testes

`Modules/Psicologia/Tests/Feature/*ContratoTest.php`, lane `verticais-pest` (MySQL), tenant 98 contra 99.

## 4. Smoke

Abrir `/psicologia/planos/{id}` com um psicólogo da equipe num tenant de teste; aplicar uma escala;
conferir o gráfico e, com item 9 > 0, o aviso só para o autor.
