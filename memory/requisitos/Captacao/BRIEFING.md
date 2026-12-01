---
id: requisitos-captacao-briefing
module: Captacao
status: em-construcao
status_nota: "ADR 0452 proposta em 2026-11-14; onda 1 = esqueleto + camada de dados (US-CAPT-001); onda 2 = telas de fontes e projetos (US-CAPT-002); onda 3 = aportes (US-CAPT-003) e emendas parlamentares até o pagamento (US-CAPT-006), 2026-12-01."
updated_at: "2026-12-01"
---

# BRIEFING — Captação

## O que é

Gestão de projetos de captação de recursos de ONGs e associações: fontes (edital, lei de incentivo,
fundo, doação, parceria, voluntariado), projetos com proponente, aportes recebidos e comprovantes de
despesa para a prestação de contas. A primeira empresa a usar é a Uniafibro-SC.

## Estado

- **Decisão:** [ADR 0452](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md), D1–D8.
- **Código:** `Modules/Captacao` com instalação 1-clique, pacote `captacao_module` (desligado por
  padrão) e as quatro tabelas `captacao_*` (US-CAPT-001).
- **Telas (US-CAPT-002):** `/captacao/projetos` e `/captacao/fontes`, no dropdown "Captação". Emenda
  parlamentar é tipo de fonte e de projeto (já estava na lista da onda 1, sem migration).
- **Aportes (US-CAPT-003):** `/captacao/aportes` — dinheiro, bens, serviços e horas de voluntário por
  projeto, com o total captado contra o aprovado. Aporte sai da lista com motivo, não se apaga.
- **Emendas (US-CAPT-006):** `/captacao/emendas` — deputado, indicação, beneficiária (município ou
  entidade), valor indicado e pago, situação até a prestação de contas, cadastro e pendências com prazo
  no SIGEF/SC Transferências (tabelas `captacao_emendas` e `captacao_emenda_pendencias`).
- **Próximas ondas:** comprovantes e prestação de contas (004) → Financeiro opcional (005). Histórico
  das emendas, gabinete como contato e emenda paga virando aporte ficaram planejados na US-CAPT-007.
  Ordem e escopo no [SPEC](SPEC.md).

## O que depende de [W]

- Papel de **Capivari de Baixo (SC)** na captação: [W] informou em 2026-11-14 que é um **grupo vinculado** à rede. A primeira leitura ("edital municipal") foi corrigida por ele no mesmo dia. Falta saber se o grupo tem CNPJ: sem CNPJ ele não pode ser proponente em Rouanet, FIA ou FUMPROAD, e entra como beneficiário de um projeto inscrito por uma associação com CNPJ. Nada no módulo muda: proponente e objetivo são texto no projeto (ADR 0452 D3).
- Ligar o pacote `captacao_module` para a empresa da Uniafibro-SC no superadmin.

## Regras que não mudam

- Tudo com `business_id` e escopo global (ADR 0093).
- Proponente é nome e CNPJ no projeto, sem FK para o módulo Associações.
- Aporte, comprovante e pendência de emenda não se apagam. Voluntário não tem cadastro.
- Dado pessoal e valor de doação nunca em log, commit ou PR.
