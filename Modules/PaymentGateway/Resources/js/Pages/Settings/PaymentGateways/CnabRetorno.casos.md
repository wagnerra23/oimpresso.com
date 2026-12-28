---
id: resources-js-pages-settings-payment-gateways-cnab-retorno-casos
casos: Retorno CNAB · /settings/payment-gateways/{id}/cnab-retorno
irmaos: CnabRetorno.charter.md (lei · draft)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-24"
---

# Casos de Uso & Aceite — Retorno CNAB

> ⛔ Tela Tier-0 **DINHEIRO** — o upload de retorno CNAB **reconcilia cobranças** (marca `paga`/`cancelada`/`vencida` + dispara baixa no Financeiro via `CnabRetornoProcessor`). Persona: **Wagner/operador financeiro**.
> Passo 3 do [template-onda-modulo] — complementa a [CAPTERRA-FICHA](../../../../../memory/requisitos/PaymentGateway/CAPTERRA-FICHA.md) (nota 67).
>
> **Status:** ✅ passa (UC-id no manifesto) · 🧪 comportamento tem teste Feature sem UC-id (débito G-2) · ⬜ não verificado · ❌ quebrou.
>
> ⚠️ **Onde roda (medido 2026-11-19).** O motor é coberto por `Modules/PaymentGateway/Tests/Feature/CnabRetornoProcessorTest.php`: **7 casos**, na lane **sqlite** do `ci.yml` (`.github/ci-sqlite-pest.list`; no MySQL o arquivo pula, schema sintético). Até 2026-11-19 este arquivo dizia "8 casos Feature/MySQL verdes no CT100" — eram 7, e não rodam no MySQL. Run [44509368899](https://github.com/wagnerra23/oimpresso.com/actions/runs/44509368899) (push em main, 2026-11-19): os 7 com `✓`, ainda com os títulos sem UC-id. A tela é coberta por `tests/Browser/PaymentGateway/CnabRetornoBrowserTest.php` (UC-PGCNAB-08..09, com axe CRITICAL) e o envio de arquivo por `tests/Feature/PaymentGateway/CnabRetornoUploadContratoTest.php` (UC-PGCNAB-10), no step advisory `E2E de comportamento + axe · PaymentGateway/CnabRetorno` do `visual-regression.yml`.
>
> 🟢 **Dente de cálculo (D1 · REGRA MESTRE valor):** desde o lote 4.3 (2026-12-22) enviar o arquivo não move valor: a tela mostra a prévia antes→depois (UC-PGCNAB-11) e só a confirmação aplica (UC-PGCNAB-12).

---

## Casos com id (promovidos do backlog em 2026-11-19)

> **Fonte de cada UC:** [ADR 0170 (bancos nativos, drivers separados)](../../../../../../../memory/decisions/0170-bancos-nativos-top5-drivers-separados.md) §Ondas, Onda 4f.0 ("Job `CnabRetornoProcessor` (upload arquivo retorno → parse → dispatch `CobrancaPaga`/`CobrancaVencida`)" e "UI upload manual + histórico processamento") + §Tier 0 ("`business_id` global scope honrado") + charter G2/G3/G4. O `PaymentGateway/SPEC.md` não tem US de retorno CNAB e não há SDD com CU do tema; nenhum UC vem do `.tsx`.
>
> **Prefixo `UC-PGCNAB-`**: o irmão `Index.casos.md` usa `UC-PGSET-`; prefixo por tela evita que a prova de um credite o outro (§5 2026-09-04).
>
> **Status:** 🧪 = tem teste citando o id, mas o manifesto `scripts/casos-test-results.json` ainda não tem veredito dele (01..07 passaram no run [44509368899](https://github.com/wagnerra23/oimpresso.com/actions/runs/44509368899) com o título antigo; 08..09 nascem neste PR no step advisory de navegador; 10 na lane `paymentgateway-pest.yml`).

## UC-PGCNAB-01 · `💰` Liquidação (ocorrência 06) quita a cobrança
- **Aceite:** Dado um retorno com ocorrência 06 para um nosso número emitido · Quando o retorno é processado · Então dispara `CobrancaPaga` para a cobrança liquidada e `qtd_paga` sobe.
- **Teste:** `CnabRetornoProcessorTest` — `UC-PGCNAB-01 · dispatcha CobrancaPaga…`
- **Status: 🧪**

## UC-PGCNAB-02 · `💰` Baixa sem pagamento (ocorrência 09) cancela
- **Aceite:** Dado ocorrência 09 · Quando processo · Então dispara `CobrancaCancelada`.
- **Teste:** `CnabRetornoProcessorTest` — `UC-PGCNAB-02 · dispatcha CobrancaCancelada…`
- **Status: 🧪**

## UC-PGCNAB-03 · `💰` Entrada (02) com vencimento passado marca vencida
- **Aceite:** Dado ocorrência 02 com vencimento anterior a hoje · Quando processo · Então dispara `CobrancaVencida`.
- **Teste:** `CnabRetornoProcessorTest` — `UC-PGCNAB-03 · dispatcha CobrancaVencida…`
- **Status: 🧪**

## UC-PGCNAB-04 · `💰` Reprocessar não duplica a baixa
- **Aceite:** Dado cobrança com `paga_em` já preenchido · Quando o mesmo retorno é processado de novo · Então `CobrancaPaga` não é disparado outra vez.
- **Teste:** `CnabRetornoProcessorTest` — `UC-PGCNAB-04 · é idempotente…`
- **Status: 🧪**

## UC-PGCNAB-05 · `[T0]` Retorno não toca cobrança de outro business
- **Aceite:** Dado um nosso número que existe só no business 99 · Quando o retorno da credencial do 98 é processado · Então a cobrança do 99 não muda ([ADR 0093]).
- **Teste:** `CnabRetornoProcessorTest` — `[T0] UC-PGCNAB-05 · respeita business_id global scope…`
- **Status: 🧪**

## UC-PGCNAB-06 · O processamento grava as métricas do upload
- **Aceite:** Dado um upload registrado · Quando o Job termina · Então `cnab_retorno_uploads` recebe `processado_em` e `qtd_paga`/`qtd_cancelada`/`qtd_vencida`/`qtd_registrada` (charter G3).
- **Teste:** `CnabRetornoProcessorTest` — `UC-PGCNAB-06 · grava CnabRetornoUpload com métricas…`
- **Status: 🧪**

## UC-PGCNAB-07 · Arquivo ausente não derruba o Job
- **Aceite:** Dado um upload cujo arquivo não existe no disco · Quando o Job roda · Então termina sem exceção e registra o erro no upload (charter G4).
- **Teste:** `CnabRetornoProcessorTest` — `UC-PGCNAB-07 · não quebra quando arquivo de retorno não existe`
- **Status: 🧪**

## UC-PGCNAB-08 · O histórico mostra contadores, erros e pendentes
- **Persona:** operador financeiro, conferindo o que o banco devolveu.
- **Aceite:** Dado um upload processado (3 pagas, 1 cancelada, 2 vencidas, 4 registradas, 1 erro) e um não processado · Quando abro a tela · Então a linha do processado mostra `3 | 1 | 2 | 4` e "1 erro(s)", o erro só aparece depois de "Ver", o confirmado e ainda não processado aparece como "Pendente" e o não confirmado como "Aguardando confirmação" (charter G3/G4).
- **Teste:** `tests/Browser/PaymentGateway/CnabRetornoBrowserTest.php` — `UC-PGCNAB-08 …` (com axe CRITICAL)
- **Status: 🧪** sem veredito (step advisory novo).

## UC-PGCNAB-09 · `[T0]` Tela de retorno de credencial alheia devolve 404
- **Aceite:** Dado uma credencial do business 99 · Quando a sessão do 98 pede `/settings/payment-gateways/{id}/cnab-retorno` · Então 404; a credencial do próprio 98 devolve 200 (controle) ([ADR 0093]).
- **Teste:** `CnabRetornoBrowserTest` — `[T0] UC-PGCNAB-09 …`
- **Status: 🧪** sem veredito.

## UC-PGCNAB-10 · Extensão fora da lista é recusada sem gravar upload
- **Aceite:** Dado um arquivo `.pdf` · Quando envio · Então a tela mostra "Extensão não aceita" e nenhum `cnab_retorno_uploads` é gravado (charter G2; a lista vem de `limites.extensoes`).
- **Teste:** `tests/Feature/PaymentGateway/CnabRetornoUploadContratoTest.php` — `UC-PGCNAB-10 …` (lane `paymentgateway-pest.yml`, MySQL; com controle positivo `.ret` aceito). Não é E2E: o servidor HTTP do Pest Browser não repassa arquivos ao Laravel (`LaravelHttpServer.php`, `[], // @TODO files...`) — medido no run 44542116020, o envio pela tela chegou sem arquivo ("O campo arquivo é obrigatório").
- **Status: 🧪** sem veredito.

## UC-PGCNAB-11 · `💰` `[T0]` A prévia diz o que o retorno vai mudar, sem gravar
- **Aceite:** Dado um arquivo de retorno e as cobranças da empresa · Quando a prévia é calculada · Então cada linha traz a situação antes e depois e o valor da cobrança × o do arquivo, os totais são os mesmos que o processador grava para o mesmo arquivo, nada é gravado nem disparado, e cobrança de outra empresa não aparece (REGRA MESTRE de valor + [ADR 0093]).
- **Teste:** `CnabRetornoProcessorTest` — `UC-PGCNAB-11 · …` (4 casos; o de paridade roda 6 combinações de ocorrência)
- **Status: 🧪** sem veredito. O cálculo mora em `Services/Cnab/CnabRetornoLeitura.php`.

## UC-PGCNAB-12 · `💰` `[T0]` O arquivo só é aplicado depois da confirmação
- **Persona:** operador financeiro, com o retorno do dia em mãos.
- **Aceite:** Dado um arquivo aceito · Quando envio · Então nada é enfileirado e a tela abre a prévia com antes→depois, valor cobrado × recebido e a divergência em destaque; quando confirmo, o Job é enfileirado uma vez só (o segundo clique não repete) e fica gravado quem confirmou e quando. Upload de outra empresa devolve 404 e usuário sem `business_settings.access`, 403. Arquivo ilegível ou que não muda nada deixa o botão desligado.
- **Teste:** `CnabRetornoUploadContratoTest` — `UC-PGCNAB-12 …` (3 casos, MySQL) + `tests/js/paymentgateway-cnab-previa.test.tsx` (3 casos, com axe)
- **Status: 🧪** sem veredito.

## Inter por arquivo (CNAB 400, carteira 112)

> **Fonte:** [W] 2026-12-24 ("Inter está trancado para mim, a api não está disponível… vai ter que achar outro jeito") e o manual do banco, *CNAB 400 — Cobrança Inter*, versão 2.2 (26/08/2024). Na carteira 112 quem dá o nosso número é o banco: a cobrança nasce sem linha digitável, e ela só existe depois do retorno. Nada fala com o banco: a pessoa sobe e baixa os arquivos no Internet Banking.

## UC-PGCNAB-13 · `💰` O lote sai num arquivo só, no layout do manual
- **Aceite:** Dado os boletos emitidos na conta · Quando gero o arquivo · Então sai um `CI400_001_NNNNNNN.REM` com todos, 400 posições por linha, valor, vencimento, juros e multa como na emissão e nosso número em zeros; gerar de novo não repete boleto e o número do arquivo sobe.
- **Teste:** `BoletoInterPorArquivoPontaAPontaTest` — `UC-PGCNAB-13 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-14 · `💰` A entrada confirmada grava nosso número, linha digitável e PDF
- **Aceite:** Dado o retorno com ocorrência 02 · Quando é processado · Então a cobrança é achada pelo número de controle, o código de barras sai como no item 7 do manual e só então `CobrancaEmitida` volta a disparar; o mesmo boleto num arquivo seguinte não muda nada.
- **Teste:** `BoletoInterPorArquivoPontaAPontaTest` — `UC-PGCNAB-14 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-15 · `💰` O pagamento dá a baixa pelo valor do arquivo
- **Aceite:** Dado ocorrência 06, com ou sem a entrada lida antes · Quando processo · Então a cobrança fica paga com o valor e a data de crédito do arquivo e `CobrancaPaga` dispara uma vez.
- **Teste:** `BoletoInterPorArquivoPontaAPontaTest` — `UC-PGCNAB-15 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-16 · `💰` Recusa, valor trocado ou operação faltando não viram boleto pagável
- **Aceite:** Dado ocorrência 03, valor ou vencimento diferente do nosso, ou arquivo sem o número da operação · Quando processo · Então nenhuma linha digitável é gravada e o motivo aparece nos erros do envio; a recusa já aparece na prévia.
- **Teste:** `BoletoInterPorArquivoPontaAPontaTest` — `UC-PGCNAB-16 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-17 · Cancelar conforme onde o boleto está
- **Aceite:** Dado um boleto na fila, no arquivo ou registrado · Quando cancelo · Então, na fila, ele não vai ao banco; no arquivo sem retorno, o cancelamento é recusado com o motivo; registrado, o pedido de baixa (07) vai no próximo arquivo, e a entrada repetida não o traz de volta.
- **Teste:** `BoletoInterPorArquivoPontaAPontaTest` — `UC-PGCNAB-17 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-18 · Boleto vencido antes de ir ao banco
- **Aceite:** Dado um boleto na fila com vencimento passado · Quando gero o arquivo · Então ele não entra, fica com erro e o motivo, e a rotina das mensalidades pode emitir outro.
- **Teste:** `BoletoInterPorArquivoPontaAPontaTest` — `UC-PGCNAB-18 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-19 · `[T0]` Lote, download e retorno só da própria empresa
- **Aceite:** Dado contas do 98 e do 99 · Quando o 98 gera, baixa ou lê um retorno com boleto do 99 · Então nada do 99 aparece nem muda; arquivo alheio ou inexistente devolve 404 ([ADR 0093]).
- **Teste:** `BoletoInterPorArquivoPontaAPontaTest` — `[T0] UC-PGCNAB-19 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-20 · O retorno do dia é o que o banco gravou hoje
- **Aceite:** Dado um arquivo gravado ontem e enviado hoje · Quando a régua pergunta se o retorno do dia foi lido · Então não; com o gravado hoje, sim, e só naquela conta (UC-CRREG-25 usa isto).
- **Teste:** `BoletoInterPorArquivoPontaAPontaTest` — `UC-PGCNAB-20 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-21 · A tela diz o que espera ir ao banco e entrega o arquivo
- **Aceite:** Dado boletos e cancelamentos na fila · Quando abro "Arquivos do Inter" · Então vejo quantos e quanto, e um clique gera e baixa o arquivo; sem nada na fila não há o que gerar; os anteriores dá para baixar de novo; nos outros bancos a página segue a do retorno.
- **Teste:** `tests/js/paymentgateway-inter-por-arquivo.test.tsx` — `UC-PGCNAB-21 …` (com axe) · **Status: 🧪** sem veredito.

## UC-PGCNAB-22 · `[T0]` A tela diz o passo de hoje
- **Aceite:** Dado a conta do Inter por arquivo · Quando abro a página · Então ela já está no passo do dia (enviar, trazer a confirmação, trazer os pagamentos ou corrigir), calculado pelo servidor só com os boletos daquela conta e empresa. Boleto recusado aparece com o motivo e o caminho do cadastro até outro boleto da mesma dívida valer. Se falta o retorno de hoje, ela diz e avisa que os lembretes esperam.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/BoletoInterPorArquivoPontaAPontaTest.php` — `UC-PGCNAB-22 …` (MySQL) · `tests/js/paymentgateway-inter-por-arquivo.test.tsx` · **Status: 🧪** sem veredito.

## UC-PGCNAB-23 · Trazer o retorno é um gesto só
- **Aceite:** Quando escolho ou solto o arquivo do banco · Então ele já segue para a conferência, sem botão de envio e sem aplicar nada.
- **Teste:** `tests/js/paymentgateway-inter-por-arquivo.test.tsx` — `UC-PGCNAB-23 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-24 · `💰` Conferir antes de dar baixa
- **Aceite:** Dado um retorno lido · Então o título diz quantos pagamentos, confirmações e recusas; recusa e valor diferente vêm primeiro, com o motivo e o cadastro a um clique; o que veio certo fica junto até eu pedir. Só "Confirmar e dar baixa" aplica. Arquivo ilegível, ou que não muda nada, não deixa confirmar. Os totais são os mesmos do UC-PGCNAB-11.
- **Teste:** `tests/js/paymentgateway-inter-por-arquivo.test.tsx` e `BoletoInterPorArquivoPontaAPontaTest.php` — `UC-PGCNAB-24 …` · **Status: 🧪** sem veredito.

## UC-PGCNAB-25 · `[T0]` Quem troca arquivos com o banco não precisa mexer nos gateways
- **Aceite:** Dado um usuário só com "Trocar arquivos de cobrança com o banco" · Então ele abre a página, traz o retorno e gera o envio, mas não vê nem muda as contas, credenciais e chaves dos gateways. Sem ela e sem a configuração da empresa, a página recusa. A permissão nasce sem nenhum papel.
- **Teste:** `Modules/PaymentGateway/Tests/Feature/Settings/PaymentGatewaysPermissaoContratoTest.php` — `UC-PGCNAB-25 …` (MySQL) · **Status: 🧪** sem veredito.

---

## Backlog de casos (sem id — entram quando um teste citar o UC-id)

> Regra G-2: UC em heading `## UC-*` sem teste que o cite = órfão → quebra `casos-gate`. Bullets até o id ser wired.

- **[BACKLOG · ⬜ sem teste · UI] Validação de extensão/tamanho no front antes do envio** — G2 do charter fala em validar "no front"; hoje o front só põe `accept` no input e quem recusa é o servidor (UC-PGCNAB-10).
- **[BACKLOG · charter draft] Non-Goals a resolver com Wagner** — reprocessamento (NG1), download do arquivo/relatório (NG2), upload em lote (NG3), AuditLog por processamento. Charter ainda `draft`.

## Como rodar a suíte
1. **Pest:** `CnabRetornoProcessorTest` (7 casos) na lane sqlite do `ci.yml`; `CnabRetornoUploadContratoTest` (1 caso) na `paymentgateway-pest.yml`; `CnabRetornoBrowserTest` (2 casos) no `visual-regression.yml`. Local só no CT100 ([ADR 0062]).
2. **Cadência:** rodar ao fim de toda mexida. UC ❌ = regressão → lição + conserto.

## Trilha do tempo
- 2026-12-24 · [W+C] Tela guiada "Arquivos do Inter" ([W]: "Construir a tela"): `UC-PGCNAB-22..25` e `UC-PGCNAB-21` reescrito. O quadro do arquivo de envio (`ArquivoDeEnvioInter`) virou o primeiro passo, em `ArquivosDoInter`.
- 2026-12-24 · [W+C] Inter por arquivo: `UC-PGCNAB-13..21` (arquivo de envio com o lote, retorno que traz a linha digitável, baixa e a tela).
- 2026-12-23 · [CC] Cabeçalho da tela passa ao `@/Components/PageHeader` (ADR 0409: tela tocada quita a dívida). Só apresentação; nenhum UC mudou.
- 2026-12-22 · [CC] Lote 4.3, parte 1: `UC-PGCNAB-11` (cálculo da prévia, com a mesma regra do processador).
- 2026-12-22 · [CC] Lote 4.3, parte 2: `UC-PGCNAB-12` (confirmação antes de aplicar). O bullet P0 do backlog saiu; `UC-PGCNAB-08` passa a distinguir "Aguardando confirmação" de "Pendente".
- 2026-11-19 · [CC] Auditoria PaymentGateway lote 4.2: 7 bullets do backlog promovidos a `UC-PGCNAB-01..07` (citados nos títulos do `CnabRetornoProcessorTest`) + `UC-PGCNAB-08..09` com E2E de navegador e axe, `UC-PGCNAB-10` em teste Feature (o Pest Browser não envia arquivo). Corrigido "8 casos MySQL" → 7 casos na lane sqlite.
- 2026-07-03 · [CC] criado no Passo 3 (régua por tela). Baseline de valor forte (8 casos Feature) mas 0 UC-id; charter ainda `draft` com Non-Goals abertos; falta preview antes→depois (D1 valor). Nota UX 76 (Advanced).

[template-onda-modulo]: ../../../../../memory/requisitos/_Governanca/programa-ondas/template-onda-modulo.md
[ADR 0264]: ../../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md
[ADR 0093]: ../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md
[ADR 0062]: ../../../../../memory/decisions/0062-separacao-runtime-hostinger-ct100.md
