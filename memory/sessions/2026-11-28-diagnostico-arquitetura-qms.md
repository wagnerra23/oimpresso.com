---
date: "2026-11-28"
hour: "18:30 BRT"
topic: "Arquitetura do módulo de apoio ao diagnóstico de fibromialgia como dispositivo separado (SaMD) + QMS enxuto a partir do repo + envelope de mudanças pré-aprovadas"
authors: [C]
outcomes:
  - "Fronteira do dispositivo desenhada: núcleo puro Modules/DiagnosticoFibro/Core + componente de exibição único; resto do ERP fora"
  - "Modos por empresa (desligado/pesquisa/produção) por flag + versão do algoritmo"
  - "Estrutura memory/requisitos/DiagnosticoFibro/qms/ e lista de artefatos que faltam"
  - "Classe IEC 62304 de trabalho: B (A defensável); decisão final com a consultoria"
  - "Envelope de mudanças pré-aprovadas (estilo PCCP) + gate de CI que classifica o PR"
  - "Achado P0: o Fisio já calcula e exibe 'Critérios ACR 2016 atendidos' fora de qualquer fronteira regulada"
  - "Achado: a ADR 0450 não lista apoio ao diagnóstico entre as funções do componente e proíbe código regulado antes do QMS — exige emenda/decisão [W]"
prs: []
us: []
related_adrs:
  - 0437-modulo-fisio-vertical-fisioterapia
  - 0450-fisio-notificar-componente-clinico-classe-ii-anvisa
  - 0093-multi-tenant-isolation-tier-0
---

# Apoio ao diagnóstico de fibromialgia — arquitetura e QMS enxuto

> **Natureza deste documento:** desenho de arquitetura + pesquisa. Nenhum código, nenhum commit.
> Tudo aqui é **proposta** para [W] e para a consultoria regulatória; classe, rito e finalidade
> de uso saem da consulta de enquadramento (ADR 0450 §1, C-00 da etapa 03).

## Contexto — o que li e o que NÃO achei

| Fonte | Situação |
|---|---|
| ADR 0437 §5 (o que é e o que não é SaMD) | lida |
| ADR 0437 §13 (há §13 com 7 emendas; **não existe §13.5 numerado** — o item 5 das emendas é "gráfico de dor e MCID só na visão do profissional") | lida; tratei "§13.5" como essa emenda 5 |
| ADR 0450 (componente clínico classe II separado) | lida |
| **ADR 0457** | **não existe neste checkout** (`ls memory/decisions/ | grep 0457` = vazio). Só a conheço pelas citações do rascunho FHIR (D2 Núcleo do paciente, D3 transferência, D5 Argus, D6 FHIR/RNDS). Onde uso a 0457, é por essas citações — conferir quando ela entrar no `main`. |
| Rascunho `proposals/2026-11-28-transferencia-consentimento-fhir.md` | lido |
| `memory/requisitos/Fisio/SPEC.md` (US-FISIO-060 laudo, US-FISIO-063) + etapa 07 | lidos |
| Código: `Modules/Fisio/Services/Questionarios/PontuacaoQuestionario.php`, `Questionarios.tsx`, testes | lidos (ver achado P0) |

### Achado P0 — o cálculo diagnóstico já existe, fora de fronteira

`PontuacaoQuestionario::acr2016()` (linhas ~164–210) já aplica os limiares do ACR 2016
(`WPI≥7 e SSS≥5` ou `WPI 4–6 e SSS≥9`) e devolve `criterios_acr2016_atendidos = 1|0`.
`Questionarios.tsx:266-268` mostra ao profissional **"Critérios ACR 2016: Sim (...). Informação
para o profissional, não é diagnóstico."** Testes que fixam isso: `Modules/Fisio/Tests/Unit/PontuacaoQuestionarioTest.php:172-204`,
`Modules/Fisio/Tests/Feature/FisioQuestionarioTest.php:216`, `tests/js/fisio-questionarios-fibro.test.tsx:31-46`.

Aplicar um critério diagnóstico publicado e devolver "atende/não atende" é exatamente o tipo de
função que este documento coloca **dentro** do dispositivo. O aviso "não é diagnóstico" não muda
a finalidade de fato. **Não mexi.** Opções para [W]/consultoria: (a) o Fisio passa a mostrar só
WPI, SSS e os três sub-itens como contagem, e o veredito combinado migra para o dispositivo;
(b) manter, se a consultoria enquadrar como "não SaMD" (escore de questionário sem interpretação).
Até decidir, é a função mais exposta do repositório. Pela ADR 0450 §5 ela seria "software legado"
do componente, com documentação feita depois.

### Achado — conflito com a ADR 0450

1. A ADR 0450 §2 lista três funções no componente clínico (câmera com ângulo, sugerir parar/trocar
   exercício, motor de conduta). **Apoio ao diagnóstico de fibromialgia não está na lista.** Entrar
   no mesmo componente ou ser um segundo dispositivo é decisão de finalidade de uso → emenda da 0450.
