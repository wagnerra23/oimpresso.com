---
date: "2026-12-01"
topic: "Refutação GT-G5 r1 do lote do PR #11692 (linha de cuidado da fibromialgia: ADR 0461, 7 módulos novos e US-FISIO-080 a 084) — ~160 itens, 1 erro, 0,6%; reprovado por 7 hits de PII"
authors: ["C"]
prs: [11692]
outcomes:
  - "~160 itens verificados (amostra ~100%) contra o doc-fonte; 1 erro: US-LC-008 (painel da carteira) no MVP, que a fonte põe no Premium"
  - "PII: 7 hits — owner com o primeiro nome do dono no frontmatter dos 7 SCOPE.md; CPF/CNPJ/telefone/e-mail/valor em reais: 0"
  - "Veredito reprovado (PII > 0); as 2 correções entraram no PR antes da r2"
---

# Refutação GT-G5 · lote PR #11692 · rodada r1

## TL;DR

Veredito **reprovado** por PII (7 hits: owner com o primeiro nome do dono nos 7 SCOPE.md). Conteúdo: 1 erro em ~160 itens (~0,6%), US-LC-008 no MVP quando a fonte a põe no Premium. As duas correções entraram no PR antes da r2.

## Cabeçalho

| campo | valor |
|---|---|
| gerador | claude-opus-5-5, sessão session_01LzSPYoEhYZcVYWprsY5EBt |
| refutador | claude-opus-5-5, subagente novo lançado pelo gerador, sem o contexto da geração (só lote + fonte) |
| fonte | doc "Fibromialgia — plano por profissional e comparativo com os melhores sistemas" (Claude Docs 6f675663-21dc-466b-a600-e54989dfe449), todas as abas |
| amostra | ~100% (76 US, contains/not_contains/depends_on dos 7 SCOPE, normas/critério/lote dos 7 BRIEFING, D1–D9 da ADR) |

## Erro confirmado

1. `LinhaCuidado/SPEC.md`, US-LC-008 "Painel da carteira com alerta de abandono" estava no MVP; a única fase que a fonte dá a esse painel é Premium. **Corrigido:** movida para o Premium (`backlog`, p2).

## PII

- 7 hits: `owner: wagner` nos 7 SCOPE.md. **Corrigido:** `owner: W`.
- CPF, CNPJ, telefone, e-mail, valor em reais: 0.

## Observações não contadas como erro

- US-LC-013 cita a onda 5 da ADR 0457 (fato do repositório, não da fonte).
- Licença do FSQ citada como pendente; a lista da fonte não inclui o FSQ (marcado [a conferir]).
- Contradições da própria fonte (fase do ServicoSocial; dossiê FCEE no critério; bloco psicológico do laudo) seguem uma das versões da fonte e estão registradas na ADR.

## Veredito

**reprovado** (PII > 0). Taxa de erro de conteúdo ~0,6%.
