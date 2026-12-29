---
id: requisitos-clinica-briefing
module: Clinica
status: em-construcao
status_nota: "PR C4 (ADR 0474): clínica do profissional indicada pelo paciente — cadastro no Grátis, convite do paciente, compartilhamento por profissional, níveis, planos em breve e painel de indicações. O C3 (#11838) e o C2 (#11836) já estão no main."
updated_at: "2026-12-28"
status_u2: "PR U2: espaço da clínica, pacientes, agenda, rascunho e busca de pessoas (ADR 0479 proposta)."
---

# BRIEFING — Clínica do profissional

## O que é

O profissional que atende o paciente fora da associação usa a VivaFibro na própria clínica, grátis. O
paciente convida pelo portal; o profissional cria a conta, tem o conselho conferido e a clínica nasce já
com o paciente. O paciente escolhe o que cada profissional vê e pode tirar na hora.

## Estado

- **US-CLIN-011 a 013 (2026-12-28):** lote recolhido (bloqueia e lista os pacientes), livro de controlados (saldo, contagem, estorno, segunda pessoa opcional) e vacinas com temperatura da geladeira. Tudo desligado por padrão e só para controle interno: não envia ao SNGPC nem ao sistema oficial de vacinação. Normas e limites no [RUNBOOK](RUNBOOK-gestao-painel.md).
- **US-CLIN-010 (2026-12-24):** a gestão da clínica (`/clinica/gestao`) cobre horários, séries, salas, unidades, faltas, vaga na espera, recebimento, repasse, convênio, material, vídeo, pesquisa e pedidos do titular, desligados por empresa. Dois cliques juntos não ocupam o mesmo horário e abrir prontuário fica registrado.
- **Decisão:** [ADR 0474](../../decisions/0474-clinica-do-profissional-indicada-pelo-paciente.md), D1–D9.
- **Especificação:** [SPEC](SPEC.md), US-CLIN-001 a 007.
- **PR U2 ([ADR 0479](../../decisions/0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma.md), proposta):** a clínica é um espaço (menu pelo nível, até 6 itens, ERP fora também por URL); Pacientes com busca; agenda da recepção (marcar em 30 s, Desfazer); rascunho do atendimento salvo sozinho; erros em linguagem de gente. Testes U2-01..U2-08 em `Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php` e `e2e/u2/usabilidade-u2.spec.ts`.
- **Código:** `Modules/Clinica` com pacote `clinica_module` (o plano Grátis é um pacote de preço zero com
  ele) e as permissões `clinica.*` dos 5 níveis, sem concessão padrão.
- **Testes:** lista fechada C4-01..C4-13 em `Modules/Clinica/Tests/Feature/` e `e2e/c4-clinica-indicada.spec.ts`.

## Pendências [a conferir]

- Controlados e vacinas: o responsável técnico confere as dúvidas do [RUNBOOK](RUNBOOK-gestao-painel.md) antes de a primeira clínica ligar.
- Com o C3 no main, o teste `C4-02 · UC-CLICAD-03` (conselho conferido pelo C3) roda; o E2E C4-08 roda no e2e-gate (fixture `c3=true`).
- Preço do plano de gestão: sai do piloto (nunca inventado).
- Decisão [W] pendente (ADR 0479 item 6): a agenda da recepção ficou no Grátis; o "em breve" pago virou "Agenda online" (o paciente marcar sozinho). Se a agenda for paga, reverter.
- "Mensagens" do padrão de navegação ainda não existe na clínica: o menu tem 4 itens (Hoje · Pacientes · Agenda · Equipe); Mensagens e Financeiro entram quando existirem.
- Profissional que já tem conta (C3) aceitando convite: o cadastro recusa o e-mail e o usuário repetidos e manda usar "Esqueci a senha"; falta o caminho de aceitar o convite com a conta que ele já tem.