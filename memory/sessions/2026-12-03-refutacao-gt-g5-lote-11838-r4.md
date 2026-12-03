---
date: "2026-12-03"
topic: "Refutação GT-G5 do lote do PR #11838 (C3 Profissionais · ADR 0472) — 4 rodadas; r4 com 118 itens, 1 erro, 0,8%, 0 PII; aprovado"
authors: ["C"]
prs: [11838]
outcomes:
  - "r1 reprovou: 14 erros de prosa em 158 itens (8,9%) e prescrição do EducacaoFisica fora da conferência (alta) — tudo corrigido"
  - "r2 reprovou: 2 erros em ~160 (1,25%) e a1a3 aceitando autoassinado sem registrar cadeia (alta) — corrigido"
  - "r3 reprovou: 1 erro em 152 (0,7%) e chave do seletor que sobrava na sessão derrubando 2 testes C3 (alta) — corrigido"
  - "r4 aprovou: 1 erro em 118 (0,8%, corrigido), 0 PII, nenhum achado alto"
---

# Refutação GT-G5 · lote PR #11838 · rodadas r1–r4

## TL;DR

Veredito final **aprovado** na r4: 118 itens de prosa verificados (amostra 100% das linhas novas sob memory/requisitos/), 1 erro (0,8%, corrigido no PR), 0 PII e nenhum achado de código de severidade alta. As rodadas r1–r3 reprovaram e cada achado virou commit no PR.

## Cabeçalho

| campo | valor |
|---|---|
| gerador | claude-opus-5-5, sessão session_01LzSPYjxxBHv8a82MuJX1sB (rotina agendada), autor do lote |
| refutador | claude-opus-5-5, um subagente NOVO por rodada, contexto próprio, instruído a não ler a rodada anterior |
| fonte | código da branch claude/vivafibro-c3-profissionais (worktree C:\tmp\c3) e o diff contra origin/main |
| amostra | 100% das afirmações factuais nas linhas novas de SPEC/SCOPE/BRIEFING e dos 8 arquivos de manuais |

## Trajetória

| rodada | itens | erros | taxa | achado alto | o que mudou depois |
|---|---|---|---|---|---|
| r1 | 158 | 14 | 8,9% | prescrever/ajustar do EF sem conferência | EF pela porta; manuais dizem só o que existe; assinatura confere pacote do módulo dono e só laudo concluído; convite só por usuário ativo; autoconferência pela pessoa |
| r2 | ~160 | 2 | 1,25% | a1a3 aceitava autoassinado e não gravava `cadeia_verificada` | cadeia obrigatória pela linha de cuidado; coluna `cadeia_verificada`; conclusão do laudo pela conferência; selo recalcula o hash |
| r3 | 152 | 1 | 0,7% | chave `profissional.origem_user_id` velha trocava de usuário e derrubaria C3-06/C3-07 | middleware só esquece a chave que não é do vínculo; origem desligada corta; número carimbado = número conferido; cadeia não se desliga em produção |
| r4 | 118 | 1 | 0,8% | — | manual de EF sem "evolução publicada"; assinatura confere o número do documento; limitação de Psicologia/SS/Fisio declarada no SPEC |

## Erro confirmado na r4

1. `manuais/educacao-fisica.md`, linha "Piora da dor": citava "evolução publicada", que o EducacaoFisica não tem. **Corrigido:** o ajuste fica no plano individual.

## PII

0 hits: dados fictícios (`@exemplo.invalid`, CPF de teste só com zeros num CN de certificado gerado no teste).