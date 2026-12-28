---
id: modules-fisio-pages-fisio-fiscal-index-casos
casos: Fisio · Documentos fiscais do dia · /fisio/fiscal
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do fisioterapeuta + critério de aceite verificável (Dado/Quando/Então)
por_que: o recibo do Receita Saúde é obrigatório para o profissional pessoa física desde 2025 (IN RFB 2.240/2024) e é emitido no dia do pagamento; pagamento sem recibo é risco fiscal do profissional.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — o veredito entra quando a lane MySQL do Fisio rodar FisioFiscalFilaTest e FisioLoteReceitaSaudeTest. 2026-12-01: UC-FFI-08 nasce com o lote do Receita Saúde; a parte sem banco (FisioLoteReceitaSaudeLayoutTest) passou local. UC-FFI-01..07 relidos: o botão desligado virou o formulário do lote, nenhum aceite deles muda."
related_us: [US-FISIO-023, US-FISIO-024]
---

# Casos de Uso & Aceite — Fisio · Documentos fiscais do dia (`/fisio/fiscal`)

> **Âncora:** SPEC do Fisio §"F3 · Dinheiro" (US-FISIO-023), etapa F3 §3.5 e §3.6, e o protótipo `FiscalFila.dc.html`. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FFI-01 | a fila traz só pagamento de paciente do dia | must | `FisioFiscalFilaTest` |
| UC-FFI-02 | sem CPF aparece "falta CPF"; CPF inteiro nunca vai à tela | must | `FisioFiscalFilaTest` |
| UC-FFI-03 | marcar enviado é idempotente e não copia valor | must | `FisioFiscalFilaTest` |
| UC-FFI-04 | sem `fisio.editar` vê, não marca (403) | must | `FisioFiscalFilaTest` |
| UC-FFI-05 | pagamento de outra empresa não entra nem aceita marca | must | `FisioFiscalFilaTest` |
| UC-FFI-06 | marcar "retificar" em recibo enviado: idempotente, sem copiar valor, só na empresa, só com `fisio.editar` | must | `FisioFiscalFilaTest` |
| UC-FFI-07 | "Deixar pronta": grava na NFS-e da clínica o serviço de fisioterapia classificado (cTribNac, NBS, IBS/CBS) | must | `FisioPlanosTest`, `NfseDpsXmlTest` |
| UC-FFI-08 | "Baixar o lote do dia": CSV do Receita Saúde no leiaute do manual v2.1, só pendentes com CPF, só na empresa | must | `FisioLoteReceitaSaudeLayoutTest`, `FisioLoteReceitaSaudeTest` |
| UC-FFI-09 | o recebido na tela do Financeiro entra na fila uma vez e aceita as marcas | must | `FisioFiscalFilaTest` |

---

## UC-FFI-01 · Pagamento de paciente entra na fila · `must`
- **Persona:** fisioterapeuta autônomo fechando o dia.
- **Aceite:** Dado um pagamento hoje de venda a um paciente e outro de venda a um cliente que não é paciente · Quando abre a fila · Então só o do paciente aparece, pendente.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php`
- **Status: 🧪**

## UC-FFI-02 · Falta CPF do pagador `[T0]` · `must`
- **Aceite:** Dado pagamento de paciente sem CPF no contato · Quando abre a fila · Então o item diz que falta CPF; com CPF, a tela recebe só os 2 últimos dígitos.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php`
- **Status: 🧪**

## UC-FFI-03 · Marcar enviado · `must`
- **Aceite:** Quando marca o mesmo recibo duas vezes · Então fica uma marca só, com o último número; a tabela do Fisio não tem valor nem data de pagamento. Na tela, o número do recibo é pedido num diálogo do DS (opcional; vazio vai como `null`), no lugar do `window.prompt` (render: `tests/js/fisio-usabilidade-lote.test.tsx` L-03).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php`
- **Status: 🧪**

## UC-FFI-04 · Só quem edita marca · `must`
- **Aceite:** Dado usuário com `fisio.access` sem `fisio.editar` · Quando tenta marcar · Então 403 e nenhuma marca nasce; a fila abre.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php`
- **Status: 🧪**

