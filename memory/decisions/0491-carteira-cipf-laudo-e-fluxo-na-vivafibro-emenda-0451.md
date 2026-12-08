---
slug: 0491-carteira-cipf-laudo-e-fluxo-na-vivafibro-emenda-0451
number: 491
title: "Carteira CIPF: o laudo pode ser feito na VivaFibro, na associação, e o fluxo da carteira fica na empresa VivaFibro (emenda à 0451)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-08"
module: associacoes
quarter: 2026-Q4
tags: [associacoes, cipf, laudo, vivafibro, fibromialgia, lgpd, dado-sensivel, multi-tenant, nucleopaciente, servicosocial]
supersedes: []
supersedes_partially:
  - 0451-associacoes-rede-uniafibro-area-de-membros
superseded_by: []
related:
  - 0454-uniafibro-estatuto-tipos-de-membro-projetos-e-dinheiro
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0459-transferencia-historico-por-consentimento-modelo-fhir
  - 0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos
  - 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
  - 0476-vivafibro-cobranca-teste-gratis-e-somente-leitura
  - 0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "[W] decidir atender pessoa física sem associação no fluxo da carteira (hoje fora, D4)"
  - "a FCEE mudar a gratuidade ou o canal do pedido da CIPF (o aviso da D4 cita os dois)"
  - "o termo com a FCEE sair e o Argus entrar no fluxo (ADR 0457 D5)"
  - "a Deliberação 500/CIB/2026 ou o Manual nº 1 da FCEE mudarem o modelo ou os itens do laudo"
  - "uma associação pedir para rodar o fluxo da carteira na própria empresa"
---

# ADR 0491 · Carteira CIPF: laudo e fluxo na VivaFibro

