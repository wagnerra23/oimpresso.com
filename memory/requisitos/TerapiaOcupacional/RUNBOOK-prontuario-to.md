---
id: requisitos-terapiaocupacional-runbook-prontuario-to
title: "RUNBOOK — Prontuário de terapia ocupacional (`/terapia-ocupacional/planos/{id}`)"
module: TerapiaOcupacional
tela: TerapiaOcupacional/ProntuarioTo
owner: W
status: rascunho
last_validated: "2026-12-08"
preconditions:
  - "Pacote `terapiaocupacional_module` ativo na empresa e permissão `terapiaocupacional.access` no papel"
  - "Usuário ativo na equipe do plano do LinhaCuidado com papel `terapeuta_ocupacional`; escrever e aplicar instrumento exigem CREFITO completo e conferido"
preconditions_short: pacote + terapiaocupacional.access + TO da equipe do plano
steps:
  - "GET /terapia-ocupacional/planos/{id} → ProntuarioController@show: registros, instrumentos aplicados e etapas"
  - "POST /terapia-ocupacional/planos/{id}/registros e /instrumentos → prontuário só-inclusão"
  - "Rotas novas de cada US entram no bloco da US em Modules/TerapiaOcupacional/Routes/web.php"
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0093-multi-tenant-isolation-tier-0
  - 0104-processo-mwart-canonico-unico-caminho
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
---

# RUNBOOK — Prontuário de terapia ocupacional (`/terapia-ocupacional/planos/{id}`)

> **F1 do MWART** para a tela que já existe (nasceu sem Blade legado). Passa a existir em 2026-12-08,
> para as próximas edições da Page (dossiê no padrão único, US-ASSOC-023).
> Contrato de comportamento: [`ProntuarioTo.casos.md`](../../../resources/js/Pages/TerapiaOcupacional/ProntuarioTo.casos.md).
> Lei da tela: [`ProntuarioTo.charter.md`](../../../resources/js/Pages/TerapiaOcupacional/ProntuarioTo.charter.md).

## 1. Regras que a Page não pode quebrar

- O alcance vem do servidor (`TerapiaOcupacionalAcesso::planoOuFalha`): só a terapeuta ocupacional da equipe do plano abre;
  fora → 404. Nem a fisioterapeuta da equipe lê, mesmo com CREFITO.
- Escrever e aplicar instrumento dependem de `perfil.pode_escrever`; a Page só esconde o formulário, quem barra é o servidor (403).
- Prontuário e instrumentos são só-inclusão: corrigir é gravar outro.
- O selo "quem vê" do cabeçalho diz o acesso real ("Prontuário de TO · terapeutas da equipe"), não o desejado.

## 2. Testes

`Modules/TerapiaOcupacional/Tests/Feature/*ContratoTest.php`, lane `verticais-pest` (MySQL), tenant 98 contra 99.
