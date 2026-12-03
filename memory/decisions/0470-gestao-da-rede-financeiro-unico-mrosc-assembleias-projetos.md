---
slug: 0470-gestao-da-rede-financeiro-unico-mrosc-assembleias-projetos
number: 470
title: "Gestão da associação: cada associação é uma empresa (emenda à 0451 D1), financeiro único (mensalidade via Cobrança Recorrente + Financeiro), MROSC na Captação, Assembleias e gestão dos projetos e navegação da Associação"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: null
quarter: 2026-Q4
tags: [associacoes, captacao, mensalidade, recurring-billing, financeiro, mrosc, assembleias, gestao-de-projetos, sidebar]
supersedes: []
supersedes_partially: []
superseded_by: []
amends:
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0452-captacao-projetos-de-captacao-de-recursos
related:
  - 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
  - 0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos
  - 0093-multi-tenant-isolation-tier-0
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
pii: false
review_triggers:
  - "uma associação pedir cobrança que não seja mensal (anuidade, contribuição avulsa)"
  - "a migração das 7 associações da business 1 para empresas próprias (acaba a empresa da plataforma com fichas)"
  - "a ata precisar sair assinada digitalmente ou registrada em cartório pelo sistema"
---

# ADR 0470 — Gestão da associação: cada associação é uma empresa, financeiro único, MROSC, Assembleias e gestão dos projetos

## Contexto

[W] em 2026-12-02 pediu o lote "gestão da rede completa": cobrar a mensalidade das associadas, inscrever
projetos em chamamento público (Lei 13.019/2014, MROSC), conduzir as assembleias das associações e tocar
os projetos de captação (cronograma e documentos do edital), além de organizar a navegação. A ADR 0451
deixou mensalidade e votação fora; a ADR 0452 não tinha o chamamento público como tipo nem gestão do
projeto; a ADR 0462 nomeou o grupo do sidebar como REDE.

Um módulo de licitações chegou a ser pedido e foi cancelado por [W] no mesmo dia: o pedido era captação
de verbas e gestão desses projetos, que mora na Captação.

## Decisão