## UC-FFI-05 · Outra empresa não entra `[T0]` · `must`
- **Aceite:** Dado pagamento de paciente da 99 · Quando a 98 abre a fila ou tenta marcar · Então o pagamento não aparece e a marca dá 404; para a 99 ele aparece.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php`
- **Status: 🧪**

## UC-FFI-06 · Marcar para retificar `[T0]` · `must`
- **Persona:** fisioterapeuta autônomo que percebeu erro num recibo já enviado ao Receita Saúde (pagador ou valor errado).
- **Fonte:** SPEC do Fisio, US-FISIO-023 (`fisio_health_receipts` com status `pendente`, `enviado`, `retificar`). O protótipo `FiscalFila.dc.html` só desenha "Marquei como enviado"; a ação "Precisa retificar" segue o mesmo padrão de botão da linha.
- **Aceite:** Dado um recibo marcado como enviado · Quando clica em "Precisa retificar" (mesma rota da marca, `marca=retificar`) duas vezes · Então fica uma marca só, `retificar`, com o número do recibo mantido e nenhum valor copiado; marcar enviado de novo volta a `enviado`. Recibo pendente não vira `retificar` (erro de validação, nada gravado), e marca fora de `enviado`/`retificar` é recusada. Sem `fisio.editar`, 403 e a marca não muda. Recibo de pagamento da 99 tentado pela 98: 404 e a marca da 99 não muda. Na tela, "Precisa retificar" pede confirmação dizendo o que muda antes do POST.
- **Regressão que defende:** status `retificar` no banco sem nenhum caminho que o grave (auditoria 2026-11-05, d19).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php`
- **Status: 🧪**

## UC-FFI-07 · NFS-e de fisioterapia pronta para a reforma `[T0]` · `must`
- **Persona:** fisioterapeuta PJ que emite NFS-e.
- **Aceite:** Dado a NFS-e da clínica configurada · Quando a aba PJ abre · Então mostra "pendente" até a classificação de fisioterapia estar gravada. Quando clica "Deixar pronta" (só com `fisio.editar`) · Então a configuração recebe 4.08 · cTribNac 040802 · NBS 123019200 · CST 200 · cClassTrib 200029 · cIndOp 030101 e o estado vira "pronta". Sem NFS-e configurada · Então explica o que falta e não grava nada. A DPS só leva o grupo `IBSCBS` no regime normal; Simples e MEI seguem sem ele em 2026 (ADR 0442).
- **Regressão que defende:** nota de fisioterapia saindo sem NBS/IBS-CBS depois de 01/10/2026; grupo IBSCBS pela metade rejeitado pela Sefin.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPlanosTest.php` · `Modules/NfeBrasil/Tests/Feature/NfseDpsXmlTest.php`
- **Status: 🧪**

## UC-FFI-08 · Lote do dia no leiaute oficial do Receita Saúde `[T0]` · `must`
- **Persona:** fisioterapeuta autônomo que emite os recibos do dia de uma vez.
- **Fonte:** Receita Federal, "Receita Saúde — Orientações para emissão do Recibo" v2.1 (outubro de 2025), pergunta 24 (emissão em lote, págs. 22 a 25) — https://www.gov.br/receitafederal/pt-br/centrais-de-conteudo/publicacoes/manuais/orientacao-tributaria/receita-saude-2.1.pdf
- **Aceite:** Dado pagamentos do dia de pacientes (um pendente com CPF, um já enviado, um sem CPF) e um da outra empresa · Quando clica "Baixar o lote do dia" com o CPF do profissional e a ocupação (231 ou 232) · Então baixa um CSV sem cabeçalho, uma linha por recibo pendente com CPF, 16 campos separados por ponto e vírgula na ordem do manual (data DD/MM/AAAA; R01.001.001; ocupação; valor com vírgula e sem milhar; dedução vazia; descrição; PF; CPF do pagador; CPF do beneficiário; quatro vazios; S; CPF do profissional; registro até 15), só em ASCII. O lote não marca nada: o recibo segue pendente até "Marquei como enviado". Sem CPF do profissional, sem recibo pendente ou com ocupação fora da tabela, nada baixa e o erro aparece. Sem `fisio.editar`, 403. A outra empresa não leva os recibos da 98. O CPF do profissional fica salvo na preferência dele e a tela recebe só os 2 últimos dígitos. Mais de 1000 linhas, anos diferentes ou fração de centavo são recusados.
- **Regressão que defende:** recibo do dia redigitado um a um no app; arquivo rejeitado na importação por máscara de CPF, ponto decimal ou separador de milhar.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioLoteReceitaSaudeLayoutTest.php` · `Modules/Fisio/Tests/Feature/FisioLoteReceitaSaudeTest.php`
- **Status: 🧪**

## UC-FFI-09 · Recebido na tela do Financeiro `[T0]` · `must`
- **Persona:** quem recebe pelo Financeiro e emite o recibo no fim do dia.
- **Aceite:** Dado uma venda a paciente recebida no Financeiro, inteira ou em partes · Então o recibo aparece na fila do dia uma vez, entra no lote e aceita "enviado" e "retificar". Não entram: espelho do pagamento lançado na venda, estorno, desconto, título que não é de venda e quem não é paciente. Outra empresa recebe 404; sem `fisio.editar`, 403.
- **Âncora:** US-FISIO-023; achado das jornadas de 2026-12-25.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioFiscalFilaTest.php`
- **Status: 🧪**
