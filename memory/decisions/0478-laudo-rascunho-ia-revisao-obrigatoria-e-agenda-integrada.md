---
slug: 0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada
number: 478
title: "Rascunho de laudo pela IA só vira laudo com revisão e assinatura do profissional; a agenda empurra o laudo sozinha"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
module: null
quarter: 2026-Q4
tags: [saude, laudo, ia, jana, agenda, fisio, servicosocial, associacoes, captacao, nucleopaciente, lgpd, tier-0]
supersedes: []
supersedes_partially: []
superseded_by: []
amends: []
related:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0466-paciente-comum-no-nucleopaciente-emenda-0461
  - 0467-sugestao-ia-ao-medico-impressa-e-origem-dos-dados-emenda-0458
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "a Anvisa publicar regra nova sobre software como dispositivo médico (RDC 657/2022) que alcance rascunho de texto"
  - "o C4 (clínica) trazer a agenda própria — conferir que ela dispara o mesmo evento ConsultaRealizada"
  - "o C1 trazer config('vivafibro.planos') — PrecosDaVivaFibro passa a ler de lá, sem mudar a rubrica"
---

# ADR 0478 — Laudo que se monta sozinho, com a IA só no rascunho (PR E1 · Encantar e vender)

> **Status `aceito`.** Pedido por [W] em 2026-12-03 na aba "Comercialização" do plano: "o sistema tem
> que apaixonar — nunca digitar duas vezes, e tudo anda sozinho". Lista fechada E1-01..E1-10.

## Contexto

O laudo biopsicossocial conjunto (US-SS-003) já tem seções por profissão, assinatura ICP-Brasil e
conclusão conjunta. A agenda do Fisio já confirma consulta por WhatsApp (US-FISIO-017). Faltava o que
faz o paciente e a equipe sentirem que o sistema trabalha por eles: o paciente responde as escalas
antes da consulta, a Jana prepara o texto, a consulta feita empurra a etapa do laudo, e o paciente é
avisado quando o laudo fica pronto. O risco é a IA parecer que avalia, conclui ou assina.

## Decisão

1. **Rascunho de laudo pela IA tem revisão obrigatória.** A Jana (`RascunhoDaSecaoAgent`) escreve o
   rascunho de uma seção só com o que já foi registrado, e só com estas fontes
   (`RascunhoDaJana::dados()`): o resumo do módulo dono da seção (`FontesDaSecao`), as escalas que o
   paciente respondeu no app (se autorizou) e os títulos da linha do tempo (`JornadaDoPaciente`,
   evento e data). Nunca nome, CPF ou contato. O texto entra na seção marcado `em_revisao`; a seção **não assina** até o
   profissional marcar "Li o texto da seção e concordo com ele" (`RascunhoDaJana::aguardaRevisao`).
   Descartar não fura a revisão: descartar um rascunho `em_revisao` tira o texto da IA da seção na
   mesma transação (`RascunhoDaJana::descartar`) — a seção volta ao texto que o profissional tinha
   antes de usar o rascunho (`ss_rascunhos_ia.texto_anterior`) ou fica vazia; vazia, não assina.
   A IA nunca assina, nunca conclui e nunca diz "diagnóstico" nem promete cura
   (`LinguagemDoRascunho`: "avaliação registrada", "escore calculado" — RDC 657/2022).
2. **LGPD.** O rascunho só é pedido com a autorização `rascunho_ia` do paciente (opcional, começa
   desligada, no app em Configurações). Só provedores cuja API não treina com o conteúdo
   (`servicosocial.jana.provedores_sem_treino`). As escalas pré-consulta seguem a autorização de
   teleatendimento.
