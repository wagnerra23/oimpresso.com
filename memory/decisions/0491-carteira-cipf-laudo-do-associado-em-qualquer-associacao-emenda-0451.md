---
slug: 0491-carteira-cipf-laudo-do-associado-em-qualquer-associacao-emenda-0451
number: 491
title: "Carteira CIPF: o laudo faz parte do associado e vale para qualquer associação da plataforma; o fluxo é só para associado pagante (emenda à 0451)"
type: adr
status: aceito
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
  - "[W] decidir atender pessoa física sem associação no fluxo da carteira (hoje fora, D3)"
  - "a FCEE mudar a gratuidade ou o canal do pedido da CIPF (o aviso da D3 cita os dois)"
  - "o termo com a FCEE sair e o Argus entrar no fluxo (ADR 0457 D5)"
  - "a Deliberação 500/CIB/2026 ou o Manual nº 1 da FCEE mudarem o modelo ou os itens do laudo"
---

# ADR 0491 · Carteira CIPF: o laudo é do associado, em qualquer associação

> **Status `aceito`.** Decisões de [W] em 2026-12-08, respondendo às perguntas que o Manual do projeto
> deixava antes da onda 3 da plataforma (ADR 0457 D10, "Associação: fluxo da carteira CIPF sem Argus").
> Textual, na ordem: *"Laudo na carteira CIPF pode fazer no vivafibro, na associação"*; à pergunta
> "em qual empresa fica o fluxo da carteira: AGFESC ou Uniafibro", *"na vivafibro"*; à pergunta
> "aceitar não associados no fluxo da carteira?", primeiro *"não sei"* e depois *"pagante ou não é
> associado"*. Ao aprovar a proposta, [W] ajustou: *"aprovado, o laudo é geral das associaçoes [sic]
> acredito que faça parte do associado?"*. O texto abaixo já incorpora esse ajuste: "na vivafibro"
> quer dizer **na plataforma VivaFibro, dentro da associação do associado**, e não numa empresa
> VivaFibro à parte. O merge é o ato de ratificação.

## Contexto

A [ADR 0451](0451-associacoes-rede-uniafibro-area-de-membros.md) D5 diz que *"diagnóstico, laudo e CID
não entram neste módulo"* (`Modules/Associacoes`). A [0454](0454-uniafibro-estatuto-tipos-de-membro-projetos-e-dinheiro.md)
já emendou a 0451 em outros pontos (tipos de membro e dinheiro) e não tocou a D5. A
[0463](0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos.md) D3 manteve a D5 por
outra via: o laudo vira tipo de documento, mas **mora no NucleoPaciente** (ADR 0459), e a associação vê
só a situação ("laudo conferido") e abre o arquivo só com autorização do titular. Cada associação é uma
empresa e a controladora dos dados dos próprios associados (0463 D1); a plataforma vê só o agregado
(0469). Ler dado de uma empresa a partir de outra é proibido (ADR 0093).

O trabalho já tem dono no SPEC: **US-ASSOC-010** ("Carteirinha e laudo da associada, sem Argus",
P1, em andamento), com a US-ASSOC-013 (conferência dos 7 itens, entregue) e a US-ASSOC-019 (as 6
etapas, entregue). O `SCOPE.md` do módulo já diz que prontuário e laudo ficam *"sempre na empresa da
associação"*.

**O que o código já faz** (medido em `origin/main` `b5fcc984f0`, 2026-12-08):

- `Modules/Associacoes/Services/PedidoDeCarteirinha.php` (US-ASSOC-019): seis etapas — pedido,
  documentos, UBS, avaliação, laudo, carteirinha (CIPF/FCEE). Guarda **só** etapa, datas e recado.
- `assoc_laudo_conferencias` / `ConferenciaDoLaudo` (US-ASSOC-013): grava só **quais dos 7 itens** do
  Manual nº 1 o laudo cumpre; o laudo mora no núcleo do paciente.
- `PacienteDossieController` e `FichaDoAssociado`: dado de saúde (CID, dor, laudo) só com o aceite
  `dossie_saude` da própria associada (`Modules/Associacoes/Services/Consentimentos.php`).
- `CarteirinhaConferivel` (US-ASSOC-027): QR assinado com `business_id` + `associada_id`; quem confere
  de fora vê só válida/não válida e as iniciais.
- O laudo biopsicossocial já é feito em dois lugares: `Modules/Fisio/Entities/LaudoBiopsicossocial.php`
  (modelo SES-SC, US-FISIO-060) e o laudo conjunto do `Modules/ServicoSocial/Entities/Laudo.php`
  (US-SS-003: seções por profissão, assinatura ICP-Brasil). Os dois na empresa da associação. A IA só
  rascunha (ADR 0478).

## Decisão

