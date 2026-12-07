---
id: resources-js-pages-nfe-brasil-tributacao-import-csv-casos
casos: Import CSV de regras tributárias — 2 passos, e em qual tenant grava · /nfe-brasil/tributacao/import
irmaos: ImportCsv.charter.md (lei) · SDD-emissao-fiscal-v1.0.md (§5.3 F8 · §6.2)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a única porta que escreve CENTENAS de regras tributárias de uma vez — e ela resolve o tenant DUAS vezes, em momentos diferentes.
owner: wagner
last_run: "2026-11-24"
last_run_ci: "0 UC executado — trio nasce neste PR; veredito pendente da lane PHP / Pest (NfeBrasil · MySQL)"
---

# Casos de Uso & Aceite — Import CSV de regras tributárias

> **Âncora:** os UC derivam do [**SDD do módulo**](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md)
> §5.3 (F8) e §6.2 (`CU-NFE-07`), que derivam de
> [**US-NFE-010 fase 3**](../../../../../memory/requisitos/NfeBrasil/SPEC.md),
> [**ADR arq/0006**](../../../../../memory/requisitos/NfeBrasil/adr/arq/0006-cascade-defaults-ncm-produto.md)
> (as linhas do CSV são Níveis 2/3 da cascade) e do [**charter**](ImportCsv.charter.md). O
> `ImportRegrasController` e o `ImportRegrasCsvService` foram lidos só para **confirmar**.
>
> **O que este arquivo NÃO cobre:** as **regras de parse linha a linha** (NCM 8 dígitos, UF válida,
> CFOP 4 dígitos, CSOSN×CST mutuamente exclusivos) já têm cobertura dedicada em
> `ImportRegrasCsvServiceTest`. Aqui o recorte é o **fluxo de 2 passos e o tenant** — o que o
> Service sozinho não pode provar, porque quem resolve o tenant é o Controller.
>
> ⚠️ **O charter é `status: draft`.** Os `[must]` abaixo derivam de **ADR 0093 + US-NFE-010 + o
> item de mecanismo do charter** (*"`aplicar` escopa por `business.id` da sessão"*) — que é
> afirmação verificável sobre o funcionamento, não Non-Goal de produto.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC e o veredito é da lane ·
> ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | Caso de uso | Prio | Contrato | Teste | Status |
|----|-------------|------|----------|-------|--------|
| UC-NFIM-01 | O preview confere sem gravar nada | must `[V0]` | charter §Non-Goals (mecanismo) · SDD `CU-NFE-07` | `TributacaoGatesContratoTest` | ✅ |
| UC-NFIM-02 | Aplicar sem preview não grava nada | must `[V0]` | SDD `CU-NFE-07` item 2 | `TributacaoGatesContratoTest` | ✅ |
| UC-NFIM-03 | Aplicar exige a permissão fiscal | must `[T0]` `[V0]` | charter §Backend · US-NFE-010 | `TributacaoGatesContratoTest` | ✅ |
| UC-NFIM-04 | O que foi conferido num tenant não pode ser gravado noutro | must `[T0]` `[V0]` | ADR 0093 · charter §Non-Goals | `TributacaoGatesContratoTest` | ✅ (verde no CT 100 em 2026-10-06; `pass` no manifesto G-7 de 2026-11-23) |
| UC-NFIM-05 | Mesmo NCM, uma regra por regime (coluna `crt`) com redução de base | must `[V0]` | P-155 · R-NFE-030 · SDD `CU-NFE-07` | `ImportRegrasLegadoSaborBrasilTest` | ✅ |
| UC-NFIM-06 | Carga do legado por arquivo: confere sem gravar, grava só com `--apply`, não duplica | must `[V0]` | SDD `CU-NFE-07` item 1-2 · migração Sabor Brasil (P-155) | `ImportRegrasLegadoSaborBrasilTest` | ✅ |
| UC-NFIM-07 | `--criar-operacoes` cria a operação do CSV que a empresa não tem, uma vez, só nela | must `[T0]` `[V0]` | migração Sabor Brasil (bonificação, P-154) · ADR 0093 | `ImportRegrasCriarOperacoesTest` | ✅ |
| UC-NFIM-08 | Reimportar o mesmo CSV atualiza as regras pela chave, não duplica | must `[V0]` | charter (idempotente pela chave) · SDD `CU-NFE-07` | `ImportRegrasCsvReimportTest` | 🧪 |
| UC-NFIM-09 | Depois de editar a regra pela tela, a reimportação muda a versão vigente e não reescreve a encerrada | must `[V0]` `[fiscal]` | SPEC NfeBrasil R-NFE-019 · charter (idempotente pela chave) | `ImportRegrasCsvVersaoVigenteTest` | 🧪 |
| UC-NFIM-10 | Arquivo acima de 5 MB é recusado antes de ser lido | must `[V0]` | charter §Goals (máx 5 MB) · §Pendências | `ImportRegrasCsvArquivoTest` | 🧪 |
| UC-NFIM-11 | CSV em Latin-1 ou UTF-16 é lido; separado por ponto e vírgula é recusado com aviso próprio | must `[V0]` | charter §Pendências (encoding/separador) · SDD `CU-NFE-07` | `ImportRegrasCsvArquivoTest` | 🧪 |
| UC-NFIM-12 | O resumo da conferência aparece na tela | must `[V0]` | charter §Goals (preview com amostras e erros) · SDD `CU-NFE-07` item 2 | `ImportRegrasCsvArquivoTest` · vitest `nfe-import-csv-confirmacao` | 🧪 |
| UC-NFIM-13 | Aplicar pede confirmação; cancelar não envia nada | must `[V0]` | charter §Goals (aplicação sob `confirm()`) · §Anti-hooks | vitest `nfe-import-csv-confirmacao` | 🧪 |
| UC-NFIM-14 | Abrir a tela de import por CSV exige a permissão fiscal | must `[T0]` | charter §Backend · US-NFE-010 · decisão do dono 2026-11-24 | `TributacaoAbrirTelaPermissaoTest` | 🧪 |
| UC-NFIM-16 | Baixar o modelo CSV com o cabeçalho esperado, sem chamar o servidor | should | charter §Goals (cabeçalho esperado) | vitest `nfe-import-csv-confirmacao` | 🧪 |
| UC-NFIM-15 | A sessão do usuário não cresce com o tamanho do CSV conferido | must `[T0]` | charter §UX (5 MB) · ADR 0093 · medição 2026-11-24 | `ImportRegrasCsvSessaoTest` | 🧪 |

