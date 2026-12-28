---
id: resources-js-pages-repair-job-sheet-create-casos
casos: Abertura de OS · /repair/job-sheet/create
irmaos: Create.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — "a OS nasce no negócio da sessão" e "o custo digitado em pt-BR não infla" valem em qualquer refactor
owner: wagner
autor: "[C] 2026-09-05"
last_run: "2026-12-22"
---

# Casos de Uso & Aceite — Abertura de OS

> Derivados do [Create.charter.md](Create.charter.md) e do
> [RUNBOOK-jobsheet-create.md](../../../../../memory/requisitos/Repair/RUNBOOK-jobsheet-create.md),
> mais o contrato real de `JobSheetController::create/store` — **não** do `.tsx`
> (teste derivado da implementação é tautológico, §5 2026-06-05).
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
>
> ⚠️ **UC-JSC-04 é Tier 0 por assunto (VALOR).** O `estimated_cost` atravessa
> `Util::num_uf`, o mesmo parser do incidente de 2026-06-05 (biz=4: uma venda de
> centenas foi gravada como centenas de milhares). Por isso o aceite prova o valor por
> **dois caminhos independentes**, como manda a REGRA MESTRE de
> [`proibicoes.md`](../../../../../memory/proibicoes.md). Estes casos **medem** o
> parser; **mexer** nele não é escopo deles.
>
> ⚠️ **O módulo não tem SDD/CU para esta tela.** O `SPEC.md` do Repair tem três US e
> nenhuma cobre a abertura de OS. Cada UC abaixo é derivado do **charter** (que é lei) e
> descreve o que o **controller garante hoje** — dito na cara em vez de fingir uma
> âncora documental que não existe.

---

