---
slug: 0488-associado-entra-pelo-app-do-paciente-um-link-so
number: 488
title: "O associado entra pelo app do paciente do núcleo, com um link só; a área da associação vira cartão (emenda 0485 D4)"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-04"
accepted_via: "Wagner 2026-12-04, textual: 'Um link só', respondendo à pergunta 'O associado passa a receber um link só, o do app do paciente, com a associação como cartão?' (a alternativa era manter dois links)."
module: nucleopaciente
quarter: 2026-Q4
tags: [nucleopaciente, associacoes, app-paciente, app-associado, link, pin, cartao-do-portal]
supersedes: []
supersedes_partially:
  - 0485-mapa-dos-modulos-da-plataforma-de-saude-emenda-0457
superseded_by: []
related:
  - 0485-mapa-dos-modulos-da-plataforma-de-saude-emenda-0457
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
  - 0487-app-associado-remedios-receita-pela-foto-e-anvisa-exercicios
  - 0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma
  - 0474-clinica-do-profissional-indicada-pelo-paciente
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "um associado precisar entrar no app sem ser paciente do núcleo (hoje todo associado vira paciente do núcleo)"
  - "[W] decidir o pacote da loja (Play) do app do associado"
---

# ADR 0488 — O associado entra pelo app do paciente, com um link só

## Contexto

A ADR 0485 D4 decidiu um app do paciente só, no NucleoPaciente, em que cada módulo põe o seu cartão, e
disse que "o portal da associada e o da TO viram cartões". As etapas 1, 2 e 3 entraram em 2026-12-04
(#11932, #11937, #11939): o app tem endereço próprio (`/paciente/{token}`), link e PIN, aparelho
lembrado, consentimentos, próximas consultas e os cartões da Fisioterapia e da TO.

A área do associado continuou à parte, com link e PIN próprios (`/associacoes/m/{token}`). O PR da etapa
3 deixou a junção para [W] decidir, porque depende de qual link o associado recebe. Sem isso, as telas de
saúde do app do associado (diário, crise, exercícios, relatório; US-ASSOC-039 a 043) ficariam em dois
lugares.

## Decisão

1. **D1 — Um link só.** O associado recebe o link do app do paciente (`/paciente/{token}`). A associação
   emite esse link para a associada pelo núcleo; a associada vira paciente do núcleo pela porta única do
   lote N2 (`FonteDoPaciente`, já registrada pelo Associacoes), sem ficha duplicada.
2. **D2 — A área da associação vira cartão.** Um cartão da associação entra pelo contrato
   `CartaoDoPortal`, com Carteira (e o laudo), mensalidade, assembleia, direitos, Minha aposentadoria e
   Meus profissionais. As telas que já existem continuam, mas passam a usar os portões do núcleo (link,
   PIN, sessão, consentimento), como a TO fez na etapa 3.
3. **D3 — O link antigo leva ao novo.** `/associacoes/m/{token}` válido leva a `/paciente/{token}` da
   mesma pessoa, como o `/fisio/p/{token}` já faz. Link inválido continua "link inválido", sem dizer
   por quê. Nenhum associado perde o acesso na troca, e nada aparece antes do PIN.
4. **D4 — Autorizações num lugar só.** As autorizações da associação (guardar diário, documentos,
   WhatsApp, saúde à associação) aparecem na mesma tela de autorizações do app, cada uma separada, e
   retirar vale na hora.
5. **D5 — O resto não muda.** A associação continua sem ver dado de saúde sem autorização (ADR 0457),
   cada empresa continua isolada (ADR 0093), e o pacote da loja (o TWA "Uniafibro" é só do paciente da
   Fisio) segue como está até [W] decidir.

## Ordem (etapa 4 da ADR 0485 D4)

Um PR por passo: (a) associada como paciente do núcleo e link emitido pelo núcleo; (b) cartão da
associação e telas da associada pelos portões do núcleo; (c) o link antigo levando ao novo; (d)
autorizações juntas. Depois disso, as telas de saúde do app do associado (US-ASSOC-039 a 043) entram como
cartões e telas do app do núcleo.

## Pendente de detalhe técnico (resolver no passo a, sem decisão nova)

- O PIN: a associada que já tem PIN da área do associado não pode ficar sem entrar. O passo (a) escolhe
  entre aproveitar o PIN existente ou pedir um novo no primeiro acesso, e prova que ninguém perde o acesso.

## Alternativas consideradas

- **Dois links** (a área do associado puxando as telas de saúde do núcleo). Recusada por [W]: duas
  entradas, dois PINs e as telas de saúde em dois lugares.

## Consequências

- A US-NP-015 "Fora" (portal da associada como cartão) vira a etapa 4, US-NP-017.
- Os casos de `Membro.casos.md` seguem valendo; os de entrada (UC-AMB-01, 03, 20, 21) passam a ser
  provados pelos portões do núcleo.