> **Recibo:** ver §Recibo de execução no rodapé. O UC-NFIM-04 nasceu `❌` (o achado) e foi fechado em 2026-10-06 pela thread 19 do playbook Fiscal.

---

## UC-NFIM-01 · O preview confere sem gravar nada · `must` `[V0]`

- **Persona:** responsável fiscal subindo 300 linhas de NCM de uma planilha do contador. O passo de
  conferência só vale se ele for **inócuo**: se o preview já gravasse, "conferir antes" seria
  ficção e um CSV errado já teria mudado a tributação da empresa antes de qualquer decisão humana.
- **Aceite:** Dado um CSV com linhas válidas · Quando faço o **preview** · Então vejo a contagem de
  válidas e os erros, e **nenhuma** linha nova aparece em `nfe_fiscal_rules`. Controle positivo no
  mesmo caso: **depois** de aplicar, as linhas aparecem — senão "nada gravado" seria verdade por o
  CSV não ter sido lido.
- **Teste:** [`TributacaoGatesContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php)
  — `UC-NFIM-01 · preview não grava regra nenhuma; aplicar depois grava`.
- **Contrato:** charter §Non-Goals (*"❌ Não persiste nada no passo de preview — só parseia e
  mostra; a gravação é exclusiva do `aplicar`"*) + §Anti-hooks (*"❌ Preview nunca grava"*) + SDD
  [`CU-NFE-07`](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md) item 1.
- **Regressão que defende:** a separação hoje é só **convenção de método** — o `preview` chama
  `parse()` e o `aplicar` chama `aplicar()`; nada impede um refactor de "economizar um round-trip"
  de mover a gravação para o primeiro passo (a tentação existe porque as linhas já estão parseadas
  ali). O `[V0]` é literal: 300 regras gravadas sem conferência mudam a alíquota de 300 famílias de
  produto de uma vez.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFIM-02 · Aplicar sem preview não grava nada · `must` `[V0]`

- **Persona:** o operador que recarregou a página, ou cujo POST de aplicar chegou depois de a
  sessão ter sido limpa. O certo é dizer *"faça o upload de novo"*; o errado é gravar vazio e
  reportar sucesso.
- **Aceite:** Dado que **não há** linhas guardadas do passo anterior · Quando aplico · Então volto
  com erro de campo pedindo o upload, e o total de regras do meu business **não muda**.
- **Teste:** [`TributacaoGatesContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php)
  — `UC-NFIM-02 · aplicar sem preview anterior é recusado e não grava`.
