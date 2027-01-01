---
id: resources-js-pages-nfse-emitir-casos
casos: Emitir NFS-e · /nfse/emitir
irmaos: Emitir.charter.md (lei) · Emitir.tsx (código)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
owner: wagner
related_us: [US-NFSE-009, US-NFSE-006, US-NFSE-025]
last_run: "2027-01-01"
last_run_ci: "2026-12-31: serviço sem código, uma nota por código e o ISS acima do sublimite (UC-NFSEM-16 a 18), o ISS de cada serviço e só o serviço na venda mista (UC-NFSEM-19 e 20). Anterior: 2026-12-31: o IBS e a CBS da nota do Simples passam para a competência de março (UC-NFSEM-11), NfseCidadeERetencaoTest; os outros casos não mudam. Anterior: 2026-12-28: UC-NFSEM-15 (sem alíquota da empresa o sistema não presume 5%), NfseSemAliquotaTest, veredito pendente da lane nfse-pest. Anterior: 2026-12-24: cidade do serviço na tela (UC-NFSEM-09) e alíquota do ISS retido do Simples (UC-NFSEM-10). Anterior: 2026-12-21 (T26 da régua de usabilidade): UC-NFSEM-08 nasce com NfseEmitirParteServicoTest, veredito pendente da lane nfse-pest; sem `separada` nada muda. Anterior: revalidado em 2026-12-21 (moldura do Fiscal): com o Fiscal liberado a tela entra no FxShell (abas do Fiscal, aba NFS-e ativa), UC-NFSD-08 em NfseIndexTelaTest, verde no CT 100 tenant 98; nenhum aceite muda. Anterior: revalidado em 2026-12-06 (UX Fiscal): resumo de erros no topo com foco no primeiro campo, botão para enviar o certificado e motivo do bloqueio do Emitir; mesmo POST; nenhum UC muda. Anterior: 2026-12-01 — a tela ganhou o interruptor \"Atendimento domiciliar\" (só com cIndOp 0301xx); UC-NFSEM-07 nasce com NfseAtendimentoDomiciliarTest (sem banco, passou local) e NfseClassificacaoRtcTest (MySQL, veredito pendente). UC-NFSEM-01..06 relidos: nenhum aceite muda. Anterior: 2026-10-13 — UC-NFSEM-04 verde na lane PHP / Pest (NfeBrasil · MySQL), run 38414970371 (NfseRetencoesDpsTest); UC-NFSEM-01..03 na lane PHP / Pest (Unit), NfseTelasContratoTest; UC-NFSEM-05 nasce no PR do R-NFSE-006, veredito pendente da lane NfeBrasil MySQL (ListaServicoNacionalTest)"
---

# Casos de Uso & Aceite — Emitir NFS-e (`/nfse/emitir`)

> **Âncora:** os UC derivam do [charter](Emitir.charter.md) e de
> [US-NFSE-009 / US-NFSE-006](../../../../memory/requisitos/NFSe/SPEC.md) — **nunca do `Emitir.tsx`**
> (que este PR não tocou: está no `nao_toca` da thread).

⚖️ **FORÇA DO VEREDITO — leia antes de confiar no status.** O teste que cita estes UC
([`NfseTelasContratoTest`](../../../../tests/Feature/Modules/NFSe/NfseTelasContratoTest.php)) roda na lane sqlite per-PR `PHP / Pest (Unit)` do `ci.yml`
(registrado em `.github/ci-sqlite-pest.list` neste mesmo PR — **registrar o arquivo no repo não é
a lane executá-lo**, §5 2026-08-02). É **DB-less de propósito**: a lane não migra o schema, então
nenhum caso toca tabela — isolamento Tier 0 é provado no SQL que o Eloquent monta, regra fiscal no
`Validator` com as rules reais do FormRequest, autorização no `authorize()` do FormRequest com um
usuário-dublê. Nenhum desses caminhos vira skip-as-pass. Os 10 arquivos de `Modules/NFSe/Tests/`
**não rodam em lane nenhuma** (medido 2026-09-30 por `test-lane-coverage.mjs --json`: 10 de 10
órfãos) — por isso nenhum UC daqui se apoia neles.

