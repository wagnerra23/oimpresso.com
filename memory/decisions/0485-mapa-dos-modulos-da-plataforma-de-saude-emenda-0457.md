---
slug: 0485-mapa-dos-modulos-da-plataforma-de-saude-emenda-0457
number: 485
title: "Mapa dos módulos da plataforma de fibromialgia e dor crônica, um dono por conceito e quatro consertos de duplicação (emenda à ADR 0457)"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
module: null
quarter: 2026-Q4
tags: [saude, plataforma, fibromialgia, nucleopaciente, linha-de-cuidado, associacoes, juridico, organizacao, tier-0]
supersedes: []
supersedes_partially: []
superseded_by: []
amends:
  - 0457-plataforma-dor-cronica-associacao-associado-integracoes
related:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
  - 0466-paciente-comum-no-nucleopaciente-emenda-0461
  - 0468-advpericia-juridico-para-escritorios-emenda-0461
  - 0471-dossie-do-paciente-no-linhacuidado-emenda-0466
  - 0474-clinica-do-profissional-indicada-pelo-paciente
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "um módulo novo entrar na plataforma de saúde sem linha neste mapa"
  - "a catraca de acoplamento acusar par novo entre módulos deste mapa"
  - "uma segunda tela ou serviço com o mesmo nome de conceito (dossiê, portal, escala) nascer em outro módulo"
---

# ADR 0485 — Mapa dos módulos da plataforma de saúde (emenda à ADR 0457)

> **Status `proposto`.** Pedido por [W] em 2026-12-03 ("pode juntar e organizar tudo?"). O merge
> desta ADR é a ratificação.

## Contexto

A ADR 0457 criou a plataforma de fibromialgia e dor crônica em módulos separados; as ADRs 0461,
0466, 0468, 0471 e 0474 acrescentaram a linha de cuidado, o paciente comum, o escritório do advogado,
o dossiê e a clínica. Em uma semana de construção em paralelo, o mesmo conceito nasceu em mais de um
módulo. Medido no `main` em 2026-12-03:

| Conceito | Onde existe hoje | Dono pelas ADRs |
|---|---|---|
| Dossiê do paciente | `Modules/LinhaCuidado/Services/DossieDoPaciente.php`, `Modules/Associacoes/Services/DossieDoPaciente.php`, `Modules/Direitos/Http/Controllers/DossieController.php` | LinhaCuidado (ADR 0471) |
| Conta do FIQR | Fisio (`Services/Questionarios/PontuacaoQuestionario.php`). Medicina recusa o FIQR e não soma o ACR; a soma WPI/SSS do ACR 2016 só existe no DiagnosticoFibro | LinhaCuidado como instrumento comum (ADR 0461); ACR 2016 com veredito só no DiagnosticoFibro (ADR 0458 D7, 0460) |
| App do paciente | `Modules/Fisio/Http/Controllers/Portal*`, `Modules/Associacoes/Http/Controllers/PortalAssociadaController.php`, `Modules/TerapiaOcupacional/Http/Controllers/PortalPacienteController.php` | não decidido |
| Cadastro do paciente | Fisio (`PacientesDaLinha` lê Models do Fisio) | NucleoPaciente (ADR 0466, lote N2 pendente) |

E a catraca de acoplamento (`catalog-graph`, eixo `DB::table`) acusou pares novos que pulam o dono
do dado: Associacoes → RecurringBilling (5 toques), → LinhaCuidado (3), → Captacao (3), → Fisio (2),
→ Direitos (1); Captacao → Associacoes (2, fecha um ciclo); Clinica → NucleoPaciente (3).

## Decisão

**D1 — Mapa da plataforma.** Cada módulo tem um papel e cada conceito tem um dono:

| Camada | Módulos | Dono de |
|---|---|---|
| Paciente | NucleoPaciente | cadastro único, consentimento, envio FHIR entre empresas, **app do paciente** (casca) |
| Cuidado (grupo SAÚDE) | LinhaCuidado | plano, equipe, **escalas comuns**, **dossiê do paciente** |
| | Medicina, Fisio, Psicologia, Nutricao, TerapiaOcupacional, EducacaoFisica, ServicoSocial | a ficha e o registro sigiloso de cada profissão; o laudo conjunto fica no ServicoSocial |
| | DiagnosticoFibro | o apoio ao diagnóstico, dispositivo separado (ADR 0458) |
| | Clinica | a clínica do profissional indicada pelo paciente (ADR 0474) |
| Rede (grupo REDE) | Associacoes, Captacao, Direitos | associação e associados; recursos e prestação de contas; direitos e pedidos do paciente |
| Jurídico | Juridico | o escritório do advogado (AdvPerícia) e a peça "Dossiê da perícia" |

**D2 — Um dossiê do paciente.** O dossiê é o do LinhaCuidado (ADR 0471). A visão da associação é a
camada restrita do mesmo dossiê (sem CID, dor e laudo sem o aceite `dossie_saude` do associado,
ADR 0463 D6), e os pedidos e prazos do Direitos entram como uma seção dele. O `DossieDoPaciente` do
Associacoes e o `DossieController` do Direitos passam a montar a sua tela a partir do serviço do
LinhaCuidado. O documento do Juridico continua no Juridico, com o nome "Dossiê da perícia".

**D3 — Um cálculo por escala.** A conta do FIQR fica num serviço único do LinhaCuidado (`Services/Escalas/Fiqr.php`) e o Fisio o chama. O ACR 2016 não ganha soma fora do DiagnosticoFibro: Fisio e Medicina só guardam as respostas, e a soma WPI/SSS com o critério continua sendo do dispositivo, sem veredito fora dele (ADR 0458 D7, ADR 0460). Correção de 2026-12-03, antes do merge: a primeira versão desta ADR dizia que Fisio e Medicina também calculavam o ACR; a medição do conserto mostrou que não.

**D4 — Um app do paciente.** A casca do app (link, PIN, consentimentos, agenda) passa do Fisio para o
NucleoPaciente, que é o dono do paciente. Cada módulo continua pondo o seu cartão pelo contrato
`CartaoDoPortal`, que já existe. O portal da associada e o da TO viram cartões. Depende do lote N2.

**D5 — Fronteira pelo dono, sem exceção nova.** Os pares acusados pela catraca são consertados com o
Model ou o contrato do dono (ADR 0461 D5), sem entrar na allowlist. O ciclo Associacoes ↔ Captacao se
quebra por evento ou contrato num sentido só.

**D6 — Ordem.** Um PR por conserto, nesta ordem: D5 (acoplamentos), D2 (dossiê), lote N2 + D4 (paciente
e app), D3 (escalas). O trabalho começa depois do merge dos PRs abertos que mexem nos mesmos módulos
(VivaFibro C1 e E1), para não colidir.

## Consequências

- Nenhum módulo novo e nenhum módulo apagado: a mudança é de dono de conceito.
- O `GUIA-DO-SISTEMA.md` passa a ter a seção da plataforma de saúde, que aponta para este mapa.
- Um conceito novo da plataforma entra primeiro numa linha da tabela D1; se não couber, é emenda a esta
  ADR, não um segundo dono.
