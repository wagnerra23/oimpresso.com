---
date: "2026-12-01"
topic: "Refutação GT-G5 r2 do lote do PR #11692 (linha de cuidado da fibromialgia) — ~190 itens, 1 erro, 0,5%, 0 PII; aprovado"
authors: ["C"]
prs: [11692]
outcomes:
  - "~190 itens verificados (amostra 100%): 89 US, contains/not_contains/depends_on dos 7 SCOPE, BRIEFING, D1–D9 da ADR, contagens MVP/Premium e us_count"
  - "1 erro de gravidade baixa: frase de fronteira copiada no SCOPE do LinhaCuidado dizia que o sigilo fica nele; corrigida no PR"
  - "0 hits de PII (CPF, CNPJ, telefone, e-mail, valor em reais, nomes próprios)"
---

# Refutação GT-G5 · lote PR #11692 · rodada r2

## TL;DR

Veredito **aprovado**: ~190 itens verificados (amostra 100%), 1 erro de gravidade baixa (~0,5%, corrigido no PR) e 0 hits de PII.

## Cabeçalho

| campo | valor |
|---|---|
| gerador | claude-opus-5-5, sessão session_01LzSPYoEhYZcVYWprsY5EBt |
| refutador | claude-opus-5-5, instância NOVA (diferente da r1), sem contexto do gerador e instruída a não ler a r1 |
| fonte | doc Claude Docs 6f675663-21dc-466b-a600-e54989dfe449, todas as abas, "Visão geral" lida inteira |
| amostra | 100% (~190 itens) |

## Erro confirmado

1. `LinhaCuidado/SCOPE.md`, seção "Fronteira": "Sigilo do conselho fica dentro deste módulo" — texto padrão dos SCOPE de profissão; o LinhaCuidado não tem prontuário de profissão (fonte; ADR 0461 D2/D4). **Corrigido:** a linha passa a dizer que o sigilo fica no módulo de cada profissão e o LinhaCuidado recebe só o resumo liberado.

## Pontos conferidos e coerentes com a fonte

- US-LC-008 no Premium (corrigida desde a r1); US-LC-009 (trilha) no MVP.
- Contradições da própria fonte (bloco psicológico do laudo; dossiê FCEE no critério do ServicoSocial; fase do assistente social) — o lote segue uma das versões e a ADR registra.

## Observações não contadas como erro

- FSQ na lista de licenças pendentes ([a conferir]); "registro sem exclusão, com adendo" na US-MED-001; "nenhum cálculo de dose" na US-MED-002 (inferência coerente com a RDC 657).
- "Cerca de 60 exercícios" e "teleatendimento pela Res. 619" do Fisio não viraram US (omissão, não contradição).

## Veredito

**aprovado** — 1 erro em ~190 itens (~0,5% < 2%), PII 0.