Tenant fictício **98** ([ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).
Nunca biz=4.

**Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC, veredito pendente da lane ·
⬜ não verificado · ❌ quebrou. Este PR **não executou teste** (CT 100/CI — ADR 0062).

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-NFSEM-01 | Emissão exige competência, tomador, descrição, LC 116, valor e alíquota | must | charter Goals (campos do formulário) · US-NFSE-009 | `NfseTelasContratoTest` | 🧪 |
| UC-NFSEM-02 | Alíquota de ISS é fração 0..1 e o valor dos serviços é positivo | must `[V0]` | charter Goals (alíquota ISS, valor) · `StoreNfseRequest` (*"NÃO relaxar — compliance fiscal"*) | `NfseTelasContratoTest` | 🧪 |
| UC-NFSEM-03 | Só quem tem `nfse.emit` envia a emissão | must `[T0]` | charter (*"Gate `nfse.emit`"*) · US-NFSE-006 | `NfseTelasContratoTest` | 🧪 |
| UC-NFSEM-04 | Marcar "serviço sujeito à retenção" retém PIS/COFINS/CSLL na DPS; desmarcado não muda nada | must `[V0]` `[T0]` | charter Goals (marcação art. 30, decisão [W] 2026-10-13) · R-NFSE-003 | `NfseRetencoesDpsTest` | 🧪 |
| UC-NFSEM-05 | Item LC 116 com vários desdobros nacionais exige escolher o desdobro; com um só, resolve sozinho | must | charter Goals (desdobro nacional) · R-NFSE-006 · Anexo B oficial | `ListaServicoNacionalTest` | 🧪 |
| UC-NFSEM-06 | A NFS-e só se liga a venda da própria empresa | must `[T0]` | charter Automation hooks (*"`transaction_id` resolve uma `Transaction` do tenant"*) · ADR 0093 | `NfseVendaDaPropriaEmpresaTest` | 🧪 |
| UC-NFSEM-07 | Atendimento domiciliar marca cIndOp 030102 só na nota; o padrão da empresa não muda | must | US-NFSE-025 · Anexo VII (cIndOp) · XSD v1.01 | `NfseAtendimentoDomiciliarTest`, `NfseClassificacaoRtcTest` | 🧪 |
| UC-NFSEM-09 | Serviço em outra cidade leva a cidade do serviço | must `[fiscal]` | LC 116/2003 art. 3º | `NfseCidadeERetencaoTest` | 🧪 |
| UC-NFSEM-10 | ISS retido de empresa do Simples leva a alíquota dela | must `[fiscal]` | Resolução CGSN 140/2018 art. 27 | `NfseCidadeERetencaoTest` | 🧪 |
| UC-NFSEM-11 | A NFS-e do Simples leva o IBS e a CBS pela competência | must `[fiscal]` | Ato Conjunto RFB/CGIBS 4 e 7/2026 | `NfseCidadeERetencaoTest` | 🧪 |
| UC-NFSEM-12 | INSS e imposto de renda retidos pela conta da lei | must `[fiscal]` | Lei 8.212/1991, art. 31 · IN RFB 2.110/2022, arts. 115 e 116 · RIR/2018, arts. 714 e 716 · Lei 9.430/1996, art. 67 | `NfseInssIrrfEObraTest` | 🧪 |
| UC-NFSEM-13 | NFS-e de obra: o número ou o endereço dela, e o material fora da base do ISS | must `[fiscal]` | LC 116/2003, art. 7º, § 2º, I · Sefin nacional, E0370 e E0372 | `NfseInssIrrfEObraTest` | 🧪 |
| UC-NFSEM-14 | O que foi retido fica na nota e soma no que o cliente segurou | must `[fiscal]` | US-FIN-072 | `NfseInssIrrfEObraTest` | 🧪 |
| UC-NFSEM-16 | Serviço sem código não sai como outro serviço, e a recusa leva à tela que resolve | must `[fiscal]` | [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né." | `NfseSemAjudaTest` | 🧪 |
| UC-NFSEM-17 | Venda com serviços de códigos diferentes sai em uma nota por código, somando a venda no centavo | must `[V0]` `[fiscal]` | NFS-e nacional: um código por nota | `NfseSemAjudaTest` | 🧪 |
| UC-NFSEM-18 | Acima do sublimite o ISS é por fora, e a nota diz isso | must `[fiscal]` | LC 123/2006, art. 20 | `NfseSemAjudaTest` | 🧪 |
| UC-NFSEM-19 | Cada serviço sai com o ISS dele; sem o ISS do outro serviço, a nota não sai com o do padrão | must `[V0]` `[fiscal]` | LC 116/2003, art. 8º: a alíquota é da lei da cidade, por serviço | `NfseSemAjudaTest` | 🧪 |
| UC-NFSEM-20 | Em venda com mercadoria e serviço, o "Emitir NFS-e" da ficha leva só o serviço | must `[V0]` `[fiscal]` | defeito no ar achado pelo avaliador em 2026-12-31 | `NfseSemAjudaTest` · `nfse-so-o-servico` | 🧪 |

## UC-NFSEM-01 · Emissão exige os dados fiscais mínimos · `must`

- **Aceite:** Dado o formulário sem competência, nome do tomador, descrição, código LC 116, valor
  ou alíquota · Quando o operador envia · Então o campo que falta é apontado; e o formulário
  completo passa. Competência é **mês fiscal** (`Y-m`), não data cheia.
- **Teste:** `NfseTelasContratoTest` — *"UC-NFSEM-01 · emissao exige competencia, tomador…"*.
- **Status: 🧪**

## UC-NFSEM-02 · Alíquota é fração e valor é positivo · `must` `[V0]`

- **Aceite:** Dado alíquota `0.05` (5%) · Então passa; Dado `5` (percentual digitado cru) ou
  negativa · Então é recusada. Valor `0.01` passa; `0` é recusado.
- **Por que importa:** alíquota `5` aceita geraria ISS 100× maior na nota fiscal.
- **Limite honesto:** prova só a **validação** do servidor. O cálculo de ISS/líquido em tempo real
  vive no `Emitir.tsx` (fora do escopo desta thread) e **não** é coberto aqui — qualquer mudança
  nele segue a regra-mestre de valor (dupla prova + antes→depois, [W]).
- **Teste:** `NfseTelasContratoTest` — *"UC-NFSEM-02 · aliquota de ISS e fracao entre 0 e 1…"*.
- **Status: 🧪**

## UC-NFSEM-03 · Só quem tem `nfse.emit` envia · `must` `[T0]`

- **Aceite:** Dado um request sem usuário, ou com usuário que só tem `nfse.view` · Então o envio é
  recusado; com `nfse.emit` · Então é aceito. A rota `nfse.store` passa por `auth`.
- **Teste:** `NfseTelasContratoTest` — *"UC-NFSEM-03 · so quem tem a permissao nfse.emit…"*.
- **Status: 🧪**

## UC-NFSEM-04 · Retenção federal marcada vai para a DPS e para a nota · `must` `[V0]` `[T0]`

- **Aceite:** Dado prestador em lucro presumido, tomador com CNPJ e a marcação ligada · Quando
  monto o payload de um serviço de 1.500 reais · Então a nota grava PIS 9,75, COFINS 45,00 e
  CSLL 15,00, e a DPS leva `tribFed.piscofins.tpRetPisCofins = 3` e `vRetCSLL = 69,75` (soma,
  NT SE/CGNFS-e nº 007). Desmarcado · Então nenhum grupo federal e a chave de idempotência é a
  de antes. Prestador no Simples ou valor dispensado · Então nada retido e nenhum grupo. O regime
  lido é o do próprio tenant (98 Simples × 99 presumido).
- **Contrato:** Lei 10.833/2003 arts. 30–32 · NT SE/CGNFS-e nº 007 · R-NFSE-003.
- **Teste:** `NfseRetencoesDpsTest` (lane `nfebrasil-pest`).
- **Status: 🧪**

## UC-NFSEM-05 · Desdobro nacional do serviço · `must`

- **Aceite:** Dado o item 7.10 (dois desdobros na lista nacional) · Então a tela mostra o seletor
  "Desdobro nacional do serviço" com 071001 e 071002, e enviar sem escolher é recusado no campo
  `ctrib_nac`. Dado o item 1.05 (um desdobro) · Então nada a escolher e a DPS leva 010501. Item
  fora da lista (99.99) · Então recusado no campo `lc116_codigo`.
- **Contrato:** Anexo B v1.01 (aba LISTA.SERV.NAC.) · R-NFSE-006.
- **Teste:** `ListaServicoNacionalTest` (lane `nfebrasil-pest`).
- **Status: 🧪**

## UC-NFSEM-06 · A NFS-e só se liga a venda da própria empresa · `must` `[T0]`

- **Persona:** operador fiscal do business 98; o business 99 como contraparte.
- **Aceite:** Dado uma venda do business 98 e uma do 99 · Quando a emissão chega com
  `transaction_id` · Então a venda do 99 é recusada em `transaction_id` e a do 98 passa.
- **Teste:** `NfseVendaDaPropriaEmpresaTest` — *"[T0] emitir NFS-e recusa venda de outra empresa e aceita a da propria (controle positivo)"* (lane `nfse-pest`, MySQL; lote 0, #10972).
- **Regressão que defende:** `StoreNfseRequest` aceitava `transaction_id` só como inteiro, e
  `App\Transaction` não tem escopo de empresa.
- **Status: 🧪**
- **Id combinado com o lote 2:** UC-NFSEM-07 em diante fica para os casos do lote 2 (2026-11-16). _2026-12-01: o lote 2 fechou sem caso novo; o UC-NFSEM-07 ficou com o atendimento domiciliar (US-NFSE-025)._

## UC-NFSEM-07 · Atendimento domiciliar por nota · `must`

- **Persona:** clínica de fisioterapia com CNPJ que atende na clínica e, às vezes, na casa do paciente.
- **Fonte:** Anexo VII da NFS-e Nacional (AnexoVII-IndOp_IBSCBS, documentação RTC em gov.br/nfse): grupo 0301, serviço prestado fisicamente sobre a pessoa (LC 214/2025, art. 11, III); 030101 no estabelecimento do prestador, 030102 fora dele (decisão de [W] para o Fisio). XSD v1.01 (`TSRTCCodIndOp`).
- **Aceite:** Dado a empresa com cIndOp padrão 030101 · Quando emite marcando "Atendimento domiciliar" (tela ou `atendimento_domiciliar=true` em `POST /nfse/transactions/{tx}/emitir`) · Então a DPS sai com cIndOp 030102, válida no XSD oficial, e a configuração da empresa continua 030101; sem marcar, sai 030101. Com cIndOp fora do grupo 0301 ou sem classificação RTC, o interruptor não aparece e o flag não muda nada.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseAtendimentoDomiciliarTest.php` (sem banco) · `Modules/NFSe/Tests/Feature/NfseClassificacaoRtcTest.php` (`montarPayload`, MySQL)
- **Status: 🧪**

## UC-NFSEM-08 · A prévia da NFS-e traz só a parte de serviço da venda · `must` `[V0]` `[T0]`

- **Persona:** financeiro da gráfica, com a OS entregue: a peça sai em NF-e e a instalação em NFS-e.
- **Fonte:** US-NFE-069 · UC-FLX-27 (venda separada) — a mesma `parteServico` que `POST /nfse/transactions/{tx}/emitir`
  já usa com `separada=true`.
- **Aceite:** Dado a venda de 650,00 de peça + 350,00 de instalação · Quando abre
  `/nfse/emitir?transaction_id=X`, com ou sem `separada=1` · Então valor 350,00, descrição e código LC 116 vêm do serviço, e o painel
  mostra o total da venda e a parte que vai na nota · Com códigos de serviço diferentes, traz uma nota por vez, a
  primeira que falta, e diz quantas ficam · Quando a parte não pode sair (sem serviço, natureza a decidir, NFS-e já
  existente) · Então a tela diz por quê, o valor fica em branco e o Emitir trava ·
  Empresa que nunca disse o que é serviço segue com o total da venda · Venda da 99 na URL não traz cliente nem valor.
  Abrir a tela não grava nada.
- **Teste:** `tests/Feature/Modules/NFSe/NfseEmitirParteServicoTest.php` (lane `nfse-pest`) · `tests/js/cv-ordem-nfse.test.tsx` ·
  `e2e/usabilidade-tarefas/tarefas2-producao.spec.ts` (T26).
- **Status: 🧪**

## UC-NFSEM-09 · Serviço feito em outra cidade · `must` `[fiscal]`

- **Persona:** instalador de letreiro que trabalha na cidade vizinha.
- **Fonte:** LC 116/2003, art. 3º; campo do local da prestação no XSD da DPS.
- **Aceite:** Dado a cidade do serviço preenchida (nome e estado, ou o código do IBGE) · Quando emite · Então a nota leva
  essa cidade e a emissora segue a da empresa · Cidade não encontrada é recusada com o jeito certo de escrever ·
  Em branco, vale a cidade da empresa, como antes.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseCidadeERetencaoTest.php`.
- **Status: 🧪**

## UC-NFSEM-10 · ISS retido de empresa do Simples · `must` `[fiscal]`

- **Fonte:** Resolução CGSN 140/2018, art. 27: a alíquota efetiva vai na nota; sem ela o cliente retém 5%.
- **Aceite:** Dado empresa do Simples e ISS retido · Então a nota leva a alíquota informada · Sem retenção, ou no regime
  normal, a alíquota fica de fora e quem diz é o município.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseCidadeERetencaoTest.php`.
- **Status: 🧪**

## UC-NFSEM-11 · A NFS-e do Simples leva a classificação do IBS e da CBS · `must` `[fiscal]`

- **Fonte:** Ato Conjunto RFB/CGIBS nº 4/2026, art. 1º, § 1º, na redação do nº 27, de 22/12/2026.
- **Aceite:** Dado ME ou EPP com a classificação cadastrada · Então a nota de competência 03/2027 leva o grupo, em qualquer
  subitem; antes disso e no MEI não leva; sem classificação a nota sai como antes. Quem optou por pagar o IBS e a CBS
  por fora do DAS (função `nfse_por_fora`, desligada) leva desde a competência 01/2027.
- **Teste:** `Modules/NFSe/Tests/Feature/NfseCidadeERetencaoTest.php`.
- **Status: 🧪**

## UC-NFSEM-16 · Serviço sem código não sai como outro serviço, e a recusa leva à tela que resolve `must` `[fiscal]`

- **Dado** uma venda com serviço sem código, numa empresa sem serviço padrão, ou uma empresa sem configuração de NFS-e
- **Quando** peço a nota
- **Então** nada é enviado, e a resposta diz qual produto ou qual campo falta, com o botão que abre a tela certa. Com serviço padrão na configuração, ele vale para o produto sem código próprio
- **Por quê:** antes a nota saía como 1.01 (programa de computador), que é serviço errado e ISS errado. [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né."
- **Teste:** `Modules/NFSe/Tests/Feature/NfseSemAjudaTest.php`
- **Status:** 🧪 local, 2026-12-31

## UC-NFSEM-17 · Venda com serviços de códigos diferentes sai em uma nota por código `must` `[V0]` `[fiscal]`

- **Dado** uma venda com placa (24.01) e instalação (outro código)
- **Quando** peço a NFS-e
- **Então** saem duas notas, cada uma com o código e a parte dela, e a soma é a da venda no centavo. Se uma saiu e a outra falhou, pedir de novo manda só a que falta. Dois serviços iguais no nome e no valor, com códigos diferentes, são duas notas de verdade, e a tela só diz quantas saem
- **Por quê:** a NFS-e nacional leva um código de serviço por nota
- **Teste:** `NfseSemAjudaTest`
- **Status:** 🧪 local, 2026-12-31

## UC-NFSEM-18 · Acima do sublimite do Simples o ISS é por fora, e a nota diz isso `must` `[fiscal]`

- **Dado** uma empresa no regime 2 (Simples acima do sublimite)
- **Quando** emito a NFS-e
- **Então** `regApTribSN` é 2 (ISS pela lei da cidade); dentro do sublimite continua 1
- **Por quê:** LC 123/2006, art. 20 · Resolução CGSN 140/2018
- **Teste:** `NfseSemAjudaTest`
- **Status:** 🧪 local, 2026-12-31

## UC-NFSEM-19 · Cada serviço sai com o ISS dele `must` `[V0]` `[fiscal]`

- **Dado** uma empresa com o serviço padrão a 5% e outro serviço a 3% na tabela da cidade
- **Quando** uma venda tem os dois
- **Então** cada nota leva o ISS do próprio serviço. Falta o do outro serviço: nenhuma nota sai, e a recusa diz o código e abre a configuração. Dentro do Simples e no MEI o ISS vai no DAS: vale um só, e nada é perguntado
- **Por quê:** a alíquota é da lei da cidade, por serviço (LC 116/2003). Usar a do padrão gravaria ISS errado
- **Teste:** `NfseSemAjudaTest`
- **Status:** 🧪 local, 2026-12-31

## UC-NFSEM-20 · Em venda com mercadoria e serviço, a NFS-e leva só o serviço `must` `[V0]` `[fiscal]`

- **Dado** uma venda de 600 em placa instalada (serviço) e 400 em caixa (mercadoria)
- **Quando** toco em "Emitir NFS-e" na ficha
- **Então** a nota é de 600, mesmo que a tela mande 1.000, e a janela diz que a mercadoria sai na NF-e. Produto ainda a decidir segura a nota e leva à tela que resolve. Empresa que nunca disse o que é serviço segue com o total da venda
- **Por quê:** o botão mandava o total inteiro como serviço
- **Teste:** `NfseSemAjudaTest` · `tests/js/nfse-so-o-servico.test.tsx`
- **Status:** 🧪 local, 2026-12-31

## UC-NFSEM-21 · Sem certificado, a NFS-e para no toque `must` `[fiscal]`

- **Dado** uma empresa sem certificado A1, ou com ele vencido
- **Quando** toco em "Emitir NFS-e" na ficha, mando em lote, mando o formulário ou troco a nota por outra
- **Então** nada vai para a fila, leio o motivo na hora e o botão "Enviar o certificado" abre a tela certa. O formulário volta com o que foi digitado
- **Por quê:** até 31/12/2026 a tela dizia "enviada", e a recusa só aparecia depois, no Fiscal
- **Teste:** `NfseSemAjudaTest`
- **Status:** 🧪 local, 2026-12-31

## UC-NFSEM-22 · No celular o formulário usa a largura toda `must`

- **Dado** o formulário aberto pela venda, num celular
- **Quando** a tela carrega
- **Então** o resumo da venda fica em cima e o formulário embaixo, os dois na largura toda, sem texto por cima de texto. No computador seguem lado a lado
- **Por quê:** o quadro da venda ocupava 288 px ao lado do formulário, que ficava com uma tira
- **Teste:** `tests/js/fiscal-nfse-recusada-em-aberto.test.tsx`
- **Status:** 🧪 local, 2027-01-01

## Fora do contrato por enquanto

- Moldura do Fiscal (2026-12-21): com o Fiscal liberado, esta tela entra no FxShell (abas do Fiscal, aba NFS-e
  ativa). O contrato e o teste estão no [Show.casos.md](Show.casos.md) — UC-NFSD-08 cobre as duas telas.

- `[BACKLOG]` o job assíncrono recebe `business_id` no payload (charter Automation hooks) — exige banco; a lane `nfse-pest` (MySQL) existe desde 2026-11-16 (#10964), falta o teste.
- `[BACKLOG]` alerta de módulo sem configuração / certificado inválido — comportamento de cliente. _2026-11-18: o aviso de certificado passou a olhar o certificado ativo da empresa (o mesmo da NF-e) e a mandar enviar o A1 em Fiscal › Configuração; nenhum UC acima muda (#11144)._

## UC-NFSEM-12 · INSS e imposto de renda retidos pela conta da lei must `[fiscal]`

**Dado** a função `nfse_inss_irrf` ligada e um cliente com CNPJ **Quando** marco a alíquota **Então** o INSS sai sobre o serviço menos o material, o imposto de renda sobre o valor cheio, e nenhum dos dois quando o valor cai na dispensa. No Simples o imposto de renda não é retido. Quem marca a alíquota é quem emite.

- **Contrato:** Lei 8.212/1991, art. 31 · IN RFB 2.110/2022, arts. 115 e 116 · RIR/2018, arts. 714 e 716 · Lei 9.430/1996, art. 67
- **Teste:** `NfseInssIrrfEObraTest` — `UC-NFSEM-12 · …`.
- **Status:** 🧪

## UC-NFSEM-13 · NFS-e de obra: o número ou o endereço dela, e o material fora da base do ISS must `[fiscal]`

**Dado** a função `nfse_obra` ligada **Quando** o serviço é de obra **Então** a tela pede o CNO ou o endereço completo; em 7.02 e 7.05 o material fornecido sai da base do ISS. Vale no leiaute 1.01 e no 1.02, conferidos no esquema oficial. Com a função desligada, a nota sai como antes.

- **Contrato:** LC 116/2003, art. 7º, § 2º, I · Sefin nacional, E0370 e E0372
- **Teste:** `NfseInssIrrfEObraTest` — `UC-NFSEM-13 · …`.
- **Status:** 🧪

## UC-NFSEM-14 · O que foi retido fica na nota e soma no que o cliente segurou must `[fiscal]`

**Dado** a nota autorizada **Então** o INSS e o imposto de renda ficam gravados e entram no total retido que o Financeiro lê; a tela mostra o líquido com a mesma conta. A nota que substitui esta sai com as mesmas marcações.

- **Contrato:** US-FIN-072
- **Teste:** `NfseInssIrrfEObraTest` — `UC-NFSEM-14 · …`.
- **Status:** 🧪

## UC-NFSEM-15 · Sem a alíquota do ISS, o sistema não presume 5% `must` `[V0]`

**Dado** uma empresa sem alíquota do ISS na configuração **Então** a emissão pela venda é recusada e diz o que falta, a tela Emitir abre com o campo vazio e o rascunho da venda recorrente nasce sem ISS. **Dado** 2% na configuração **Então** uma venda de 1.000,00 vai para a prefeitura com 2%, ISS de 20,00.

- **Contrato:** a nota que sai é a da configuração da empresa; imposto não se adivinha.
- **Teste:** `NfseSemAliquotaTest` — `UC-NFSEM-15 · …`.
- **Status:** 🧪