2. A ADR 0450 §3 manda **base regulatória antes do código regulado** (consultoria → finalidade →
   AFE/RT + QMS RDC 665 → desenvolvimento). Lida ao pé da letra, nem o núcleo de cálculo pode ser
   escrito agora. A §4 permite "protótipo e pesquisa interna". Este documento separa o que é
   **infraestrutura não regulada** (pode já) do que é **código do dispositivo** (só sob plano
   62304 aprovado). Se [W] quiser escrever o núcleo já em modo pesquisa, isso precisa de emenda
   explícita da 0450 §3 — sugiro o texto na §9.

## 1. Pesquisa — o que as normas pedem (resumo com fonte)

| Tema | O que importa para nós | Fonte |
|---|---|---|
| IEC 62304 classes A/B/C | A: nenhuma situação perigosa ou risco aceitável com controles **externos** ao software; B: lesão não grave possível; C: morte/lesão grave. A Amd1:2015 trocou a regra por árvore de decisão que **considera controles de risco externos** (ex.: revisão médica) | [Johner — safety class](https://blog.johner-institute.com/iec-62304-medical-software/safety-class-iec-62304/); [CASRAI — árvore 4.3](https://casrai.org/guides/iec-62304-software-safety-classification) |
| Entregas por classe | Classe B soma arquitetura (5.3) e verificação de integração/sistema (5.5–5.7); C soma projeto detalhado (5.4). Sem classificar, tudo é C. Rascunho da 2ª edição quer só 2 classes | [Johner](https://blog.johner-institute.com/iec-62304-medical-software/safety-class-iec-62304/); [Wikipedia IEC 62304](https://en.wikipedia.org/wiki/IEC_62304) |
| Segregação (5.3.5) | Item de classe menor só se a separação for identificada e verificada; na prática, separar como **sistema de software próprio** evita a discussão | [Johner — segregação](https://blog.johner-institute.com/iec-62304-medical-software/segregation-from-software-components/); [Johner ?p=13715](https://blog.johner-institute.com/?p=13715) |
| Software legado (4.4) | Amd1 criou o caminho para software existente: documentar e analisar risco depois, com justificativa | [CASRAI — IEC 62304](https://www.casrai.org/guides/iec-62304) |
| SOUP | Listar cada componente de terceiro com versão, requisitos funcionais/desempenho, requisitos de hardware/software e lista de anomalias conhecidas (5.3.3, 5.3.4, 7.1.2, 7.1.3, 8.1.2) | [OpenRegulatory — SOUP list](https://openregulatory.com/document_templates/soup-list-software-of-unknown-provenance); [Johner — OTS vs SOUP](https://blog.johner-institute.com/iec-62304-medical-software/off-the-shelf-software-ots-versus-soup/) |
| ISO 14971:2019 | Plano (4.4) + arquivo de gestão de risco (4.5): análise, avaliação, controle verificado, risco residual, benefício-risco, revisão; produção e pós-produção alimentam o arquivo. TR 24971 é o "como" | [IEC webstore 14971](https://webstore.iec.ch/publication/60565); [Greenlight — documentação 14971](https://www.greenlight.guru/blog/risk-management-documentation-iso-14971); [CASRAI — 14971](https://www.casrai.org/guides/iso-14971) |
| IEC 62366-1 | Arquivo de usabilidade: especificação de uso, cenários de uso ligados a perigo, especificação da interface, avaliações formativas e **somativa** com usuários representativos | [IEC 62366-1](https://webstore.iec.ch/publication/21863); [BSI webinar 2026](https://www.bsigroup.com/siteassets/pdf/en/insights-and-media/media/webinars/bsi-md-insight-series-webinar-human-factors-100326-en-gb.pdf) |
| IEC 82304-1 | Norma de **produto** para software de saúde sem hardware: requisitos de uso do produto, validação do produto, identificação e documentos de acompanhamento (IFU), pós-mercado; usa a 62304 para o ciclo de vida | [BSI — 82304-1](https://knowledge.bsigroup.com/products/health-software-general-requirements-for-product-safety); [Greenlight — 82304 vs 62304](https://www.greenlight.guru/blog/iec-82304-vs-iec-62304) |
| DHF/DDF a partir de git/CI | A 62304 exige rastreabilidade, não um universo paralelo de documentos; o registro pode viver no Git/CI | [Greenlight — software DDF](https://www.greenlight.guru/blog/iec-62304-software-dhf); [Stirbu & Mikkonen 2021, arXiv](https://arxiv.org/abs/2110.13034); [MedHarness/dhfkit (PyPI)](https://pypi.org/project/medharness/0.7.0/) |
| QMS enxuto para startup | Templates markdown abertos de 13485/62304/14971/62366; QMS aberto da Tidepool certificado ISO 13485 | [openregulatory/templates](https://github.com/openregulatory/templates); [Tidepool qmsOS](https://www.tidepool.org/blog/tidepools-open-source-qms-gets-iso-13485-certified) |
| Mudança pré-aprovada (PCCP) | FDA (dez/2024): PCCP descreve as modificações planejadas, o **protocolo** de verificação/validação e a **avaliação de impacto**; modificação dentro do plano não exige nova submissão | [Federal Register 2024-28361](https://www.govinfo.gov/content/pkg/FR-2024-12-04/html/2024-28361.htm); [Ropes & Gray](https://ropesgray.com/en/insights/alerts/2024/12/fda-finalizes-guidance-on-predetermined-change-control-plans-for-ai-enabled-device) |
| Anvisa | RDC 657/2022 (SaMD) + RDC 751/2022 (classe e notificação); IFU deve trazer procedimento de atualização e requisitos mínimos; há lista de alterações de notificação de implantação imediata; revisão da 657 com mecanismos para IA anunciada | [RDC 657 (PT)](https://antigo.anvisa.gov.br/documents/10181/5141677/RDC_657_2022_COMP.pdf/d2da154d-bd76-40ba-87ee-3d9baadb5dd3); [Anvisa — alteração de notificação](https://www.gov.br/anvisa/pt-br/setorregulado/regularizacao/produtos-para-saude/notificacao/alteracao-notificacao); [Anvisa na Câmara, 2025](https://www2.camara.leg.br/atividade-legislativa/comissoes/comissoes-permanentes/cssf/apresentacoes-em-eventos/eventos-2025/05-08-2025-audiencia-publica-regulacao-da-inteligencia-artificial-no-setor-saude-beneficios-e-riscos-1/apresentacao-anvisa/view) |

**Limite honesto:** o Brasil **não tem** hoje um PCCP formal na RDC 657. O "envelope" da §8 é um
procedimento **interno** de controle de mudanças que classifica cada mudança contra a lista de
alterações da Anvisa; ele não dispensa petição por si. A consultoria precisa validar a lista.

## 2. Fronteira do dispositivo

### 2.1 Nome e forma

Módulo `Modules/DiagnosticoFibro` (nome provisório), com dois andares:

```
Modules/DiagnosticoFibro/
├── Core/                          ← DISPOSITIVO (sistema de software 62304). PHP puro.
│   ├── Contrato/                  ← interface estável versionada (v1)
│   │   ├── EntradaAvaliacao.php        (DTO imutável: respostas ACR2016/FSQ, data, versão do instrumento)
│   │   ├── SugestaoDiagnostica.php     (DTO imutável: resultado + explicação + avisos + versões + hashes)
│   │   └── AlgoritmoDiagnostico.php    (interface: avaliar(EntradaAvaliacao): SugestaoDiagnostica)
│   ├── Algoritmos/
│   │   └── CriteriosAcr2016V1.php      (regra determinística; limiares são constantes do código)
│   ├── Apresentacao/
│   │   └── TextoDaSugestao.php         (frases fixas e o aviso "uso investigacional" — fonte única do texto exibido)
│   ├── Validacao/ValidadorEntrada.php  (completude, faixas, versão de instrumento aceita)
│   ├── Hash/Canonicalizador.php        (JSON canônico RFC 8785 → sha256)
│   └── VERSION                         (semver do dispositivo, ex. 1.0.0)
├── Resources/js/Regulado/          ← DISPOSITIVO (só exibição)
│   └── SugestaoDiagnostica.tsx         (renderiza SugestaoDiagnostica tal como veio; zero lógica)
├── Entities/  Http/  Jobs/  Database/  Providers/  Routes/  Config/   ← FORA (adaptador Laravel)
└── Tests/
    ├── Referencia/                 ← suíte congelada (casos de referência; §8)
    └── Arquitetura/                ← testes de fronteira (§2.4)
```

Por que PHP puro no `Core`: segregação verificável sem processo separado (sem `Illuminate\*`, sem
banco, sem rede, sem relógio do sistema — a data entra no DTO). A segregação vira teste, não
promessa. Se a consultoria exigir deploy realmente separado (ADR 0450 §2 fala em "versão e deploy
próprios"), o `Core/` vira pacote composer `path` com tag própria **sem mudar uma linha** — por
isso ele nasce sem dependência do app.

### 2.2 O que fica dentro × fora

| Dentro do dispositivo | Fora (ERP comum, muda livre) |
|---|---|
| `Core/**` (cálculo, validação de entrada, texto da sugestão, hash, versão) | telas em volta, navegação, permissões, menus |
| `Resources/js/Regulado/SugestaoDiagnostica.tsx` | formulário de questionário (é do Fisio/Núcleo), PDF do laudo, relatórios |
| tabela `dfib_sugestoes` (registro auditável) — **schema** dentro, dados são do tenant | integrações (Núcleo FHIR, WhatsApp, portal), filas, notificações |
| `Config/regulado.php`: lista de versões de algoritmo **liberadas** (não os limiares) | flags por empresa (`dfib_config`), textos de marketing, ajuda |
| rotulagem/IFU em `memory/requisitos/DiagnosticoFibro/qms/rotulagem/` | tudo de `Modules/Fisio`, `Modules/NucleoPaciente`, Associações |

### 2.3 Contrato de entrada e saída

**Entrada** (só o adaptador monta): `EntradaAvaliacao { instrumento: 'acr2016'|'fsq-br', versao_instrumento, respostas{1..25}, data_avaliacao, origem: 'fisio'|'nucleo-fhir', origem_ref_hash }`.
- Vinda do Núcleo: um `QuestionnaireResponse` FHIR aceito na caixa de entrada da empresa
  (rascunho FHIR D2/D3, `np_recursos_fhir` com `origem_envio_id`). O adaptador converte; o `Core`
  nunca lê tabela. Resposta **pendente de aceite** não entra (evita avaliar dado de outro paciente
  — risco já nomeado no rascunho §6).
- Vinda do Fisio: `fisio_questionnaires` da própria empresa, via contrato que o Fisio implementa
  (mesmo padrão "adaptador no dono" do rascunho D4).

**Saída**: `SugestaoDiagnostica { resultado: 'criterios_atendidos'|'criterios_nao_atendidos'|'entrada_insuficiente', explicacao: {wpi, sss, generalizada, duracao}, texto (de TextoDaSugestao), algoritmo: 'acr2016', versao_algoritmo: '1.0.0', versao_dispositivo, modo: 'pesquisa'|'producao', entrada_sha256, saida_sha256 }`.
Ela **nunca** é diagnóstico: grava como `pendente_assinatura`; só o médico (`CRM` no perfil, permissão `diagnosticofibro.assinar`) confirma, discorda (com motivo obrigatório) ou descarta. O
diagnóstico que vai ao prontuário/laudo (US-FISIO-060 campo "diagnóstico por laudo ACR 2016") é o
**registrado pelo médico**, com link para a sugestão.

### 2.4 Impedir uso por fora (testes de arquitetura, Pest)

Arquivo `tests/Feature/Architecture/DiagnosticoFibroFronteiraTest.php` (`@group architecture`),
no idioma de `DependencyDirectionTest.php` (sem dependência nova):

1. **Core puro:** nenhum arquivo em `Modules/DiagnosticoFibro/Core/**` contém `use Illuminate\`, `use App\`, `use Modules\` (exceto `Modules\DiagnosticoFibro\Core\`), `DB::`, `now(`, `config(`, `env(`, `Http::`, `file_get_contents`.
2. **Só o adaptador chama o Core:** varrer `app/` e `Modules/` inteiros; qualquer referência a `Modules\DiagnosticoFibro\Core\Algoritmos\` fora de `Modules/DiagnosticoFibro/Services/ServicoSugestao.php` reprova.
3. **Ninguém reimplementa o limiar:** fixture que procura a combinação dos limiares do ACR fora do Core (string `>= 7` junto de `>= 5` e `sss`) — ⚠️ **FP não medido**; nasce advisory e só vira bloqueio com FP medido (regra "LIGUE A MÁQUINA" item 4). O `PontuacaoQuestionario` atual é o primeiro hit e entra na baseline até a decisão do achado P0.
4. **Componente regulado só importado por uma tela:** `grep` de `Regulado/SugestaoDiagnostica` em `resources/js` + `Modules/*/Resources/js` = só a página do módulo.
5. **Sem cross-tenant:** `DiagnosticoFibroIsolamentoTest` (tenant 98 × 99, ADR 0358): sugestão de 98 invisível para 99; job recebe `$businessId` no construtor (ADR 0093 G3).

## 3. Modos de operação por empresa

Tabela `dfib_config` (`business_id`, `modo` enum `desligado|pesquisa|producao`, `versao_algoritmo`,
`estudo_id` nullable, `ligado_por`, `ligado_em`, `texto_aceite_versao`). Ativação **só pelo
superadmin** via pacote (Camada 1, proibicoes §Multi-tenant — nunca hardcode de `business_id`).

| Modo | Pré-condição verificada em código | O que muda na tela | Quem libera |
|---|---|---|---|
| `desligado` (default) | — | nada; rotas do módulo devolvem 404 | — |
| `pesquisa` | `estudo_id` aponta para estudo do Fisio com parecer CEP registrado (`Modules/Fisio/Services/Pesquisa/EstudoService.php`) e paciente com TCLE vigente | faixa fixa "USO INVESTIGACIONAL — não usar para decisão clínica" vinda de `TextoDaSugestao`; sugestão não vai para laudo/PDF | [W] + pesquisador responsável |
| `producao` | `Config/regulado.php` lista a versão como `liberada_producao` **e** variável `DFIB_NOTIFICACAO_ANVISA` preenchida (nº da notificação) | sugestão pode ser citada no laudo, assinada pelo médico | [W] após notificação valer |

`versao_algoritmo` precisa estar em `Config/regulado.php` com o estado certo para o modo; versão
não listada = recusa (fail-closed). Como isso deixa o projeto seguir: o módulo nasce `desligado`
para todos; Fisio, Núcleo, Associações e o ERP não dependem dele (dependência só de
`DiagnosticoFibro → Fisio/Núcleo`, nunca o inverso).

## 4. Classe IEC 62304 provável

**Trabalho com B; A é defensável.**
- Perigo: sugestão errada. Falso positivo → rótulo de fibromialgia indevido, carteira CIPF, investigação de outra doença deixada de lado. Falso negativo → atraso diagnóstico. Nenhum dos dois leva a morte/lesão grave por si.
- Controle externo: o médico decide sempre, com a explicação (WPI, SSS, sub-itens) à vista. Pela Amd1, controle externo conta na árvore 4.3 → argumento para **A**.
- Por que trabalhar com **B**: o controle externo depende de o médico de fato revisar (viés de automação); auditor pode não aceitar. A diferença prática de A→B para nós é pequena: arquitetura documentada (5.3), testes de integração/sistema registrados (5.5–5.7), SOUP com requisitos. Quase tudo já sai do repo (§5).
- O que muda no processo em B: plano de desenvolvimento, arquitetura com interfaces, especificação de requisitos de software, verificação de unidade com critério de aceite, integração e sistema registrados, SOUP com requisitos e anomalias, gestão de problemas, release com anomalias residuais listadas.
- Se a etapa 2 (IA) entrar, reavaliar — modelo opaco enfraquece o controle externo.

## 5. Rastreabilidade para o dossiê (aproveitando o que existe)

### 5.1 Mapeamento repo → norma

| Exigência | O que já existe no repo | Como vira evidência |
|---|---|---|
| Necessidades do usuário / requisitos de produto (82304 §4) | `SPEC.md` com `US-*` | US com prefixo `US-DFIB-*`, campo novo `**Requisito regulado:** RQ-DFIB-NNN` |
| Requisitos de software (62304 5.2) | casos `UC-*` em `.casos.md` | cada `RQ-SW-DFIB-NNN` vira um UC; gate `casos-gate` (required) já exige teste citando o UC |
| Risco → controle (14971) | nada | `qms/risco/analise.yml`: `PERIGO-NN → causa → controle → RQ-SW-*` |
| Verificação (62304 5.5–5.7) | Pest no CI citando UC; JUnit por lane | `junit` + `casos:report` exportados por release |
| Validação (82304 §6, 62366 somativa) | — | protocolo + relatório assinados em `qms/validacao/` |
| Controle de configuração / mudança (62304 §8, 13485 7.3.9) | git, PR, ADR, branch protection | PR com label `dispositivo` + registro em `qms/mudancas/` (§8) |
| Gestão de problemas (62304 §9) | tasks MCP | task com tag `dfib-problema`, exportada por release |

### 5.2 Pasta proposta

```
memory/requisitos/DiagnosticoFibro/
├── SPEC.md  SCOPE.md  BRIEFING.md          (padrão do repo)
└── qms/
    ├── 00-finalidade-de-uso.md             ← FALTA (decisão [W]+consultoria; fixa classe)
    ├── plano-desenvolvimento-62304.md      ← FALTA
    ├── classificacao-seguranca.md          ← FALTA (§4 vira este doc)
    ├── arquitetura.md                      ← FALTA (deriva da §2; diagrama + interfaces + segregação)
    ├── requisitos/requisitos-software.yml  ← FALTA (RQ-SW-*; UC aponta pra cá)
    ├── risco/plano-gestao-risco.md         ← FALTA (critérios de aceitabilidade)
    ├── risco/analise.yml                   ← FALTA
    ├── risco/relatorio-risco.md            ← FALTA (por release)
    ├── soup/soup-list.yml                  ← FALTA (gerada de composer.lock/package-lock só para o que o Core e o componente usam — hoje: PHP 8.4, React 19; o Core puro reduz a lista)
    ├── verificacao/plano-verificacao.md    ← FALTA
    ├── verificacao/casos-referencia/       ← FALTA (CSV congelado + sha256; §8)
    ├── validacao/plano-validacao-clinica.md  ← FALTA (RDC 548/2021; liga ao estudo CEP da etapa 07)
    ├── usabilidade/arquivo-usabilidade.md  ← FALTA (62366-1: especificação de uso, cenários, formativa, somativa)
    ├── rotulagem/ifu.md                    ← FALTA (finalidade, limitações, procedimento de atualização, requisitos mínimos — RDC 657)
    ├── mudancas/                           ← registro CR-DFIB-NNNN.md por mudança no núcleo (§8)
    ├── releases/                           ← dossiê gerado por versão (§5.3)
    └── pos-mercado/plano-vigilancia.md     ← FALTA (§6)
```

Procedimentos de empresa (ISO 13485/RDC 665: controle de documentos, CAPA, reclamações,
tecnovigilância, auditoria interna, revisão pela direção, fornecedores) **não** moram no módulo:
`memory/qms/` na raiz, partindo dos templates abertos da OpenRegulatory (markdown, licença a
respeitar). Atenção: `memory/` tem regra append-only só para ADR/handoff; documento controlado de
QMS precisa de versão + aprovação — usar frontmatter `versao`, `aprovado_por`, `aprovado_em` e
**não** valores em R$.

### 5.3 Dossiê gerado, não escrito

Script `scripts/qms/dossie-release.mjs --modulo DiagnosticoFibro --versao 1.0.0` (forward-only,
advisory): junta `requisitos-software.yml` × `analise.yml` × UCs × JUnit do CI do commit da tag ×
`soup-list.yml` → `qms/releases/1.0.0/matriz-rastreabilidade.md` + `anomalias-residuais.md`.
Falha (exit 1) se: RQ sem UC, UC sem teste verde, PERIGO sem controle verificado, SOUP sem versão.
Exit 2 se não conseguir medir (JUnit ausente) — nunca verde mudo (§5 2026-07-29).
O dossiê é **evidência**, não substitui a assinatura humana (ADR 0450 §5).

## 6. Registro auditável e vigilância pós-mercado

Tabela `dfib_sugestoes` (append-only, trigger recusa UPDATE/DELETE, padrão `ponto_marcacoes`):
`id, business_id (FK, índice), paciente_id, origem, origem_ref_hash, entrada_json, entrada_sha256,
saida_json, saida_sha256, algoritmo, versao_algoritmo, versao_dispositivo, git_sha, modo, criado_em`.

Tabela `dfib_decisoes` (append-only): `sugestao_id, business_id, medico_user_id, crm, decisao
enum concorda|discorda|descarta, motivo (obrigatório em discorda), diagnostico_registrado (CID),
decidido_em`. Correção = nova linha.

Reprodutibilidade: re-executar `entrada_json` na mesma `versao_algoritmo` tem que dar o mesmo
`saida_sha256` — isso é um teste (`DfibReprodutibilidadeTest`) e um comando de auditoria
(`dfib:reproduzir {sugestao_id}`).

Vigilância: comando agendado `dfib:discordancia-relatorio` (por empresa, job com `$businessId`)
calcula taxa de discordância por versão e por motivo; acima de limiar definido no plano de
vigilância abre task `dfib-problema` (o brief lê tasks; `Log::error` sozinho não é cobrança —
§5 2026-08-08). Discordâncias alimentam `qms/pos-mercado/` e a análise de risco a cada release.
Agregado anônimo cross-tenant só com base legal definida (LGPD; ADR 0457 D4 conforme citado) —
pendência para [E]/consultoria.

## 7. Etapa 2 — IA sem reabrir a etapa 1

- A interface `AlgoritmoDiagnostico` é a tomada. A regra ACR (`CriteriosAcr2016V1`) **continua
  sendo o comparador** e continua rodando ao lado.
- Modelo entra como `Algoritmos/ModeloXV1.php` em modo `pesquisa` (shadow): grava a própria
  sugestão em `dfib_sugestoes` com `algoritmo=modelo-x`, **não exibe** ao médico. Isso não altera a
  etapa 1 nem seus casos de referência.
- Conjunto de validação congelado: `qms/verificacao/conjunto-validacao-ia/` com hash do manifesto;
  nenhum dado dele usado em treino; troca do conjunto = nova versão do plano.
- Monitoramento: concordância modelo × médico × regra por versão; deriva de distribuição das entradas.
- **Exibir IA ao médico reabre a avaliação** (nova finalidade/risco; ver §8.5). O que ela não
  reabre é o código e os testes da etapa 1.

## 8. Requisito do dono: "não precisar revalidar a cada ajuste"

> [W] 2026-11-28 18:26: *"Faça de forma que o módulo não precise ser revalidado novamente caso
> precise de ajuste."*

Tradução honesta: **toda** mudança no dispositivo precisa ser verificada — isso a norma não deixa
pular. O que dá para garantir é que (a) quase tudo que vai mudar **fica fora** do dispositivo, e
(b) mudança dentro do envelope é verificada **por máquina**, registrada no QMS e **não vira nova
petição nem validação clínica**. A consultoria confirma a lista de alterações que a Anvisa aceita
sem petição.

### 8.1 Núcleo regulado mínimo e estável

Regulado = `Modules/DiagnosticoFibro/Core/**` + `Resources/js/Regulado/**` + migrations de
`dfib_sugestoes`/`dfib_decisoes` + `Config/regulado.php` + `qms/rotulagem/ifu.md`.
Tudo isto vive atrás do contrato `Core/Contrato/*` versionado (`CONTRATO_VERSAO = 1`). O resto do
módulo (telas, filtros, relatórios, notificações, integrações FHIR, permissões) muda sem tocar o
dispositivo. Mudar o contrato = versão maior → fora do envelope.

### 8.2 Configuração/conteúdo × algoritmo

| É algoritmo (dentro, código, envelope ou reabertura) | É configuração/conteúdo (fora, muda livre) |
|---|---|
| limiares WPI/SSS, regra de dor generalizada, duração ≥3 meses | qual empresa tem o módulo e em que modo |
| mapeamento item→região do instrumento | textos de ajuda, títulos de tela, ordem de colunas |
| frase do resultado e aviso investigacional (`TextoDaSugestao`) | modelos de e-mail/WhatsApp, PDF do relatório gerencial |
| versões de instrumento aceitas | integrações (FHIR, portal), filas, cron |
| quais versões estão liberadas (`Config/regulado.php`) | permissões de quem vê a tela (quem **assina** é regulado) |

Regra: **limiar nunca é configuração editável por empresa.** Se algum dia for, vira parte do
algoritmo validado com faixa permitida declarada no plano.

### 8.3 Envelope de mudanças pré-aprovadas

Escrito em `memory/requisitos/DiagnosticoFibro/qms/envelope-mudancas.md` (aprovado uma vez, com a
consultoria). Cada tipo tem verificação automática obrigatória:

| Tipo | Exemplos | Verificação exigida (CI) | Registro |
|---|---|---|---|
| **T0 — fora do núcleo** | tela, relatório, integração, texto de ajuda | gates normais do repo | nenhum no QMS |
| **T1 — refatoração sem efeito** | renomear variável, extrair método, atualizar PHP patch | `DfibCasosReferenciaTest` (**saída idêntica**, byte a byte do `saida_sha256`, em 100% dos casos) + `DfibReprodutibilidadeTest` + `DiagnosticoFibroFronteiraTest` + análise estática do Core sem regressão | `qms/mudancas/CR-DFIB-NNNN.md` gerado, tipo T1, risco "sem impacto" |
| **T2 — correção de defeito** | erro de borda que a suíte não cobria | T1 + caso novo na suíte que **reprova antes e passa depois** (bite-test registrado) + revisão de risco (o caso altera algum PERIGO?) + release note | CR tipo T2; problema 62304 §9 ligado; Anvisa: correção sem mudança de finalidade — confirmar com consultoria |
| **T3 — SOUP** | atualizar biblioteca usada pelo Core/componente | T1 + `soup-list.yml` atualizada + anomalias conhecidas da nova versão revisadas | CR tipo T3 |
| **T4 — texto regulado** | redação da frase do resultado/IFU sem mudar sentido | T1 + revisão de usabilidade formativa curta registrada + `DfibTextoRotulagemTest` (texto exibido = IFU) | CR tipo T4; avaliar se rotulagem exige alteração de notificação |

Fora do envelope (vai para §8.5): qualquer mudança que **altere a saída** de algum caso de referência
sem ser T2, novo instrumento, nova população, novo algoritmo, mudança do contrato.

**Suíte de casos de referência congelada** (`qms/verificacao/casos-referencia/acr2016-v1.csv` +
`MANIFESTO.sha256`): casos de fronteira de todos os limiares (WPI 3/4/6/7, SSS 4/5/8/9, região
axial fora da generalizada, duração 0/1, entradas incompletas, faixas inválidas), mais casos
clínicos anonimizados da validação. Teste `Modules/DiagnosticoFibro/Tests/Referencia/DfibCasosReferenciaTest.php`
falha se o CSV mudar sem o manifesto mudar, e se qualquer saída divergir. Mudar o manifesto exige
label `dfib-referencia-W` (decisão [W] + RT), checada pelo gate.

### 8.4 Gate de CI que classifica o PR

Workflow `.github/workflows/dfib-dispositivo-gate.yml` + script `scripts/qms/dfib-classifica-pr.mjs`
(com `--selftest` e fixture boa/ruim).

- **Sempre roda** (sem `paths:`, `types` inclui `synchronize`) — senão não pode virar required
  (`required-always-run.mjs`). Base = `HEAD^1` do merge ref, nunca `pull_request.base.sha` (§5 2026-09-15).
- Classifica pelo **diff** contra a lista de caminhos regulados (§8.1, lida de
  `qms/caminhos-regulados.txt` — fonte única, também usada pelo teste de arquitetura).
- Não toca caminho regulado → `T0`, sai 0, imprime "fora do dispositivo".
- Toca → exige no mesmo PR: (1) `qms/mudancas/CR-DFIB-NNNN.md` novo com `tipo: T1..T4`, versão
  nova em `Core/VERSION` coerente com o tipo (patch para T1/T2/T3, minor para T4); (2) os testes da
  §8.3 do tipo declarado verdes **no head** (lê JUnit do job da lane, não a conclusão do check);
  (3) se o manifesto de referência mudou, label `dfib-referencia-W`. Falta algo → exit 1 com a
  lista. Não conseguiu ler o JUnit → exit 2 (não verde mudo).
- Saída do tipo "fora do envelope" (saída de referência mudou sem T2, contrato mudou) → exit 1
  com mensagem "REABRE AVALIAÇÃO — ver §8.5"; não há label que libere isso no gate.
- Nasce **advisory** (ADR 0275); promoção a required é flip [W] após mordida provada (ADR 0336).
- Lane Pest: `Modules/DiagnosticoFibro/Tests/**` registrados no `phpunit.xml` **e** na allowlist
  da lane (§5 2026-08-02/08-12 — registro não é execução; conferir o contador subir).

### 8.5 O que inevitavelmente reabre a avaliação

1. Mudar a **finalidade de uso** (ex.: de "apoio ao médico" para "triagem pelo paciente", outra doença, outra população, uso sem médico).
2. **Exibir IA** ao profissional (etapa 2 fora de shadow) ou trocar a regra por modelo.
3. Novo instrumento ou nova versão de instrumento (ex.: trocar FSQ-Br por outra validação).
4. Mudar o contrato (versão maior) ou o significado de `resultado`.
5. Mudança que altera saída de caso de referência sem ser correção de defeito documentada.
6. Mudança de classe de segurança ou de risco residual além do aceitável no plano de risco.
7. O que a Anvisa listar como alteração com petição (confirmar na consultoria).

## 9. Quebra em PRs (≤300 linhas), ordem e o que dá para fazer JÁ

| # | Entrega | Já? | Testes/aceite |
|---|---|---|---|
| 1 | Este session log (pesquisa) | ✅ feito | — |
| 2 | ADR proposta "Apoio ao diagnóstico de fibromialgia como dispositivo separado" + emenda da 0450 (§2 inclui a função; §3 permite núcleo em modo pesquisa sob plano 62304) | **JÁ** (só texto; merge [W] = decisão) | — |
| 3 | `qms/` esqueleto: finalidade (rascunho), classificação, plano de desenvolvimento, plano de risco, envelope de mudanças, `caminhos-regulados.txt` | **JÁ** (documento, não código regulado) | `memory-schema-gate` verde |
| 4 | `scripts/qms/dfib-classifica-pr.mjs` + workflow advisory + `--selftest` | **JÁ** (ferramenta de processo, fora do dispositivo) | fixture: PR só-tela → T0; PR no Core sem CR → exit 1; JUnit ausente → exit 2 |
| 5 | Esqueleto `Modules/DiagnosticoFibro` (8 peças do RUNBOOK-criar-modulo), `dfib_config` (modos), sem Core | **JÁ** | `DiagnosticoFibroIsolamentoTest` 98×99; módulo desligado = 404 |
| 6 | `dfib_sugestoes` + `dfib_decisoes` append-only com triggers | após PR 2 | UPDATE/DELETE recusados; `business_id` FK |
| 7 | `Core/Contrato` + `ValidadorEntrada` + `Canonicalizador` | após emenda 0450 §3 (código do dispositivo) | unidade: entrada incompleta → `entrada_insuficiente`; hash estável |
| 8 | `CriteriosAcr2016V1` + `TextoDaSugestao` + suíte de referência congelada | após PR 7 | `DfibCasosReferenciaTest` 100% |
| 9 | `DiagnosticoFibroFronteiraTest` (regras 1, 2, 4 bloqueando; 3 advisory) | após PR 8 | cada regra com fixture que morde |
| 10 | Adaptador Fisio → `EntradaAvaliacao` + `ServicoSugestao` + job | após PR 8 | sugestão gravada `pendente_assinatura`; modo pesquisa exige estudo CEP |
| 11 | `SugestaoDiagnostica.tsx` (Regulado) + tela de assinatura do médico | após PR 10 | discordar sem motivo = 422; faixa investigacional visível no modo pesquisa |
| 12 | Adaptador Núcleo FHIR (`QuestionnaireResponse` aceito) | quando o NucleoPaciente PR 4/9 do rascunho estiver no `main` | pendente de aceite não gera sugestão |
| 13 | `dfib:reproduzir`, `dfib:discordancia-relatorio` | após PR 11 | reprodutibilidade = mesmo hash |
| 14 | `scripts/qms/dossie-release.mjs` | após PR 9 | RQ sem UC → exit 1 |
| 15 | Decisão do achado P0 (Fisio deixa de exibir veredito ACR combinado, ou mantém com parecer) | decisão [W]/consultoria | contrato atualizado nos 3 testes citados no §0 |

Produção (`modo=producao`) só depois de: consultoria + finalidade + AFE/RT + QMS RDC 665 +
validação clínica + usabilidade somativa + notificação (ADR 0450 §3). Nada disso bloqueia os PRs 2–5.

## 10. Critérios de aceite verificáveis por teste

1. `DiagnosticoFibroFronteiraTest`: Core sem `Illuminate\`/`App\`/`DB::`/`now(`; só `ServicoSugestao` referencia `Core\Algoritmos`.
2. `DiagnosticoFibroIsolamentoTest`: sugestão/decisão de 98 = 0 linhas visíveis para 99; job sem `$businessId` não compila (assinatura).
3. `DfibModosTest`: `desligado` → 404; `pesquisa` sem estudo CEP → recusa; `producao` sem versão `liberada_producao` ou sem `DFIB_NOTIFICACAO_ANVISA` → recusa; versão não listada → recusa.
4. `DfibCasosReferenciaTest`: 100% dos casos com saída e `saida_sha256` iguais aos congelados; CSV alterado sem manifesto → falha.
5. `DfibReprodutibilidadeTest`: reexecutar `entrada_json` gravada → mesmo `saida_sha256`.
6. `DfibRegistroImutavelTest`: UPDATE/DELETE em `dfib_sugestoes`/`dfib_decisoes` → exceção do trigger.
7. `DfibAssinaturaTest`: sugestão nasce `pendente_assinatura`; só usuário com `diagnosticofibro.assinar` e CRM decide; `discorda` sem motivo → 422; laudo só cita diagnóstico **decidido**.
8. `DfibTextoRotulagemTest`: frase exibida = `TextoDaSugestao` = trecho marcado em `qms/rotulagem/ifu.md`; modo pesquisa mostra "USO INVESTIGACIONAL".
9. `dfib-classifica-pr.mjs --selftest`: T0/T1/T2/T3/T4 e "fora do envelope" classificados certo; JUnit ausente → exit 2; mutação que remove a exigência de CR faz o selftest cair.
10. `DfibEntradaNucleoTest`: `QuestionnaireResponse` pendente de aceite não gera sugestão; aceito gera com `origem=nucleo-fhir` e `origem_ref_hash` igual ao `sha256` do envio.

## 11. Pendências para [W] / consultoria

- ADR 0457 entrar no `main` (citada, não encontrada).
- Achado P0 (§0): destino do veredito ACR combinado no Fisio.
- Emenda da ADR 0450: incluir a função e decidir se o núcleo pode ser escrito em modo pesquisa antes do QMS completo.
- Um dispositivo só (componente clínico da 0450) ou dois (câmera/conduta × diagnóstico).
- Classe 62304 final (A × B) e lista de alterações da Anvisa sem petição, para fechar o envelope.
- Licença do FSQ-Br/ACR para software (etapa 07 marca "a conferir").
- Base legal para agregado anônimo de discordâncias entre empresas.
