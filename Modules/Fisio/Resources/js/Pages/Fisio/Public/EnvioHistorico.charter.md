---
id: modules-fisio-pages-fisio-public-envio-historico-charter
page: /fisio/p/{token}/envio
component: Modules/Fisio/Resources/js/Pages/Fisio/Public/EnvioHistorico.tsx
related_prototype: "n/a (herda o layout do portal do paciente do Fisio; tela sem protótipo próprio)"
related_us: [US-NP-005, US-NP-006, US-NP-009]
owner: wagner
status: draft
last_validated: "2026-12-24"
parent_module: Fisio
related_adrs: [93, 358, 437, 459]
related_runbook: memory/requisitos/Fisio/RUNBOOK-envio-historico.md
alcance:
  rota: /fisio/p/{token}/envio
  rota_nome: fisio.portal.envio.show
  permission: n/a (pública — link + PIN do portal e teleatendimento vigente)
  pacote: nucleopaciente_module
tier: B
charter_version: 2
---

# Page Charter — /fisio/p/{token}/envio (DRAFT · enviar meu histórico)

> Nasce na US-NP-005 (ADR 0459 D2, D5, D10 PR 5). Casos: [`EnvioHistorico.casos.md`](EnvioHistorico.casos.md).
> Entrada: link "Enviar para outra clínica ou ver quem recebeu" no cartão "Seu histórico" do portal. A US-NP-009 (D6, D10 PR 9) acrescenta "Quem recebeu meus dados" e revogar.

## Mission

O paciente leva o código que a clínica de destino lhe deu e autoriza, no portal da clínica atual, o envio de uma cópia do histórico, escolhendo finalidade, tipos de dado, período e validade.

## Goals — Features (faz)

- Pedir o código do convite e gravar a autorização com o destino do código — UC-FEH-01.
- Código inválido, vencido, revogado ou da própria clínica: a mesma mensagem, nada gravado — UC-FEH-02.
- Cada paciente e empresa só a sua ponta — UC-FEH-03.
- Mesmos portões do "Baixar meu histórico" — UC-FEH-04.
- A autorização é prova: não se apaga; revogar preenche `revoked_at` — UC-FEH-05.
- Mostrar quem recebeu os dados do próprio paciente (destino, tipos, período, data, situação no destino) — UC-FEH-06.
- Revogar uma autorização: cancela só os pacotes ainda não aceitos; o aceito fica com o destino — UC-FEH-07.
- Só o paciente do link revoga, com os mesmos portões — UC-FEH-08, UC-FEH-09.
- Antes de autorizar, o texto diz o limite da revogação e a guarda do destino, sem prazo fixo (ADR 0459 D6) — UC-FEH-10.
- Três passos (para onde vai, o que enviar, conferir e autorizar), com resumo antes do aceite — UC-FEH-11.

## Non-Goals — Features (NÃO faz)

- _A preencher por [W]._

## Anti-hooks

- ⛔ A tela não envia nada: o envio é o job da US-NP-007, e a tela diz isso antes e depois de confirmar (ADR 0459 D3).
- ⛔ O destino vem só do código; id de empresa vindo do formulário é ignorado (D3, UC-FEH-01).
- ⛔ A tela não gasta o código: o uso único acontece no envio (UC-FEH-01).
- ⛔ Revogar não desfaz o que o destino já aceitou, e a tela diz isso antes do botão (ADR 0459 D6, UC-FEH-07).

## Refs

- ADR 0459 · `Modules/Fisio/Http/Controllers/PortalEnvioController.php` · `Modules/NucleoPaciente/Support/ConsentimentosEnvio.php`