1. **D1 — O laudo da carteira CIPF faz parte do associado e pode ser feito na associação.** Emenda a D5
   da 0451 **só para o laudo da carteira CIPF**: ele pode ser produzido pelo profissional dentro da
   plataforma, no espaço da associação, e não apenas recebido de fora. É **capacidade geral**: vale para
   qualquer associação que use a plataforma, não para uma em particular. Continua valendo o resto da D5
   e da 0463 D3:
   - o laudo fica ligado ao **associado** (aparece na ficha dele e no portal dele), mas o texto, o CID e
     o PDF assinado **não** são gravados em tabela do `Modules/Associacoes`: quem produz é o módulo
     clínico dono (laudo conjunto do ServicoSocial ou laudo BPS do Fisio), e o documento fica no
     NucleoPaciente, como hoje;
   - a associação segue vendo etapa, conferência dos 7 itens e situação; abrir o laudo exige o aceite
     `dossie_saude` do titular;
   - a IA só rascunha e o laudo só existe com revisão e assinatura ICP-Brasil do profissional
     (ADR 0478, ADR 0472); o texto clínico segue cifrado em repouso (ADR 0473);
   - o laudo é subsídio para a FCEE emitir a CIPF; o sistema não decide elegibilidade nem dá veredito
     (ADR 0437 §5, ADR 0450, ADR 0460).
   Diagnóstico e CID fora do laudo da carteira continuam fora do módulo.

2. **D2 — O fluxo da carteira roda na plataforma VivaFibro, na empresa da associação do associado.**
   Não numa empresa central da VivaFibro, nem numa associação escolhida (AGFESC, Uniafibro) para atender
   as outras. Cada associação roda o próprio fluxo, com `business_id` próprio e escopo global
   (ADR 0093), e continua a controladora dos dados dos seus associados (0463 D1); a oimpresso segue
   operadora. Nada passa entre empresas; a plataforma vê só o agregado (0469). O trabalho entra na
   **US-ASSOC-010**, sem US nova.

3. **D3 — Só associado pagante, em dia.** Regra de [W] em 2026-12-08: *"pagante ou não é associado"*.
   O fluxo atende quem é associado da associação, com a mensalidade em dia.
   - **Quem não é associado** (ou não está em dia) não entra no fluxo. Recebe o convite para se
     associar **e** o aviso de que pode pedir a CIPF direto na FCEE, de graça. Os dois aparecem juntos,
     sempre: a carteira é direito público e a plataforma não pode parecer que a vende nem que é
     caminho obrigatório para ela.
   - O que a associação oferece é o acompanhamento (pedido, documentos, avaliação, laudo), não a
     carteira; nenhuma tela ou texto diz ou sugere que a CIPF depende da associação ou do pagamento.
   - Atendimento de pessoa física sem associação fica fora; reabrir só com decisão nova de [W].

4. **D4 — O que não muda.** Argus só com termo com a FCEE (0457 D5): o lançamento continua feito por
   pessoa, fora do sistema. A carteirinha da associação (`CarteirinhaConferivel`) continua sendo da
   associação e não é a CIPF. Nenhum dado pessoal em log, commit ou PR.

## Fora desta decisão

- Código: esta ADR não implementa nada. A onda 3 sai em PRs próprios (até 300 linhas cada), dentro da
  US-ASSOC-010.
- Preço do acompanhamento além da mensalidade da associação.
- Integração com o Argus (0457 D5) e com a RNDS.

## Alternativas consideradas

- **Fluxo numa empresa central da VivaFibro.** Faria da VivaFibro controladora de dado de saúde de
  associados de outras empresas, exigiria transferência por consentimento a cada pedido e contrariaria
  a 0463 D1 e a 0469. Descartado no ajuste de [W] ("o laudo é geral das associações").
- **Fluxo numa associação escolhida (AGFESC ou Uniafibro) atendendo as outras.** Mesma objeção, entre
  associações. Recusado por [W].
- **Manter o laudo só recebido de fora (0451 D5 intacta).** Obriga o associado a conseguir o laudo
  fora e deixa a plataforma só conferindo. Recusado por [W].
- **Gravar o laudo em tabela do `Modules/Associacoes`.** Duplicaria o dono do laudo (ServicoSocial,
  Fisio) e o documento de saúde (NucleoPaciente), contra o mapa da ADR 0485.

## Consequências

- A D5 da 0451 passa a ter uma exceção nomeada (o laudo da carteira CIPF); quem ler a 0451 precisa ler
  esta.
- A entrada no fluxo confere "associado em dia" na própria empresa da associação; a tela de quem não
  entra mostra o convite e o aviso da FCEE juntos (D3).
- Sem mudança de controladora nem de contrato de operador: tudo continua dentro de cada associação.
