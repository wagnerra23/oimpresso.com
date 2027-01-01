---
id: resources-js-pages-fiscal-sped-casos
casos: SPED e livros · /fiscal/sped
irmaos: Sped.charter.md (lei)
tecnica: Caso de uso = narrativa do operador + critério de aceite (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2027-01-01"
---

> **Revalidação `last_run` 2027-01-01 — texto da gaveta:** a frase da prévia dizia "perfil A" e passou a dizer "no perfil
> escolhido em Certificado", porque o perfil agora é da empresa (UC-FCFG-41). Nenhum UC desta tela cita essa frase.

> **Revalidação `last_run` 2026-12-02 — régua sem texto vermelho (#11771):** a régua deixou a variante
> `destructive` do Alert e ganhou `data-regua` (fundo `--fx-bg-2`, borda laranja quando bloqueada). Os UCs da
> régua leem as 4 checagens com ✓/✕, o motivo em texto e o `data-ok` — nada disso mudou; nenhum UC cita a
> cor do texto. O `data-contract="validacao-competencia"` e o `data-ok` da barra foram mantidos.

# Casos de Uso & Aceite — SPED e livros

> **Revalidação `last_run` 2026-09-04 — Onda 10 Fiscal (os Goals do charter do Cowork que a
> Onda 9 não entregou):** entram **UC-FSF1-01** (o bloqueio diz QUANDO deixa de bloquear),
> **UC-FSF1-06** (blocos do arquivo) e **UC-FSF1-07** (validação externa). Os três são
> **comportamento invocado**, não source-grep: chamam `SpedController::checagens` e
> `SpedReferenciaArquivoService` e olham o resultado. Cada um vem com **bite-test** — apontar o
> serviço para um arquivo ausente derruba a estrutura e a afirmação de validação junto.
>
> ⚠️ **O que Pest NÃO prova aqui, e não é fingido:** se a barra de validação está na PÁGINA ou
> dentro do drawer. Isso é posição de DOM; o veredito vem do smoke visual e do gate
> `contrato-de-tela` (que checa âncora + copy + ordem — rodado nos 4 modos do job, todos rc=0, com
> bite-test provando que reprova copy ausente e ordem trocada). Os UCs acima assertam o **payload**
> do servidor, que é o que determina o que a tela pode renderizar.

> **Revalidação `last_run` 2026-09-03 — Onda 9 Fiscal (F1 Cowork · régua de geração + golden):**
> entram **UC-FSF1-03** e **UC-FSF1-05**, os dois casos que desceram do Cowork vermelhos de
> propósito. Rodado no CT 100, MySQL de staging: **14 passed (182 assertions)** no arquivo novo, e a
> suíte `Sped|SimplesOnly` foi de **32 passed** (árvore original) para **46 passed** — +14, batendo
> exatamente com os casos adicionados. As **2 falhas** que aparecem nessa suíte são **pré-existentes
> e não deste PR** (medidas na árvore original antes de qualquer mudança): `SimplesOnlyGateTest`
> colide em `users_username_unique` porque o banco do CT 100 **persiste** entre runs, e
> `CuradorEngineTest` é de outro módulo, pego pelo filtro.
>
> ⚠️ **O §recibo de 2026-07-27 abaixo CADUCOU e fica preservado como fato datado.** Medido em
> 2026-09-03: `nfe_emissoes` **existe** no staging do CT 100 (`Schema::hasTable` = SIM) — o
> provisionamento de 2026-07-28 fechou aquela lacuna. O que **não** caducou: a lane de CI segue
> SQLite in-memory, e nenhum caso desta tela deve depender de banco pra rodar lá.


> **Revalidação `last_run` 2026-09-01 — Onda 1 Fiscal (saneamento `fx-*` → DS):** mudança de
> **apresentação apenas** — `fx-callout` → `<Alert>`, 4 `fx-chip` → `<Button>`, `fx-search` +
> `<input type="search">` → `<Input>`, `fx-filters` → `<Inline>`, 3 `fx-btn` → `<Button>` (o de
> download virou `<Button asChild>` sobre o `<a download>`, preservando o atributo). Conferi os
> 10 UC um a um: **todos assertam backend** — Tier 0 cross-tenant, validação de competência,
> superfície do gerador/rota, CFOP 5102×6102, MotorTributário, totalizador C190, constantes de
> fallback, gate de permissão e a flag de config. **Nenhum toca o `.tsx`.**
> Dois pontos checados no código, não presumidos: **(a)** a âncora `data-contract="fiscal-sped-
> status"` sobreviveu à troca do `<div>` pelo `<Alert>` (`contrato-de-tela` rc=0, com a copy
> literal "Próximas Waves:"); **(b)** o `role="region"` + `aria-label` do banner foram MANTIDOS
> — o `<Alert>` traz `role="alert"` embutido (live-region assertiva, errado para banner
> informativo estático), e o `{...props}` dele vem depois do padrão, então o override pega.
> **Nenhum teste foi re-executado** (Pest = CT 100).

> **Revalidação `last_run` 2026-08-28 — o que foi conferido:** este PR muda a tela em **um único ponto**: o atributo `data-contract="fiscal-sped-status"` no wrapper, âncora do mapa [`fiscal-sped.map.json`](../../../../memory/requisitos/Fiscal/fiscal-sped.map.json). Conferi o diff do `.tsx` contra a lista de UC deste arquivo — **nenhum UC depende de atributo de DOM**, logo nenhum aceite mudou. **Nenhum teste foi re-executado** nesta revalidação (Pest = CT 100); os vereditos seguem como estavam.

> Persona: **Eliana (contadora)** — gera/confere EFD-ICMS/IPI mensal. Cockpit Fiscal.
> Âncora de contrato: SPEC `US-FISCAL-010` (panorama) + `US-FISCAL-016`/`US-FISCAL-017` (gerador) +
> `US-FISCAL-020` (MotorTributario) + `Sped.charter.md`. Layout: Guia Prático EFD-ICMS/IPI v3.1.1
> perfil A (EFD instituída pelo **Ajuste SINIEF 02/2009**); CFOP pela tabela do **Convênio S/Nº de
> 15/12/1970** (5xxx = operação interna · 6xxx = interestadual); CSOSN 102 = "tributada pelo Simples
> Nacional sem permissão de crédito" (**Ajuste SINIEF 07/2005**).
>
> **Âncora:** `CU-FISC-15` do SDD §6.4 (fronteira de valor `[V0]`) — declarada em 2026-09-04, depois
> da Onda 9. Os UC abaixo exercitam os **cinco primeiros** sub-itens dele: motor tributário resolve
> alíquota/CST/CFOP (`UC-FSPED-05`) · fallback Simples preservando o CFOP por UF (`UC-FSPED-06` +
> `UC-FSPED-04`) · trava do download em 503 (`UC-FSPED-09` + `UC-FSPED-10`) · cross-tenant antes de
> qualquer query (`UC-FSPED-01`) · competência recusada (`UC-FSPED-02` + `UC-FSF1-03`). O enunciado
> "os 23 registros canônicos" é conferido pelo golden file (`UC-FSF1-05`).
>
> ⚠️ **O sub-item 6 do CU-FISC-15 — importar o TXT no PVA-EFD oficial — segue SEM prova.** Ele está
> no backlog do fim deste arquivo: é ferramenta externa da Receita, nenhuma lane a executa, e o
> próprio golden expõe dois motivos pelos quais o PVA recusaria hoje (CNPJ/IE vazios e UF fixa).
> Declarar esta âncora **não** afirma que o CU está fechado — o veredito vem da lane (G-7), nunca
> deste arquivo.
>
> ⚠️ **Tela toca VALOR FISCAL** (regra-mestre cálculo · proibicoes.md): o gerador produz totais ICMS
> no TXT (Bloco C190/E110). Ver `d1_calculo` no scorecard.
>
> **Status:** ✅ passa (UC-id com veredito `pass` no manifesto) · 🧪 UC citado por teste, veredito
> ainda não capturado no manifesto · ⬜ não verificado · ❌ quebrou.

## Onde estes testes realmente rodam (recibo — não afirmação atemporal)

Medido em **2026-07-27**, `tailscale ssh root@ct100-mcp "docker exec -e DB_CONNECTION=mysql
oimpresso-staging php artisan test --filter=..."`:

| Suíte | Resultado medido |
|---|---|
| `SpedIcmsIpiGeneratorServiceTest` + `SpedMotorTributarioIntegrationTest` | **21 passed** (97 asserções) |
| `SpedControllerTest` (caso que toca `nfe_emissoes`) | **skip** — tabela ausente no staging |
| `SimplesOnlyGateTest` (HTTP 403/503) | **skip** — mesma causa |

**Limite honesto:** a lane de CI (`modules-pest.yml`) roda **SQLite in-memory**, e o staging do CT 100
**não tem as migrations do NfeBrasil**. Logo os casos que precisam de `nfe_emissoes` **não executam em
nenhuma lane disponível hoje** — é lacuna de ambiente, não defeito de teste. Re-rode o comando acima em
vez de editar estes números.

## UC-FSPED-01 — A geração nunca cruza business (Tier 0)
Status: 🧪 (`SpedIcmsIpiGeneratorServiceTest::UC-FSPED-01 · gerar lança RuntimeException cross-tenant` — **passa**; `SpedControllerTest::UC-FSPED-01 · agregação de períodos` chama GET /fiscal/sped com notas do mês nas empresas 98 e 99 e confere que o painel conta só as da sessão — até 2026-11-06 contava sem usuário autenticado e sem dado, e passava com a tabela vazia)
Dado a sessão do business X · Quando alguém pede a geração do SPED do business Y (X≠Y) · Então
`RuntimeException: Cross-tenant attempt` **antes de qualquer query**, e a agregação do painel só conta
notas do business da sessão. Âncora: ADR 0093 (`business_id` global scope, Tier 0 IRREVOGÁVEL).
**Pronto quando:** biz=98 pedindo biz=99 lança; biz=98 pedindo biz=98 segue o fluxo normal.

## UC-FSPED-02 — Competência inválida é rejeitada antes de gerar
Status: 🧪 (`SpedIcmsIpiGeneratorServiceTest::UC-FSPED-02 · …ano < 2020` / `…ano > ano atual` / `…mes fora 1-12` — 3 casos, **passam**)
Dado ano anterior a 2020, ano futuro, ou mês fora de 1–12 · Quando a contadora pede o arquivo · Então
`InvalidArgumentException` ("Ano inválido" / "Mês inválido") — nunca um TXT de competência impossível.
**Pronto quando:** 2019, ano+1, e os meses 0/13/-1/99 falham; competência corrente passa.

## UC-FSPED-03 — O gerador é público e a rota de download existe
Status: 🧪 (`SpedIcmsIpiGeneratorServiceTest::UC-FSPED-03 · gerar method público existe + signature canônica` + `SpedControllerTest::UC-FSPED-03 · SpedController expõe gerar()…` — **passam**)
Dado o contrato do módulo · Quando outra camada chama o gerador · Então existe
`SpedIcmsIpiGeneratorService::gerar(int $businessId, int $ano, int $mes): string` e a rota nomeada
`fiscal.sped.icms-ipi` (`GET /fiscal/sped/icms-ipi/{ano}/{mes}`) está registrada.
**Pronto quando:** reflection confirma a assinatura e `Route::has('fiscal.sped.icms-ipi')` é verdadeiro.
_(Este UC substitui o guard revogado "Controller é placeholder — sem gerador SPED real ainda", que
ficava verde só porque assertava a ausência dos nomes `exportSped`/`gerarEFD` enquanto o gerador real
se chama `gerar`. Ver cabeçalho do `SpedControllerTest`.)_

## UC-FSPED-04 — CFOP segue a UF: 5102 interno, 6102 interestadual (Tier 0 · risco de multa)
Status: 🧪 (`SpedMotorTributarioIntegrationTest::UC-FSPED-04 · …CFOP 5102 (interno)…` + `…CFOP 6102 (interestadual)… (audit R1)` — **passam**)
Dado venda SC→SC (interna) e SC→RS (interestadual) · Quando o fallback resolve o tributo do item ·
Então CFOP **5102** no primeiro e **6102** no segundo, e o NCM real é preservado quando informado.
Âncora: US-FISCAL-020 + audit sênior 2026-05-25 R1 — o hardcode 5102 gerava SPED inválido em venda
interestadual (exposição a multa). Tabela CFOP: Convênio S/Nº de 1970.
**Pronto quando:** `fallbackSimplesNacional('SP','SP',null)` → 5102 e `('SC','RS','61091000')` → 6102.

## UC-FSPED-05 — Com MotorTributario configurado, o ICMS é o calculado (não o fallback)
Status: 🧪 (`SpedMotorTributarioIntegrationTest::UC-FSPED-05 · resolverTributoItem com motor configurado…` — **passa**)
Dado motor devolvendo Lucro Presumido (CST 00, CFOP 6102, alíquota 18%) e item de base 1.000,00 ·
Quando resolve o tributo · Então `vl_icms = 180,00`, CST/CFOP/NCM vêm do motor e **não** do fallback.
Âncora: US-FISCAL-020. ⚠️ Toca valor fiscal — mudança aqui exige a regra-mestre de cálculo.
**Pronto quando:** base × alíquota bate por dois caminhos (asserção do teste + recomputação à mão).

## UC-FSPED-06 — Sem regra no motor, cai no Simples Nacional sem quebrar
Status: 🧪 (`SpedMotorTributarioIntegrationTest::UC-FSPED-06 · …fallback quando motor lança NcmObrigatorioException` + `UC-FSPED-06 · instanciação sem motor (legado)…` — **passam**)
Dado motor que lança `NcmObrigatorioException`/`TributacaoNaoConfiguradaException` (caso biz=4 hoje), ou
serviço instanciado sem motor (legado) · Quando resolve o tributo · Então CSOSN **102**, alíquota 0 e
ICMS 0 — degradação graciosa, sem exceção vazando pro download. Âncora: US-FISCAL-020 + SINIEF 07/2005.
**Pronto quando:** o fallback devolve 102/5102 e a instanciação sem DI continua funcionando.

## UC-FSPED-07 — O totalizador C190 agrupa por CST|CFOP|alíquota, não por hardcode
Status: 🧪 (`SpedMotorTributarioIntegrationTest::UC-FSPED-07 · keyTotalizadorC190 não retorna mais hardcode "102"…` — **passa**)
Dado itens com CST/CFOP/alíquota distintos · Quando monta a chave do totalizador C190 · Então a chave é
**composta** (contém CST, CFOP e separador `|`) e nunca a constante "102" — senão operações diferentes
colapsariam numa linha só do Bloco C190. Âncora: US-FISCAL-020 GAP-3.
**Pronto quando:** `keyTotalizadorC190` de um item CST 00/CFOP 6102/18% difere da chave do Simples.

## UC-FSPED-08 — Os fallbacks vivem em constantes nomeadas, não espalhados
Status: 🧪 (`SpedMotorTributarioIntegrationTest::UC-FSPED-08 · refactor define constantes FALLBACK_* centralizadas` — **passa**)
Dado o serviço · Quando se procura o valor de fallback · Então ele está em constante única
(`FALLBACK_NCM_SEM_CADASTRO='00000000'`, `FALLBACK_CST_CSOSN_SIMPLES_SEM_CREDITO='102'`,
`FALLBACK_CFOP_VENDA_INTERNA_SIMPLES='5102'`, `FALLBACK_CFOP_VENDA_INTERESTADUAL_SIMPLES='6102'`,
`FALLBACK_ALIQ_ICMS_SIMPLES=0.0`). Âncora: US-FISCAL-020 GAP-3 (audit sênior).
**Pronto quando:** `getConstants()` traz as 5 chaves com exatamente esses valores.

## UC-FSPED-09 — O download é gated por permissão e pela trava do Simples
Status: 🧪 (`SimplesOnlyGateTest::UC-FSPED-09 · …403` / `…503 quando flag true` / `…superadmin bypassa` / `…flag false libera` — 4 casos; **skipam** hoje por falta de `nfe_emissoes`, ver §recibo)
Dado a rota de download · Quando o usuário **não** tem `fiscal.sped.export` · Então **403** (a permissão
é checada antes de tudo). Quando tem a permissão mas `fiscal.sped_simples_only_lock` está ligada · Então
**503** explicativo citando GAP-FISCAL-003, preservando a visualização do painel. Superadmin bypassa;
flag desligada libera. Âncora: charter (permissão `fiscal.sped.export`) + Onda ESTABILIZAR 2026-05-25.
**Pronto quando:** os 4 status batem numa lane com as migrations do NfeBrasil aplicadas.

## UC-FSPED-10 — A trava nasce ligada em produção e mora no config canônico
Status: 🧪 (`SimplesOnlyGateConfigTest::UC-FSPED-10 · flag default = true…` / `…vive em config/fiscal.php` / `…SpedController referencia a flag` — 3 casos, rodam sempre)
Dado nenhuma configuração explícita · Quando o app lê `fiscal.sped_simples_only_lock` · Então o default é
**true** (fail-secure: sem trava, um TXT com hardcode sairia pro Fisco), a chave vive em
`config/fiscal.php` e o `SpedController::gerar` de fato a consulta. Âncora: audit sênior R1.
**Pronto quando:** default true, chave no arquivo canônico, e o Controller referencia a flag.

## UC-FSPED-11 — O COD_VER do 0000 é o do leiaute do ano do período
Status: 🧪 (`SpedEstruturaLeiauteTest::UC-FSPED-11` — 3 casos, rodam sem banco · `SpedControllerTest::UC-FSPED-11` — o cabeçalho do download)
Dado uma competência de 2025, 2026 ou 2027 · Quando o gerador monta o `0000` · Então `COD_VER` é `019`,
`020` e `021`, respectivamente — a tabela 3.1.1 da **NT 2026.001 v1.0**, e o cabeçalho `X-Sped-Layout-Version`
do download declara o mesmo valor. Os campos novos do 021 ficam em registros que o
gerador não escreve, e o teste reprova se um deles entrar sem o campo. Ano sem leiaute mapeado (2028) é
**recusado**, não gerado com a versão de outro ano. Âncora: NT 2026.001 §3.1.1.
**Pronto quando:** o código sai por período, e não fixo em `018` (que só vale para 2024), no arquivo e no cabeçalho.

## UC-FSPED-12 — Os 10 blocos obrigatórios saem, na ordem do Guia Prático
Status: 🧪 (`SpedEstruturaLeiauteTest::UC-FSPED-12`)
Dado qualquer competência · Quando o TXT é gerado · Então os blocos aparecem na ordem
**0, B, C, D, E, G, H, K, 1, 9**. Âncora: Guia Prático v3.2.3, Cap. II, Seção 1 — *"É obrigatória a
apresentação de todos os blocos, na sequência"*. Antes saíam só 0, C, E, H e 9.
**Pronto quando:** a sequência de blocos do arquivo é exatamente essa.

## UC-FSPED-13 — Cada encerramento conta as linhas do próprio bloco
Status: 🧪 (`SpedEstruturaLeiauteTest::UC-FSPED-13`)
Dado o TXT gerado · Então todo `x990` declara as linhas do bloco (abertura e encerramento inclusos), o
`9990` conta também o `9999` (Guia v3.2.3, registro 9990, campo 02 — antes contava uma a menos), cada
`9900` bate com as ocorrências reais do registro e o `9999` com o total de linhas.
**Pronto quando:** nenhuma contagem declarada difere da contagem real.

## UC-FSPED-14 — Mês sem NF-e gera arquivo com os indicadores válidos
Status: 🧪 (`SpedEstruturaLeiauteTest::UC-FSPED-14`)
Dado uma competência sem NF-e autorizada · Então `C001` sai `1` (antes saía `0`, porque `empty()` sobre
Collection é sempre falso), `0001`/`E001`/`9001` saem `0` (único valor válido no Guia), B/D/G/K saem sem
dados (`K010` só existe com `K001`=0) e o Bloco 1 traz `1001`=0 com o `1010` de 13 indicadores.
⚠️ Os 13 indicadores do `1010` saem `N` até o contador decidir — ver perguntas abertas na US-FISCAL-028.
**Pronto quando:** os indicadores de abertura batem com o Guia num mês vazio.

## UC-FSPED-15 — Os 23 registros do gerador saem no arquivo de um mês com nota
Status: 🧪 (`SpedBlocosNoArquivoTest::UC-FSPED-15`)
Dado uma competência com uma NF-e autorizada · Quando o TXT é gerado · Então `0000`, `0001`, `0005`, `0150`,
`0190`, `0200`, `0990`, `C001`, `C100`, `C170`, `C190`, `C990`, `E001`, `E100`, `E110`, `E116`, `E990`,
`H001`, `H990`, `9001`, `9900`, `9990` e `9999` aparecem como linha do arquivo. Substitui o caso que só
procurava os nomes dos métodos no código-fonte.
**Pronto quando:** a lista é conferida contra as linhas `|REG|…|` do TXT, não contra o fonte.

## UC-FSPED-16 — O E110 soma o ICMS dos C190, e o E116 só sai com ICMS a recolher
Status: 🧪 (`SpedBlocosNoArquivoTest::UC-FSPED-16`)
Dado duas NF-e de 1.000,00 e 500,00 com ICMS de 18% · Então os C190 somam 270,00 de ICMS, o `E110` sai com
débito, saldo apurado e ICMS a recolher de 270,00, e o `E116` sai uma vez com 270,00 vencendo dia 20 do mês
seguinte. Dado o mesmo mês sem ICMS (Simples, sem motor) · Então o `E110` sai zerado, não há `E116` e o
`E990` conta 4 linhas.
**Pronto quando:** os dois lados (com e sem ICMS) são lidos no arquivo gerado.

## UC-FSPED-17 — O Bloco H sai sem movimento
Status: 🧪 (`SpedBlocosNoArquivoTest::UC-FSPED-17`)
Dado qualquer competência · Então `H001` = 1, `H990` = 2 e nenhum `H005`/`H010`. O inventário real (declaração
de 31/12) depende da integração com o Estoque e segue fora deste caso.

## UC-FSPED-18 — As notas do mês batem com o SPED antes de entregar

Status: 🧪 (`ConferenciaDasNotasTest::UC-FSPED-18`)

**Dado** as notas de um mês **Quando** se pede "Conferir com as notas" **Então** o sistema gera o SPED sem baixar, compara
cada nota com o registro C100 (valor, base, ICMS, ST, IPI, PIS e Cofins, lidos do XML autorizado) e lista a nota e o campo
que não batem, a que falta e a cancelada fora do arquivo. Só da empresa; exige `fiscal.sped.export`. Não libera o download.

## UC-FSF1-03 — Competência em aberto é recusada antes de qualquer query
Status: 🧪 (`SpedOndaF1Test` — 10 casos: 4 sobre a guarda do Service + 6 sobre a régua da tela. **14 passed (182 assertions)** medidos no CT 100 em 2026-09-03; o manifesto do G-7 é alimentado pelas lanes de CI, não por rodada local — daí 🧪 e não ✅)
Dado uma competência cujo mês ainda não terminou · Quando alguém pede a geração — pela tela ou
chamando o Service direto · Então a recusa acontece **na validação, antes de qualquer query**:
`InvalidArgumentException` com "Competencia em aberto", e na tela o botão fica desabilitado com o
motivo no `title`. Até esta onda **só a tela bloqueava**; o Service aceitava.
Âncora: `FiscalOndasF1Test` (Cowork 2026-09-03) + Guia Prático EFD-ICMS/IPI v3.1.1 perfil A — o
registro **0000** declara `DT_INI`/`DT_FIN` do período de apuração, então um mês não encerrado
produziria movimento parcial se apresentando como a apuração fechada daquele período.
**A régua da tela tem 4 checagens, cada uma com ✓/✕ e o motivo em texto**, avaliadas no servidor
(`SpedController::checagens` — a tela renderiza, não decide):

| # | Checagem | Reprova quando | Prova |
|---|---|---|---|
| a | `ano-minimo` — ano ≥ 2020 | competência de 2019 | motivo cita "2019" e "2020" |
| b | `nao-futura` — competência não-futura | competência de daqui a 2 meses | motivo cita a competência `mm/aaaa` |
| c | `fechada` — mês encerrado | competência corrente | motivo cita a competência e o registro `0000` |
| d | `trava` — `fiscal.sped_simples_only_lock` | trava ligada e usuário não-superadmin | motivo cita a chave da flag; superadmin dispensa |

**Pronto quando:** cada critério reprova isoladamente com o motivo certo, uma competência
inteiramente válida aprova nas 4, e o mês corrente é recusado pelo Service com o tipo de exceção
que prova que nenhuma query rodou (business inexistente daria `RuntimeException`, não
`InvalidArgumentException`).

## UC-FSF1-05 — Existe golden file do TXT EFD-ICMS/IPI, e ele é bem-formado
Status: 🧪 (`SpedOndaF1Test` — 4 casos, **passam** no mesmo run acima; 🧪 pelo mesmo motivo — o veredito ainda não está no manifesto do G-7)
Dado o gerador · Quando se quer comparar a saída com uma referência · Então existe
`Modules/Fiscal/Tests/Fixtures/sped-icms-ipi-golden.txt`, produzido a partir da **saída real** do
`SpedIcmsIpiGeneratorService` (tenant fictício 98 · competência 2026-01 · 1794 bytes · 47 linhas ·
SHA-256 `e4eeccd4…`), com o insumo e a receita de regeração declarados no `.meta.md` ao lado.
O teste não se contenta com `file_exists`: confere que toda linha é pipe-delimited, que o `0000`
abre com `COD_VER 018`/`COD_FIN 0`/`IND_PERFIL A`, que o `9999` fecha declarando `QTD_LIN` igual à
contagem real, que os 5 blocos abrem e fecham (`0001/0990`, `C001/C990`, `E001/E990`, `H001/H990`,
`9001/9990`), e que **cada contador `9900` bate com as linhas reais** do arquivo.
**Pronto quando:** apagar o golden deixa os 4 casos vermelhos (bite-test feito).

> ⚠️ **O que este golden EXPÔS, e não foi consertado nesta onda.** Ao gerar o arquivo pela primeira
> vez ponta-a-ponta, dois achados apareceram:
> **(1)** o gerador **quebrava com `TypeError` antes de terminar** — o `foreach` dos contadores do
> Bloco 9 passa a chave do array para `registro9900(string $reg)`, e o PHP coage `'9001'`/`'9900'`/
> `'9990'`/`'9999'` para `int` (só `'0000'` e `'C100'` escapam, por causa do zero à esquerda e da
> letra). Corrigido com um `(string)` — zero efeito no conteúdo emitido. Ninguém tinha visto porque
> **nenhum teste chegava a gerar o arquivo**, e a trava fail-secure impede o download em produção.
> **(2)** o registro `0000` sai com **CNPJ vazio, IE vazia e `UF` fixa em `SP`**. Medido: a tabela
> `business` **não tem** `state`, `city`, `zip_code`, `landmark`, `tax_number`,
> `inscricao_estadual`, `mobile` nem `email` — no UltimatePOS elas moram em `business_locations`, e
> o Service cai no fallback `'SP'`. Como o CFOP interno×interestadual é decidido pela UF do
> emitente, **toda** operação é comparada contra SP. Isso é motor fiscal e **decisão do
> responsável**, não conserto silencioso — ver `sped-icms-ipi-golden.meta.md` §"O que este golden
> EXPÕE".

## UC-FSF1-01 — O bloqueio diz o motivo E a data em que deixa de bloquear
Status: 🧪 (`SpedOnda10Test` — 3 casos, rodam em toda lane: não tocam banco)
Dado a competência corrente, ainda em aberto · Quando [E] lê por que não pode gerar · Então o
motivo cita **a data em que a competência encerra** (último dia do próprio mês), além do critério
e da norma. Até a Onda 9 o motivo dizia só "o mês ainda não terminou": informava o *que* falta,
nunca *quando* deixa de faltar.

⚠️ **A data é o ENCERRAMENTO, não o prazo de entrega — e essa diferença tem um teste próprio.**
O protótipo do Cowork cita ali o campo `entrega` (dia 15 do mês seguinte). São coisas distintas:
09/2026 encerra em 30/09 e a entrega vence 15/10. Quem lesse "fecha em 15/10" esperaria duas
semanas a mais do que precisa para gerar. O prazo de entrega segue na coluna própria da tabela.
**Pronto quando:** o motivo do mês corrente contém a data de encerramento e **não** contém a de
entrega; o mês encerrado também informa em que data encerrou.

## UC-FSF1-02 — O bypass de superadmin é ação nomeada, não silêncio
Status: 🧪 (`SpedBypassSuperadminTest` — 6 casos. Medido no CT 100 em 2026-09-04: **5 passed, 1 skipped (13 assertions)**. O skipado é o 503 ponta-a-ponta, que exige a permission `superadmin` **semeada** — mesma lacuna de ambiente que já derruba o `UC-FSPED-09`. O caso do **403 rodou**, então a rota e o guard estão provados.)
Dado a trava `fiscal.sped_simples_only_lock` ligada (fail-secure) · Quando o superadmin abre a tela ·
Então a barra **diz** que o perfil dele dispensa a trava e que o download passa por cima de uma
proteção — e oferece **"Reativar trava nesta sessão"**. Reativada, o download é recusada **no
servidor** (503) com mensagem que aponta o clique de volta, não uma decisão de terceiro.
Quem não é superadmin não vê ação nenhuma, e `POST /fiscal/sped/trava` responde **403** — liberar
a trava global é decisão de [W], não de tela.

⚠️ **Divergência declarada com a fonte, e por quê.** O `UC-FSF1-02` do charter do Cowork quer a
tela abrindo **bloqueada** até o superadmin liberar (opt-in). O `SimplesOnlyGateTest::UC-FSPED-09 ·
superadmin bypassa flag` é **teste verde** e prova o contrário no servidor. Precedência do projeto:
*teste verde > casos > charter*. Então o **default preserva o comportamento provado** e a ação
explícita só consegue **restringir**. Inverter aquele contrato fiscal é decisão de [W] — que
escolheu esta forma em 2026-09-04.

- **A trava global NÃO é tocada.** `fiscal.sped_simples_only_lock` segue `true` em
  `config/fiscal.php` e protege todos os tenants; o que a ação alterna é só o bypass da própria
  sessão de quem clica.
- **Pronto quando:** sem ação, `trava.ok` é verdadeiro para superadmin (bite-test do default —
  trocar para opt-in deixa este caso vermelho antes de o teste HTTP quebrar); reativada, `trava.ok`
  é falso e o motivo cita "por você nesta sessão" + "um clique"; para não-superadmin o motivo
  continua o institucional; e a rota devolve 403 para quem não é superadmin.

## UC-FSF1-04 — A prévia é de um arquivo de REFERÊNCIA, e a tela diz isso
Status: 🧪 (`SpedOnda10Test` — 4 casos, incluindo o bite-test. Medido no CT 100 em 2026-09-04: o arquivo foi de **11 para 15 passed (81 assertions)**)
Dado que o operador quer conferir o formato antes de gerar · Quando abre a prévia · Então lê linhas
`|REG|…` **reais**, tiradas do arquivo de referência, com a tela declarando de quem ele é — o nome
vem do registro `0000` do próprio arquivo (`CI TENANT 98 (FICTICIO)`), não de um rótulo escrito à
mão que viraria mentira se o golden fosse regerado de outro tenant.

⚠️ **Duas coisas convivem sem se confundir, e essa é a regra.** `previaTxt` — a prévia do arquivo
**do operador** — continua `null`, com a ausência declarada: gerar o arquivo só pra pré-visualizar
contornaria a trava fail-secure. O que a página mostra é **outro arquivo**, de referência, e a copy
"Não é a sua competência" está travada no `contrato-de-tela` justamente para que uma edição futura
não apague a distinção.

**A amostra é uma linha por registro DISTINTO, não as N primeiras.** As 12 primeiras linhas do
arquivo cobrem só o Bloco 0 — o operador nunca veria um `C170` ou um `E110`. A primeira ocorrência
de cada registro cobre os 5 blocos, que é o que o protótipo desenha à mão.

- **Decisão [W] 2026-09-04.** O protótipo *encena* a prévia (Non-Goal do charter do Cowork: "não
  gerar o arquivo de verdade — a ação é encenada"). Em produção, encenar seria **fabricar**, o que
  as leis da onda proíbem. Levei as saídas honestas a [W] com a medição, e ele escolheu esta.
- **Pronto quando:** nenhum registro se repete na amostra; os 5 blocos aparecem; toda linha começa
  com `|<reg>|` de verdade; a amostra é **menor** que o arquivo (se virar o arquivo inteiro, deixa
  de ser amostra); o emitente sai do `0000`; e sem arquivo de referência a seção **some** em vez de
  inventar linhas (bite-test — um serviço com linhas escritas no código passaria nos outros três).

## UC-FSF1-06 — Os blocos do arquivo são medidos, não escritos
Status: 🧪 (`SpedOnda10Test` — 4 casos, incluindo o bite-test)
Dado o arquivo de referência EFD-ICMS/IPI · Quando [E] quer saber o que vai dentro de cada bloco ·
Então a tela lista, por bloco, **os registros que o arquivo realmente contém** — medidos linha a
linha pelo `SpedReferenciaArquivoService`, nunca uma lista canônica escrita à mão que apodrece no
primeiro ajuste do gerador. A soma das linhas por bloco bate com a contagem real do arquivo, e
registro repetido (as 22 linhas `9900`) conta linha sem repetir o nome na lista.

- **Regressão que defende:** uma lista escrita à mão continuaria "certa" na tela depois de o
  gerador parar de emitir um registro — e a contadora leria estrutura que o arquivo não tem.
- **Pronto quando:** os 5 blocos saem na ordem `0 · C · E · H · 9` com os registros reais, a soma
  bate, e apontar o serviço a um arquivo AUSENTE devolve `disponivel: false` com `blocos: []` —
  ausência declarada, nunca estrutura presumida (bite-test).

## UC-FSF1-07 — A tela não finge validação que não houve, nem nega a que houve
Status: 🧪 (`SpedOnda10Test` — 3 casos, incluindo 2 bite-tests)
Dado o cartão de validação externa · Quando [E] pergunta se o arquivo foi validado · Então lê o
estado **verdadeiro na data**: o smoke no PVA-EFD segue **nunca executado** (derivado da ausência
do recibo em `Modules/Fiscal/Tests/Fixtures/sped-pva-smoke.recibo.md`), e o arquivo de referência
**existe**, com bytes, linhas e SHA-256 lidos do disco.

⚠️ **Por que a copy do protótipo não pôde ser copiada.** O cartão do F1 diz literalmente
*"Golden file do TXT: não existe"*. O charter do Cowork é de 2026-08-24; o golden nasceu em
2026-09-03 ([PR #6708](https://github.com/wagnerra23/oimpresso.com/pull/6708)). Traduzir a copy
literal teria posto uma **afirmação falsa** na tela. Nada aqui é afirmado: tudo é lido do disco a
cada request, e o dia em que alguém rodar o PVA e deixar o recibo, a tela para de dizer "nunca
executado" **sozinha**, sem editar código.
- **Pronto quando:** `golden.presente` é verdadeiro contra o arquivo real; `pvaSmoke.executado`
  vira verdadeiro ao apontar para um arquivo que existe (bite-test — um texto fixo passaria no
  primeiro assert e falharia neste); e sem arquivo de referência, "apuração do ICMS no arquivo"
  cai junto, porque ela é medida pela presença do Bloco E.

## UC-FSPED-19 — Cada nota vai com o imposto do XML, e a apuração soma o que está neles `[must]` `[T0]`

**Dado** a função `sped_das_notas` ligada **Quando** o arquivo é gerado **Então** cada valor sai do XML autorizado, com um C190 por CST, CFOP e alíquota; a NFC-e vai sem cliente, a cancelada só com a identificação, e nota de teste ou de outra empresa fica fora.

- **Contrato:** Guia Prático da EFD-ICMS/IPI 3.2.3, C100 e C190
- **Teste:** `SpedDasNotasTest` — `UC-FSPED-19 · …`.
- **Status:** 🧪

## UC-FSPED-20 — A compra recebida entra com o meu produto, o CFOP de entrada e o crédito `[must]` `[T0]`

**Dado** a nota do fornecedor que virou compra **Então** o item vai com o código do meu produto, o CFOP de entrada e o crédito de ICMS só quando a empresa é do regime normal e o fornecedor tributou.

- **Contrato:** Guia Prático 3.2.3, C170, 0190 e 0200
- **Teste:** `SpedDasNotasTest` — `UC-FSPED-20 · …`.
- **Status:** 🧪

## UC-FSPED-21 — ST, DIFAL e IPI abrem a apuração própria, por estado `[must]`

**Dado** nota com ST, imposto do estado do cliente ou IPI **Então** cada um tem o seu bloco de apuração e a obrigação a recolher, com o fundo de pobreza separado.

- **Contrato:** Guia Prático 3.2.3, E200, E300 e E500
- **Teste:** `SpedDasNotasTest` — `UC-FSPED-21 · …`.
- **Status:** 🧪

## UC-FSPED-22 — O que falta o contador decidir aparece, e nota sem XML para o arquivo com o motivo `[must]`

**Quando** falta código de receita, contador, produto ligado ou XML **Então** a tela lista a pendência ou recusa o arquivo dizendo qual nota; nada é preenchido por suposição.

- **Contrato:** REGRA MESTRE de valor
- **Teste:** `SpedDasNotasTest` — `UC-FSPED-22 · …`.
- **Status:** 🧪

## UC-FSPED-23 — A trava segue como está, e a saída por conferência nasce desligada `[must]` `[T0]`

**Dado** a trava ligada **Então** a empresa não baixa o arquivo. Com `sped_liberar_conferido` (desligado, decisão do dono) e a função da empresa ligados, baixa só o mês em que todas as notas batem com o arquivo.

- **Contrato:** `fiscal.sped_simples_only_lock` · `fiscal.sped_liberar_conferido`
- **Teste:** `SpedDasNotasTest` — `UC-FSPED-23 · …`.
- **Status:** 🧪

## UC-FSPED-24 — Em fevereiro vai o inventário de 31/12, com o saldo daquele dia e o custo das últimas entradas `[must]`

**Dado** o arquivo de fevereiro **Então** o Bloco H leva o saldo de 31/12 (o de hoje menos os movimentos depois) e o custo; o critério do custo é confirmado pelo contador.

- **Contrato:** Guia Prático 3.2.3, H005 e H010
- **Teste:** `SpedDasNotasTest` — `UC-FSPED-24 · …`.
- **Status:** 🧪

## UC-FSPED-25 — Compra em caixa de um produto que controlo por unidade leva a conversão `[must]`

**Dado** que o fornecedor vende em caixa e eu controlo por unidade **Então** o produto leva o fator pela quantidade que entrou no estoque.

- **Contrato:** Guia Prático 3.2.3, 0220
- **Teste:** `SpedDasNotasTest` — `UC-FSPED-25 · …`.
- **Status:** 🧪

## UC-FSPED-26 — SPED Contribuições: produto, balcão e serviço entram, e o PIS e a Cofins batem com a conta à mão `[must]` `[T0]`

**Dado** uma empresa do Lucro Presumido **Quando** o arquivo do mês é gerado **Então** as notas entram uma a uma, a NFC-e resumida por CFOP, a NFS-e com a alíquota cumulativa, e o total do mês fecha com a conta à mão. Venda sem nota, retenção e devolução viram pendência.

- **Contrato:** Guia Prático da EFD-Contribuições, leiaute 006
- **Teste:** `SpedContribuicoesTest` — `UC-FSPED-26 · …`.
- **Status:** 🧪

## UC-FSPED-27 — SPED Contribuições nasce desligado, é só do Lucro Presumido e diz o motivo quando não serve `[must]` `[T0]`

**Dado** a função desligada **Então** 404. No Lucro Real, no Simples ou depois do último mês de PIS e Cofins, recusa com o motivo; sem a permissão do SPED, 403.

- **Contrato:** função `sped_contribuicoes`
- **Teste:** `SpedContribuicoesTest` — `UC-FSPED-27 · …`.
- **Status:** 🧪

## UC-FSPED-28 — O saldo do último dia do mês sai certo pelas duas contas, com o tipo de cada item `[must]` `[T0]`

**Dado** indústria ou atacado com a função ligada **Quando** gera o SPED de um mês fechado **Então** o Bloco K leva um K200 por item com saldo no último dia, contado de hoje para trás e igual à soma do começo até o dia. A peça baixada pela etapa da OS depois do dia volta na conta, e a transferência a caminho conta uma vez (UC-FSPED-34). Uso e consumo, serviço e saldo zero não vão; saldo negativo fica fora e vira aviso.

- **Contrato:** função `sped_saldos` · `SaldosDoBlocoK` · K010 = 2
- **Teste:** `SpedSaldosTest` — `UC-FSPED-28 · …`.
- **Status:** 🧪

## UC-FSPED-29 — O que está com outro e o que é de outro vão separados, e o total sempre fecha `[must]` `[T0]`

**Dado** material na facção, consignação na rua e mercadoria consignada pelo fornecedor **Então** o K200 separa o nosso na casa (0), o nosso com terceiro (1) e o de terceiro na casa (2), com a pessoa no 0150. Quem não tem CPF ou CNPJ segue no saldo da casa, com aviso. A filial com CNPJ próprio fica fora: entrega o arquivo dela.

- **Teste:** `SpedSaldosTest` — `UC-FSPED-29 · …`.
- **Status:** 🧪

## UC-FSPED-30 — Movimento lançado com data de mês entregue vira correção, uma vez só `[must]` `[T0]`

**Dado** o arquivo entregue guardado na tela **Quando** alguém lança uma entrada ou saída com data daquele mês **Então** o próximo SPED leva o K280 com a diferença, a mais ou a menos. Entregue a correção, ela não se repete. O aviso do mês corrigido (saldo negativo, por exemplo) aparece junto, dizendo o mês. A correção não passa do inventário de 31/12.

- **Contrato:** `POST /fiscal/sped/entregue` · `fiscal_sped_entregues` (guarda os saldos, não o arquivo)
- **Teste:** `SpedSaldosTest` — `UC-FSPED-30 · …`; tela em `tests/js/fiscal-sped-saldos.test.tsx`.
- **Status:** 🧪

## UC-FSPED-31 — Os saldos nascem desligados, e só a própria empresa, com permissão, guarda o arquivo dela `[must]` `[T0]`

**Dado** a função desligada **Então** o Bloco K vai vazio como antes e as rotas respondem 404. Sem `fiscal.sped.export`, 403. Arquivo de outro CNPJ, incompleto ou que não é do SPED é recusado com o motivo. No Simples o bloco vai vazio, porque a empresa é dispensada (a tela explica: UC-FSPED-37).

- **Teste:** `SpedSaldosTest` — `UC-FSPED-31 · …`; tela em `tests/js/fiscal-sped-saldos.test.tsx`.
- **Status:** 🧪

## UC-FSPED-32 — Faltando guardar um arquivo do meio, não há correção, e o aviso diz qual guardar `[must]` `[T0]`

**Dado** outubro guardado e novembro entregue mas não guardado **Quando** gera dezembro **Então** outubro não é corrigido: a correção pode já ter ido em novembro e sairia de novo. O aviso diz qual arquivo guardar antes. Mês que falta antes do corrigido só gera aviso.

- **Teste:** `SpedSaldosTest` — `UC-FSPED-32 · …`.
- **Status:** 🧪

## UC-FSPED-33 — Material que volta de terceiro em duas vezes não vira correção do mês que não mudou `[must]` `[T0]`

**Dado** material com volta registrada depois do mês entregue **Então** o item não é corrigido sozinho, e o aviso manda o contador conferir: o sistema guarda o total que voltou, não a data de cada volta. Os outros itens seguem com a correção deles.

- **Teste:** `SpedSaldosTest` — `UC-FSPED-33 · …`.
- **Status:** 🧪

## UC-FSPED-34 — A transferência a caminho na virada do mês conta uma vez, e a chegada não cria correção `[must]` `[T0]`

**Dado** transferência que baixou a origem no dia 28 e chega no mês seguinte **Então** o K200 conta a mercadoria no caminhão, e a chegada não muda o mês entregue. A que saiu depois do dia conta só na origem. Indo para filial de outro CNPJ, não conta aqui. O Bloco H (inventário de 31/12) conta a mercadoria a caminho do mesmo jeito (decisão [W] 2026-12-28).

- **Teste:** `SpedSaldosTest` — `UC-FSPED-34 · …`.
- **Status:** 🧪

## UC-FSPED-35 — No arquivo de outro sistema a pessoa é a do 0150, e o saldo com terceiro não dobra `[must]` `[T0]`

**Dado** um arquivo entregue por outro sistema, com outro código de participante **Então** a comparação usa o CPF ou CNPJ do 0150. Sem documento no 0150, ou com participante que saiu do cadastro, o item inteiro fica sem correção, com aviso.

- **Teste:** `SpedSaldosTest` — `UC-FSPED-35 · …`.
- **Status:** 🧪

## UC-FSPED-36 — Só guarda o arquivo do mês aberto, e trocar o já guardado pede confirmação `[must]` `[T0]`

**Dado** a janela de um mês aberta **Quando** a pessoa escolhe o arquivo de outro mês **Então** o servidor recusa e diz de que mês ele é. **Quando** já há outro arquivo guardado **Então** responde 409, nada muda, e só troca depois de confirmar. O mesmo arquivo de novo não pergunta.

- **Contrato:** `POST /fiscal/sped/entregue` com `mes` (AAAA-MM) e `substituir`
- **Teste:** `SpedSaldosTest` — `UC-FSPED-36 · …`; tela em `tests/js/fiscal-sped-saldos.test.tsx`.
- **Status:** 🧪

## UC-FSPED-37 — Empresa do Simples e empresa sem CNPJ recebem a explicação, não saldos nem erro `[must]`

**Dado** empresa do Simples **Quando** abre os saldos **Então** a tela explica que ela é dispensada, sem mostrar número que o arquivo não leva. Sem CNPJ no cadastro, diz onde preencher, em vez de erro 500.

- **Teste:** `SpedSaldosTest` — `UC-FSPED-37 · …`.
- **Status:** 🧪

## UC-FSPED-38 — Trocar de mês durante a leitura não mostra os números do mês anterior `[must]`

**Dado** a leitura dos saldos em andamento **Quando** a pessoa escolhe outra competência **Então** a resposta antiga é descartada, e a janela não abre com o título de um mês e os números de outro.

- **Teste:** `tests/js/fiscal-sped-saldos.test.tsx` — `UC-FSPED-38 · …`.
- **Status:** 🧪

## Backlog de casos (sem id — entram quando um teste de COMPORTAMENTO os cobrir)

> ⚠️ Os itens abaixo **têm teste**, mas o teste é **source-grep**: asserta que uma string existe no
> código-fonte (`expect($src)->toContain(...)`), não que o comportamento acontece. Um grep de
> `"if (\$vlTotalDebitos > 0)"` quebra se alguém renomear a variável e passa se a lógica estiver
> errada — por isso **não viram UC** (lápide §5 2026-06-05: teste que não prova comportamento é pior
> que ausente, porque parece cobertura). Viram UC quando um teste gerar o TXT e inspecionar as linhas.

- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FSPED-15] ~~TXT traz os 23 registros canônicos dos Blocos 0+C+E+H+9~~ — `SpedIcmsIpiGeneratorServiceTest::contract: 23 registros canon` procura os NOMES DE MÉTODO (`registro0000`…) no fonte e conta um array literal escrito no próprio teste. Não gera arquivo nem valida linha `|REG|…|`.
- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FSPED-16] ~~Bloco E: E110 consolida os débitos do C190 e E116 só sai com ICMS a recolher~~ — os dois casos assertam `toContain("array_sum(array_column(...))")` e `toContain("if ($vlTotalDebitos > 0)")` no fonte.
- [~~BACKLOG~~ · feito em 2026-11-23 → UC-FSPED-17] ~~Bloco H é esqueleto (IND_MOV=1)~~ — asserta `toContain('registroH001(1)')` no fonte; o inventário real exige integração Stock/ProductCatalogue (declaração de 31/12).
- **[BACKLOG · source-grep] Span OTel `fiscal.sped.gerar`** — grep da string no fonte.
- **[BACKLOG · ⬜ sem teste] Panorama das 5 competências** — mês, notas autorizadas, valor, status (aberto/pronto/fechado) e prazo. `SpedController::index` agrega; nenhum teste asserta o payload das 5 competências. _(O gate do export deixou de ser só "tem notas?" em 2026-09-03: agora são as 4 checagens do `UC-FSF1-03` mais a contagem de notas, e as checagens **têm** teste. O que segue sem teste é a agregação em si.)_ _(O prazo exibido usa dia 15 como heurística; o prazo legal da EFD é fixado por cada UF.)_
- **[BACKLOG · ⬜ sem teste] Smoke PVA-EFD homologação CONFAZ** — importar o TXT no validador oficial sem erro estrutural. _(O golden file passou a existir em 2026-09-03 — `UC-FSF1-05` —, e ele confere estrutura, blocos e contadores. O que continua sem prova é a importação no **PVA-EFD real**, que é ferramenta externa; e o golden já expõe dois motivos pelos quais o PVA recusaria hoje: CNPJ/IE vazios e UF fixa. Ver o aviso no UC-FSF1-05.)_
- **[BACKLOG · ⬜ sem teste] Entradas (DF-e manifestada), EFD-Contribuições (PIS/COFINS) e saldo credor anterior real no E110** — Non-Goals declarados; nenhum código nem teste.

## Como rodar a suíte
1. **Pest:** lane Fiscal no CT 100 (ADR 0062) — `tailscale ssh root@ct100-mcp "docker exec -e DB_CONNECTION=mysql oimpresso-staging php artisan test --filter='Sped|SimplesOnly'"`. Ver §recibo pro que executa e o que skipa hoje.
2. **Cadência:** rodar ao fim de toda mexida. UC ❌ = regressão fiscal (multa).

## Trilha do tempo
- 2026-10-27 · [CC] US-FISCAL-028 fatia 1: entram `UC-FSPED-11..14` (estrutura do arquivo pelo leiaute 020 / Guia 3.2.3). Rodam sem banco: o teste troca só a leitura (business + NF-e). O golden de 2026-09-03 **ficou atrás do gerador** (COD_VER 018, sem B/D/G/K/1, 9990 com uma a menos) e segue como captura histórica até ser regerado no CT 100. `last_run` 09-04 → 10-27: a única mudança no `Sped.tsx` depois de 09-04 foi o #7110 (09-09, rótulos e ordem das 7 abas, medido pela API do GitHub — o clone local é raso). Nenhum UC desta tela depende dos rótulos das abas; os UC antigos não foram re-executados (CT 100 fora do ar).
- 2026-09-04 · [CC] Onda 10 (F1 Cowork): entram `UC-FSF1-01`, `UC-FSF1-06` e `UC-FSF1-07`, traduzindo os Goals 1 (completar), 5 e 4 do charter do Cowork. A régua ganhou barra na página (antes só existia dentro do drawer) e as duas superfícies novas são **medidas no arquivo de referência** — o cartão de validação teve de contradizer a copy do protótipo, que diz "golden file: não existe" e ficou desatualizada no dia seguinte ao charter. Goal 3 (prévia do TXT) segue em aberto por decisão [W].
- 2026-07-03 · [CC] criado no Passo 3 do programa de ondas (régua por tela). 22 testes mapeados, 0 citavam UC-id.
- 2026-09-03 · [CC] Onda 9 (F1 Cowork): entram `UC-FSF1-03` (régua de 4 checagens + guarda de entrada no Service) e `UC-FSF1-05` (golden file). Dois achados registrados sem conserto silencioso — o `TypeError` do Bloco 9, corrigido com um cast, e o emitente sem CNPJ/IE/UF, que é decisão do responsável. O §recibo de 07-27 caducou: `nfe_emissoes` existe no CT 100 desde o provisionamento de 07-28.
- 2026-07-27 · [CC] fecha a G-2: 10 UC declarados (`UC-FSPED-01..10`) e citados pelos testes existentes. Separado o que é **comportamento provado** (invocação real) do que é **source-grep** — os 5 source-grep ficam backlog explícito em vez de virar UC de fachada. Revogado o guard `Controller é placeholder` (verde por nome, ver `UC-FSPED-03`). Prefixo `UC-FSPED-` em vez do `UC-FISCAL-` planejado: as 6 telas Fiscal compartilhariam o mesmo id e o G-2 casa por substring — colisão viraria cobertura falsa cruzada.
