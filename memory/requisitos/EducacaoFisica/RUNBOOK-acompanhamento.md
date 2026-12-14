---
id: requisitos-educacaofisica-runbook-acompanhamento
title: "RUNBOOK — Acompanhamento do educador físico (`/educacao-fisica/planos/{id}`)"
module: EducacaoFisica
tela: EducacaoFisica/Acompanhamento
owner: W
status: rascunho
last_validated: "2026-12-08"
preconditions:
  - "Pacote `educacaofisica_module` ativo na empresa e permissão `educacaofisica.access` no papel"
  - "Profissional ativo na equipe do plano do LinhaCuidado; gravar exige CREF (ou CREFITO no pilates) conferido (ADR 0472)"
preconditions_short: pacote + educacaofisica.access + profissional da equipe do plano
steps:
  - "GET /educacao-fisica/planos/{id} → AcompanhamentoController@show: passagem da fisio, plano assinado, dose e o que as US seguintes acrescentarem"
  - "POST /educacao-fisica/planos/{id}/passagens, /prescricoes e /ajustes → US-EF-001/002/003 (só-inclusão)"
  - "Rotas novas de cada US entram no bloco da US em Modules/EducacaoFisica/Routes/web.php"
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# RUNBOOK — Acompanhamento do educador físico (`/educacao-fisica/planos/{id}`)

> **F1 do MWART** para a tela que já existe (nasceu em 2026-12-01 com as US-EF-001/002/003, sem
> Blade legado). Passa a existir no lote das US-EF-004/005 para as próximas edições da Page.
> Contrato de comportamento: [`Acompanhamento.casos.md`](../../../resources/js/Pages/EducacaoFisica/Acompanhamento.casos.md).
> Lei da tela: [`Acompanhamento.charter.md`](../../../resources/js/Pages/EducacaoFisica/Acompanhamento.charter.md).

## 1. Regras que a Page não pode quebrar

- O alcance vem do servidor: só quem é da equipe do plano abre (fora → 404).
- Gravar depende de `perfil.pode_prescrever`; a Page só esconde o formulário, quem barra é o servidor (403).
- Dose, plano, bateria e check-in são calculados ou conferidos no servidor; a tela não decide nada clínico.
- Dados da fisio e do app do paciente chegam pelo Model do Fisio, nunca por leitura direta da tela.

## 2. Testes

`Modules/EducacaoFisica/Tests/Feature/*ContratoTest.php`, lane `verticais-pest` (MySQL), tenant 98 contra 99.

## 3. Smoke

Abrir `/educacao-fisica/planos/{id}` com um educador físico da equipe num tenant de teste e gravar o que a US entregou.