**D0 — Cada associação é uma empresa; sem nível de rede neste lote (Wagner 2026-12-02: "não precisa ter
a rede — cada associação vai ser uma empresa e deu").** Emenda a **ADR 0451 D1** ("A Uniafibro é uma
empresa (business) só. As associações-membro são registros dentro"), na linha que a 0463 D1 e a 0464 D1 já
abriram. Neste lote nada lê nem escreve "a rede": mensalidade, assembleias e associadas são da empresa
da sessão, que É a associação. `assoc_associacoes` continua guardando a ficha da própria associação
(compatibilidade de dados). A empresa legada que ainda guarda várias fichas (a federação, business 1)
é a empresa da plataforma da ADR 0469 até a migração.
**Fora deste PR:** mover as 7 associações que hoje são linhas da business 1 (produção) para empresas
próprias é uma migração de dados separada. Nenhum dado de produção é tocado aqui.

**D1 — Mensalidade sem razão novo (emenda à 0451 §Fora).** A associação guarda só o combinado:
`assoc_associacoes.mensalidade_valor` e `mensalidade_dia` (1 a 28). Gerar a mensalidade de uma associada
cria ou reaproveita, na Cobrança Recorrente, o plano "Mensalidade <associação>" (slug
`mensalidade-associacao-<id>`) e a assinatura do `contact` dela; a fatura sai pelo gerador da própria
Cobrança Recorrente e vira título a receber no Financeiro **da própria empresa** (o caixa da associação)
pela porta `CriaTituloAReceber`, com a MESMA origem `recurring:<fatura>` que a `TituloDaFatura` usa —
nunca dois títulos para a mesma fatura. Sem centro de custo por associação e sem caso especial de
"empresa própria": tudo no `business_id` da associada. Situação (em dia / atrasada em N meses / sem
mensalidade) é LIDA dos títulos abertos e vencidos dessas faturas. Nenhuma tabela financeira nova. Na
empresa dona do SaaS a regra da `TituloDaFatura` vale (sem título).

**D1a — A flag `recurringbilling.titulo_no_financeiro` (Wagner 2026-12-02: opção (a)).** A flag continua
DESLIGADA para todos os planos. A ÚNICA exceção é a mensalidade das associadas: o método dedicado
`MensalidadesDaAssociada::lancarTituloDaMensalidadeIgnorandoFlag()` lança o título mesmo com a flag
desligada, só para faturas de assinatura com plano `mensalidade-associacao-*`. Nenhuma mudança global: o
gerador da Cobrança Recorrente segue passando pela `TituloDaFatura`, que respeita a flag (provado por
UC-ASSOCI-17: assinatura que não é mensalidade continua sem título com a flag desligada).

**D2 — Nome da associada.** Segue a ADR 0469 (sem papel de rede): na empresa da associação todos com
acesso veem os nomes, porque a empresa é a controladora. Na empresa da plataforma (legado com várias
fichas), só quem representa a associação abre a associada ou a assembleia; a plataforma vê o agregado.
**D3 — Chamamento público na Captação (emenda à 0452).** `chamamento_mrosc` ("Chamamento público (MROSC)")
entra nos tipos de projeto e de fonte. Projeto desse tipo exige o instrumento (termo de fomento, termo de
colaboração ou acordo de cooperação) e guarda o número do termo; outro tipo limpa os dois. A prestação de
contas segue como está.

**D4 — Gestão do projeto dentro da Captação.** Página do projeto (`/captacao/projetos/{id}`) com cronograma
(`captacao_projeto_etapas`: responsável é contato da mesma empresa, prazo, concluída, ordem), checklist das
exigências do edital (`captacao_projeto_exigencias`, documento no Modules/Arquivos como o comprovante),
progresso (etapas concluídas + exigências atendidas sobre o total) e próximo prazo (urgente até 7 dias).
`prazo_inscricao` entra no projeto; sem ele, vale o da fonte. As tabelas seguem o prefixo do módulo
(`captacao_`), não `capt_`.

**D5 — Assembleias nas Associações (emenda à 0451 §Fora, só a parte de assembleia).** Lista da empresa em
`/associacoes/assembleias`, sem escolher associação (D0). `assoc_assembleias` e
`assoc_assembleia_presencas`: convocar, presença só de associada ativa da associação, quórum
presentes/ativas, realizada/cancelada e ata em PDF (DomPDF) guardada como documento `ata_assembleia` da
associação. Votação eletrônica continua fora. Nome da associada segue a D2 acima.

**D6 — Navegação da Associação (sobre a ADR 0469, que já renomeou o grupo para ASSOCIAÇÃO).** Grupo
ASSOCIAÇÃO com Associação · Captação · Direitos · Jurídico. Abas da Associação, de uma definição só (os
`ghosts` do DataController, como no Fisio): Painel · Associadas · Mensalidades · Assembleias · Documentos
e diretoria · Dossiê. Abas da Captação: Projetos · Fontes · Emendas · Aportes · Prestação de contas. O
Painel é o `/associacoes` da ADR 0469 (não nasce um segundo). A página da associada é a do dossiê do
paciente (`associadas/{id}/dossie`, US-ASSOC-020), com as abas Dados · Mensalidade · Autorizações ·
Portal · Documentos · Saúde, respeitando as duas camadas (`dossie_saude`). O Painel da plataforma, Leis,
Mapa e Empresas das associações seguem só para o superadmin, onde estão.
## Consequências

- Uma só fonte de verdade do dinheiro: a tesouraria da associação vê a mensalidade no Financeiro da
  empresa dela, ao lado do resto; a Cobrança Recorrente continua dona do ciclo.
- Toda tabela nova tem `business_id` NOT NULL, indexado e com FK (ADR 0093), e cada uma tem caso de
  isolamento 98 × 99 nos testes.
- As telas seguem o canvas aprovado por [W] em 2026-12-02 (artifact "Associação"). "Marcar como pago" é
  sempre uma baixa no Financeiro (`TituloBaixa` na primeira conta bancária da empresa; sem conta, recusa).
  "Suspender" pausa a assinatura na Cobrança Recorrente.
- Ficam como stub, até existir canal: o envio da 2ª via (a tela avisa e registra no log), o envio dos
  lembretes (só a configuração é gravada, em `assoc_lembretes`, com o envio desligado) e o link PIX do
  portal (o Financeiro não expõe link de pagamento).
- A diretoria trocada pela ata é confirmada à mão (sem leitura por IA), e o quórum mínimo é sugerido
  como metade + 1 das ativas, sem regra por estatuto.

## Refs

- Lei 13.019/2014 (MROSC), arts. 16, 17 e 29 · ADR 0093 · ADR 0451 · ADR 0452 · ADR 0462 · ADR 0464
- SPEC: US-ASSOC-024, US-ASSOC-025, US-CAPT-009