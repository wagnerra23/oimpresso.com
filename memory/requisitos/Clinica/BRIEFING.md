---
id: requisitos-clinica-briefing
module: Clinica
status: em-construcao
status_nota: "PR C4 (ADR 0474): clínica do profissional indicada pelo paciente — cadastro no Grátis, convite do paciente, compartilhamento por profissional, níveis, planos em breve e painel de indicações. O C3 (#11838) e o C2 (#11836) já estão no main."
updated_at: "2026-12-03"
---

# BRIEFING — Clínica do profissional

## O que é

O profissional que atende o paciente fora da associação usa a VivaFibro na própria clínica, grátis. O
paciente convida pelo portal; o profissional cria a conta, tem o conselho conferido e a clínica nasce já
com o paciente. O paciente escolhe o que cada profissional vê e pode tirar na hora.

## Estado

- **Decisão:** [ADR 0474](../../decisions/0474-clinica-do-profissional-indicada-pelo-paciente.md), D1–D9.
- **Especificação:** [SPEC](SPEC.md), US-CLIN-001 a 006.
- **Código:** `Modules/Clinica` com pacote `clinica_module` (o plano Grátis é um pacote de preço zero com
  ele) e as permissões `clinica.*` dos 5 níveis, sem concessão padrão.
- **Testes:** lista fechada C4-01..C4-13 em `Modules/Clinica/Tests/Feature/` e `e2e/c4-clinica-indicada.spec.ts`.

## Pendências [a conferir]

- Com o C3 no main, o teste `C4-02 · UC-CLINCAD-03` (conselho conferido pelo C3) roda; o E2E C4-08 roda no e2e-gate (fixture `c3=true`).
- Preço do plano de gestão: sai do piloto (nunca inventado).
- Profissional que já tem conta (C3) aceitando convite: o cadastro recusa o e-mail e o usuário repetidos e manda usar "Esqueci a senha"; falta o caminho de aceitar o convite com a conta que ele já tem.