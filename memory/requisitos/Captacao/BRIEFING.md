---
id: requisitos-captacao-briefing
module: Captacao
status: em-construcao
status_nota: "ADR 0452 proposta em 2026-11-14; onda 1 = esqueleto + camada de dados (US-CAPT-001); onda 2 = telas de fontes e projetos (US-CAPT-002); onda 3 = aportes (US-CAPT-003) e emendas parlamentares até o pagamento (US-CAPT-006), 2026-12-01; onda 4 = prestação de contas do MROSC (US-CAPT-004) e onda 5 = aporte virando título no Financeiro, atrás de flag (US-CAPT-005), lote C3 em 2026-12-01."
updated_at: "2026-12-24"
---

# BRIEFING — Captação

## O que é

Gestão de projetos de captação de recursos de ONGs e associações: fontes (edital, lei de incentivo,
fundo, doação, parceria, voluntariado), projetos com proponente, aportes recebidos e comprovantes de
despesa para a prestação de contas. A primeira empresa a usar é a Uniafibro-SC.

## Estado

- **US-CAPT-020 (2026-12-24):** a execução do projeto (`/captacao/gestao`) cobre remanejamento com aprovação, rateio, frequência, conta própria, resultado, impacto e rascunho por IA, desligados por empresa. Aporte retirado cancela o título, nota repetida é recusada e prestação entregue não recebe despesa.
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
- **Prestação de contas (US-CAPT-004):** `/captacao/prestacao` — plano de trabalho com meta e valor
  previsto, despesa só com nota, comprovante (arquivo no `Modules/Arquivos`) e item do plano (regras do
  MROSC, Lei 13.019/2014), resultado de cada meta, prazo do projeto ou 90 dias do fim da execução com
  alerta (D6), e relatórios de execução do objeto e financeira em PDF. Tabela nova `captacao_plano_itens`.
- **Financeiro (US-CAPT-005):** aporte em dinheiro vira título a receber pela porta pública
  `CriaTituloAReceber`, por evento e atrás de `captacao.titulo_no_financeiro` (ligado por [W] em 2026-12-02).
- **Próximas:** histórico das emendas, gabinete como contato e emenda paga virando aporte (US-CAPT-007).
  Presença ligada à meta e painel do gabinete são da US-ASSOC-011 (Associações). Ordem e escopo no
  [SPEC](SPEC.md).

## O que depende de [W]

- Papel de **Capivari de Baixo (SC)** na captação: [W] informou em 2026-11-14 que é um **grupo vinculado** à rede. A primeira leitura ("edital municipal") foi corrigida por ele no mesmo dia. Falta saber se o grupo tem CNPJ: sem CNPJ ele não pode ser proponente em Rouanet, FIA ou FUMPROAD, e entra como beneficiário de um projeto inscrito por uma associação com CNPJ. Nada no módulo muda: proponente e objetivo são texto no projeto (ADR 0452 D3).
- Ligar o pacote `captacao_module` para a empresa da Uniafibro-SC no superadmin.

## Regras que não mudam

- Tudo com `business_id` e escopo global (ADR 0093).
- Proponente é nome e CNPJ no projeto, sem FK para o módulo Associações.
- Aporte, comprovante, item do plano de trabalho e pendência de emenda não se apagam. Voluntário não tem cadastro.
- Dado pessoal e valor de doação nunca em log, commit ou PR.

## Atualização 2026-12-03 · PR E1 (ADR 0478)

Entrou a parte "Encantar e vender": cadastro em 30 s pelo QR da associação, escalas no app antes da consulta, rascunho da Jana sempre marcado até revisão e assinatura, laudo conjunto com estado por seção e aviso "seu laudo ficou pronto", agenda em 3 toques com remarcar de um toque, rubrica de tecnologia do edital pela tabela aprovada e prontuário FHIR/PDF que vai e volta. Depende de C1–C4/U1 só por contratos (`EtapaDoLaudo`, `AvisaClienteWhatsapp`, `TabelaDePrecosAprovada`).

## Atualização 2026-12-03 · anexar à exigência (US-CAPT-011)

"Anexar" numa exigência do edital abre o painel do canvas CaptAnexar: troca de exigência sem fechar, gerar a declaração do art. 39 pelo modelo ou enviar o arquivo pronto, e marcar como atendida. Só front: as rotas já existiam.
