---
slug: guia-do-sistema
title: "Guia do Sistema — mapa do oimpresso + como usar (Claude Code)"
type: guide
authority: canonical
lifecycle: ativo
version: "1.9.0"
maintained_by: wagner
last_updated: "2026-12-08"
related:
  - 0094-constituicao-v2-7-camadas-8-principios
  - 0121-oimpresso-modular-especializado-por-vertical
  - 0062-separacao-runtime-hostinger-ct100
  - 0330-mapa-dos-niveis-estado-real-2026-07-constituicao
  - 0334-modelo-3-camadas-invariante-anti-atrofia-inteligencia-negocio
pii: false
---

# Guia do Sistema — oimpresso

<!-- documentation-entrypoint: route:produto-operacao -->

> 🧭 Este guia é a **leitura humana** do sistema, publicada em [`https://oimpresso.com/documentacao`](https://oimpresso.com/documentacao) para usuários autenticados. Para o **retrato gerado** (estado vivo de módulos, gates required, workflows, ADRs) veja [`reference/PAINEL-SISTEMA.md`](reference/PAINEL-SISTEMA.md) (via `system-map.mjs`).

> **Pra quem:** Wagner e time, depois de escolher a rota **produto/operação** no [`README.md` da raiz](../README.md). Este guia explica o sistema numa página e aponta como operá-lo com agentes de IA.
>
> **Regra de ouro deste doc:** ele é um **mapa que aponta pras fontes vivas** — não copia o detalhe (detalhe copiado apodrece). Se um número/estado aqui divergir da fonte linkada, **a fonte manda**.
>
> **Estado VIVO (cycle, tasks, brief) nunca vem daqui** — vem das tools MCP: `brief-fetch`, `my-work`, `cycles-active`.

---

## PARTE A — O PRODUTO (o que é o oimpresso)

### A1. Em uma frase

ERP brasileiro **multi-tenant**, **modular especializado por vertical**: um **núcleo comum** (multi-tenant + Jana IA + Financeiro + NFe) que serve qualquer PME BR, e **módulos verticais** (`Modules/<Vertical>`) que aprofundam onde há cliente real. Construído sobre UltimatePOS v6. — [why-oimpresso.md](why-oimpresso.md) · [ADR 0121](decisions/0121-oimpresso-modular-especializado-por-vertical.md)

### A2. As camadas (mental model)

```mermaid
flowchart TB
    G["<b>GOVERNANÇA</b><br/>Constituição v2 · ADRs · Skills · Trust Tiers<br/><i>as leis</i>"]
    V["<b>VERTICAIS</b><br/>Vestuário ✅ · ComunicacaoVisual 🟡 · OficinaAuto 🟡<br/><i>produto vendável por setor</i>"]
    N["<b>NÚCLEO</b><br/>Jana IA · Financeiro · NFe/NFSe · Repair (OS)<br/>RecurringBilling · PaymentGateway · FSM Pipeline<br/><i>comum a todos</i>"]
    K["<b>KERNEL</b><br/>UltimatePOS (Connector, Superadmin) + business_id<br/><i>base multi-tenant</i>"]

    G --> V --> N --> K

    classDef topo fill:#F0EBFC,stroke:#6D4FD1,stroke-width:2px,color:#17151E
    classDef meio fill:#F3F1F7,stroke:#8B8598,color:#17151E
    classDef base fill:#EAE7F0,stroke:#736E80,color:#17151E
    class G topo
    class V,N meio
    class K base
```

Camada de cima **herda** da de baixo e **nunca contradiz**. Detalhe canônico (arc42, 30+ módulos, trust level, runtime C4): **[governance/ARCHITECTURE.md](governance/ARCHITECTURE.md) — comece por aí pra o mapa técnico.**

### A3. Stack canônica (resumo — fonte: [what-oimpresso.md](what-oimpresso.md))

- **Laravel 13.6 + PHP 8.4** · **MySQL** · **Inertia v3 + React 19 + Tailwind 4** · **Pest v4**
- **nWidart Modules** (`Modules/<Nome>/`) — lista viva em [reference/PAINEL-SISTEMA.md](reference/PAINEL-SISTEMA.md) §"Módulos & verticais" (derivada da árvore; quantos são = `git ls-tree -d --name-only HEAD Modules/ | wc -l`)
- **IA:** `laravel/ai` (camada A) + Agents próprios Jana (camada B) + memória Meilisearch (camada C) — [ADR 0035](decisions/0035-stack-ai-canonica-wagner-2026-04-26.md)

### A4. Onde roda (Tier 0 IRREVOGÁVEL — [ADR 0062](decisions/0062-separacao-runtime-hostinger-ct100.md))

| Ambiente | O que roda | ⛔ Nunca |
|---|---|---|
| **Hostinger** (shared) | ERP web + `git pull` de deploy | daemons, `laravel/octane`, `laravel/mcp`, testes pesados |
| **CT 100 Proxmox** (tailscale) | FrankenPHP + Centrifugo + Meilisearch + **MCP server** + Ollama embedder + Vaultwarden + **testes/PHPStan** | — |
| **GitHub `origin/main`** | fonte de verdade do código + `memory/` | — |

Acesso/deploy detalhado: [reference/INFRA-ACESSO-CANON.md](reference/INFRA-ACESSO-CANON.md). **O desenho** desse runtime — quem fala com quem, num diagrama C4-Container em Mermaid, versionado e revisável em PR — é o **§1-bis** de [governance/ARCHITECTURE.md](governance/ARCHITECTURE.md). Fica lá e não é copiado pra cá **de propósito**: diagrama duplicado drifta do original em silêncio, e o de lá já carrega uma contagem de módulos que envelheceu — um segundo exemplar só multiplicaria o problema.

### A5. Verticais — estado (fonte: [why-oimpresso.md](why-oimpresso.md))

| Vertical | CNAE | Status | Cliente piloto |
|---|---|---|---|
| **Vestuario** | 4781-4/00 | ✅ em produção | **ROTA LIVRE** (Larissa, `business_id=4`, 99% do volume) |
| **ComunicacaoVisual** | 1813-0/01 | 🟡 em construção | 6 candidatos OfficeImpresso |
| **OficinaAuto** | 4520-0/01 | 🟡 piloto LIVE (prod biz=164) | Martinho (mecânica pesada, ~91 veículos) — é **reparo/mecânica**, nunca locação ([ADR 0265](decisions/0265-oficina-reparo-erradica-locacao.md)) |

> ROTA LIVRE não é exceção — é o **caso piloto validado em prod há 2+ anos**. Teste automatizado usa o tenant **fictício biz=98**, nunca biz=4 do cliente e nem mais biz=1 (que é a WR2, empresa real) — [ADR 0358](decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md). Smoke fiscal manual contra SEFAZ homologação segue em biz=1 (certificado do próprio [W]).

### A5b. Plataforma de saúde — fibromialgia e dor crônica (fonte: [ADR 0485](decisions/0485-mapa-dos-modulos-da-plataforma-de-saude-emenda-0457.md))

Produto à parte do ERP, vendido como **VivaFibro** (paciente, associação, profissional) e **AdvPerícia** (advogado). São 16 módulos em quatro camadas, cada conceito com um dono só:

| Camada | Módulos | Dono de |
|---|---|---|
| Paciente | NucleoPaciente | cadastro único, consentimento, envio do histórico entre empresas, casca do app do paciente |
| Cuidado (menu SAÚDE) | LinhaCuidado + Medicina, Fisio, Psicologia, Nutricao, TerapiaOcupacional, EducacaoFisica, ServicoSocial + DiagnosticoFibro + Clinica | plano, equipe, escalas comuns e dossiê do paciente (LinhaCuidado); ficha e sigilo de cada profissão no módulo dela |
| Rede (menu REDE) | Associacoes, Captacao, Direitos | associação e associados; recursos e prestação de contas; direitos e pedidos do paciente |
| Jurídico | Juridico | o escritório do advogado e a peça "Dossiê da perícia" |

Onde fica cada coisa do AdvPerícia: requisitos em `memory/requisitos/Juridico/` (SPEC, LOTE-J2 e o conhecimento de domínio em CONHECIMENTO-FIBROMIALGIA.md, base das análises de IA) e as telas em `prototipo-ui/cowork/Wagner/prototipos/advpericia/`. O Artefato de design e o documento de produto servem para ver e comentar; a fonte é o git (ADR 0438).

Antes de criar tela, serviço ou tabela nesses módulos, ache o dono do conceito na tabela da ADR 0485. Conceito novo entra numa linha de lá; se não couber, é emenda à ADR, não um segundo dono.

### A6. Peças transversais que vale conhecer

- **Jana IA** — copiloto conversacional com memória persistente ([Modules/Jana](../Modules/Jana/), skill `jana-arch`)
- **FSM Pipeline** — toda mudança de estado de Venda/OS passa por [`app/Domain/Fsm/Services/ExecuteStageActionService.php`](../app/Domain/Fsm/Services/ExecuteStageActionService.php) ([ADR 0143](decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md)); UPDATE direto em `current_stage_id` é bloqueado pelo trait [`app/Domain/Fsm/Concerns/GuardsFsmTransitions.php`](../app/Domain/Fsm/Concerns/GuardsFsmTransitions.php)
- **MCP server** (`mcp.oimpresso.com`) — expõe conhecimento canônico do `memory/` como tools ([ADR 0053](decisions/0053-mcp-server-governanca-como-produto.md)). O servidor é [`Modules/Jana/Mcp/OimpressoMcpServer.php`](../Modules/Jana/Mcp/OimpressoMcpServer.php), e a rota que o monta está **dentro de um `if`**: sem `mcp.tools_exposed` ligado ela nem existe — por isso o Hostinger responde 404 e só o CT 100 serve tools ([ADR 0062](decisions/0062-separacao-runtime-hostinger-ct100.md))
- **Forja** — a **cara humana** do estado vivo que a PARTE B consulta por tool: Kanban, backlog, roadmap, triagem, caixa de entrada e burndown em `/project-mgmt`, sobre as mesmas tabelas `mcp_*` que as tools `tasks-*`/`cycles-*` leem. A administração do time e dos tokens MCP mora em `/team-mcp`, no mesmo módulo ([Modules/Forja](../Modules/Forja/))
- **Multi-tenant Tier 0** — `business_id` global scope obrigatório; vazar dado entre tenants é o pior bug possível ([ADR 0093](decisions/0093-multi-tenant-isolation-tier-0.md))

### A7. Por que existe assim — três eras

A forma atual do sistema é consequência direta da segunda era. Linhagem completa e datada em [HISTORIA-LINHAGEM.md](HISTORIA-LINHAGEM.md).

| Era | Período | O que aconteceu |
|---|---|---|
| **I — Delphi** | ~26 anos, até 2026 | WR Sistemas / OfficeImpresso: Object Pascal + Firebird, um `.FDB` por cliente, setor gráfico, sistema offline. Vinte e seis anos de domínio que o sistema novo ainda consulta como contrato de paridade. |
| **II — A decisão** | 2026-04 | Estender o **UltimatePOS v6** em vez de reescrever ou forkar ([ADR 0001](decisions/0001-estender-ultimatepos-opcao-c.md), decidida por Eliana), com modularidade nWidart ([ADR 0002](decisions/0002-nwidart-laravel-modules.md)). Nasce como módulo de ponto sob a Portaria MTP 671/2021 — hoje `Modules/Ponto`. |
| **III — oimpresso modular** | 2026+ | Pivô multi-vertical ([ADR 0121](decisions/0121-oimpresso-modular-especializado-por-vertical.md)) e Constituição v2 ([ADR 0094](decisions/0094-constituicao-v2-7-camadas-8-principios.md)). O Delphi legado **segue vivo**, com integração aditiva ([ADR 0113](decisions/0113-integracao-delphi-laravel-ads-3-caminhos.md)) e pipeline de migração Firebird ([ADR 0203](decisions/0203-legacy-migration-pipeline-firebird-oimpresso-w29.md)). |

**A era II explica quase tudo que veio depois:** o kernel herdado, o `business_id`, e os ~6.400 usos de `Form::` em Blade que ainda são preservados por um shim.

### A8. A Jana — o produto de IA

Não é um chatbot: é o **front de decisão do dono do negócio** sobre um ERP multi-tenant. Entrega chat com memória persistente por empresa, brief diário auto-gerado, sugestão de metas com apuração agendada, e alertas de desvio.

- **Três camadas** ([ADR 0035](decisions/0035-stack-ai-canonica-wagner-2026-04-26.md)): **(A)** wrapper `laravel/ai`; **(B)** agents próprios em `Modules/Jana/Ai/Agents/` — o Vizra ADK foi avaliado e **rejeitado** ([ADR 0048](decisions/0048-framework-agentes-laravel-ai-vizra-rejeitada.md)); **(C)** memória atrás da interface [`Modules/Jana/Contracts/MemoriaContrato.php`](../Modules/Jana/Contracts/MemoriaContrato.php) + Meilisearch + embeddings Ollama, com recall reordenado por decaimento no tempo.
- **O isolamento é mecânico, não instruído** — o `business_id` vem do **construtor da tool, nunca do modelo** ([ADR 0141](decisions/0141-agents-tool-use-pattern-claude-code.md) + [0093](decisions/0093-multi-tenant-isolation-tier-0.md)). Mesmo que o LLM tente injetar outro, a tool ignora. Não se confia no prompt para garantir isolamento — confia-se no código.
- **A qualidade morde o CI** — evals de recall e RAGAS com baseline que reprova regressão. ⚠️ O `jana:drift-sentinel` **não mede a qualidade da Jana**: ele pontua fidelidade comparando o gabarito consigo mesmo, o que dá `1.0` por construção. O que ele vigia é **o juiz** — se cair, quem quebrou foi o avaliador, não a Jana.

### A9. O IA-OS — governança que é código, não PDF

- **Constituição v2** ([ADR 0094](decisions/0094-constituicao-v2-7-camadas-8-principios.md)) — 7 camadas ascendentes, cada uma com **um dono e um contrato**; camada de cima só invoca primitivo da de baixo. ADRs são **append-only**: mudar uma exige escrever outra que a supersede.
- **A camada L2 é o ADS** (Adaptive Decision System) — o firewall que decidiria *quem* age e *com que autoridade* (bloquear · humano · modelo remoto · modelo local). Está **dormente por decisão, não por atraso** ([ADR 0105](decisions/0105-cliente-como-sinal-guiar-sem-mandar.md)): backlog só ativa com cliente que paga e reporta. **Enquanto ele dorme, o roteamento de decisão é o [W].**
- **Servidor MCP** ([ADR 0053](decisions/0053-mcp-server-governanca-como-produto.md)) — sincroniza `memory/*` do git por webhook (PII redigida no caminho) e serve o estado vivo. Toda ação vai para audit log imutável.
- **Identity Mesh** ([ADR 0081](decisions/0081-identity-mesh-mcp-actors.md)) — cada ator tem manifesto com trust level L0–L4. Sem manifesto, sem ação: default-deny.
- **A linha vermelha do contrato de agente** — agentes têm **ler** e **propor**; `git.merge` e `constituicao.edit` são **negados no token** ([ADR 0114](decisions/0114-prototipo-ui-cowork-loop-formalizado.md) · [0282](decisions/0282-protocolo-v2-colapso-ratificacao.md)). Propor é permitido; decidir o merge não é.
- **Doutrina** ([ADR 0256](decisions/0256-knowledge-survival-meia-vida-catraca-sentinela.md)): *derivado e enforçado sobrevive; escrito e lembrado apodrece*.

#### A9.1 — As sete camadas, e em que estado cada uma está

A [ADR 0094](decisions/0094-constituicao-v2-7-camadas-8-principios.md) descreve o **desenho**; o estado **real e datado** de cada camada é a [ADR 0330](decisions/0330-mapa-dos-niveis-estado-real-2026-07-constituicao.md), emendada pela [0333](decisions/0333-emenda-0330-eixo-rodar-e-observar-submedido.md). A tabela abaixo serve para saber **onde procurar** — contagens e datas ficam na ADR, que é a dona delas.

| Camada | O que é | Estado |
|---|---|---|
| **L7 · Daily Brief** | o estado consolidado que abre a sessão (`brief-fetch`) | ✅ em produção |
| **L6 · Charters** | a lei de cada tela, ao lado do `.tsx`, defendida por gate `required` | ✅ em produção |
| **L5 · ADRs canon** | as decisões, append-only, com índice **gerado** do disco | ⚠️ vivo — o volume passou da meta de poda, e podar ou aceitar é decisão em aberto |
| **L4 · Playbooks** | RUNBOOKs de procedimento operacional | 🔸 parcial — existem aos montes, mas o contrato de "quando foi testado pela última vez" nunca foi adotado |
| **L3 · Skills** | automações que carregam por contexto (Tier A sempre-on, Tier B por gatilho) | ✅ em produção |
| **L2 · ADS** | o firewall que decidiria *quem* age e com que autoridade | 🔸 **dormente por decisão** (ver o bullet acima) |
| **L1 · MCP Core** | tools + memória + audit log + tokens de time | ✅ em produção |

**Camada de cima invoca primitivo da de baixo, nunca o contrário.** Um 🔸 não é atraso a cobrar: é estado declarado, com a razão escrita na ADR.

#### A9.2 — O invariante anti-atrofia (por que a governança não pode virar o produto)

A [ADR 0334](decisions/0334-modelo-3-camadas-invariante-anti-atrofia-inteligencia-negocio.md) separa três coisas que se confundem com facilidade: **(A) o Produto ERP** — os módulos que o cliente usa; **(B) o Produto IA** — a Jana respondendo sobre o negócio *dele*, com dado real; e **(C) o IA-OS** — esta governança toda. E instala o invariante:

> **(C) existe para servir (A) + (B). (C) nunca cresce sistemicamente enquanto (A) + (B) atrofia sem sinal de cliente.**

Governança-meta é investimento — velocidade, segurança do cliente, onboarding do time — não um fim em si. **Quando a régua passa a dirigir a prioridade no lugar do sinal do cliente, a régua virou o produto**, e isso é a deriva que a ADR nomeia. O critério que separa atrofia de pausa disciplinada não é *"construiu pouca feature?"*, e sim *"a capacidade de sentir e agir sobre sinal do cliente está intacta e conectada?"*.

### A10. Como o conhecimento é indexado

O repositório é a fonte; o índice é cache governado. Nunca o contrário.

1. **Nasce em `memory/`, no git** — versionado, revisável, com histórico. Zero memória privada do agente ([ADR 0061](decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md)).
2. **Webhook empurra para o MCP** — a cada push, os documentos vão para `mcp_memory_documents`, com PII redigida no caminho.
3. **Dois índices convivem, de propósito** — FULLTEXT no MySQL para casamento exato, e Meilisearch com embeddings Ollama para busca por sentido ([ADR 0033](decisions/0033-vector-store-meilisearch-pgvector-mem0.md) · [0036](decisions/0036-replanejamento-meilisearch-first.md)). Termo raro o léxico acha melhor; pergunta em linguagem natural, o vetor.
4. **O recall é reordenado** — reranking e decaimento no tempo ([ADR 0067](decisions/0067-sprint8-mcp-memory-document-searchable-retrieval.md) · [0068](decisions/0068-sprint9-retrieval-ollama-reranker-strategy.md)). Sem isso, a memória serve a verdade de seis meses atrás com a mesma confiança da de ontem.
5. **A qualidade é medida contra gabarito real** — `jana:ragas-real-eval` roda o pipeline de verdade; a versão anterior comparava o gabarito consigo mesmo e passava sempre, e foi morta por isso ([ADR 0318](decisions/0318-ragas-eval-real-mata-tautologia-ct100-staging.md)).

### A11. O que é observado

Quatro instrumentos, cada um respondendo uma pergunta diferente — saber qual abrir é metade do diagnóstico.

| Pergunta | Instrumento | Onde |
|---|---|---|
| A IA está cara, lenta ou alucinando? | **Langfuse** — trace por empresa ([ADR 0132](decisions/0132-langfuse-self-host-ct100.md)) | CT 100 |
| Onde o request gastou o tempo? | **Jaeger + OTel** ([ADR 0162](decisions/0162-otel-collector-prod-observability.md) · [0051](decisions/0051-schema-proprio-adapter-otel-genai.md)) | CT 100 |
| O sistema está saudável hoje? | `php artisan jana:health-check` — checks SQL diários | agendado |
| Os módulos estão apodrecendo? | **vital-signs** — regerado à noite | governança |

⚠️ **Ponto cego declarado:** a [ADR 0333](decisions/0333-emenda-0330-eixo-rodar-e-observar-submedido.md) registra que o eixo **rodar-e-observar está sub-medido** — a régua do projeto media bem construir-e-governar, e mal operar.

### A12. Como uma decisão vira lei

1. **Alguém propõe** — documento em `decisions/proposals/`, formato Nygard. Propor é permitido a todos.
2. **Vira ADR numerada, com status `proposto`** — entra no índice **gerado** ([ADR 0258](decisions/0258-processo-adr-estado-arte-indice-gerado-supersede-atomico.md)), derivado do disco.
3. **[W] ratifica — e o merge é o ato.** Um PR que vira *só* a linha de status. Não existe assinatura separada.
4. **A partir daí é append-only** — ADR aceita **não se edita**; um gate de CI bloqueia. Mudou de ideia? Escreve outra com `supersedes`.

O efeito colateral é o mais valioso do projeto: **existe um registro datado do raciocínio**. Quando alguém perguntar "por que decidimos assim?", a resposta não depende de lembrança.

### A13. Os quatro fluxos de operação

Todos passam pelo mesmo portão — e é isso que os torna auditáveis.

- **Uma venda** — nasce rascunho de orçamento e caminha até concluída. Não muda de estágio por atribuição: cada passo é uma **ação nomeada**, com papel autorizado por empresa. Dispara efeitos isolados (`ReservarEstoque`, `ConsumirEstoque`, `LiberarReserva`). A emissão fiscal está amarrada ao estágio, não a um botão avulso. **Pago não é etapa obrigatória:** a venda vai de Faturada para Entregue, e se o cliente pagou é a situação do título no Financeiro ([ADR 0434](decisions/0434-fsm-pedido-retomar-pagamento-fora-das-etapas.md)).
- **Uma ordem de serviço** — mesma mecânica, vocabulário de oficina: recebido para diagnóstico → orçamento → aprovação → execução → entrega. O Kanban é a projeção visual desses estágios; mover o cartão **é** executar a ação. Nos modelos de fluxo, a OS que nasce do pedido é outra: uma por item da venda, no módulo Produção ([ADR 0436](decisions/0436-os-por-item-producao-dona-da-os-do-pedido.md), proposta).
- **Um cancelamento** — o caso difícil, porque não é um `DELETE`: cancela a nota na SEFAZ **preservando o número sequencial** (a lei o considera usado), estorna no gateway, devolve o estoque, e avisa o cliente **só se ele consentiu** (LGPD).
- **Um deploy** ([ADR 0269](decisions/0269-deploy-automatico-build-no-runner.md)) — merge em `main` que toque código dispara build no runner, manutenção, migrations, reset de opcode e **smoke em `/login`**; se o boot falhar, um failsafe segura um 503 gracioso. Mudança só em documentação **não** dispara deploy (`paths-ignore: memory/** · **.md`) — o que economiza minutos de pipeline e tem um efeito que vale saber: **markdown novo só chega ao servidor no deploy seguinte**.

**As etapas de cada empresa vêm do modelo de fluxo que ela escolhe** em Sistema › Fluxos e regras (`/fluxos`): um processo por assunto (venda, produção, compra, entrega, financeiro), com regras do tipo "ao entrar em X, faz Y". Quem não escolheu segue no processo de sempre ([ADR 0435](decisions/0435-fluxos-por-modelo-porte-atividade.md), proposta). Para ver as etapas, abra a tela; nenhum texto deste guia as lista. Leitura mais longa em [Domínio — Estágio](reference/DOMINIO-ESTAGIO.md).

**O fio que une os quatro:** um portão único, efeitos com nome próprio, histórico que não se reescreve, permissão checada por empresa. Quando algo dá errado, *"o que aconteceu aqui?"* tem resposta — e essa é a diferença entre um ERP que se opera e um que se adivinha.

### A14. Marcas, domínios e módulos compartilhados

Um só sistema atende várias marcas. O que muda de uma para outra é a **pele**; o código, os módulos e as regras são os mesmos.

**O domínio decide a marca e a porta de entrada. Nunca decide os módulos.**

| Endereço | O que é | Marca |
|---|---|---|
| `oimpresso.com` | o sistema (login e telas) | oimpresso |
| `vivafibro.com.br` | site comercial da plataforma de saúde, sem login | VivaFibro |
| `uniafibro.com.br` | site institucional da rede de associações, mesmas páginas | Uniafibro |
| `app.vivafibro.com.br` | o sistema, com a marca VivaFibro do login ao fim (entra com o [PR #12108](https://github.com/wagnerra23/oimpresso.com/pull/12108)) | VivaFibro |

- Os domínios e as marcas estão em [`config/uniafibro.php`](../config/uniafibro.php): `sites` (servem as páginas do site) e `apps` (servem o sistema). As rotas presas a domínio estão em [`routes/web.php`](../routes/web.php), no bloco do Uniafibro. Hospedagem, DNS e smoke de cada um: [RUNBOOK-uniafibro](requisitos/Site/RUNBOOK-uniafibro.md).
- Em cada domínio os links, os arquivos da tela e os redirecionamentos saem do próprio domínio (`AppServiceProvider::raizDaRequisicao`). Se a tela carregasse o JavaScript de outro domínio, o navegador bloquearia e ela ficaria em branco.
- Cada domínio tem o seu login: o cookie de sessão vale só para o endereço onde foi criado. Quem usa `oimpresso.com` e `app.vivafibro.com.br` entra nos dois.

**O que decide os módulos que uma empresa vê** são três camadas independentes, todas pela tela, sem deploy ([detalhe](reference/feedback-habilitar-modulo-por-business.md)):

1. o **pacote** da empresa, no Superadmin (módulos de `Modules/<X>`);
2. os **recursos ligados no negócio**, nas configurações da empresa (módulos do núcleo, como despesas);
3. as **permissões** do papel do usuário.

Esconder ou liberar módulo por domínio, ou por número de empresa no código, é proibido ([proibicoes.md](proibicoes.md), multi-tenant).

**Módulos compartilhados — o exemplo da mensalidade.** A mensalidade da associada não tem cobrança própria: ela é montada com três módulos que o sistema inteiro usa, cada um dono de uma parte.

1. **Associações** decide quem paga, qual plano e quando vence ([`MensalidadesDaAssociada`](../Modules/Associacoes/Services/MensalidadesDaAssociada.php)).
2. **Cobrança Recorrente** (`Modules/RecurringBilling`) cria a assinatura e gera a fatura do mês.
3. **Financeiro** recebe cada fatura como título a receber, pela porta pública dele (`CriaTituloAReceber`). Sem o Financeiro ativo a mensalidade não é criada.

O código é o mesmo para a gráfica, a oficina e a associação; os dados não. Tudo é filtrado por empresa (`business_id`), então o Financeiro de uma associação é o caixa dela, e um conserto no Financeiro vale para todas ao mesmo tempo. A documentação segue a mesma divisão: cada módulo tem a sua em `requisitos/<Módulo>/` (SPEC e BRIEFING), e a de Associações aponta para a do Financeiro e a da Cobrança Recorrente em vez de repeti-las.

---

## PARTE B — COMO USAR (operar com o Claude Code)

### B1. Protocolo de sessão (o passo-a-passo)

1. **`brief-fetch`** — 1ª coisa, sempre. Estado consolidado (~3k tokens): cycle, tasks, decisões 24h, flags. (skill `brief-first`)
2. **`my-work`** / **`my-inbox`** — suas tasks e notificações
3. **Antes de mexer num módulo** → pré-flight: ler `SPEC.md` + `RUNBOOK*.md` + charter da tela (skill `preflight-modulo`)
4. **Trabalhar** (ler → editar → testar no CT 100)
5. **Commit** conventional + `[W]`/`[F]`/... + `Refs:` (skill `commit-discipline`)
6. **Fechar sessão** → handoff append-only + session log (skill `encerrar-sessao`)

Detalhe: [how-trabalhar.md](how-trabalhar.md).

### B2. Tools MCP — cola de bolso (estado vivo, nunca markdown)

| Pergunta | Tool |
|---|---|
| Estado do projeto (CHAME 1º) | `brief-fetch` |
| O que estou fazendo? | `my-work` |
| Caixa de entrada | `my-inbox` |
| Cycle ativo + goals | `cycles-active` |
| Backlog do módulo X | `tasks-list module:X` |
| Detalhe de uma task | `tasks-detail task_id:...` |
| Qual ADR fala sobre X? | `decisions-search query:"X"` |
| Ler ADR inteira | `decisions-fetch slug:"..."` |
| Fato do negócio sobre Y | `memoria-search query:"Y"` |

Tasks são entidades vivas no MCP (Jira-style), **não** arquivos markdown ([ADR 0070](decisions/0070-jira-style-task-management-current-md-removed.md)).

### B3. Como me pedir as coisas (o que funciona melhor)

- **Pedido vago = eu pergunto antes** de implementar (é regra, não preguiça). Quanto mais concreto o critério de "pronto", menos idas e voltas.
- **Tela nova / mudar tela** → comece pelo [guia atual de pedidos para agentes](../HOW_TO_ASK_CLAUDE.md). Design vem do **protótipo Cowork** (`prototipo-ui/`), não de Figma ([ADR 0299](decisions/0299-figma-nao-e-fonte-de-design.md)).
- **Auditar/comparar módulo com o mercado** → `/comparativo <Modulo>` ou agente `capterra-senior`.
- **"Como os melhores fazem X?"** → agente `estado-da-arte`.
- **Fazer em paralelo (N frentes isoladas)** → agente `coordenador-paralelo`.
- **Entender um pedido cru antes de executar** → agente `wagner-understand`.

### B4. As linhas vermelhas (Tier 0 — eu respeito automaticamente)

Fonte completa: [proibicoes.md](proibicoes.md). As que mais te afetam:

- **R1 — Smoke real, não narração.** "Funcionando/deployed" só com evidência (`curl` com status, ou screenshot pós-deploy de UI). Sem prova = não está pronto.
- **R10 — Aprovação humana** antes de `git push` / `pr merge` / deploy. **R11** — dentro de um escopo que você já aprovou, eu vou até o fim sem ficar te cutucando.
- **Regra Mestre de VALOR/ESTOQUE** — toda mudança que toque preço/total/desconto/imposto/estoque exige **dupla conferência com números** + eu te mostro a tabela **antes→depois** antes de aplicar.
- **"Mexeu, registra"** — mudança em módulo/schema/infra vai pro git + testes + docs na hora (nada de "depois eu commito").
- **Multi-tenant** — `business_id` sempre scopado. **Testes** só no CT 100. **PT-BR** em tudo. **Sem valores BRL no git** (só você e a Eliana veem valores; time vê escopo/contagem).

### B5. Governança em 30 segundos

- **Constituição v2** = lei máxima ([ADR 0094](decisions/0094-constituicao-v2-7-camadas-8-principios.md)): 7 camadas + 8 princípios duros. Append-only — muda só via ADR nova com `supersedes`.
- **ADRs** = decisões arquiteturais (`memory/decisions/`, formato Nygard). Índice vivo: [decisions/_INDEX-GENERATED.md](decisions/_INDEX-GENERATED.md).
- **Skills** = automações por contexto (`.claude/skills/`). **Tier A** sempre-on (multi-tenant, commit-discipline, smoke). **Tier B** disparam por path/intenção.
- **Rules path-scoped** (`.claude/rules/`) = instruções que só carregam ao tocar certos arquivos.
- **Saúde:** `php artisan jana:health-check` diário — os checks vivem no próprio comando ([`Modules/Jana/Console/Commands/HealthCheckCommand.php`](../Modules/Jana/Console/Commands/HealthCheckCommand.php) se auto-reporta a contagem); não fixar número à mão (LC-08).

### B6. Quem cuida da documentação (o modelo — não há um "responsável" único, por design)

- **Não existe um chefe/agente único de documentação.** Cada tipo de doc tem um **dono-máquina**: um gerador que a **DERIVA** da fonte + um gate que **morde** quando ela drifta (ADR 0256: *derivado+enforçado sobrevive; escrito+lembrado apodrece*).
- **Quem decide o canon é humano** ([W]/[F]): ADR, proposal, token/componente novo. A IA **gera e mantém sob os gates** — não altera sozinha a máquina que a fiscaliza.
- **O censo de TODAS as máquinas** (geradores + gates + hooks + skills + agents) é **derivado**, não escrito à mão: [reference/MAQUINAS-INVENTARIO.md](reference/MAQUINAS-INVENTARIO.md) (regerado por `maquinas-inventario.mjs`). Donos por camada: [reference/PAINEL-SISTEMA.md](reference/PAINEL-SISTEMA.md). Saúde do ciclo documental (snapshot antes→correção no dono→depois): `documentation-loop.mjs`.
- ⛔ A resposta pra *"onde acho X / quem faz Y"* **NÃO é um índice/mapa novo** — foi tentado e reprovado 2× ([proibicoes.md](proibicoes.md) §5 2026-07-23 e 2026-07-25). Os donos já existem: **estende ou aponta**, nunca abre paralelo.

#### B6.1 — Como pedir mudança de documentação (fluxo de 6 passos)

Origem: [W] 2026-08-02 — *"preciso de um responsável que não se desvie do foco e mantenha atualizado; já aconteceram muitos erros por causa disso"*. O responsável **não é uma pessoa nem um agente novo** (ver bullet 1 acima): é este procedimento + o workflow [`documentacao-tecnica`](../.claude/workflows/documentacao-tecnica.js), cuja lei já é *"escolha **exatamente 1** achado acionável"*.

1. **[W] pede em uma frase, no chat.** É o canal real — nenhuma US ou UC foi escrita por [W] sozinho em 60 dias (verificado 2026-07-16).
2. **O agente declara o escopo ANTES de tocar em nada** — uma linha: *"vou fazer X; não vou fazer Y nem Z"*. É aqui que [W] corta, não três PRs depois.
3. **Um item por vez**, via `documentacao-tecnica`: mede o drift → corrige **no dono existente** → prova com recibo antes→depois pelo mesmo detector → abre PR.
4. **O conteúdo vai pro DONO** (tabela abaixo). Nunca pra arquivo novo.
5. **[W] mergeia** — o merge é o ato de ratificação.
6. **A página não precisa de sincronização**, porque é derivada: `/documentacao` renderiza este arquivo em runtime e não existe cópia intermediária. ⚠️ Mas ela **não é instantânea**: o deploy ignora `memory/**` e `**.md` ([ADR 0269](decisions/0269-deploy-automatico-build-no-runner.md)), então o texto novo aparece no **próximo deploy de código** — ou num `quick-sync` disparado à mão. Nada a sincronizar ≠ chega na hora.

| O que é | Dono |
|---|---|
| Documentação do sistema | **este arquivo** (`GUIA-DO-SISTEMA.md`) |
| Decisão arquitetural | `decisions/NNNN-*.md` (append-only) |
| Estado de um módulo | `requisitos/<Mod>/BRIEFING.md` |
| Requisito | `requisitos/<Mod>/SPEC.md` |
| Procedimento operacional | `RUNBOOK-*.md` |
| Lei de uma tela | `<Tela>.charter.md`, ao lado do `.tsx` |
| Retrato gerado (módulos, gates) | [`reference/PAINEL-SISTEMA.md`](reference/PAINEL-SISTEMA.md) — **não se edita à mão** |

**As três regras que evitam os erros de 2026-08-02:**

- **Nada de cópia.** Nenhum HTML commitado, nenhum resumo paralelo. Se existe cópia, alguém tem que sincronizar — e ninguém sincroniza.
- **Nada de documento novo quando o dono existe.** A pergunta antes de criar é sempre: *quem já é dono deste assunto?*
- **Achado adjacente não emenda.** Encontrou outro problema no caminho? Reporta em UMA linha e **para**. [W] decide se vira trabalho, e quando. _(O que deu errado naquela sessão: cada achado adjacente virou "sim" por reflexo, e o pedido original — a documentação — ficou parado no meio.)_

#### B6.2 — Plano técnico e operacional ponta a ponta

[W] autorizou em 2026-08-05 a **Trilha D** do
[`PLANO-MESTRE`](requisitos/_Governanca/programa-ondas/PLANO-MESTRE.md). Ela passou a organizar a
documentação que começa nas máquinas existentes e atravessa seis frentes:

| Frente | O que o leitor encontra |
|---|---|
| **Infraestrutura** | Hostinger, Proxmox, CT 100, GitHub Actions, Windows/Firebird, rede e dispositivos |
| **Plataforma** | hooks, MCP, CI, skills, agents, scripts, baselines e observabilidade |
| **Aplicação** | kernel, módulos transversais, verticais, integrações e legado |
| **Fluxos** | venda, estoque, financeiro, fiscal, WhatsApp, Jana, migração, deploy e recuperação |
| **Operação** | acesso, monitoramento, manutenção, backup, restore, rollback e incidentes |
| **Visão humana** | a rota `/documentacao` autenticada, que renderiza este Guia |

A leitura humana do programa — as onze estações do ciclo, as onze ondas e a regra de onde o estado
mora — está em
[reference/GOV-PROGRAMA-DOCUMENTACAO.md](reference/GOV-PROGRAMA-DOCUMENTACAO.md).

O plano fica no Git; as ondas e critérios vivem no plano mestre; o estado `todo/doing/done` vive nas
tasks MCP com `parent_plan=programa-ondas`; este Guia traduz e aponta; a rota
[`/documentacao`](https://oimpresso.com/documentacao) publica. O ciclo executável é:

```mermaid
flowchart LR
    MEDIR["Medir<br/>inventário + probe"] --> DONO["Localizar o dono"]
    DONO --> TRADUZIR["Traduzir no Git"]
    TRADUZIR --> VALIDAR["Validar técnica + operação"]
    VALIDAR --> RECIBO["Recibo antes → depois"]
    RECIBO --> PUBLICAR["PR + merge + /documentacao"]
    PUBLICAR --> OPERAR["Operar e observar"]
    OPERAR --> DRIFT["Drift ou incidente"]
    DRIFT --> MEDIR
```

O workflow [`documentacao-tecnica`](../.claude/workflows/documentacao-tecnica.js) consome exatamente
um achado por execução. `system-map`, `maquinas-inventario`, `documentation-loop` e
`briefing-code-staleness` medem; o especialista traduz; [W] decide o merge. A trilha permanece ativa
enquanto houver task aberta, revisão fresca e consumo dos achados — não por criar outro gate.

**O ciclo, estação por estação — cada uma com a porta que a executa.** O diagrama acima diz a
ordem; esta tabela diz *como andar nela*. Nenhuma estação se cumpre no olho.

| Estação | Porta viva (o comando) | O que ela devolve |
|---|---|---|
| **Medir** | `npm run docs:loop` | os achados do ciclo, com ID estável (é o que o recibo fecha) |
| ↳ medir uma camada | `node scripts/governance/doc-freshness-score.mjs` · `briefing-code-staleness.mjs` · `deadlink-gate.mjs --check` · `knowledge-drift.mjs --check` | frescor por doc · porta×código · link morto · módulo-fantasma |
| **Localizar o dono** | a tabela de donos do **B6.1**, logo acima | em QUAL arquivo o conserto aterrissa (nunca um arquivo novo) |
| **Traduzir no Git** | editar **só** o dono | o conteúdo, no lugar que já é responsável por ele |
| **Validar** | re-rodar **a mesma porta** que acusou | o achado sumiu de verdade, ou não sumiu |
| **Recibo antes→depois** | `node scripts/governance/documentation-loop.mjs --compare-ref origin/main --expect <id>` | prova que o ID que você prometeu fechar sumiu mesmo |
| **Publicar** | PR + merge [W] → [`/documentacao`](https://oimpresso.com/documentacao) | a página, no **próximo deploy de código** (ver passo 6 acima) |
| **Operar / Drift** | o próprio `docs:loop` na execução seguinte | o achado que voltou, ou o que nasceu |

⚠️ **Antes de confiar em qualquer verde deste ciclo, confira se o checkout tem história.**
`doc-freshness-score` e `briefing-code-staleness` derivam de data-git: em **clone raso** eles não
conseguem medir — e sessão de agente na nuvem pode vir rasa (a de 2026-08-16 veio, e foi assim que
isto apareceu). Os três detectores do ciclo hoje **declaram**
a não-medição (`⚠️ NÃO MEDIDO` / `SNAPSHOT PARCIAL`) em vez de imprimir verde, mas o conserto é
seu: `git rev-parse --is-shallow-repository` → se `true`, `git fetch --unshallow origin`. Snapshot
parcial **não serve de recibo**: menos achado pode ser cegueira, não melhora.

### B7. Como especificar e executar uma feature complexa (SDD)

> **Não instalar outro kit nem criar outro `spec.md`.** O fluxo local já operacionaliza
> `specify → clarify → plan → tasks → implement` no trio
> [`requirements.md` + `plan.md` + `tasks.md`](requisitos/_TEMPLATE_FEATURE/BRIEFING.md),
> ligado à US do `SPEC.md`. Referências: o piloto financeiro protegido
> [`RecurringBilling/gateway-ativacao`](requisitos/RecurringBilling/features/gateway-ativacao/requirements.md)
> e o piloto de adoção segura
> [`Connector/openapi-connector`](requisitos/Connector/features/openapi-connector/requirements.md).

**Quando usar:** US que virará execução multi-sessão, com pelo menos 3 tarefas e uma dependência
real; ou mudança com regra de negócio, integração, fila, multi-tenant, valor ou estoque. Fix tático
de uma tarefa segue direto por task MCP + PR. Tela nova ou alterada também precisa do respectivo
`<Tela>.casos.md`; o trio não substitui o contrato da tela.

| Camada | Dono | Pergunta que responde |
|---|---|---|
| Sinal + requisito-mãe | `requisitos/<Mod>/SPEC.md` (`US-*`) | **Por quê e o quê?** |
| Contrato do domínio/família | `requisitos/<Mod>/SDD-<domínio>-vN.md` (§5/§6) | **Como o domínio funciona e quais CU precisam sobreviver?** |
| Especificação executável | `features/<slug>/requirements.md` | **Quais comportamentos e critérios `AC-N` provam o resultado?** |
| Plano técnico | `features/<slug>/plan.md` | **Como encaixa no código existente sem duplicar?** |
| Grafo de execução | `features/<slug>/tasks.md` | **Em qual ordem, cobrindo quais ACs, com qual DoD?** |
| Estado vivo | tasks MCP com `parent_plan:<slug>` | **Quem está fazendo e em que estado?** |
| Prova | Pest/CI + smoke real + anchor da US | **Executou, funciona e ficou rastreável?** |

**Receita operacional:**

1. **Confirmar o sinal.** A US só entra se cliente que paga reportou a dor ou uma métrica mostrou
   drift ([ADR 0105](decisions/0105-cliente-como-sinal-guiar-sem-mandar.md)). Hipótese sem sinal não
   vira feature ativa.
2. **Gerar pela máquina dona, nunca copiar à mão:**

   ```bash
   npm run sdd:init -- <Mod>/<slug> --us US-<MOD>-<NNN> \
     --sdd auto --cu CU-<MOD>-NN --screen <Mod>/<Tela>
   ```

   O modo `--init` do `feature-lint.mjs` valida que módulo/SPEC/US existem, gera somente
   `requirements.md`, `plan.md` e `tasks.md` a partir dos templates canônicos e recusa
   sobrescrever um destino. Use `--dry-run` para conferir sem escrever. O
   [`BRIEFING.md`](requisitos/_TEMPLATE_FEATURE/BRIEFING.md) é a porta do template e **não se copia**.
3. **Especificar e esclarecer.** Em `requirements.md`, ligar a US do SPEC, escrever critérios
   EARS `AC-N`, fora-de-escopo e registrar respostas em `Clarifications`. Ambiguidade relevante
   não resolvida bloqueia o plano; não se completa por palpite.
4. **Planejar no brownfield.** Em `plan.md`, inventariar plug-points antes de criar símbolos,
   declarar dados/contratos tocados e marcar conscientemente os riscos Tier 0: `business_id`,
   valor/estoque, PII, tela e runtime.
5. **Quebrar em tarefas atômicas.** Cada `T-NN` declara `blocked_by`, `covers`, `us` e um DoD
   verificável. A última tarefa sempre contém smoke real + atualização de `**Implementado em:**`
   na US; status `todo/doing/done` fica no MCP, nunca no markdown.
6. **Validar antes de implementar:**

   ```bash
   npm run sdd:flow:check -- <Mod>/<slug>
   ```

7. **Executar em ordem topológica.** Para cada tarefa: teste que prova o AC falha → menor
   implementação que o satisfaz → teste passa → DoD registrado. Pest/PHPStan rodam no CT 100,
   nunca no Hostinger ([ADR 0062](decisions/0062-separacao-runtime-hostinger-ct100.md)).
8. **Fechar o loop.** Smoke real, âncora `verificado@<sha7>` na US e recibo final:

   ```bash
   npm run sdd:flow:receipt -- <Mod>/<slug>
   ```

   O recibo estrutural não declara teste verde por conta própria. Ele verifica o smart token Git
   `verificado@<sha7>` da US com `anchor-lint --stale` (incluindo a base derivada pós-squash) e
   exige hash válido nas referências `arquivo:linha` da feature/tela por meio de
   `ancora-codigo-sync --check --require-stamp`; `casos-gate` e a lane CT 100 aplicável continuam
   sendo autoridades separadas. Em valor/estoque,
   `--apply` só ocorre após dry-run com impacto antes→depois e aprovação humana explícita.

**Critério de pronto da especificação:** todo `AC-N` é coberto por pelo menos uma tarefa; toda
tarefa tem DoD; o grafo não tem ciclo; a US existe no SPEC. **Critério de pronto da feature:**
o comportamento foi executado e provado, o smoke passou e a âncora da US ficou viva — documentos
preenchidos, sozinhos, não significam entrega.

#### B7.1 Tutorial completo: da US à entrega provada

Este tutorial acompanha uma feature do começo ao fim. O exemplo real já preenchido é
[`Connector/openapi-connector`](requisitos/Connector/features/openapi-connector/requirements.md).
Use-o para comparar o resultado, mas **não tente recriá-lo**: a máquina recusa sobrescrever a
pasta existente.

##### Passo 0 — decidir se precisa do trio

Use o trio quando a resposta for “sim” para pelo menos uma destas perguntas:

- a execução terá três ou mais tarefas ou atravessará sessões diferentes?;
- existe uma dependência real entre tarefas?;
- toca integração, fila, regra de negócio, `business_id`, PII, valor ou estoque?;
- outra pessoa precisará continuar sem refazer as decisões?

Um fix pequeno, de uma tarefa e sem esses riscos, segue por task MCP + teste + PR. Não crie pasta
só para cumprir cerimônia.

##### Passo 1 — confirmar a US-mãe

Abra `memory/requisitos/<Modulo>/SPEC.md` e confirme que a US existe. Ela deve registrar o sinal,
o resultado esperado e a prioridade. Exemplo de identidade:

```text
US-CONN-013
```

Não invente um ID no comando. Se a US ainda não existe, primeiro registre-a no `SPEC.md` usando o
próximo número real do módulo. A máquina valida o ID exato e recusa prefixos parecidos.

##### Passo 2 — pedir ajuda à própria máquina

```bash
npm run feature:tutorial
```

O comando mostra quando usar, a ordem completa, os arquivos produzidos e o exemplo real. Essa é
a ajuda curta para o terminal; esta seção é a versão explicada.

##### Passo 3 — simular sem escrever

Substitua os três campos: `<Modulo>`, `<slug>` e `US-<MOD>-<NNN>`.

```bash
npm run sdd:init -- <Modulo>/<slug> --us US-<MOD>-<NNN> --dry-run
```

Exemplo de formato — use uma US e um slug que pertençam à feature real:

```bash
npm run sdd:init -- Connector/minha-integracao --us US-CONN-013 --dry-run
```

O resultado esperado lista exatamente três caminhos com a palavra `criaria`. Confirme também que
a pasta não apareceu no disco. O dry-run não é permissão para duplicar a US-CONN-013: o comando
acima demonstra apenas a forma; uma feature nova usa sua própria US.

Quando já houver SDD e/ou tela afetada, acrescente `--sdd auto`, um ou mais `--cu CU-<MOD>-NN`
e `--screen <Mod>/<Tela>`. `auto` só aceita exatamente um SDD no módulo; se houver mais de uma
família, informe o arquivo explicitamente. Feature exclusivamente backend pode omitir `--screen`.

##### Passo 4 — gerar a pasta

Depois de conferir módulo, slug e US, remova apenas `--dry-run`:

```bash
npm run sdd:init -- <Modulo>/<slug> --us US-<MOD>-<NNN>
```

A máquina cria:

```text
memory/requisitos/<Modulo>/features/<slug>/
├── requirements.md
├── plan.md
└── tasks.md
```

Ela não cria nem copia `BRIEFING.md`. O BRIEFING pertence ao template central. Também não
sobrescreve destino existente; ajuste a feature no lugar, nunca crie `<slug>-v2`.

##### Passo 5 — preencher `requirements.md` (o que precisa acontecer)

Preencha, nesta ordem:

1. `User story`: persona real, capacidade e resultado;
2. `Clarifications`: perguntas relevantes e decisões; pendência importante bloqueia o plano;
3. critérios `AC-N` observáveis, preferencialmente no formato EARS;
4. forma de prova de cada AC;
5. fora de escopo e referências.

Exemplo reduzido:

```markdown
- **AC-1** — QUANDO o usuário autorizado solicitar a documentação,
  O SISTEMA DEVE devolver somente os endpoints Connector. _Prova: teste de rota._
- **AC-2** — SE não houver autenticação válida,
  ENTÃO O SISTEMA DEVE negar o acesso. _Prova: teste HTTP com status 401 ou 403._
```

Critério para avançar: outra pessoa consegue dizer “passou ou falhou” sem perguntar o que o texto
quis dizer.

##### Passo 6 — preencher `plan.md` (como encaixa no sistema existente)

Antes de propor classe, comando ou pacote novo, inventarie os plug-points existentes. Registre:

- decisões técnicas e suas âncoras;
- símbolos que serão reutilizados, estendidos ou comparados;
- tabelas, colunas, rotas, eventos e jobs tocados;
- riscos Tier 0 marcados conscientemente, inclusive quando forem `N/A`;
- gate de saída e kill-condition.

Se surgir decisão arquitetural nova, crie ADR; o `plan.md` referencia a decisão, não a substitui.

##### Passo 7 — preencher `tasks.md` (ordem executável)

Cada tarefa precisa de título imperativo, `blocked_by`, `covers`, `us` e `DoD`. Exemplo:

```markdown
### T-01 · Criar teste do acesso autenticado
> blocked_by: — · covers: AC-1, AC-2 · us: US-CONN-013 · estimate: 1h

**DoD:** o teste falha antes da implementação e prova status 200 autorizado + 401 ou 403 anônimo.

### T-02 · Implementar o menor caminho seguro
> blocked_by: T-01 · covers: AC-1, AC-2 · us: US-CONN-013 · estimate: 1h

**DoD:** T-01 passa sem ampliar as rotas públicas.
```

A última tarefa fecha o loop: smoke real e atualização de `**Implementado em:**` na US com
`verificado@<sha7>`.

##### Passo 8 — validar antes de implementar

```bash
node scripts/governance/feature-lint.mjs <Modulo>/<slug> --check
```

Corrija todos os erros. Os mais comuns são:

| Erro | Correção |
|---|---|
| `placeholder-nao-curado` | substituir todos os `{{...}}` pelo conteúdo real |
| `us-fora-do-spec` | usar uma US que exista no `SPEC.md` do módulo |
| `blocked-by-quebrado` | apontar para uma `T-NN` existente ou usar `—` na raiz |
| `ciclo` | reorganizar dependências até existir ordem executável |
| `covers-ac-inexistente` | corrigir o `AC-N` ou criá-lo em requirements |
| `task-sem-dod` | escrever uma prova objetiva para a tarefa |

O resultado que libera a implementação é `0 erros`. Aviso de AC sem tarefa também precisa ser
resolvido para a especificação estar pronta, embora a catraca ainda seja advisory.

##### Passo 9 — executar e fechar

Execute as tarefas na ordem de `blocked_by`:

```text
teste que prova o AC falha
→ menor implementação necessária
→ teste passa
→ DoD registrado
→ próxima tarefa
```

No final: smoke real, lint novamente e âncora viva na US. Em valor ou estoque, pare antes de
qualquer escrita: dry-run, impacto antes→depois, dupla confirmação e aprovação humana são
obrigatórios.

##### Checklist de saída

- [ ] a US existe no `SPEC.md` e possui sinal real;
- [ ] todos os placeholders foram curados;
- [ ] cada AC tem forma de prova e pelo menos uma tarefa;
- [ ] toda tarefa tem DoD e o grafo não possui ciclo;
- [ ] testes e análises PHP rodaram no CT 100;
- [ ] smoke real foi registrado;
- [ ] `**Implementado em:**` recebeu `verificado@<sha7>`;
- [ ] o lint final terminou com zero erros.

---

### B8. Quem pode alterar o quê, quando cada trava age, e como um arquivo sobrevive

> **Por que esta seção existe.** [W] 2026-08-10, depois de uma auditoria que devolveu 56 gaps:
> *"não tenho estrutura para gerenciar isso? os módulos não têm contexto restrito? não sei a
> hierarquia de comandos dos donos? quem pode alterar os arquivos?"*. O B6 responde *quem cuida
> da documentação*; esta responde *quem pode ESCREVER, quando cada camada age, e por que um
> arquivo apodrece*. Números medidos em 2026-08-10 — **o comando está ao lado, re-rode em vez de
> confiar no número** (LC-08).

#### B8.1 Quem pode alterar — a resposta é uma linha: `.github/CODEOWNERS`

`require_code_owner_reviews = true` na proteção da `main`, `enforcement_level: everyone`
(**vale para o [W] também**). Conferir: `gh api repos/<owner>/<repo>/branches/main/protection`.

| Caminho | Aprova |
|---|---|
| `Modules/{Financeiro,NfeBrasil,RecurringBilling}` + `memory/requisitos/` deles | **[W]** — dinheiro/fiscal |
| `Modules/{Jana,Ponto,SRS}` + `memory/requisitos/` deles | **[W]** — LGPD/dado pessoal |
| `.github/` · `INFRA.md` · `docker-compose*` · `memory/decisions/` · `CLAUDE.md` · `TEAM.md` | **[W]** — infra/governança |
| **todo o resto** (`resources/js/`, demais `Modules/`, `memory/sessions/`, `memory/handoffs/`) | **ninguém** — PR verde mergeia sem [W] |

Isso é **decisão deliberada de 2026-06-03**: *"não existe mais catch-all `*`"*. O que não é dinheiro,
dado pessoal ou infra foi delegado. ⚠️ O time ainda **não é colaborador do repo** — o GitHub ignora
code owner sem acesso de escrita, então hoje todo `# TODO: + @<handle>` do arquivo é inerte.

#### B8.2 As 4 camadas — cada uma age num momento diferente

```
[1] HOOK           antes de o agente escrever    49 hooks · bloqueia na hora
     ↓                                       git ls-files '.claude/hooks/*.mjs' | grep -vc '\.test\.mjs'
[2] SCOPE + rules  o que LER antes de mexer       32 SCOPE.md (32 de 32 módulos)
     ↓                                            git ls-files 'memory/requisitos/*/SCOPE.md' | wc -l
[3] CI             depois do push                 123 workflows · 45 travam merge
     ↓                                            governance/required-checks-baseline.json
[4] CODEOWNERS     antes do merge                 [W], nos caminhos Tier 0
```

⚠️ **O comando dos hooks exclui `*.test.mjs` de propósito.** Sem o `grep -v` ele conta
**91** — e 42 desses são os testes dos próprios hooks, não hooks. Os donos concordam com
49: o [`MAQUINAS-INVENTARIO`](reference/MAQUINAS-INVENTARIO.md) diz 49, e o
[`_HOOKS-INDEX`](../.claude/hooks/_HOOKS-INDEX.md) tem 54 linhas porque hook multi-evento
é **fatiado por evento** (mesmo arquivo, 2 linhas). Três números, três perguntas
diferentes — reproduzir um comando não prova que ele responde a que você fez (LC-08).

⚠️ **O "45 travam merge" é a UNIÃO de duas listas, não uma.** `classic_protection.contexts`
tem 44 e `rulesets.contexts` tem 1 (o `Governance Gate`) — quem lê só a proteção clássica
conclui 44 e perde um required, que é como se chega a um PR `BLOCKED` com tudo verde
([§5 2026-08-08](proibicoes.md)). E o `_meta.capturado_em` do baseline diz de QUANDO é o
retrato; o vivo × baseline quem compara é `node scripts/governance/protection-drift.mjs`.

**Contexto restrito por módulo = o `SCOPE.md`** (é a FONTE PRIMÁRIA da rule `.claude/rules/modules.md`,
que manda abri-lo **antes** de `Glob`/`Grep`): `contains` · `not_contains` · `db_tables_owned` ·
`url_prefixes` · `permission_prefix` · `trust_required`.

**Hierarquia de comandos — uma pergunta, um dono.** *Nunca responda no olho o que uma porta responde.*

| Pergunta | Porta viva |
|---|---|
| Que artefatos esta tela tem? | `npm run screen:files` |
| Que testes rodam em que lane? | `node scripts/governance/test-lane-coverage.mjs` |
| …e a lane deixa rodar? | `node scripts/governance/test-lane-coverage.mjs --mudos` |
| Que link está morto? | `node scripts/governance/deadlink-gate.mjs --check` |
| …e como **consertar** os que dá? | `npm run docs:relink:orfaos` (dry-run; ver [B9](#b9)) |
| Doc cita módulo que morreu? | `node scripts/governance/knowledge-drift.mjs --check` |
| O que este módulo tem? | `node scripts/governance/module-surface.mjs <Mod> --check` |
| Que gate trava merge? | `governance/required-checks-baseline.json` |
| Qual módulo migrar primeiro? | `npm run migracao:report` |
| Censo de TODAS as máquinas | [reference/MAQUINAS-INVENTARIO.md](reference/MAQUINAS-INVENTARIO.md) (derivado) |

#### B8.3 Passo a passo pra mexer num arquivo

1. **LER** — `memory/requisitos/<X>/SCOPE.md` (é deste módulo?) · `memory/requisitos/<X>/SPEC.md` (já tem US?) · o charter, se for tela.
2. **MEXER** — commit por passo lógico; push a cada ~30min; nunca `git checkout` sem commit.
3. **PROVAR** — rodar **TODOS** os modos que o job roda, não um ([§5 2026-07-28](proibicoes.md)). Teste/PHPStan: **CT 100**, nunca local.
4. **PR** — CI verde **antes** de propor merge. Se toca caminho do CODEOWNERS, [W] aprova.

#### B8.4 Como um arquivo SOBREVIVE no tempo

A doutrina é a [ADR 0256](decisions/0256-knowledge-survival-meia-vida-catraca-sentinela.md):
**derivado+enforçado sobrevive; escrito+lembrado apodrece.** Os 6 princípios — fonte única ·
catraca · sentinela de frescor · gate na porta · self-healing · cadência.

**O diagnóstico que a auditoria de 2026-08-10 acrescenta** (56 gaps em `Modules/Jana`, mas a classe
é repo-wide): nenhum gate estava quebrado. **Cada um faz exatamente o que foi construído pra fazer.**
O que faltava era perguntar *"e o que ele NÃO olha?"*. Três exemplos medidos:

| O que apodreceu | Por que nenhuma máquina viu |
|---|---|
| Charter apontando pra charter apagado | o `deadlink-gate` varre `memory/` — **`Pages/**/*.charter.md` está fora do corpus** |
| 4 `SCOPE.md` citando módulo deletado | o `knowledge-drift` varre `memory/` — **`memory/requisitos/*/SCOPE.md` está fora** |
| 40 testes que a lane alcança e o driver faz pular | o `test-lane-coverage` media *"alcança?"* — **não media *"deixa rodar?"*** |

**A regra prática que sai disso**, e é a mais barata de aplicar: **um fato só sobrevive se algum
comando o RECALCULA.** Fato escrito à mão apodrece no primeiro dia em que o mundo muda, e ninguém
percebe — porque o gate que existia nunca olhou aquele eixo. Antes de escrever um número num doc:
*existe porta que o derive?* Se existe, **aponte pra ela em vez de copiar o número**
([§5 2026-07-17](proibicoes.md)).

⚠️ **Não crie índice novo pra resolver isso.** Já foi medido e reprovado 2× ([§5 2026-07-23](proibicoes.md)
e [07-25](proibicoes.md)) — inclusive com a prova dura de que um índice **existia 4 dias antes** de um
erro que ele deveria ter evitado, e não evitou. O caminho é **estender o dono do eixo**, com FP
medido antes, advisory primeiro.

### B9. Manutenção — a catraca acusou, e agora?

> **Pra que serve esta seção:** as catracas impedem **piorar**. Elas não pagam a dívida que já
> existe — isso é trabalho, e alguém precisa mandar fazer. Aqui está o como.

#### O que é uma catraca (em uma frase)

Um número congelado num arquivo de baseline. O gate compara o estado de hoje com esse número:
**se piorou, reprova o PR; se melhorou, passa** — mas o número **não muda sozinho**.

Consequência prática, e é o ponto que mais confunde: **você pode consertar 265 coisas e o sistema
continuar aceitando que voltem.** Enquanto o baseline não for regravado, o ganho está solto.

#### O ciclo completo — 4 passos, sempre nesta ordem

```bash
# 1. VER o que dá pra consertar (dry-run — não escreve nada)
npm run docs:relink:orfaos

# 2. APLICAR num escopo por vez (nunca tudo de uma vez)
node scripts/governance/doc-auto-relink.mjs --orfaos \
     --escopo memory/requisitos/Financeiro/ --apply --max 20

# 3. CONFERIR que não comeu conteúdo vizinho  ← este passo não é opcional
git diff --numstat | awk '$1!=1 || $2!=1 {print "ANOMALIA:",$0}'
#    saída vazia = cada arquivo mudou exatamente 1 linha

# 4. TRAVAR o ganho (sem isso, o passo 2 foi em vão)
node scripts/governance/deadlink-gate.mjs --write-baseline
node scripts/governance/baseline-tamper-guard.mjs   # prova que ENCOLHEU
```

O passo 3 existe porque este projeto já teve dois codemods que comeram conteúdo vizinho
([§5 2026-08-02](proibicoes.md) e [08-12](proibicoes.md)). "Rodou sem erro" e até "teste verde" são
compatíveis com dano intacto — **diff idêntico é a prova**.

#### Três perguntas que sempre aparecem

**"Se eu rodar várias vezes, ele aprende?"** Não. É determinístico e idempotente — rodar de novo
sobre o mesmo estado **não propõe nada** (há teste que prova: `re-rodar após o apply é NO-OP`). O que
faz aparecer trabalho novo é **o repo mudar**, não a repetição.

**"Então o que trava a catraca?"** O passo 4, e só ele. Enquanto o baseline não for regravado, o
gate segue aceitando o número velho — verde e cego.

**"Ele pode estragar alguma coisa?"** Ele se recusa a agir em seis situações: documento
append-only (ADR, handoff), destino ambíguo, destino inexistente, link que já funciona, drift no
texto, e acima do teto do `--max`. O que ele não consegue resolver **ele conta no relatório** em vez
de esconder — é por isso que a saída sempre traz a linha `não propostos: …`.

#### O que NUNCA é automático (decisão sua, não minha)

| Situação | Por quê |
|---|---|
| Links dentro de `memory/decisions/` | ADR é append-only — exige label `adr-body-edit-W` |
| Destino ambíguo (mesmo nome em 2 pastas) | adivinhar destino é erro já catalogado 4× |
| Link para documento realmente deletado | não há para onde apontar; ou some, ou vira ponteiro novo |
| Subir um número de baseline | catraca só desce; subir é decisão explícita |

#### Detalhe técnico

Receita completa, casos de uso cobertos por teste e o resíduo medido:
[RUNBOOK-doc-auto-relink-orfaos.md](requisitos/Infra/RUNBOOK-doc-auto-relink-orfaos.md).

#### Quando a catraca dá verde e mesmo assim está errado

A seção acima trata do caso em que a catraca **acusa**. O caso inverso é mais caro, porque não
produz sinal nenhum: o instrumento **passa**, e passa porque ele e o artefato que deveria vigiar
envelheceram juntos.

O caso canônico é o eixo de design. O `consumir-map.mjs` valida cada `.map.json` contra um
`prototipo_sha`, e esse hash é calculado sobre o **espelho local** `prototipo-ui/cowork/Wagner/`. Quando
o espelho para de ser atualizado, o hash segue batendo: o verde quer dizer *"o map está em dia com
a cópia velha"*, jamais *"o gap reflete o protótipo vivo"*. Os `*-gap.md` derivados herdam isso, e
ainda citam **ranges de linha** do lado vivo — que qualquer merge desloca em silêncio.

**Logo: nem `gap.md`, nem um `consumir-map.mjs` verde, nem grep pelo rótulo do protótipo provam
que algo falta numa tela.** Os três respondem outra pergunta.

A ordem correta para responder *"o que falta nesta tela"* — âncora, SLA do espelho, fonte viva por
ID, sonda medida nos dois lados — é do dono do tema:
[FLUXO-DESIGN § E3 · Comparação](reference/FLUXO-DESIGN.md), onde as duas armadilhas acima estão na
tabela de falsos verdes, com o número que convence e a defesa de cada uma.

> **Medido em 2026-09-04**, no módulo Fiscal: os 7 `.map.json` passaram `OK` no `consumir-map.mjs`
> enquanto o espelho estava 11 dias atrás do vivo, e os 4 ranges conferidos nos `gap.md` erravam a
> linha. O detalhe do caso fica no dono do módulo (`memory/requisitos/Fiscal/`), não aqui.

## Backbone operacional — como tudo se conecta

> Como tarefas, backlog, changelog, ciclos e histórico ficam **em máquina e integrados** (auditoria 2026-07-04).

**A fonte é o git; o MCP é cache governado** (nunca o inverso — [ADR 0061](decisions/0061-conhecimento-canonico-git-mcp-zero-automem.md)):

```mermaid
flowchart LR
    GIT["<b>git memory/</b><br/>FONTE DE VERDADE"]
    MCP["<b>MCP server</b><br/>mcp_* tables — cache vivo<br/>ADR 0053 · reconcile por ID (0144)"]

    TOOLS["<b>Tools MCP</b> leem o cache<br/>tasks-* · cycles-* · decisions-* · sessions-recent"]
    IDX["<b>Índices gerados</b> da fonte<br/>_INDEX-GENERATED (gated)<br/>_BACKLOG-GENERATED (Check W)"]
    HIST["<b>História</b> append-only<br/>handoffs (ADR 0130) · session logs · git log"]
    AUD["<b>Auditoria do drift</b><br/>memory-health (Checks S–W)<br/>→ gov-sync propõe → Story"]

    GIT -->|push → webhook| MCP
    MCP --> TOOLS
    GIT --> IDX
    GIT --> HIST
    GIT --> AUD
    AUD -.->|DoD = sentinela zera| GIT

    classDef fonte fill:#F0EBFC,stroke:#6D4FD1,stroke-width:2px,color:#17151E
    classDef cache fill:#F3F1F7,stroke:#8B8598,color:#17151E
    class GIT fonte
    class MCP,TOOLS,IDX,HIST,AUD cache
```

| Sistema | Onde vive / máquina |
|---|---|
| **Tarefas / backlog** | US-* nos `SPEC.md` (git canon) → `mcp_tasks` (cache). Índice `_BACKLOG-GENERATED` (gerado). Tools `tasks-*`. |
| **ADRs** | `decisions/*.md` (Nygard) → índice `_INDEX-GENERATED` (gerado + gated). Tool `decisions-search`. |
| **Changelog** | git history + índices gerados + shipped-logs. O `CHANGELOG.md` manual está **congelado** (legado abr/2026). |
| **Ciclos** | `mcp_cycles` (Linear-style, `cycles-*`). **Modo atual: off-cycle** (fluxo contínuo desde CYCLE-08) — reativar é `cycles-create` quando quiser planejar em janelas de 2 semanas. |
| **Histórico** | git (canon) + handoffs append-only + session logs → sincroniza pro MCP (time vê via `sessions-recent`). |

> **Modo off-cycle é intencional** (não um bug): o projeto roda em fluxo contínuo; velocity/burndown por cycle ficam dormentes até um `cycles-create`. O cron mantém o shipped-log do último cycle.

## Navegação — pra ir fundo

| Quero... | Vá pra |
|---|---|
| Mapa técnico do produto (arc42) | [governance/ARCHITECTURE.md](governance/ARCHITECTURE.md) |
| Quem gera/enforça a documentação (todas as máquinas) | [reference/MAQUINAS-INVENTARIO.md](reference/MAQUINAS-INVENTARIO.md) |
| Plano técnico e operacional ponta a ponta | [PLANO-MESTRE § Trilha D](requisitos/_Governanca/programa-ondas/PLANO-MESTRE.md) |
| Como o programa de documentação funciona (leitura humana) | [reference/GOV-PROGRAMA-DOCUMENTACAO.md](reference/GOV-PROGRAMA-DOCUMENTACAO.md) |
| Visão humana publicada | [oimpresso.com/documentacao](https://oimpresso.com/documentacao) |
| Voltar à porta global / escolher outra rota | [README.md da raiz](../README.md) |
| Procurar um documento conhecido | [INDEX.md](INDEX.md) · [INDEX_TEMATICO.md](INDEX_TEMATICO.md) |
| Regras de sessão / como trabalhar | [how-trabalhar.md](how-trabalhar.md) · [CLAUDE.md](../CLAUDE.md) |
| Linhas vermelhas | [proibicoes.md](proibicoes.md) |
| Time e papéis | [regras-time.md](regras-time.md) · [TEAM.md](../TEAM.md) |
| Responsabilidade de um módulo | `memory/requisitos/<X>/SCOPE.md` + `BRIEFING.md` |
| Qual marca aparece, e por que um módulo aparece ou não para uma empresa | [A14 deste guia](#a14-marcas-dominios-e-modulos-compartilhados) |
| Saber o que falta numa tela (protótipo × produção) | [FLUXO-DESIGN § E3 · Comparação](reference/FLUXO-DESIGN.md) — a tabela de falsos verdes diz o que **não** serve de prova |
| Planejar uma feature complexa por SDD | [B7 deste guia](#b7) · [template do trio](requisitos/_TEMPLATE_FEATURE/BRIEFING.md) |
| Conectar um dev novo ao MCP | [MEMORY_TEAM_ONBOARDING.md](../MEMORY_TEAM_ONBOARDING.md) |

---

_Guia da rota produto/operação — delega o detalhe às fontes vivas. Criado em 2026-07-04; alinhado à porta global única em 2026-07-22. Rotas novas são adicionadas ao `README.md` da raiz, não aqui._
