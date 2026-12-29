---
module: Captacao
purpose: "Projetos de captação de recursos de ONGs e associações (primeira: Uniafibro-SC e associações-membro): fontes (edital, lei de incentivo, fundo, doação, parceria, voluntariado), projetos com proponente, aportes recebidos e comprovantes de despesa para prestação de contas. Decidido pela ADR 0452 em 2026-11-14."
migracao_ui: "n/a — módulo novo, nasce Inertia (sem Blade)"
contains:
  - "RubricaTecnologiaController — rubrica de tecnologia pela tabela de preços aprovada e proposta em PDF (E1-08 · ADR 0478)"
  - "DataController"
  - "InstallController"
  - "CaptacaoAcesso + CaptacaoLiberado — regra única de acesso: pacote captacao_module e permissão captacao.access — ADR 0452 D1"
  - "Fontes de recurso (captacao_fontes) e projetos com proponente em texto (captacao_projetos) — US-CAPT-001"
  - "Aportes de dinheiro, bens, serviços ou horas de voluntário (captacao_aportes) e comprovantes de despesa (captacao_comprovantes), que não se apagam — US-CAPT-001"
  - "FontesController — lista PT-01 e cadastro das fontes de recurso, inclusive emenda parlamentar; desativa, não apaga (onda 2) — US-CAPT-002"
  - "Ligações entre as telas (US-CAPT-008): projeto → fonte (captacao_projetos.fonte_id), contagens e links projeto ↔ aportes ↔ emendas ↔ prestação de contas"
  - "ProjetosController — lista PT-01 e cadastro dos projetos com proponente em texto, líder do núcleo da mesma empresa e mudança de situação do D5 (onda 2) — US-CAPT-002"
  - "AportesController — lista PT-01 dos aportes, lançamento com doador do núcleo da mesma empresa, retirada com motivo e total captado contra o aprovado (onda 3) — US-CAPT-003"
  - "EmendasController + Emenda/EmendaPendencia — emendas parlamentares até o pagamento: deputado, indicação, beneficiária em texto, valores, situação, cadastro e pendências no SIGEF/SC Transferências (captacao_emendas, captacao_emenda_pendencias) — US-CAPT-006"
  - "PrestacaoController + PrestacaoDeContas/DespesasDoProjeto/RelatorioPrestacaoPdf + PlanoItem — prestação de contas pelo MROSC: plano de trabalho (captacao_plano_itens), despesa com nota, comprovante e item do plano, prazo com alerta (D6) e relatórios de execução do objeto e financeira em PDF (onda 4) — US-CAPT-004"
  - "AporteLancado + AporteViraTitulo — aporte em dinheiro vira título a receber no Financeiro pela porta CriaTituloAReceber, atrás de flag (onda 5) — US-CAPT-005"
  - "GestaoDoProjetoController + GestaoDoProjeto + Etapa/Exigencia — gestão do projeto: página /captacao/projetos/{id}, cronograma (captacao_projeto_etapas), checklist das exigências do edital com documento no Arquivos (captacao_projeto_exigencias), progresso e próximo prazo; chamamento público MROSC com instrumento e número do termo — ADR 0470, US-CAPT-009"
  - "DeclaracaoArt39 — modelo da declaração do art. 39 da Lei 13.019 em PDF (DomPDF) que atende a exigência do edital — ADR 0470, US-CAPT-009"
  - "LeitorDeEditais + ExtrairEditaisAgent + LerEditaisCommand — robô diário (captacao:editais-ler) que lê páginas oficiais e põe os editais que a Jana extraiu como pendentes no catálogo comum, sem business_id (captacao_editais_paginas, captacao_editais_catalogo) — ADR 0504, US-CAPT-012"
  - "CatalogoDeEditaisController — tela da plataforma, só superadmin: fila para conferir, publicar ou recusar, edital digitado e páginas do robô — ADR 0504, US-CAPT-013"
  - "GestaoCaptacaoController + ExecucaoDoProjeto — execução do projeto em /captacao/gestao: remanejamento com aprovação, rateio, frequência, conta própria, resultado e impacto — US-CAPT-020"