- **Contrato:** SDD [`CU-NFE-07`](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md)
  item 2 + charter §Automation hooks (*"Linhas válidas do preview ficam em sessão … e são
  consumidas + limpas no aplicar"*).
- **Regressão que defende:** o guard é `if (empty($linhas)) return …withErrors(...)`. Sem ele,
  `aplicar($businessId, [])` percorre zero linhas, devolve `['criadas'=>0,…]` e a tela mostra
  **"import concluído"** — falso sucesso, que é pior que erro porque o operador vai embora achando
  que importou. O caso semeia uma regra existente antes, para poder afirmar que a contagem **não
  mudou** em vez de afirmar que "está vazio".
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFIM-03 · Aplicar exige a permissão fiscal · `must` `[T0]` `[V0]`

- **Persona:** usuário do tenant sem responsabilidade fiscal. Esta é a porta de **maior alcance por
  clique** do módulo: um POST reescreve centenas de regras de uma vez.
- **Aceite:** Dado um usuário **sem** `nfe.tributacao.manage`, e linhas válidas prontas do passo
  anterior · Quando aplica · Então **403**, e nenhuma regra é criada nem atualizada. Controle
  positivo: **com** a permissão, as linhas entram.
- **Teste:** [`TributacaoGatesContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php)
  — `UC-NFIM-03 · aplicar sem nfe.tributacao.manage dá 403 e não grava`.
- **Contrato:** §Backend do [charter](ImportCsv.charter.md) (*"permissão `nfe.tributacao.manage`"*)
  + [US-NFE-010](../../../../../memory/requisitos/NfeBrasil/SPEC.md) + o
  `if (! $request->user()?->can('nfe.tributacao.manage')) abort(403)` explícito no Controller.
- **Regressão que defende:** aqui o gate é **explícito no Controller**, e é o único assim em toda a
  superfície de tributação (o `preview` gateia pelo FormRequest; `TributacaoController` não gateia
  em 3 de 5 mutações — SDD §5.4.1). Justamente por ser a exceção boa, é a que um "padroniza tudo
  igual ao resto" apaga. Note que este UC e o `UC-NFIM-04` medem coisas **diferentes**: quem pode
  (permissão) × onde grava (tenant).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("ver §Recibo.").

---

## UC-NFIM-04 · O que foi conferido num tenant não pode ser gravado noutro · `must` `[T0]` `[V0]`

- **Persona:** um usuário com acesso a **dois** negócios (contador do grupo, ou o próprio [W], que
  troca de business pelo seletor). Ele confere o CSV do negócio A, é interrompido, troca para o
  negócio B para ver outra coisa, e volta para clicar em "Aplicar".
- **Aceite:** Dado que fiz o preview logado no business A · Quando o tenant da sessão passa a ser o
  business B e eu aplico · Então as regras **não** entram em B. (Qualquer das duas saídas honestas
  serve ao contrato: recusar a aplicação, ou gravar em A — o que **não** pode é gravar em B.)
- **Teste:** [`TributacaoGatesContratoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoGatesContratoTest.php)
  — `UC-NFIM-04 · linhas conferidas no business A não podem ser gravadas no business B`.
- **Contrato:** [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
  + charter §Non-Goals (*"❌ Não importa para outro tenant … as regras entram só no negócio
  corrente"*) + SDD [§5.3 F8](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md).
- **Por que nasce ❌ e por que isso é o certo:** medido — o fluxo resolve o tenant **duas vezes, em
  requests diferentes**. O `preview` parseia e guarda as linhas em `session('nfe_import_csv_linhas')`
  **sem carimbar o business**; o `aplicar` lê `session('business.id')` **naquele instante** e chama
  `aplicar($businessId, $linhas)`. Nada amarra as linhas ao tenant em que foram conferidas. O
  resultado não é erro nem aviso: são regras tributárias silenciosamente gravadas na empresa errada,
  e o sintoma aparece só na nota emitida por ela. O teste é *failing-first* — o `❌` **é o achado**,
  com o vermelho da lane como recibo ([proibicoes §Precedência](../../../../../memory/proibicoes.md)).
- **A saída é decisão [W], e há pelo menos três:** (a) carimbar o `business_id` junto das linhas na
  sessão e recusar se divergir no aplicar; (b) chavear a chave de sessão por business
  (`nfe_import_csv_linhas.{biz}`); (c) declarar o cenário fora de escopo por Non-Goal. O agent
  **não** escolheu — por isso o aceite acima aceita as duas primeiras e só proíbe o vazamento.
- **Nota de método:** o assert é sobre **onde a regra existe depois** (nenhuma linha do CSV em B),
  não sobre a mensagem nem sobre o status HTTP — status acoplado reprovaria arbitrariamente a saída
  (a), que devolve erro, ou a (b), que devolve sucesso.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 1 teste. Até 2026-11-24 dizia 🧪 ("fechado em 2026-10-06 pela saída (a): o `preview` carimba o business em").
  `nfe_import_csv_business_id` e o `aplicar` **recusa** e descarta o lote quando o carimbo falta ou
  diverge. Vermelho com o controller anterior e verde com o novo, no CT 100 (ver §Recibo). Fica 🧪,
  não ✅, porque o arquivo de teste ainda não está na allowlist da lane. SDD §5.3 F8 e §9 R2
  reconciliados no mesmo PR. (Até 2026-10-06 este status era `❌ esperado`; o parágrafo "Por que
  nasce ❌" acima é o retrato de antes.)

---

## UC-NFIM-05 · Mesmo NCM, uma regra por regime, com redução de base · `must` `[V0]`

- **Persona:** empresa com dois locais emissores de regimes diferentes (Sabor Brasil: um CNPJ no
  Regime Normal, outro no Simples) importando as regras do mesmo produto.
- **Aceite:** Dado um CSV com as colunas opcionais `crt`, `reducao_base` e `mva` · Quando o mesmo NCM
  vem duas vezes, uma com `crt=3` e outra com `crt=1` · Então ficam **duas** regras, e o motor do
  local de cada regime usa a sua: NCM 07129090, valor 1.000,00 → Normal CST 20, base 388,90, ICMS
  70,00; Simples CSOSN 400, ICMS 0. CSV sem essas colunas segue como antes (chave sem regime).
- **Teste:** [`ImportRegrasLegadoSaborBrasilTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasLegadoSaborBrasilTest.php)
  — os dois `UC-NFIM-05 · …`.
- **Contrato:** P-155 (regime por local emissor) + R-NFE-030 (redução de base). Os números vêm do
  Delphi do cliente por dois caminhos: a configuração (redução 61,11% e 33,33%, ICMS 18%) e as
  notas emitidas desde 2024 (base ÷ valor = 0,3889 em 689 itens CST 20 e 0,6667 em 444 itens CST 10).
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 2 testes. Até 2026-11-24 dizia 🧪 ("o teste cita o UC; veredito da lane `nfebrasil-pest`.").

## UC-NFIM-06 · Carga do legado por arquivo, com conferência antes · `must` `[V0]`

- **Persona:** quem migra um cliente legado e precisa carregar as regras dele sem tela, de um
  arquivo versionado no git (`scripts/legacy-migration/data/`).
- **Aceite:** Dado o CSV gerado do Firebird · Quando rodo `php artisan nfe:importar-regras-csv
  <business> <arquivo>` · Então vejo a regra de hoje e a que ficaria, linha a linha, e **nada** é
  gravado. Com `--apply` as regras entram, numa transação; rodar de novo dá `criadas 0 · atualizadas
  8` e nenhuma regra aparece em outro business.
- **Teste:** [`ImportRegrasLegadoSaborBrasilTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasLegadoSaborBrasilTest.php)
  — os dois `UC-NFIM-06 · …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 2 testes. Até 2026-11-24 dizia 🧪 ("o teste cita o UC; veredito da lane `nfebrasil-pest`.").

---

## UC-NFIM-07 · Criar a operação fiscal que o CSV cita e a empresa ainda não tem · `must` `[T0]` `[V0]`

- **Persona:** quem migra um cliente legado cujo CSV traz regras de uma operação (ex. `bonificacao`)
  que ainda não existe na empresa — hoje essas linhas falham e não há tela que crie a operação.
- **Aceite:** Dado o CSV de bonificação e uma empresa sem a operação · Quando rodo
  `nfe:importar-regras-csv <business> <arquivo> --criar-operacoes` · Então vejo `criaria operação
  bonificacao (Bonificação)` e nada é gravado. Com `--apply` a operação e as regras entram na mesma
  transação; rodar de novo não duplica; outra empresa continua sem a operação. Sem a opção, a linha
  de operação ausente segue falhando.
- **Teste:** [`ImportRegrasCriarOperacoesTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasCriarOperacoesTest.php)
  — os três `UC-NFIM-07 · …`.
- **Status: ✅** — veredito `pass` no manifesto G-7 (`scripts/casos-test-results.json`, gerado em 2026-11-23 a partir do JUnit), 3 testes. Até 2026-11-24 dizia 🧪 ("o teste cita o UC; veredito da lane `nfebrasil-pest`.").

## UC-NFIM-08 · Reimportar o mesmo CSV atualiza as regras pela chave, não duplica · `must` `[V0]`

- **Persona:** quem importa a planilha do contador, corrige uma alíquota nela e importa de novo.
- **Aceite:** Dado um CSV com uma regra para todas as UFs e uma para SP → RJ, já importado ·
  Quando importo o mesmo arquivo de novo pela tela (conferir e aplicar) · Então continuam **duas**
  regras e o resumo diz "0 criadas, 2 atualizadas, 0 falharam". Se a segunda versão do arquivo traz
  alíquotas novas, as duas regras passam a ter os valores novos, lidos do banco, sem regra a mais.
  Controle positivo: a primeira importação diz "2 criadas" e grava as duas.
- **Teste:** [`ImportRegrasCsvReimportTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasCsvReimportTest.php)
  — os dois `UC-NFIM-08 · …`.
- **Contrato:** o charter promete o import *"idempotente pela chave (NCM + UF origem + UF destino)"*
  + SDD `CU-NFE-07`. O `ImportRegrasCsvServiceTest` já cobria o Service; este caso passa pela rota,
  como a tela faz.
- **Status: 🧪** — o teste cita o UC; veredito da lane `nfebrasil-pest`.

## UC-NFIM-09 · Depois de editar a regra pela tela, a reimportação muda a versão vigente · `must` `[V0]` `[fiscal]`

- **Persona:** quem ajustou uma alíquota pela tela e depois reimporta a planilha do contador.
- **Aceite:** Dado uma regra importada (ICMS 18%) e depois editada pela tela (25%), o que gera uma
  versão nova e encerra a antiga · Quando reimporto o CSV com 17% · Então a versão **vigente** passa a
  17% e a versão **encerrada** continua com 18%. Segundo caminho: o motor tributário calcula ICMS de
  170,00 num item de 1.000,00 de SP para MG.
- **Teste:** [`ImportRegrasCsvVersaoVigenteTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasCsvVersaoVigenteTest.php)
  — `UC-NFIM-09 · …`.
- **Contrato:** SPEC NfeBrasil R-NFE-019 (editar gera versão nova; a antiga só ganha `valida_ate`,
  nenhuma outra coluna muda, e continua explicando as notas emitidas com ela) + a idempotência pela
  chave do charter.
- **Nasceu ❌ em 2026-11-24, corrigido no mesmo PR.** Medido no CT 100: `ImportRegrasCsvService::aplicar`
  procurava a regra pela chave com `first()` sem filtrar a vigência, achava a versão **encerrada** (menor
  `id`) e fazia `update` nela. A encerrada passava de 18% para 17% e a vigente ficava em 25%, embora o
  resumo dissesse "1 atualizada". A correção olha só a versão vigente e, quando a linha muda um valor,
  gera versão nova como a tela (R-NFE-019); linha igual não grava. Aprovada por [W] em 2026-11-24 depois
  do antes → depois (regra mestre de valor). Produção, lida no mesmo dia: 12 regras de 1 empresa, nenhuma
  versão encerrada e nenhuma importação por CSV registrada, então nenhum valor gravado muda.
- **Status: 🧪** — o teste cita o UC; veredito da lane `nfebrasil-pest`.

## UC-NFIM-10 · Arquivo acima de 5 MB é recusado antes de ser lido · `must` `[V0]`

- **Persona:** quem tenta subir uma planilha exportada inteira, com milhares de linhas.
- **Aceite:** Dado um CSV de mais de 5 MB · Quando confiro · Então aparece "Arquivo muito grande (máx 5 MB)."
  e nada vai para a conferência. Controle positivo: o mesmo conteúdo, pequeno, é conferido.
- **Teste:** [`ImportRegrasCsvArquivoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasCsvArquivoTest.php)
  — `UC-NFIM-10 · …`.
- **Contrato:** charter §Goals (*"máx 5 MB, `.csv`/`.txt`"*) e §Pendências. A regra é o `max:5120` do
  `ImportRegrasCsvRequest`, que já existia; este caso só a prova.
- **Status: 🧪** — o teste cita o UC; veredito da lane `nfebrasil-pest`.

## UC-NFIM-11 · Codificação e separador do CSV · `must` `[V0]`

- **Persona:** quem salva a planilha pelo Excel em português, que pode gerar ponto e vírgula, Windows-1252
  ou "Texto Unicode" (UTF-16).
- **Aceite:** Dado um CSV em Windows-1252 com acento numa coluna extra · Quando confiro · Então as linhas
  são lidas e o texto chega ao resumo sem corromper ("Peça"). Dado um CSV em UTF-16 com BOM · Então ele é
  lido como o UTF-8. Dado um CSV separado por ponto e vírgula · Então nenhuma linha é aceita e o aviso diz
  que o arquivo está separado por ponto e vírgula e deve ser salvo separado por vírgula, com ponto decimal.
  Nada é gravado em nenhum dos casos.
- **Teste:** [`ImportRegrasCsvArquivoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasCsvArquivoTest.php)
  — os três `UC-NFIM-11 · …`.
- **Contrato:** charter §Pendências (*"comportamento com CSV malformado (encoding/separador)"*).
- **Por que ponto e vírgula segue recusado:** nesse formato o Excel grava o decimal com vírgula ("0,18").
  Aceitar exigiria ler número com vírgula, que é decisão de valor à parte (regra mestre de valor). A
  conversão de codificação não toca número: os campos da regra são códigos e alíquotas em ASCII.
- **Status: 🧪** — o teste cita o UC; veredito da lane `nfebrasil-pest`.

## UC-NFIM-12 · O resumo da conferência aparece na tela · `must` `[V0]`

- **Persona:** quem clicou em "Conferir" e espera ver quantas linhas valem, as amostras e os erros, para
  então aplicar.
- **Aceite:** Dado um CSV conferido · Quando a tela recarrega · Então ela recebe o resumo (total de
  válidas, total de erros, amostras). Controle: sem conferência, a página abre sem resumo.
- **Teste:** [`ImportRegrasCsvArquivoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasCsvArquivoTest.php)
  — `UC-NFIM-12 · …` (a página recebe o resumo) e [`nfe-import-csv-confirmacao.test.tsx`](../../../../../tests/js/nfe-import-csv-confirmacao.test.tsx)
  — `UC-NFIM-12 · …` (a tela mostra o resumo e o botão de aplicar). Com o `ImportCsv.tsx` do `main`, o render cai.
- **Contrato:** charter §Goals (preview com amostras e erros antes do aplicar) + SDD `CU-NFE-07` item 2.
- **Achado de 2026-11-24:** o `ImportCsv.tsx` lia `props.flash.preview`, mas o middleware do Inertia
  compartilha só `success`, `error`, `info` e `slash` (medido no CT 100). Desde a criação da tela (#131,
  2026-05-06) o resumo não aparecia e o botão Aplicar não tinha efeito, porque só age com resumo. O
  `show()` passou a enviar o resumo como prop `preview`. Produção, lida no mesmo dia: nenhuma importação
  por CSV registrada.
- **Status: 🧪** — o teste cita o UC; veredito da lane `nfebrasil-pest`.

## UC-NFIM-13 · Aplicar pede confirmação; cancelar não envia nada · `must` `[V0]`

- **Persona:** quem conferiu o arquivo e clicou em "Aplicar" sem querer.
- **Aceite:** Dado um resumo com regras válidas · Quando clico em "Aplicar N regra(s)" e cancelo a confirmação ·
  Então nada é enviado ao servidor. Quando confirmo · Então o pedido vai para `/nfe-brasil/tributacao/import/aplicar`.
- **Teste:** [`nfe-import-csv-confirmacao.test.tsx`](../../../../../tests/js/nfe-import-csv-confirmacao.test.tsx)
  — os dois `UC-NFIM-13 …`. Controle por mutação em 2026-11-24: sem o `return` do `confirm`, o caso do cancelamento cai.
- **Contrato:** charter §Goals (*"Aplicação idempotente sob `confirm()`"*) e §Anti-hooks (*"Não aplica o import sem
  `confirm()` explícito do usuário"*).
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Importar regras por CSV — resumo na tela e confirmação ao aplicar").

---

## UC-NFIM-14 · Abrir a tela de import por CSV exige a permissão fiscal · `must` `[T0]`

- **Persona:** o usuário do tenant sem `nfe.tributacao.manage` que clica em "Import CSV" na tela de
  Tributação.
- **Aceite:** Dado um usuário sem `nfe.tributacao.manage` (com `nfebrasil.consult.view`) · Quando
  ele abre `/nfe-brasil/tributacao/import` · Então recebe 403, e não o formulário de upload.
  Controle positivo: com a permissão, a tela abre com as colunas obrigatórias.
- **Teste:** [`TributacaoAbrirTelaPermissaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/TributacaoAbrirTelaPermissaoTest.php)
  — `UC-NFIM-14 · abrir o import por CSV pede nfe.tributacao.manage`.
- **Contrato:** charter §Backend (permissão `nfe.tributacao.manage` para o import) · US-NFE-010 ·
  decisão do dono em 2026-11-24 (pendência 4 da Tributação: gatear o GET).
- **Regressão que defende:** a tela de escrita fiscal abrir para quem não pode importar.
- **Status: 🧪** — o teste cita o UC; o veredito é da lane `PHP / Pest (NfeBrasil · MySQL)`.
- **Antes (fato até 2026-11-24):** o `show` não checava permissão e entregava só a constante
  `COLUNAS_OBRIGATORIAS` — sem vazamento de dado; ficou no backlog como decisão.

---

## UC-NFIM-15 · A sessão do usuário não cresce com o tamanho do CSV · `must` `[T0]`

- **Persona:** responsável fiscal que confere o CSV do contador, de até 5 MB (o teto do upload no
  charter), e só aplica depois de ler o resumo — às vezes navegando por outras telas no meio.
- **Aceite:** Dado um CSV de 3000 linhas válidas · Quando faço o **preview** · Então a sessão fica
  do mesmo tamanho que com um CSV de 10 linhas, e as linhas ficam num arquivo do meu usuário na minha
  empresa. Quando aplico, as regras gravadas são as do CSV (mesmas alíquotas) e o arquivo some. Lote
  conferido noutra empresa não é gravado nem com o carimbo da sessão trocado, e lote abandonado some
  no preview seguinte depois de 24h.
- **Teste:** [`ImportRegrasCsvSessaoTest`](../../../../../Modules/NfeBrasil/Tests/Feature/ImportRegrasCsvSessaoTest.php)
  — os sete casos, tenant 98 e 99.
- **Contrato:** charter §UX (upload até 5 MB) + [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
  (o lote é por empresa e usuário). O limite não é um número declarado em fonte: é a sessão não
  depender do tamanho do arquivo, que é o que o backlog anterior pedia como condição.
- **Por que existe (medido no CT 100, 2026-11-24):** o `preview` guardava todas as linhas válidas
  na sessão. Um CSV de 5 MB (124.827 linhas) deixava a sessão com **31.470.343 bytes**; produção usa
  `SESSION_DRIVER=file`, então esse arquivo era lido e regravado a cada request do usuário enquanto a
  conferência estivesse pendente. Depois da mudança, o mesmo CSV deixa **260 bytes** (2.922 contando
  o resumo do flash, que vive um request).
- **Prova de que o teste morde:** com o controller do `main` e a classe nova presente, 5 dos 7 casos
  reprovam — o de tamanho por *"749414 is less than 200"*, o do carimbo trocado porque o lote de A é
  gravado em B. Os dois que passam nos dois lados são a ida-e-volta do JSON (da classe) e a recusa de
  referência forjada (o `main` também recusa, por outro caminho).
- **Status: 🧪** — verde no CT 100 (7 passed, 53 assertions); veredito da lane `nfebrasil-pest`.

---


## UC-NFIM-16 · Baixar o modelo CSV com o cabeçalho esperado, sem chamar o servidor · `should`

- **Persona:** quem vai montar o CSV pela primeira vez e não quer digitar o cabeçalho à mão.
- **Aceite:** Quando clico em "Baixar modelo CSV" · Então baixa um arquivo cuja 1ª linha é exatamente o
  cabeçalho que a tela mostra, seguido da linha de exemplo (só se ela tiver o mesmo número de colunas),
  e nada é enviado ao servidor.
- **Teste:** [`nfe-import-csv-confirmacao.test.tsx`](../../../../../tests/js/nfe-import-csv-confirmacao.test.tsx)
  — `UC-NFIM-16 …`.
- **Contrato:** charter §Goals (cabeçalho esperado vem de `colunas_obrigatorias`). O modelo é gerado no
  navegador, a partir da mesma prop — não há rota nova.
- **Status: 🧪** — veredito do passo Vitest do `ci.yml` ("Importar regras por CSV …").

## Backlog — sem UC até ganhar teste ou contrato


---

## Recibo de execução

| Quando | Onde | Resultado |
|---|---|---|
| _pendente_ | lane `PHP / Pest (NfeBrasil · MySQL)` — **required, `enforce_admins`** | a preencher com o run id |
| 2026-11-24 | CT 100 `oimpresso-staging` (checkout `56f45a3c52`), só as 3 rotas GET trocadas no `web.php` do container e devolvidas depois (sha256 conferido) · usuários novos do tenant 98 | **sem o gate (rotas do container):** 2 failed · 5 assertions (*"Expected 403 but received 200"* nas duas telas). **Com o gate:** `TributacaoAbrirTelaPermissaoTest` 2 passed; junto com `TributacaoGatesContratoTest` e `RegraTributariaIbsCbsValidacaoTest`: 14 passed · 1 skipped (UC-NFRF-09, migração `cst_pis` ausente no container) · 134 assertions. |
| 2026-11-24 | CT 100 `oimpresso-staging`, worktree isolado do branch (`627553bf6`) com `vendor/composer` próprio · `ImportRegrasCsvReimportTest` + `ImportRegrasCsvVersaoVigenteTest` | UC-NFIM-08: **2 passed**. UC-NFIM-09: **1 failed** — *"Failed asserting that 0.17 is identical to 0.18"*: a versão encerrada recebeu o valor do CSV. Antes, sem esse assert, o mesmo caso falhava com *"0.25 is identical to 0.17"*: a vigente não mudou. Versões lidas do banco depois da reimportação: encerrada `0.1700` (`valida_ate` 2026-11-23), vigente `0.2500`. 36 asserções. Com a correção (`f164c68a1`): UC-NFIM-09 **1 passed · 14 assertions**, motor incluído (ICMS 170,00); com o `ImportRegrasCsvService` do `main` no mesmo worktree, **1 failed** (*"0.17 is identical to 0.18"*). Testes vizinhos da importação, do aceite do contador e do motor: 65 passed; os 3 do UC-NFIM-05/06 caem igual com o serviço do `main` (o staging não tem `cst_pis`). |
| 2026-11-24 | CT 100 `oimpresso-staging`, worktree isolado (`596110b9e`) com `vendor/composer` próprio · `ImportRegrasCsvArquivoTest` + `ImportRegrasCsvServiceTest` + `TributacaoGatesContratoTest` | **25 passed · 116 assertions** (UC-NFIM-10/11/12 e os vizinhos). Com o controller e o parser do `main` no mesmo worktree: UC-NFIM-11 (3) e UC-NFIM-12 **4 failed**; UC-NFIM-10 passa nos dois (o limite já existia). |
| 2026-11-24 | CT 100, cópia isolada da branch e do `main` (DB `oimpresso_fullsuite_test`) | `ImportRegrasCsvSessaoTest` 7 passed / 53 assertions; com o controller do `main`, 5 failed. `TributacaoGatesContratoTest` igual nos dois lados: UC-NFIM-01/02/04 verdes, UC-NFRF-01/03/04 e UC-NFIM-03 vermelhos no `main` e na branch (usuário do biz 1 nesse DB libera tudo; o edit dá 500) — é ambiente, não esta mudança |
| 2026-10-06 | CT 100 `oimpresso-staging`, cópia isolada da branch da thread 19, `--filter=UC-NFIM` | controller anterior: UC-NFIM-04 **vermelho** (302, regra gravada no biz 2) · controller novo: UC-NFIM-04 **verde**; UC-NFIM-01/02 verdes nos dois. UC-NFIM-03 **vermelho nos dois**: o usuário semeado do biz 1 no staging tem o papel `Admin#1`, que concede todas as permissões, então revogar a permissão direta não muda nada. É ambiente, não a mudança — 17 asserções |

> ⚠️ **Este arquivo de teste NÃO foi adicionado à allowlist da lane** — pelas mesmas duas razões do
> `RegraForm.casos.md`: a allowlist é **catraca por prova verde** (e esta corrida não roda teste,
> [ADR 0062](../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md)) e o
> `UC-NFIM-04` nasce **vermelho por desenho** — numa lane required com `enforce_admins`, isso
> **bloquearia o merge de todos**. Ratchet-up proposto no
> [SDD §8.3](../../../../../memory/requisitos/NfeBrasil/SDD-emissao-fiscal-v1.0.md).
>
> ⚠️ **Conferir a contagem de testes passados no JUnit, não só o check verde.**