> **Status `proposto`.** Decisões de [W] em 2026-12-08, respondendo às duas perguntas que o Manual do
> projeto deixava antes da onda 3 da plataforma (ADR 0457 D10, "Associação: fluxo da carteira CIPF sem
> Argus"). Textual: *"Laudo na carteira CIPF pode fazer no vivafibro, na associação"* e, à pergunta
> "em qual empresa fica o fluxo da carteira: AGFESC ou Uniafibro", *"na vivafibro"*. À terceira
> pergunta, *"Aceitar não associados no fluxo da carteira?"*, [W] respondeu primeiro *"não sei"* e,
> no mesmo dia, decidiu: *"pagante ou não é associado"* (D4). O merge desta ADR é o ato de ratificação.

## Contexto

A [ADR 0451](0451-associacoes-rede-uniafibro-area-de-membros.md) D5 diz que *"diagnóstico, laudo e CID
não entram neste módulo"* (`Modules/Associacoes`). A [0454](0454-uniafibro-estatuto-tipos-de-membro-projetos-e-dinheiro.md)
já emendou a 0451 em outros pontos (tipos de membro e dinheiro) e não tocou a D5. A
[0463](0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos.md) D3 manteve a D5 por
outra via: o laudo vira tipo de documento, mas **mora no NucleoPaciente** (ADR 0459), e a associação vê
só a situação ("laudo conferido") e abre o arquivo só com autorização do titular. A
[0457](0457-plataforma-dor-cronica-associacao-associado-integracoes.md) põe o "fluxo da carteira CIPF"
na peça **Associação** e marca a onda 3 para ele.

**O que o código já faz** (medido em `origin/main` `b5fcc984f0`, 2026-12-08):

- `Modules/Associacoes/Services/PedidoDeCarteirinha.php` (US-ASSOC-019): seis etapas — pedido,
  documentos, UBS, avaliação, laudo, carteirinha (CIPF/FCEE). Guarda **só** etapa, datas e recado;
  laudo e documento clínico nunca.
- `assoc_laudo_conferencias` / `ConferenciaDoLaudo` (US-ASSOC-013): grava só **quais dos 7 itens** do
  Manual nº 1 o laudo cumpre; o laudo mora no núcleo do paciente.
- `PacienteDossieController` e `FichaDoAssociado`: dado de saúde (CID, dor, laudo) só com o aceite
  `dossie_saude` da própria associada (`Modules/Associacoes/Services/Consentimentos.php`).
- `CarteirinhaConferivel` (US-ASSOC-027): QR assinado com `business_id` + `associada_id`; quem confere
  de fora vê só válida/não válida e as iniciais.
- O laudo biopsicossocial já é feito em dois lugares, ambos fora da Associação:
  `Modules/Fisio/Entities/LaudoBiopsicossocial.php` (modelo SES-SC, US-FISIO-060, PDF próprio) e o laudo
  conjunto do `Modules/ServicoSocial/Entities/Laudo.php` (US-SS-003: seções por profissão, assinatura
  ICP-Brasil, fecha só com todas as profissões). A IA só rascunha (ADR 0478).
- `Modules/NucleoPaciente/Jobs/TransferenciaPorConsentimento.php` move documento entre empresas por
  consentimento do titular (ADR 0459), com revogação (`Support/RevogacaoConsentimento.php`).
- `config/vivafibro.php` tem a `empresa_vendedora` (`VIVAFIBRO_EMPRESA_VENDEDORA`): a empresa que
  vende a plataforma às associações (ADR 0476). Não existe hoje empresa que rode um fluxo clínico em
  nome da VivaFibro.

Cada associação é uma empresa e a controladora dos dados das próprias associadas (0463 D1); a
plataforma vê só o agregado (0469). Ler dado de uma empresa a partir de outra é proibido (ADR 0093).

## Decisão

1. **D1 — O laudo da carteira CIPF pode ser feito na VivaFibro, na associação.** Emenda a D5 da 0451
   **só para o laudo da carteira CIPF**: ele passa a poder ser produzido pelo profissional dentro da
   plataforma, no espaço da associação, e não apenas recebido de fora. Continua valendo o resto da D5
   e da 0463 D3:
   - o laudo (texto, CID, PDF assinado) **não** é gravado em tabela do `Modules/Associacoes`; é feito
     pelo módulo clínico que já é dono dele (laudo conjunto do ServicoSocial, com as seções por
     profissão, ou o laudo BPS do Fisio) e guardado como documento de saúde no NucleoPaciente;
   - a associação segue vendo só etapa, conferência dos 7 itens e situação; abrir o laudo exige o
     aceite `dossie_saude` do titular;
   - a IA só rascunha e o laudo só existe com revisão e assinatura ICP-Brasil do profissional
     (ADR 0478, ADR 0472);
   - o texto clínico segue cifrado em repouso (ADR 0473);
   - o laudo é subsídio para a FCEE emitir a CIPF; o sistema não decide elegibilidade nem dá veredito
     (ADR 0437 §5, ADR 0450, ADR 0460).
   Diagnóstico e CID fora do laudo da carteira continuam fora do módulo.

2. **D2 — O fluxo da carteira CIPF fica na empresa VivaFibro**, não na AGFESC nem na Uniafibro. O
   pedido, as etapas, a avaliação, o laudo e o acompanhamento até a emissão rodam numa empresa
   (business) da VivaFibro, com `business_id` próprio e escopo global (ADR 0093). Consequências que
   esta decisão fixa:
   - **Controladora.** Para esse fluxo, a empresa VivaFibro trata o dado de saúde do titular em nome
     próprio: deixa de ser só operadora (0463 D1) e passa a controladora daquele tratamento. Exige
     base legal do art. 11 da LGPD (consentimento específico e destacado para "pedir a carteira CIPF",
     ou tutela da saúde por profissional quando for o caso), política e termo próprios, e registro do
     tratamento. Os documentos aceitos em `config/vivafibro.php` hoje cobrem a VivaFibro como
     fornecedora de software, não como controladora de dado clínico.
   - **Sem consulta entre empresas.** O que o associado já tem na empresa da associação (cadastro,
     documentos, conferência) só chega à VivaFibro por **transferência com consentimento do titular**
     (`TransferenciaPorConsentimento`, ADR 0459), nunca por leitura cruzada. O mesmo vale na volta: a
     associação recebe a situação e, com aceite, o laudo.
   - **O que a associação vê.** A associação acompanha o pedido do seu associado (etapa e situação),
     como hoje no `PedidoDeCarteirinha`, alimentada pelo que o titular autorizou enviar de volta.
   - **Qual empresa.** Se é a mesma `empresa_vendedora` ou uma empresa própria para o fluxo clínico
     fica para a onda 3, com o CNPJ e o termo da controladora decididos por [W] antes de ligar.

3. **D3 — O que não muda.** Argus só com termo com a FCEE (0457 D5): o lançamento continua feito por
   pessoa, fora do sistema. A carteirinha da associação (`CarteirinhaConferivel`) continua sendo da
   associação e não é a CIPF. Nenhum dado pessoal em log, commit ou PR.

4. **D4 — Só associado pagante, em dia.** Regra de [W] em 2026-12-08: *"pagante ou não é associado"*.
   O fluxo da carteira CIPF na plataforma atende quem é associado de uma associação cliente, com a
   mensalidade em dia, e chega por transferência com consentimento a partir dela (D2).
   - **Quem não é associado** (ou não está em dia) não entra no fluxo. Recebe o convite para se
     associar **e** o aviso de que pode pedir a CIPF direto na FCEE, de graça. Os dois aparecem juntos,
     sempre: a carteira é direito público e a plataforma não pode parecer que a vende nem que é
     caminho obrigatório para ela.
   - O que a plataforma oferece é o acompanhamento (pedido, documentos, avaliação, laudo), não a
     carteira; nenhuma tela ou texto diz ou sugere que a CIPF depende da associação ou do pagamento.
   - Atendimento direto de pessoa física sem associação fica fora; reabrir só com decisão nova de [W].

## Fora desta decisão

- Código: esta ADR não implementa nada. A onda 3 sai em PRs próprios (até 300 linhas cada), com SPEC
  e casos.
- Preço do fluxo e de quem paga por ele.
- Integração com o Argus (0457 D5) e com a RNDS.

## Alternativas consideradas

- **Fluxo na empresa de cada associação (AGFESC, Uniafibro).** É o desenho atual da 0457/0463; cada
  associação precisaria de profissionais para avaliar e laudar. Recusado por [W] em 2026-12-08.
- **Manter o laudo só recebido de fora (0451 D5 intacta).** Obriga o associado a conseguir o laudo
  fora e deixa a plataforma só conferindo. Recusado por [W].
- **Gravar o laudo em tabela do `Modules/Associacoes`.** Duplicaria o dono do laudo (ServicoSocial,
  Fisio) e o documento de saúde (NucleoPaciente), contra o mapa da ADR 0485. Recusado aqui.

## Consequências

- A D5 da 0451 passa a ter uma exceção nomeada (o laudo da carteira CIPF); quem ler a 0451 precisa ler
  esta.
- A VivaFibro ganha um papel de controladora de dado de saúde, com documentos e base legal próprios
  antes de ligar o fluxo.
- A onda 3 depende de duas coisas de [W]: a empresa (D2) e o termo da controladora.
- A entrada no fluxo passa a conferir "associado em dia" na empresa da associação, recebido pela
  transferência por consentimento (nunca por leitura cruzada); a tela de quem não entra mostra o convite
  e o aviso da FCEE juntos (D4).
