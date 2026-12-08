---
title: "RUNBOOK — LinhaCuidado · plano de cuidado compartilhado"
module: LinhaCuidado
tela: LinhaCuidado/Plano
owner: W
status: rascunho
last_validated: "2026-12-08"
preconditions:
  - "pacote linhacuidado_module ligado na empresa"
  - "usuário com linhacuidado.access e na equipe do plano (ou linhacuidado.carteira)"
  - "um plano em lc_planos (criado pela lista /linha-cuidado)"
steps:
  - "abrir o plano (GET linha-cuidado.plano)"
  - "montar a equipe e as metas (POST linha-cuidado.equipe.store · POST linha-cuidado.metas.store)"
  - "registrar instrumento comum no marco (POST linha-cuidado.respostas.store)"
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# RUNBOOK — plano de cuidado compartilhado

Tela nova (sem Blade legado): nasce Inertia em `resources/js/Pages/LinhaCuidado/Plano.tsx`, no AppShellV2,
padrão PT-03 Detalhe. Charter e casos ao lado do `.tsx`. Este RUNBOOK foi criado junto da US-LC-003; as
seções da tela entraram nas US-LC-002 e 004 sem ele.

## Rotas

| Rota | Método | Nome | O que faz |
|---|---|---|---|
| `/linha-cuidado/planos/{id}` | GET | `linha-cuidado.plano` | o plano; fora da equipe e outra empresa → 404 |
| `/linha-cuidado/planos/{id}/equipe` | POST | `linha-cuidado.equipe.store` | inclui membro (conselho sai do papel) |
| `/linha-cuidado/planos/{id}/metas` | POST | `linha-cuidado.metas.store` | meta com responsável e prazo |
| `/linha-cuidado/planos/{id}/respostas` | POST | `linha-cuidado.respostas.store` | instrumento comum num marco; grava o escore calculado |
| `/linha-cuidado/planos/{id}/consentimento` | POST | `linha-cuidado.consentimento.store` | consentimento presencial do paciente |
| `/linha-cuidado/planos/{id}/consentimento/revogacao` | POST | `linha-cuidado.consentimento.revogar` | revoga; a linha fica |
| `/linha-cuidado/planos/{id}/evolucoes` | POST | `linha-cuidado.evolucoes.store` | publica resumo para a equipe |
| `/linha-cuidado/planos/{id}/mural` | POST | `linha-cuidado.mural.store` | mensagem no mural do caso |
| `/linha-cuidado/planos/{id}/trilha` | POST | `linha-cuidado.trilha.store` | lição da trilha vista com o paciente |

## Seções da tela

- Equipe e coordenador (US-LC-002) · metas (US-LC-004) · histórico de acesso.
- Instrumentos comuns (US-LC-003): tabela instrumento × marco (basal, 4, 8, 12 semanas), lembrete do marco
  vencido sem resposta, gaveta para registrar. Só aparece instrumento com licença liberada no config.
- Gráfico único da evolução por marco (US-LC-005).
- Linha do tempo da equipe (US-LC-006): consentimento, publicar resumo e as evoluções publicadas.

## Como validar

1. Abrir um plano com profissional na equipe e registrar a EVA no basal: o número aparece na coluna Basal.
2. Registrar de novo o mesmo marco: erro "Este marco já tem resposta deste instrumento".
3. Com `LC_FIQR_LICENCA=false` o FIQR não aparece; com `true`, 21 itens e o total de 0 a 100.