## UC-JSC-01 · A OS nasce no negócio de quem a abriu (Tier 0)
- **Persona:** ninguém — este caso existe porque a falha seria **silenciosa** e cruzaria a fronteira de tenant.
- **Aceite:** Dado que estou logado num negócio · Quando envio o formulário de abertura **com um `business_id` de outro negócio embutido** · Então a OS é criada no negócio da **sessão**, o autor registrado sou **eu**, e a contagem de OS do outro negócio não muda.
- **Por que é assim:** o `store` monta `$input` por lista branca (`$request->only(...)`, que não inclui `business_id`) e depois **força** `$input['business_id']` e `$input['created_by']` a partir da sessão e do usuário autenticado. É o anti-hook literal do charter: *"NÃO cria OS de outro biz"* ([ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
- **Regressão que defende:** trocar a lista branca por `$request->all()` faria o campo do formulário mandar na gravação — e a OS nasceria dentro do negócio de outro cliente.
- **Teste:** `Modules/Repair/Tests/Feature/JobSheetCreateContratoTest.php` — *"UC-JSC-01: a OS nasce no negócio da sessão, ignorando business_id do formulário"*.
- **Status: 🧪** _passou no CT 100; a OS nasceu no tenant da sessão e nada apareceu no vizinho_

## UC-JSC-02 · A OS nasce fora do pipeline
- **Persona:** quem abre a OS no balcão e ainda não decidiu por qual fluxo ela vai correr.
- **Aceite:** Dado o formulário de abertura · Quando crio a OS (mesmo enviando um estágio junto) · Então a OS nasce **sem estágio** — entrar no pipeline é um ato posterior, feito no detalhe da OS.
- **Por que é assim:** o charter declara como Non-Goal *"FSM pipeline iniciação (OS nasce legacy)"*, e o RUNBOOK repete: *"na criação, OS nasce SEM `current_stage_id`"*. Quem inicia o pipeline é a ação própria do FSM ([ADR 0143](../../../../../memory/decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md)).
- **Regressão que defende:** iniciar o pipeline no `store` colocaria toda OS nova num fluxo com regras de transição e papéis — inclusive as que só precisam do status legado.
- **Teste:** `JobSheetCreateContratoTest` — *"UC-JSC-02: a OS nasce fora do pipeline FSM, com estágio vazio"*.
- **Status: 🧪** _passou no CT 100_

## UC-JSC-03 · O botão escolhido decide para onde eu vou
- **Persona:** quem atende no balcão e já sabe que vai emendar o cadastro com as peças, ou com os documentos do aparelho.
- **Aceite:** Dado que criei a OS · Quando escolho *salvar* · Então vou para o detalhe dela; Quando escolho *salvar e adicionar peças* · Então vou para a tela de peças **daquela** OS; Quando escolho *salvar e enviar documentos* · Então vou para a tela de documentos **daquela** OS.
- **Por que é assim:** os três destinos são Goal explícito do charter (*"Submit types: save · save_and_add_parts · save_and_upload_docs"*) e vêm preservados do Blade legado — é ergonomia que o operador já tem hoje.
- **Regressão que defende:** um redirect que ignore o botão joga o atendente de volta na lista, e ele reabre a OS na mão a cada atendimento.
- **Teste:** `JobSheetCreateContratoTest`, em DOIS — *"UC-JSC-03: os atalhos de peças e documentos levam à OS
  recém-criada"* (verde; confere que o destino aponta para o id recém-criado, não para uma rota genérica) e
  *"UC-JSC-03: o botão \"salvar\" documentado no charter é aceito na abertura da OS"*.
- **Resolvido em 2026-12-21:** o charter e o RUNBOOK listavam `save`, mas a validação aceitava só os dois atalhos e
  recusava `save` em silêncio (o erro não tem campo na tela). A Page React manda `save` no Salvar e, por um
  `setData` seguido de `post`, mandava `save` **também** nos atalhos. A T19 do E2E travava aí. Correção: `save`
  entra na validação, e a Page aplica o botão escolhido no próprio envio (`transform`).
- **Status: 🧪** _os três destinos e a ausência do campo; o arquivo voltou à lane `verticais-pest.yml`_

## UC-JSC-04 · O custo estimado digitado em pt-BR não infla (Tier 0 · VALOR)
- **Persona:** quem atende digita `1.234,56` porque é assim que se escreve dinheiro aqui.
- **Aceite:** Dado um custo digitado em formato brasileiro · Quando abro a OS · Então o valor gravado é **idêntico** ao que o parser canônico do projeto (`Util::num_uf`) produz para a mesma entrada — verificado por dois caminhos independentes: (A) o valor lido do banco depois do POST, (B) o parser chamado direto, sem passar pela tela. E nenhuma dessas entradas pode virar um número absurdo.
- **Por que o aceite é uma identidade, e não um número fixo:** fixar `1234.56` à mão criaria um segundo oráculo do parser dentro do teste, que drifaria dele. O contrato que interessa é *"esta tela usa o parser canônico do projeto"* — e é isso que a identidade prova.
- **Regressão que defende:** a classe do incidente de 2026-06-05 — o ponto lido como separador de milhar transformando centenas em centenas de milhares. O caso concreto do dano está registrado na REGRA MESTRE de [`proibicoes.md`](../../../../../memory/proibicoes.md); aqui ele vira teste.
- **Teste:** `JobSheetCreateContratoTest` — *"UC-JSC-04: o custo estimado digitado em pt-BR é gravado pelo parser canônico"*.
- **Status: 🧪** _passou no CT 100 — as 4 entradas pt-BR batem com o parser canônico_

## UC-JSC-05 · Sem permissão, a abertura não existe
- **Persona:** usuário do negócio que não trabalha com OS.
- **Aceite:** Dado usuário sem `job_sheet.create` · Quando abro o formulário **ou** submeto uma OS · Então **403** nas duas — e nenhuma OS é criada.
- **Por que o aceite confere a contagem também:** um 403 na resposta que ainda assim gravasse seria pior do que um 200 honesto, e nenhum assert de status code sozinho pega isso.
- **Teste:** `JobSheetCreateContratoTest` — *"UC-JSC-05: usuário sem job_sheet.create recebe 403 na abertura de OS"*.
- **Status: 🧪** _passou no CT 100; nenhuma OS foi criada sob 403_

## UC-JSC-06 · Cada OS sai com o seu número
- **Persona:** o cliente que sai da loja com um número na mão e liga citando esse número.
- **Aceite:** Dado que abro duas OS no mesmo negócio · Quando ambas são criadas · Então cada uma tem número **não vazio** e os dois números são **diferentes**.
- **Por que é assim:** o `store` gera o número por contador de referência do negócio, prefixado pelo que estiver em `business.repair_settings` (é o `job_sheet_prefix` que a tela de configurações grava — UC-RSET-01).
- **Regressão que defende:** número repetido faz duas OS responderem pela mesma ligação; número vazio tira do cliente a única referência que ele tem.
- **Teste:** `JobSheetCreateContratoTest` — *"UC-JSC-06: cada OS aberta recebe um número não vazio e distinto"*.
- **Status: 🧪** _passou no CT 100_

## UC-JSC-07 · O defeito relatado é texto e é gravado
- **Persona:** o atendente que anota o que o cliente diz no balcão.
- **Aceite:** Dado que preencho "Defeitos relatados" com texto · Quando salvo a OS · Então ela é criada, sem erro de validação, e o texto fica gravado na OS.
- **Regressão que defende:** a validação exigia uma lista, mas a tela e o Blade mandam texto e a coluna é texto. Nenhuma OS com defeito relatado salvava pela tela nova ("defects deve ser um conjunto"). A T19 do E2E travava nesse ponto.
- **Teste:** `JobSheetCreateContratoTest` — *"UC-JSC-07: o defeito relatado digitado na abertura da OS é aceito e gravado"*.
- **Status: 🧪** _novo; roda no CI_

## UC-JSC-08 · O tipo de serviço é uma das três opções
- **Persona:** o atendente no balcão.
- **Aceite:** Dado o formulário da OS · Então "Tipo de serviço" oferece *Cliente traz ao balcão* (padrão) · *Coleta* · *No local*, como os três rádios do Blade · E sem tipo válido a OS não é criada e o erro aparece **no campo**.
- **Regressão que defende:** a tela nova trocou os rádios por texto livre. A coluna é enum obrigatório: vazio ou texto qualquer passava na validação, o INSERT falhava dentro do `try` e a tela voltava sem dizer nada. A T19 do E2E travava aí (2026-12-21).
- **Teste:** `JobSheetCreateContratoTest` — *"UC-JSC-08: sem tipo de serviço válido a OS não é criada e o erro aponta o campo"*.
- **Status: 🧪** _novo; roda no CI (lane verticais-pest)_

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Limite de crédito também na OS (pedido de 2026-10-23) `[V0]` — Dado um cliente com
  limite de 2.000,00 e 1.800,00 em aberto, Quando abro uma OS com custo estimado de 500,00, Então com a
  empresa em "avisar" a OS abre com o aviso "passa 300,00 do limite"; em "bloquear" ela não abre. É a
  mesma escolha da venda (`Sells/Create.casos.md`). Mexe em valor: Regra Mestre. Fonte: Omie (o limite
  vale para OS, contrato e pedido); US-CRM-081.
  - Pedido: P-029
  - Âncora: US-CRM-081 · Omie
  - Fazer: Checar o limite ao abrir a OS, com a mesma escolha da venda.
  - Hoje: miss | Não tem | 
  - Comunicação visual: ok | Sim | OS de serviço
  - Etiquetas: valor, miss, cv, decisao
- **[BACKLOG]** OS de bem recebido para conserto com nota (pedido de 2026-10-23) — Dado um cliente
  empresa que manda o equipamento com nota de remessa para conserto, Quando abro a OS, Então informo a
  chave dessa nota e, na entrega, a nota de retorno sai ligada a ela, separada da cobrança do serviço.
  CFOP de exemplo: 1.915 na entrada e 5.916 no retorno; o contador confirma. Fonte: UC-TRB-23 do
  protótipo fiscal (falta).
  - Pedido: P-044
  - Âncora: `UC-TRB-23` · CFOP de exemplo 1.915 e 5.916
  - Fazer: Campo da chave da nota de entrada na OS; nota de retorno ligada na entrega.
  - Hoje: miss | Não tem | 
  - Comunicação visual: gray | Pouco | é da assistência técnica
  - Etiquetas: miss
- **[BACKLOG]** Funcionário que executou cada serviço da OS (pedido de 2026-10-23) — Dado uma OS com
  "troca de pneu" e "balanceamento", Quando cada serviço é feito por um mecânico diferente, Então
  indico quem executou cada um, o nome sai na ficha da OS e na comissão. Hoje a OS tem um só "Técnico
  responsável" (`service_staff`) e a OS da Oficina tem um só mecânico responsável
  (`assigned_user_id`); nenhuma das duas registra quem fez cada serviço. A venda tem o caso irmão
  (Sells/Create.casos.md).
  - Pedido: P-061
  - Âncora: `Repair/JobSheet/Create.casos.md`
  - Fazer: Executor por serviço da OS, além do técnico responsável.
  - Hoje: part | Em parte | A OS tem um só técnico responsável; a OS da Oficina, um só mecânico
  - Comunicação visual: ok | Sim | equipe de instalação
  - Clientes: Global Pneus, PraMoto, Mecânica Casa Grande
  - Etiquetas: part, cv, decisao

---

## Rastreabilidade

| UC | Defendido por | Eixo |
|---|---|---|
| 01 | `JobSheetCreateContratoTest` | Tier 0 — isolamento (ADR 0093) |
| 02 | `JobSheetCreateContratoTest` | Non-Goal do charter — FSM (ADR 0143) |
| 03, 06 | `JobSheetCreateContratoTest` | ergonomia preservada do legado |
| 04 | `JobSheetCreateContratoTest` | Tier 0 — VALOR (REGRA MESTRE) |
| 05 | `JobSheetCreateContratoTest` | permissão |

## Onde estes casos são provados — e onde **não** são

A lane `modules-pest.yml` (matrix `Repair`) **dispara** neste PR: os `paths:` dela incluem
`Modules/Repair/**` e `resources/js/Pages/Repair/**`. Mas ela roda `vendor/bin/pest` com
`DB_CONNECTION=sqlite` `:memory:` e **sem migrate** — o schema UltimatePOS é MySQL-only.
Nessa lane estes UCs **pulam**, e o verde dela prova só que o arquivo carrega.

Existe uma segunda lane com MySQL real — `verticais-pest.yml`. Este arquivo ficou **fora dela**
de 2026-09-05 ([PR #6887](https://github.com/wagnerra23/oimpresso.com/pull/6887)) a 2026-12-21.
A catraca de lá é allowlist **verde**: arquivo que avermelha fica de fora e vira dívida
datada no comentário da lane. O que segurava este arquivo era o **UC-JSC-03** (`save` recusado);
resolvido em 2026-12-21, o arquivo **voltou à lane**.

Duas consequências que ficam ditas em vez de descobertas depois:

1. **A prova real sai do CT 100** (MySQL, `docker exec oimpresso-staging`), nunca local
   ([ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)).
   `0 failed` não é prova de nada — o que se lê é a contagem de **assertions** (LC-13).
2. **A lane não dispara em `synchronize`** (`types: [opened, reopened, ready_for_review]`),
   então um push posterior ao PR não a re-executa; é preciso disparo manual.

## Revalidação — 2026-09-05 (contrato inicial)

Tela sem casos até aqui: o módulo tinha **1** `casos.md` em 14 telas
(`node scripts/governance/module-surface.mjs Repair`). Este arquivo nasce com os seis UCs
acima e o teste que os cita.

### Recibo do run — CT 100, 2026-09-05

`tailscale ssh root@ct100-mcp "docker exec -e DB_CONNECTION=mysql oimpresso-staging php artisan test
Modules/Repair/Tests/Feature/JobSheet{AddParts,Create,Edit,Show}ContratoTest.php"`

**24 passed · 4 failed · 100 assertions.** A contagem de assertions é o que se lê aqui: os quatro
arquivos `Wave3B6JobSheet*` vizinhos saem verdes pulando tudo por falta de dado pré-existente
(`Sem JobSheet.`, `Precisa de 2+ biz.`), e `0 failed` num run que não rodou nada não prova coisa
alguma (LC-13). Por isso as fixturas destes contratos são criadas pelo próprio teste no tenant 98.

Os **4 vermelhos são achados**, não testes mal escritos — cada um está descrito no UC a que
pertence, com o erro literal. Nenhum deles é conserto desta sessão: dois mexem no caminho de
gravação (Tier 0, REGRA MESTRE) e um é divergência entre charter e código cujas duas saídas
apontam para lados opostos. A correção é decisão [W].

Durante a revisão, um destes testes ficou verde por engano meu: `not->toHaveKey($id, $mensagem)`
compara CHAVE + VALOR, então o texto virou o valor esperado e o assert deixou de morder. Corrigido
para comparar a lista de chaves, e re-medido — voltou a acusar. É a família da lápide §5 2026-07-28
(mensagem passada como needle), e fica registrado porque um falso verde é pior que um vermelho.

## Revalidação — 2026-12-14 (usabilidade, só apresentação)

Cabeçalho migrado para o `@/Components/PageHeader` canônico (subtítulo diz que `*` é obrigatório) e o Salvar mostra spinner + "Salvando…". `post`, endpoint, campos e `submit_type` intactos; nenhum UC mudou de comportamento — o Status de cada um segue o do último run no CT 100.