not_contains:
  - "Título a receber e despesa no caixa → Modules/Financeiro: o Captação só PEDE o título do aporte pela porta pública CriaTituloAReceber (US-CAPT-005); despesa a pagar fica fora até o Financeiro ter porta para isso"
  - "Presença ligada à meta e painel do gabinete → Modules/Associacoes (US-ASSOC-011); a prestação de contas do recurso é daqui"
  - "Cadastro da rede de associações e das associadas → Modules/Associacoes (sem FK: o proponente é texto)"
  - "Arquivo do comprovante → Modules/Arquivos (chamado, não duplicado)"
  - "Recibo de doação dedutível, emissão fiscal e cadastro de voluntário → fora (ADR 0452 §Fora desta decisão)"
  - "Envio ao SIGEF/SC Transferências → sistema do Estado (o módulo só acompanha o cadastro e as pendências)"
depends_on:
  - Arquivos
  # Opcional (US-CAPT-005): sem o Financeiro, ou com a flag desligada, nada muda.
  - Financeiro
db_tables_owned:
  - captacao_fontes
  - captacao_projetos
  - captacao_aportes
  - captacao_comprovantes
  - captacao_emendas
  - captacao_emenda_pendencias
  - captacao_plano_itens
  # Globais, sem business_id (exceção da ADR 0093 no contrato global; ADR 0504).
  - captacao_editais_paginas
  - captacao_editais_catalogo
db_tables_consumed:
  # Líder do projeto e doador do aporte (D3/D8): leitura pelo Model do dono, `App\Contact` (núcleo),
  # sempre filtrada pela empresa da sessão; a validação `exists` confere o business_id.
  - contacts
  # Arquivo do comprovante (US-CAPT-004): pelo ArquivosService::attachNoNegocio e pelo Model Arquivo do dono,
  # filtrado pela empresa da despesa — nunca por query na tabela.
  - arquivos
  # Financeiro (US-CAPT-005): nenhuma tabela. O título do aporte é pedido pela porta pública
  # Modules\Financeiro\Contracts\CriaTituloAReceber (dona da escrita em fin_titulos), atrás de flag.
owner: wagner
status: em construção
url_prefixes:
  - /captacao/install (instalação 1-clique)
  - /captacao/fontes (fontes de recurso — onda 2, US-CAPT-002)
  - /captacao/projetos (projetos de captação e mudança de situação — onda 2, US-CAPT-002)
  - /captacao/aportes (aportes e total captado contra o aprovado — onda 3, US-CAPT-003)
  - /captacao/emendas (emendas parlamentares até o pagamento, com pendências no SIGEF — US-CAPT-006)
  - /captacao/prestacao (prestação de contas: plano de trabalho, despesas, prazo e relatórios em PDF — onda 4, US-CAPT-004)
  - /captacao/editais (catálogo comum de editais, só superadmin — ADR 0504, US-CAPT-013)
---

# Modules/Captacao

## Por que existe

[W] pediu em 2026-11-14 a gestão dos projetos de captação da Uniafibro-SC e das associações-membro.
A [ADR 0452](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md) fixou as decisões D1–D8.

## Fronteira

O módulo é dono do ciclo do projeto: fonte → projeto → aporte → comprovante. Dinheiro no caixa é do
`Modules/Financeiro`; arquivo é do `Modules/Arquivos`; cadastro da rede é do `Modules/Associacoes`.

**Acesso a dado de fora:** o contato do núcleo (líder do projeto e doador do aporte), lido pelo Model do
dono `App\Contact` e filtrado pela empresa da sessão; o arquivo do comprovante, pelo `ArquivosService` e
pelo Model `Arquivo` do `Modules/Arquivos`; e o título do aporte, pedido pela porta `CriaTituloAReceber`
do `Modules/Financeiro` (opcional, atrás de flag). O módulo não lê tabela de outro módulo.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0452](../../decisions/0452-captacao-projetos-de-captacao-de-recursos.md) · [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)

## E1 · Encantar e vender (ADR 0478 · PR E1)

- Dentro: o que a US do PR E1 deste módulo descreve no SPEC — a rubrica de tecnologia do edital orçada só pela tabela de preços aprovada.
- Fora: preço digitado, IA que conclua ou assine, qualquer dado real nos testes e telas.