3. **A agenda empurra o laudo.** `AgendaService::mudarStatus(... 'realizado')` dispara
   `ConsultaRealizada`; o listener grava o evento na linha do tempo (`fisio_jornada_eventos`) e avança
   a etapa do laudo pelo contrato `App\Contracts\Saude\EtapaDoLaudo` (Associações,
   `EtapaDoLaudoDaAssociada`: com consulta do Fisio realizada, o pedido de carteirinha da associada
   ativa em qualquer etapa abaixo de 4 vai para 4 "Avaliação biopsicossocial"; laudo assinado por
   todos → 5 "Laudo pronto"). Etapa só avança, nunca recua, e nunca abre pedido novo. Sem módulo que implemente, vale `SemEtapaDoLaudo`, ligada como padrão no núcleo (`bindIf` no AppServiceProvider); quem chama nunca confere `bound()`.
4. **Laudo pronto avisa sozinho.** A última assinatura da conclusão dispara `LaudoConjuntoConcluido`
   depois do commit; `AvisarLaudoPronto` manda "Seu laudo ficou pronto" pelo contrato
   `AvisaClienteWhatsapp`, uma vez por laudo (`ss_avisos_laudo`), sem CID nem palavra de diagnóstico.
5. **Uma pessoa, um contato.** O cadastro pelo link acha o contato que já existe pelo celular
   (`App\Services\Pessoa\CelularDoContato`, só o normalizador e a busca por celular) e não cria a
   mesma pessoa duas vezes; o cadastro pelo link não escreve na ficha de quem já existia. A ficha
   única do associado é a do U1 (`FichaDoAssociado`, ADR 0475), que lê cada aba do módulo dono.
   O cadastro público não revela nem entrega a ficha: o POST só valida e enfileira
   (`ProcessarCadastroPeloLink`, payload cifrado) e responde sempre o mesmo ("Recebemos…") para
   celular novo, ficha existente ou associada antiga — nunca PIN nem link na tela, mesmo custo.
   O acesso (link + PIN) vai pelo `AvisaClienteWhatsappSigiloso` só para o número da ficha, e a
   conversa gravada guarda "PIN ••••"; 1 emissão a cada 10 min e 3 por dia por empresa + número.
   Quem ainda não é associada — número novo (nenhum contato antes do PIN: nome, cidade e celular
   cifrados no pedido, link pelo `EnviaConviteWhatsappSigiloso`; 5/hora por IP e 100/dia por
   associação) ou ficha que já existe (nada
   muda nela) — não vira associada nem ganha aceite antes da prova de posse: fica um pedido pendente
   (`assoc_cadastros_pendentes`) e a dona confirma com o PIN em `/associacoes/confirmar/{token}`,
   marcando os aceites ela mesma — um fluxo só para todos. O celular é comparado como número
   nacional (`CelularDoContato::contatoPorCelular`: sem DDI 55, com/sem nono dígito). Sem canal,
   nada é emitido: associada antiga recebe pelo botão "Área"; pedido novo fica pendente para a
   associação cadastrar pela tela de associadas.
6. **Valores só da tabela aprovada.** A rubrica de tecnologia do edital (Captação) lê o preço por
   `TabelaDePrecosAprovada` (hoje `PrecosDaVivaFibro` → `CobrancaVivaFibro::PRECOS`). Nenhum valor
   vem do formulário.
7. **Prontuário que vai e volta.** `ProntuarioPortatil` (NucleoPaciente) exporta FHIR R4 com
   `Provenance` e a assinatura de cada atendimento (contrato `FonteDeAutoria`) e PDF legível; o que
   vem de outro sistema é guardado como chegou (`np_importacoes`, só inclusão), com a autoria de
   quem escreveu — nunca de quem importou.

## Consequências

- Mais um estado na seção (`em_revisao`) e uma faixa "Onde o laudo está" na tela do laudo.
- Os módulos C1–C4/U1 programam contra os contratos acima; nada aqui reimplementa o que eles trazem.
- Testes: `LaudoQueSeMontaE1ContratoTest`, `FisioJornadaE1ContratoTest`, `CadastroPeloLinkE1ContratoTest`,
  `RubricaTecnologiaE1ContratoTest` (lane verticais-pest) e E2E `e2e/vivafibro-e1-encantar.spec.ts`.
