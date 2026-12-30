---
id: requisitos-design-system-usabilidade-por-tarefa
slug: usabilidade-por-tarefa
title: "Usabilidade por tarefa real — 6 tarefas de cliente medidas no navegador"
type: relatorio
module: _DesignSystem
status: ativo
owner: wagner
last_reviewed: "2026-12-07"
---

# Usabilidade por tarefa real — tarefas de cliente medidas no navegador

> **O que é:** teste de usabilidade por **tarefa** (não por tela). Cada tarefa é feita no navegador
> como o usuário faria — clicando a partir da entrada do módulo — e o teste conta cliques, campos,
> telas, tempo e erros de console. Os números abaixo são do **CI** (lane `e2e-gate`), não estimados.
>
> **Dono das medições:** [`e2e/usabilidade-tarefas/tarefas.spec.ts`](../../../e2e/usabilidade-tarefas/tarefas.spec.ts)
> + [`medidor.ts`](../../../e2e/usabilidade-tarefas/medidor.ts). Dados: [`VisregUsabilidadeTarefasSeeder`](../../../database/seeders/VisregUsabilidadeTarefasSeeder.php).
> A cada run o JSON sai no artefato **`usabilidade-tarefas`** e no log (linha `USABILIDADE_TAREFA {…}`).
> Para re-medir, rode o workflow `e2e-gate.yml` — não edite os números à mão (eles apodrecem).
>
> **Medição automática (desde 2026-12-07):** o `e2e-gate` roda as 6 tarefas a cada push no `main` que
> mexe em app/E2E e no agendamento diário; o `usabilidade-historico-publish.yml` junta as execuções em
> [`governance/usabilidade-historico.json`](../../../governance/usabilidade-historico.json) e regera a
> seção **Série histórica** abaixo. Em PR, o job **`Usabilidade por tarefa · catraca (advisory)`** compara
> cada tarefa com o último valor da série e acusa queda acima de 0,25 dizendo qual tarefa e por quê. A
> régua da nota mora em [`scripts/governance/usabilidade-historico.mjs`](../../../scripts/governance/usabilidade-historico.mjs)
> (`calcularNota`), a mesma função que o medidor chama.

## 1. Método

| Item | Como |
|---|---|
| Onde roda | `e2e-gate.yml`: app Laravel real (`php artisan serve`) + MySQL 8 + build Inertia, Chromium headless |
| Tenant | **fictício 98** ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)) — nunca biz=4 |
| Tela | 1280×800 (monitor da Larissa, `memory/clientes/rota-livre/personas/larissa.yml`) |
| Entrada | login + a URL de entrada do módulo; daí em diante só clique e digitação. Navegação por URL sem caminho na tela vira **contorno** (conta 1 clique + penalidade) |
| Cliques | cada clique/seleção que o usuário faz (escolher num `<select>` = 2) |
| Campos | campos distintos digitados; caracteres contados à parte |
| Telas | mudanças de caminho da URL, incluindo visita Inertia (o 1º é a entrada) |
| Tempo de máquina | do 1º passo até a confirmação final, medido |
| Tempo humano (estimado) | KLM — Card, Moran & Newell (1980): clique = 1,2 s (P 1,1 + B 0,1); por campo M = 1,35 s; por caractere K = 0,28 s; por tela nova M = 1,35 s. **É estimativa, não medição** |
| Gate | métrica é relatório; o teste **só falha se a tarefa não conclui**, e o JSON diz em que passo travou e o que havia na tela. A queda de nota é acusada pela catraca **advisory** em PR (não bloqueia; promover é decisão [W]) |
| Achado × defeito | o medidor separa `achado()` (informação, não desconta) de `defeito()` (atrito descontado na nota). Os dois só com o que foi **lido da tela** naquela execução — nada de frase fixa no spec |
| Espera | decisão que depende de algo que carrega depois (lista por `fetch`, tela Inertia) espera de verdade (`expect(...).toBeVisible`, resposta da rede). `locator.isVisible({timeout})` não espera — o Playwright ignora o timeout |

O aviso de cookies do 1º acesso é fechado **antes** de contar (aparece uma vez por navegador).

## 2. As 6 tarefas (fonte de cada uma)

| # | Persona / cliente | Tarefa | Fonte |
|---|---|---|---|
| T1 | Larissa (ROTA LIVRE, vestuário) | venda de balcão com 3 itens, desconto de 10% no pedido, pagamento misto (dinheiro + cartão) | `larissa.yml` JTBD "registrar venda + pagamento em ≤5 cliques"; `Sells/Create.casos.md` |
| T2 | Larissa | achar quem está devendo e dar baixa num recebimento | `larissa.yml` frequência `financeiro/contas-receber`; `Financeiro/Unificado/Index.casos.md` UC-F02 |
| T3 | Oficina (Martinho) | abrir OS de caminhão (veículo novo), lançar 1 peça + 1 mão de obra, avançar etapa | `OficinaAuto/ServiceOrders/Board.casos.md` UC-11; personas `martinho-cacambas` |
| T4 | Gráfica (Extreme, comunicação visual) | orçamento de banner 3×1 m em lona com ilhós e link de aceite para o cliente | `ComunicacaoVisual/Index.casos.md` UC-CV-10/11 + US-COMVIS-023 |
| T5 | Balcão | cadastro de cliente novo com CPF e endereço pelo CEP | `Cliente/Index.charter.md` (drawer "Novo cliente") |
| T6 | Balcão | consultar uma venda e reimprimir o recibo | `Sells/Index.casos.md` |
| T7 | Gráfica (cliente final) | abrir o link de aceite da T4 sem login, aceitar o orçamento, e a OS aparecer para o vendedor | `ComunicacaoVisual/AceitePublico.casos.md` UC-CVACEP-03; prova a promessa "aprovado, vira OS sem redigitar" do `memory/requisitos/Cms/TEXTOS-DE-VENDA.md` (chega pelo #12284) (2026-12-11) |

## 3. Resultados medidos no CI

**Nota 0–10 (critério explícito, calculado do JSON):** começa em 10 e perde
- **0,25 por clique acima da meta** (máx. 3). Meta = menor caminho com fonte: T1 = 5 (JTBD da Larissa); nas demais, o mínimo lógico da tarefa, uma decisão indispensável = 1 clique (T2 = 2: Recebi + Confirmar; T3 = 16; T4 = 4; T5 = 3; T6 = 1: o ícone de imprimir da linha; T7 = 2: o cliente clica "Aceitar orçamento", escreve o nome e confirma, desde 2026-12-25, UC-CVACEP-12);
- **1,0 por contorno** (navegação que a tela não oferece);
- **0,5 por erro de console** (máx. 1,5);
- **0,5 por defeito de atrito** registrado no passo (campo que recusa entrada pt-BR, fluxo que perde contexto, botão sem ação…), quando não já contado em clique ou contorno;
- **tarefa não concluída: nota máxima 4,0**.
- A comparação com concorrente **não entra na nota**: nenhum concorrente tem número de cliques com fonte pública (seção 4). Entraria como teto ("melhor concorrente faz em N") se houvesse.

| # | Concluiu | Cliques | Campos | Telas | Tempo máquina | Tempo humano (KLM, estim.) | Erros console | Contornos | Defeitos | Descontos | Nota |
|---|---|---|---|---|---|---|---|---|---|---|---|
| T1 | sim | 7 (meta 5) | 3 | 2 | 5,3 s | 21,9 s | 0 | 0 | 0 | −0,5 −0 −0 −0 | **9,5** |
| T2 | sim | 3 (meta 2) | 1 | 2 | 2 s | 8,3 s | 0 | 1 | 0 | −0,25 −1 −0 −0 | **8,75** |
| T3 | sim | 22 (meta 16) | 11 | 7 | 12,6 s | 81,3 s | 0 | 1 | 3 | −1,5 −1 −0 −1,5 | **6,0** |
| T4 | sim | 6 (meta 4) | 5 | 1 | 1,5 s | 19 s | 0 | 0 | 1 | −0,5 −0 −0 −0,5 | **9,0** |
| T5 | sim | 6 (meta 3) | 6 | 1 | 4,6 s | 36,3 s | 0 | 0 | 2 | −0,75 −0 −0 −1 | **8,25** |
| T6 | sim | 6 (meta 1) | 0 | 1 | 4,3 s | 7,2 s | 2 | 0 | 2 | −1,25 −0 −1 −1 | **6,75** |

Tabela acima = **semente** da série (1ª execução, PR #12024; defeitos classificados à mão). Os números
seguintes saem da série histórica, calculados pela mesma régua.

Recibo: run [`47699864526`](https://github.com/wagnerra23/oimpresso.com/actions/runs/47699864526) do `e2e-gate` no PR #12024 (commit `f87cf0a9cb`). Os runs anteriores do mesmo PR serviram para ajustar o roteiro e estão no histórico do workflow.

### Série histórica (gerada)

<!-- usabilidade-historico:inicio (seção GERADA por scripts/governance/usabilidade-historico.mjs --write-doc; não edite à mão) -->

| Tarefa | Nota atual | Meta | Falta | Cliques (meta) | Tempo máquina | Tendência (últimas 5) |
|---|---|---|---|---|---|---|
| T1 | **9,5** | 9,75 | 0,25 | 7 (5) | 5,4 s | → 9,5 → 9,5 → 9,5 → 9,5 → 9,5 |
| T2 | **10** | 9,75 | ✓ | 2 (2) | 0,2 s | → 10 → 10 → 10 → 10 → 10 |
| T3 | **6,75** | 9,75 | 3 | 21 (16) | 13,4 s | → 6,75 → 6,75 → 6,75 → 6,75 → 6,75 |
| T4 | **9,75** | 9,75 | ✓ | 5 (4) | 1,9 s | → 9,75 → 9,75 → 9,75 → 9,75 → 9,75 |
| T5 | **9,75** | 9,75 | ✓ | 4 (3) | 3,6 s | → 9,75 → 9,75 → 9,75 → 9,75 → 9,75 |
| T6 | **10** | 9,75 | ✓ | 1 (1) | 0,9 s | → 10 → 10 → 10 → 10 → 10 |
| T7 | **9,75** | 9,75 | ✓ | 2 (1) | 2,3 s | → 9,75 → 9,75 → 9,75 → 9,75 → 9,75 |
| T8 | **9,75** | 9,75 | ✓ | 9 (8) | 2,5 s | → 9,75 → 9,75 → 9,75 → 9,75 → 9,75 |
| T9 | **10** | 9,75 | ✓ | 2 (2) | 1,5 s | → 10 → 10 → 10 → 10 → 10 |
| T10 | **10** | 9,75 | ✓ | 2 (2) | 1,4 s | → 10 → 10 → 10 → 10 → 10 |
| T11 | **10** | 9,75 | ✓ | 4 (4) | 3,1 s | → 10 → 10 → 10 → 10 → 10 |
| T12 | **10** | 9,75 | ✓ | 5 (5) | 3,8 s | → 10 → 10 → 10 → 10 → 10 |
| T13 | **10** | 9,75 | ✓ | 6 (8) | 4,6 s | → 10 → 10 → 10 → 10 → 10 |
| T14 | **10** | 9,75 | ✓ | 0 (1) | 0,1 s | → 10 → 10 → 10 → 10 → 10 |
| T15 | **10** | 9,75 | ✓ | 1 (1) | 0,2 s | → 10 → 10 → 10 → 10 → 10 |
| T16 | **10** | 9,75 | ✓ | 5 (5) | 4,8 s | → 10 → 10 → 10 → 10 → 10 |
| T17 | **9,5** | 9,75 | 0,25 | 4 (4) | 7,1 s | → 9,5 → 9,5 → 9 → 9,5 → 9,5 |
| T18 | **9,25** | 9,75 | 0,5 | 5 (4) | 13,9 s | → 9,25 → 9,25 → 9,25 → 9,25 → 9,25 |
| T19 | **9** | 9,75 | 0,75 | 17 (17) | 25,9 s | → 9 → 9 → 9 → 9 → 9 |
| T20 | **5,5** | 9,75 | 4,25 | 6 (7) | 27 s | → 5,5 → 5,5 → 5,5 → 5,5 → 5,5 |
| T21 | **10** | 9,75 | ✓ | 6 (6) | 7 s | → 10 → 10 → 10 → 10 → 10 |
| T22 | **10** | 9,75 | ✓ | 2 (2) | 1,7 s | → 10 → 10 → 10 → 10 → 10 |
| T23 | **10** | 9,75 | ✓ | 5 (5) | 6,4 s | → 10 → 10 → 10 → 10 → 10 |
| T24 | **10** | 9,75 | ✓ | 10 (10) | 9 s | → 10 → 10 → 10 → 10 → 10 |
| T25 | **10** | 9,75 | ✓ | 7 (7) | 5,6 s | → 10 → 10 → 10 → 10 → 10 |
| T26 | **10** | 9,75 | ✓ | 3 (3) | 3,6 s | → 10 → 10 → 10 → 10 → 10 |
| T27 | **9,75** | 9,75 | ✓ | 5 (4) | 8,5 s | → 9,75 → 9,75 → 9,75 → 9,75 → 9,75 |
| T28 | **10** | 9,75 | ✓ | 5 (5) | 5,8 s | → 10 → 10 → 10 → 10 → 10 |

Última execução registrada: 2026-12-29T18:00:52Z · `b68b34dc63` · run 52580879274 (push) · 400 execução(ões) na série. Distância somada até 9,75: 9.

Série completa: [`governance/usabilidade-historico.json`](../../../governance/usabilidade-historico.json). Atualizada todo dia pelo workflow `usabilidade-historico-publish.yml` com as execuções do `e2e-gate` no `main` (push e agendamento).

<!-- usabilidade-historico:fim -->

## 4. Comparação com outros sistemas

**Nenhum dos concorrentes tem número de cliques/passos publicado que o repositório já tenha citado,** e nesta sessão o acesso externo (ajuda.bling.com.br, buscadores) foi recusado pelo proxy — então não houve pesquisa nova. Onde não há fonte, está escrito "sem fonte". O que existe é descrição qualitativa, citada abaixo para não se perder:

| Tarefa | oimpresso (medido) | Concorrente | Nº de passos/cliques do concorrente | O que há de público |
|---|---|---|---|---|
| T1 venda balcão | 7 cliques · 3 campos · 2 telas · ~22 s (KLM) | Bling PDV · Tiny (Olist) PDV · Omie.PDV | sem fonte | Bling: "desconto+cupom+finalizar em poucos cliques", pagamento misto; Tiny: "poucos cliques ou atalhos de teclado" — [`sessions/2026-05-31-tela-venda-arte.md`](../../sessions/2026-05-31-tela-venda-arte.md) |
| T2 baixa de recebível | 3 cliques (1 contorno) · 1 campo · 2 telas · ~8 s | Bling · Tiny · Conta Azul | sem fonte | "têm baixa em lote" — [`Financeiro/SPEC.md`](../Financeiro/SPEC.md) (US de bulk) |
| T3 OS de caminhão | 22 cliques (1 contorno) · 11 campos · 7 telas · ~81 s | Auto Manager · Mecânico | sem fonte | — (a `OficinaAuto/CAPTERRA-FICHA.md` não mede passos) |
| T4 orçamento banner | 6 cliques · 5 campos · 1 tela · ~19 s | Mubisys · Calcgraf | sem fonte | Mubisys: o cliente aprova o layout "com apenas um clique" (é o lado do **cliente**, não o do vendedor) — [mubisys.com/comercial](https://www.mubisys.com/comercial), via [`research/…/cv_sign_papeis.md`](../../research/2026-10-prototipo-create-v3/notas/divisao-de-tarefas/cv_sign_papeis.md) |
| T5 cadastro cliente | 6 cliques · 6 campos · 1 tela · ~36 s | Bling · Tiny · Omie | sem fonte | — |
| T6 reimprimir venda | 6 cliques · 0 campos · 1 tela · ~7 s | Bling · Tiny · Omie | sem fonte | — |

Para fechar esta coluna com número, o caminho é cronometrar os concorrentes com o **mesmo roteiro** (conta de teste de cada um), não citar marketing.

## 5. Onde trava cada tarefa (passo exato)

| # | Passo onde trava / perde tempo | O que acontece (medido no run) | Tela · arquivo |
|---|---|---|---|
| T1 | — (conclui) | 3 buscas + 3 escolhas na lista + 2 cliques para o 2º pagamento (adicionar + método) = 7 cliques, 2 acima do JTBD da Larissa (≤5). O 2º pagamento já nasce com o saldo restante (bom). | `Sells/Create` · `resources/js/Pages/Sells/Create.tsx` |
| T2 | "procurar a ação de receber na linha" | Contas a Receber mostra o devedor mas **não tem ação de receber/baixar** (a linha só emite boleto) e **não tem link** para a Visão Unificada, onde mora o "✓ Recebi". O teste precisou ir por URL (contorno). Depois: Recebi → Confirmar, 2 cliques. | `Financeiro/ContasReceber` · `resources/js/Pages/Financeiro/ContasReceber/Index.tsx` |
| T3 | "cadastrar o caminhão" | A OS nova não cadastra veículo no lugar: "Cadastrar veículo" leva a outra tela e a OS começada se perde; voltar é pelo "Nova OS" da tela do veículo (2 telas a mais). Com 1+ veículo cadastrado o link **some** (sem atalho nenhum). | `OficinaAuto/ServiceOrders/Create.tsx` (bloco `vehicles.length === 0`) |
| T3 | "lançar peça" | Valor unitário é `<input type=number>` com dica "0,00": **"850,00" (vírgula pt-BR) é recusado** — o 1º run travou aqui; só "850" entra. | `OficinaAuto/ServiceOrders/_components/ServiceOrderItemFormSheet.tsx` (`#item-valor-unitario`) |
| T3 | "avançar etapa" | A tela da OS não tem ação de etapa nem "Voltar" visível a 1280 px; é preciso ir ao Quadro (contorno), buscar a placa, abrir o card e clicar **"Iniciar pipeline FSM"** antes de poder avançar. | `ServiceOrders/Show.tsx` · `ServiceOrders/Board.tsx` |
| T4 | "ilhós" e "conferir no servidor" | Ilhós não é item do catálogo: o vendedor calcula à parte e digita R$ em "Acabamento / instalação / entrega". "Salvar orçamento" só habilita depois de "Conferir no servidor" (1 clique obrigatório). Depois: Salvar → "Enviar no WhatsApp" → link pronto. | `resources/js/Pages/ComunicacaoVisual/Index.tsx` |
| T5 | "fechar e ver o cliente na lista" | O cadastro novo abre em **Pessoa jurídica** (cliente de balcão com CPF precisa trocar). Ao fechar, **o cliente criado não aparece na aba Clientes nem na busca dela** — só em "Todos". Causa no código: `POST /cliente/draft` cria o contato com `type=customer` mas sem `is_customer=1`, e a aba filtra pelo papel. | `Modules/Crm/Http/Controllers/ClienteAutosaveController.php::draft` · `app/Services/Pessoas/PessoaEscopo.php::papel` |
| T6 | "achar a venda" e "tentar o ícone de imprimir" | A lista abre em "Hoje" **sem a venda do dia** (a pílula "Todas" conta 1) — foi preciso trocar a visão para "Todas" (2 cliques). **Causa não investigada** (o filtro compara `transaction_date` com a data do navegador; hipótese de fuso, não medida). O ícone "Imprimir recibo (R)" da linha **não tem ação** (botão sem `onClick`): clique perdido. Reimpressão real: abrir a venda → Imprimir → "Recibo / fatura". 2 erros de console na tela: `DialogContent` sem `DialogTitle` (a11y) e um 404 de recurso não identificado. | `Sells/_components/SellsTabelaUnificada.tsx` (botão `vd-row-act` "Imprimir recibo (R)") · `Sells/Index.tsx` (visão `hoje`) |


## 6. Top 10 consertos por impacto

Impacto = frequência da persona (`larissa.yml`: venda 50×/dia, cliente 5×/dia, contas a receber 3×/dia) × gravidade (perde dado/achado > contorno > clique a mais).

| # | Conserto | Tarefa | Ganho medido | Tela · arquivo |
|---|---|---|---|---|
| 1 | Rascunho do "Novo cliente" nascer com o papel do tipo (`is_customer=1` quando `type=customer`) | T5 | cliente volta a aparecer em Clientes; −1 clique, −1 busca, fim do "sumiu o cadastro" | `Modules/Crm/Http/Controllers/ClienteAutosaveController.php::draft` |
| 2 | Ícone "Imprimir recibo (R)" da linha chamar `printSaleReceipt` (hoje é botão sem ação) | T6 | 6 → 1–2 cliques | `resources/js/Pages/Sells/_components/SellsTabelaUnificada.tsx` |
| 3 | Visão "Hoje" de Vendas mostrar a venda do dia (investigar o critério de data/fuso) | T6 | −2 cliques; tela inicial deixa de mentir "vazio" | `resources/js/Pages/Sells/Index.tsx` + `_components/visaoSalva.ts` |
| 4 | "✓ Recebi" na linha de Contas a Receber (mesma `FinBaixaSheet` da Unificada) ou link direto para ela | T2 | contorno some; 3 → 2 cliques | `resources/js/Pages/Financeiro/ContasReceber/Index.tsx` |
| 5 | Valor do item da OS aceitar vírgula pt-BR (`NumericInputPtBR`, como em Vendas) | T3 | o 1º run **travou** aqui; elimina erro de digitação | `OficinaAuto/ServiceOrders/_components/ServiceOrderItemFormSheet.tsx` ⚠️ valor → regra mestre (dupla prova) |
| 6 | Cadastro rápido de veículo dentro da OS (o `QuickAddVehicleSheet` de Vendas já existe) e atalho mesmo quando já há veículos | T3 | −2 telas, −1 contorno no caso com frota | `OficinaAuto/ServiceOrders/Create.tsx` |
| 7 | Ação de etapa na própria tela da OS (o mesmo painel do card do Quadro) e OS nova já entrar no fluxo de etapas | T3 | −3 cliques (Quadro + busca + card) e −"Iniciar pipeline FSM" | `OficinaAuto/ServiceOrders/Show.tsx` |
| 8 | Cadastro novo abrir em Pessoa física quando o documento digitado tem 11 dígitos (ou padrão PF no varejo) | T5 | −1 clique; menos erro PF/PJ | `resources/js/Pages/Cliente/_drawer/IdentificacaoTab.tsx` |
| 9 | Calculadora conferir no servidor sozinha (ao parar de digitar) e liberar "Salvar" | T4 | 6 → 5 cliques | `resources/js/Pages/ComunicacaoVisual/Index.tsx` |
| 10 | Ilhós/acabamentos como item do catálogo (quantidade × preço), não R$ digitado | T4 | sem conta de cabeça; total auditável | `ComunicacaoVisual` (catálogo de acabamentos — `memory/requisitos/_DesignSystem/CATALOGO_ACABAMENTOS.md`) |

Fora do top 10, mas medido: `DialogContent` sem `DialogTitle` no drawer da venda (a11y, console) e o 404 de recurso em `/sells`.


## 7. O que falta para cada tarefa chegar a 9,75

| # | Nota | O que falta para 9,75 (projeção pela régua da seção 3 — **não medida**; vale quando o teste re-rodar com o conserto) |
|---|---|---|
| T1 | 9,5 | 1 clique a menos (7→6 = 9,75): o 2º pagamento já nasce com o resto; falta o método escolhido de 1 toque (ex.: botões "Dinheiro / Cartão / PIX" em vez de select, 2→1 clique). A meta do JTBD (≤5) só cai com leitor de código de barras (busca sem clique na lista) — a medir. |
| T2 | 8,75 | Conserto 4 (Recebi na própria Contas a Receber): some o contorno (+1,0) e o clique a mais (+0,25) → 10. |
| T3 | 6,0 | Consertos 5, 6 e 7: −3 defeitos (+1,5), −contorno (+1,0), 22→16 cliques (+1,5) → 10. Precisa dos três. |
| T4 | 9,0 | Consertos 9 e 10: 6→5 cliques e ilhós como item (+0,25 +0,5) → 9,75. |
| T5 | 8,25 | Consertos 1 e 8: −2 defeitos (+1,0) e 6→4 cliques (+0,5) → 9,75. |
| T6 | 6,75 | Consertos 2 e 3 (6→1 clique, +1,25; −2 defeitos, +1,0) e os 2 erros de console (+1,0) → 10. Só 2+3 deixa 9,0. |

**Hoje nenhuma tarefa chega a 9,75.** A mais perto é T1 (9,5).


## 8. Limites deste teste (declarados)

- **Tempo humano é estimativa KLM.** O tempo de máquina é real, mas um robô não hesita; a única medida humana de verdade é sessão com a Larissa/Martinho com cronômetro.
- **T6 consulta a venda que a T1 acabou de gravar** (é a única da empresa 98) — "venda antiga" de outro dia não foi semeada; o caminho é o mesmo, mais a troca de visão/período.
- **T5:** a busca de CEP do servidor consulta serviço externo; o teste responde a `/cliente/lookup/cep/*` com um endereço fixo (mede a tela, não o ViaCEP).
- **T4:** o ilhós não tem item no catálogo; o teste digita um valor em reais no campo de acabamento, como o vendedor faria hoje.
- **Concorrentes:** nenhum número (seção 4).

## 9. Uso real em produção (medido no navegador do cliente)

> Seção criada em 2026-12-07. A seção gerada daqui tem marcadores próprios (`usabilidade-uso-real:inicio/fim`), distintos dos da série do CI em §3 (`usabilidade-historico:inicio/fim`): cada gerador só reescreve o trecho entre os seus.

As seções 1–8 medem um **robô** no CI. Esta mede **gente usando o sistema**, para as dimensões de uso real da nota de tela (`speed_to_task`, `error_recovery`… — hoje na lista `nao_avaliadas` dos scorecards por falta de medição).

| Item | Como |
|---|---|
| Tarefas | `venda_balcao` (Sells/Create, Sells/CreateV3) · `cliente_novo` (Cliente/Create) · `receber_titulo` (diálogo "Receber lançamento" da Visão Unificada) · `os_oficina` (OficinaAuto/ServiceOrders/Create). Lista em [`config/usabilidade.php`](../../../config/usabilidade.php); regras de início/fim em [`resources/js/Lib/usabilidade/tarefas.ts`](../../../resources/js/Lib/usabilidade/tarefas.ts) |
| Início | entrar na tela (ou, no receber título, o 1º toque dentro do diálogo de Receber) |
| Fim | `concluiu` = envio Inertia para a URL da tarefa respondido sem erro de validação · `abandonou` = sair da tela/fechar o diálogo/fechar a aba depois de ter interagido (entrar e sair sem tocar em nada não conta) |
| O que é gravado (por tentativa) | tarefa, tela, resultado, tempo (ms), cliques, campos distintos digitados, erros de validação mostrados (quantidade de chaves), erros de console (quantidade), versão do coletor — e, pelo **servidor**, empresa (da sessão), papel (nome do papel sem o sufixo da empresa) e um hash de sessão de 12 caracteres que troca todo dia |
| O que NUNCA é gravado | texto digitado, conteúdo de campo, nome, documento, valor em R$, mensagem de erro, user_id. O endpoint recusa o lote inteiro (422) se aparecer qualquer chave fora da lista ou tarefa/tela fora do config |
| Quem fica de fora | superadmin e `user_oimpresso` (mesma regra da ADR 0191 §5) |
| Envio | fila em memória → `navigator.sendBeacon` para `POST /usabilidade/eventos` (lote ≤50 eventos / 16 KB, `throttle:30,1`), ao concluir, ao trocar de página, ao sair da aba e a cada 30 s |
| Desligar | `USABILIDADE_TELEMETRIA_LIGADA=false` no `.env` + `php artisan config:cache`. Com a chave desligada o coletor nem é baixado e o endpoint descarta o que chegar |
| Retenção | sem expurgo automático (§5 2026-07-27). Prazo de retenção, se houver, é decisão [W] |
| Agregado | `php artisan usabilidade:relatorio <empresa> --dias=7` (mediana e p90 de tempo das concluídas, % de conclusão, cliques médios, erros por tentativa). Agendado todo dia 00:40 com `--todas --salvar` → `storage/app/usabilidade/<empresa>-<data>.json` (fora do git) |
| Limites | o clique que **abre** o diálogo de receber fica fora (a contagem começa dentro dele); Cliente/Create usado como "novo lead" conta como cliente novo abandonado; telas Blade não são medidas |

A tabela abaixo é **gerada** — não editar à mão. Para atualizar, rode `php artisan usabilidade:relatorio <empresa> --dias=7` em produção e grave a saída com `--write` numa cópia do repo (nunca no checkout do servidor).

<!-- usabilidade-uso-real:inicio -->
_Ainda sem medição: a coleta entra no ar com este PR._
<!-- usabilidade-uso-real:fim -->

## 10. Semana da gráfica (T8+) — uma semana de uma comunicação visual pequena

> Seção criada em 2026-12-14. Mesma máquina das T1–T7 (mesmo spec, mesmo `Medidor`, mesma régua em
> `calcularNota`, mesmo seeder). As T8+ entram na série histórica e na catraca como as outras; os
> números saem do CI — a coluna "Resultado" fica **medido no CI** até a 1ª execução no `main`
> aparecer na Série histórica da §3.

**Cenário.** Uma gráfica pequena de comunicação visual (tenant fictício 98) numa semana comum: o
vendedor orça e aprova, a produção manda a prova e imprime, o PCP leva a OS até a instalação e agenda
a equipe, alguém lança a compra de vinil que chegou, o financeiro prepara a nota do serviço e olha a
cobrança, e o **dono acompanha pelo celular** com o gerente (motor da Forja). Equipe a 1280×800; dono
a 390×844. Todas as personas entram com o user 98 (dono e admin): o teste mede a **tela**, não a
permissão de cada papel (limite declarado, como na §8).

**Encadeamento** (1 worker no CI, na ordem do arquivo): a T8 cria a OS que a T11 libera (registra a
aprovação da arte na ficha) e leva pelas etapas, e que a T12 agenda; a T9 aprova a arte que libera a Impressão da T10. Se uma tarefa da cadeia travar, a
seguinte usa um substituto quando existe (T11/T12 pegam a primeira OS que pode andar) e registra
achado; quando não existe (T10 sem a T9), ela trava e o JSON diz por quê.

**Travas de segurança.** Nota fiscal **só simulada**: a T14 preenche a NFS-e até a prévia de valores
e **nunca** clica em "Emitir NFSe" (no CI a empresa 98 não tem configuração nem certificado, então o
botão já vem desligado; se um dia vier ligado, o teste para e registra achado). Cobrança **sem
envio**: a T15 chega ao botão de boleto e não clica (iria ao banco). No gerente, o envio ao cliente
está **desligado** (padrão do motor): aprovar só prepara a mensagem. A arte vai ao cliente pelo link
que a tela mostra (o WhatsApp da prova, `PRODUCAO_ARTE_WHATSAPP`, é desligado por padrão).

| # | Persona | Tarefa | Meta (cliques) | Fonte da meta | Resultado |
|---|---|---|---|---|---|
| T8 | Vendedor (1280) | orçamento de adesivo de vitrine 2×1,5 m em vinil com laminação fosca do catálogo, conferir, salvar, aprovar e criar a OS | 9 — cliente 1 + material 2 + acabamento 2 + conferir 1 + salvar 1 + aprovar 1 + confirmar 1 | `ComunicacaoVisual/Index.casos.md` UC-CVACB-01 (acabamento do catálogo) + UC-FLX-01 (aprovar cria a OS, dois passos) | **10** · 8 cliques |
| T9 | Produção / PCP (1280) + cliente no celular | reenviar o link da prova pela fila do Painel e o cliente aprovar a arte sem login | 2 — reenviar 1 + aprovar 1 | `Producao/Painel/Index.casos.md` UC-PCART-07 + `Producao/Apontamento/Index.casos.md` UC-PCART-01 | **10** · 2 |
| T10 | Operador (1280) | iniciar e concluir a etapa de Impressão que a arte liberou | 2 — iniciar 1 + concluir 1 | `Producao/Apontamento/Index.casos.md` UC-PCV-19 + UC-PCV-21 | **10** · 2 |
| T11 | PCP (1280) | registrar quem do cliente aprovou a arte e levar a OS da arte até a instalação, uma etapa por vez | 5 — aprovação da arte 1 + uma etapa por clique: Produção → Acabamento → Pronta para entrega → Instalação | `ComunicacaoVisual/Ordem.casos.md` UC-CVLIB-01 (não produz sem arte) e UC-CVFIC-14 (a lista diz o motivo e leva à ficha; a ficha tem os botões de etapa) + `ComunicacaoVisual/Ordens.casos.md` UC-CVOSL-02 | a medir no CI · caminho de 6 cliques: "Resolver" abre a ficha (navegação, 1 acima da meta), a aprovação e as quatro etapas saem dali, sem voltar à lista (antes, sem a aprovação da arte: **10** · 4) |
| T12 | PCP (1280) | abrir a ficha da OS, ir à agenda por ela, marcar o instalador, agendar e abrir a instalação | 5 — ficha 1 + agendar pela ficha 1 + instalador 1 + agendar 1 + abrir 1 | `ComunicacaoVisual/Ordem.casos.md` UC-CVOSF-05 + `Agenda.casos.md` UC-CVAG-02/05 | **10** · 5 |
| T13 | Compras (1280) | lançar a compra de 5 rolos de vinil já recebida (filial, fornecedor, status, item, salvar) | 8 — nova 1 + filial 2 + fornecedor 1 + status 2 + produto 1 + salvar 1 | `Purchase/Create.casos.md` UC-PURCRE-01/05 (mínimo lógico do formulário) | **10** · 6 (antes: travou, nota 4) |
| T14 | Financeiro (1280) | preencher a NFS-e da instalação até a prévia, **sem transmitir** | 1 — abrir a emissão (o resto é digitação) | `Nfse/Emitir.casos.md` UC-NFSEM-01 (dados mínimos) | **10** · 1 |
| T15 | Financeiro (1280) | abrir o título vencido da padaria e chegar ao botão de cobrança, **sem enviar** | 1 — abrir o título | `Financeiro/Unificado/Index.casos.md` UC-FBT-17 (o rodapé mostra o boleto) | **10** · 1 |
| T16 | Dono no celular (390) | ler o resumo da manhã, aprovar um lembrete, desfazer na janela, aprovar outro, anotar na memória e perguntar ao gerente | 5 — aprovar 1 + desfazer 1 + aprovar 1 + anotar 1 + perguntar 1 | `Forja/Motor/Index.casos.md` UC-MOTOR-40, UC-MOTOR-50, UC-MOTOR-181, UC-MOTOR-236, UC-MOTOR-89 | **10** · 5 |
| T17 | Financeiro (1280, não é o dono) + dono no celular (390) | o financeiro muda o valor do título da padaria na Visão Unificada; o valor novo espera o dono, que confirma no gerente pelo celular | 4 — abrir o título 1 + editar 1 + salvar 1 + confirmar 1 | `Forja/Motor/Index.casos.md` UC-MOTOR-410 (decisão [W] 2026-12-14: valor mudado pelo financeiro espera o dono) | a medir |
| — | Isolamento (Tier 0) | o admin do tenant 99 abre Agenda, Motor e Financeiro e não vê nada "UX98" do tenant 98 (controle positivo: o 98 vê) | não é tarefa medida | [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) | **passou** |

**Dados da semana** (`VisregUsabilidadeTarefasSeeder`, bloco "semana da gráfica"; nomes fictícios com
o marcador `UX98`): acabamentos Ilhós e Laminação fosca; 1 OP do PCP com a prova já enviada (Arte →
Aprovação do cliente → Impressão, tudo do user 98); 1 instalador na equipe; fornecedor de vinil e o
vinil em rolo; o 2º título vencido (padaria); 2 orçamentos enviados e parados há 9 e 12 dias, os 2
cartões do gerente que lembram deles e o resumo da manhã montado pelo comando `forja:motor:resumo`; o
tenant 99 do `VisregTenantBLeakSeeder` para o isolamento. Cada bloco é independente: se um falhar o
seeder avisa e segue, e a tarefa que dependia dele trava dizendo o que faltou.

**Achados de leitura (antes da medição, a confirmar no CI):**
- **Aprovação de arte:** a 1ª prova só sai pela API — a ficha da OS diz "Esta OS ainda não mandou
  prova de arte ao cliente" e não tem botão. A T9 mede o reenvio pela fila, que tem botão.
- **Gerente no celular:** `/forja/motor/celular` só abre por link assinado do WhatsApp; no navegador do
  celular o dono usa a tela do computador. A T16 mede essa tela a 390 px e acusa rolagem lateral,
  resumo abaixo da dobra e falta da janela de desfazer, se houver.
- **NFS-e:** não existe "pré-visualizar" a nota; a prévia é a linha de valores (serviço, ISS, líquido).
- **Cobrança:** no título só há boleto; lembrete ao cliente sai do gerente, não do Financeiro.

### Nota por tela (como ler a semana por tela)

A nota é **por tarefa**; a tela herda as notas das tarefas que passam por ela. Leitura proposta: a nota
de uma tela é a **menor** nota entre as tarefas que a atravessam, e os defeitos do JSON de cada tarefa
dizem em qual tela o atrito aconteceu (o passo nomeia a tela). Mapa tarefa → telas atravessadas:

| Tela | Tarefas que passam por ela |
|---|---|
| `ComunicacaoVisual/Index` (orçamento por m²) | T4, T8 |
| `ComunicacaoVisual/AceitePublico` | T7 |
| `ComunicacaoVisual/Ordens` | T7 (conferência), T11, T12 |
| `ComunicacaoVisual/Ordem` (ficha da OS) | T11 (aprovação da arte e etapas, com a função ligada), T12 |
| `ComunicacaoVisual/Agenda` | T12, isolamento |
| `ComunicacaoVisual/Instalacao` | T12 (chegada) |
| `Producao/Painel` | T9 |
| página pública `/arte/{token}` | T9 (cliente) |
| `Producao/Apontamento` | T10 |
| `Compras/Index` → `Purchase/Create` → `Purchase/Index` | T13 |
| `Nfse/Index` → `Nfse/Emitir` | T14 |
| `Financeiro/Unificado` (lente A receber) | T2, T15, isolamento |
| `Forja/Motor/Index` (a 390 px) | T16, isolamento |

Este mapa é a leitura; ele não vira nota gerada até a série ter as T8+ medidas. Se a leitura servir,
o passo seguinte é o `--resumo` agrupar por tela com este mapa — decisão a tomar com os números na mão.

### Resultado medido (CI, 2026-12-14, PR #12354, head `f40bf948`)

Fonte: linhas `USABILIDADE_TAREFA` do job "E2E Playwright · UCs críticos" (id 151557775174), nota pelo
`calcularNota` (começa em 10; −0,25 por clique acima da meta, até −3; −1 por contorno; −0,5 por erro de
console, até −1,5; −0,5 por defeito; tarefa não concluída fica em 4). Zero erro de console nas 16.

| Recorte | Tarefas | Nota |
|---|---|---|
| **Semana da gráfica** | T4, T7–T16 (12) | **9,96** |
| Sistema inteiro | T1–T16 (16) | 9,61 — quem puxa para baixo é a T3 (oficina, fora da gráfica) |

A T13 passou de **4 → 10** neste PR: a compra não achava o vinil (produto sem controle de estoque some
da busca da compra) e a filial não vinha marcada numa empresa de filial única. Os dois foram
consertados (`filialInicial.ts`, UC-PURCRE-21) e o seeder passou a cadastrar o vinil com estoque.

**Nota por tela** (a menor nota entre as tarefas que a atravessam): 10 em `ComunicacaoVisual/Ordens`,
`Ordem`, `Agenda`, `Instalacao`, `AceitePublico`, `Producao/Painel`, `Producao/Apontamento`, `/arte/{token}`,
`Purchase/Create`, `Nfse/Emitir`, `Financeiro/Unificado`, `Forja/Motor/Index` (390 px) · 9,5 em
`ComunicacaoVisual/Index` (T4) e `Sells/Create` (T1) · 9 em `Cliente` (T5) e `Sells/Index` (T6) · 6,75
nas telas da Oficina (T3).

**Gerente (motor da Forja), por função:**

| Função | Como foi provado | Nota |
|---|---|---|
| Resumo da manhã no celular | T16 a 390 px: o resumo já cita os orçamentos parados | 10 |
| Aprovar / desfazer / memória / pergunta | T16, 5 cliques na meta, sem erro | 10 |
| **Onde você usa:** dono responde no WhatsApp com o código do cartão | Pest `MotorCodigoDoCartaoTest` UC-MOTOR-378..389 (provedor simulado): código de 4 caracteres, só do número do dono, uso único, 30 min, preso ao texto do cartão, trava após 5 erros; cobrança e pagamento seguem só pelo link assinado | antes: só pelo link (abrir, achar o cartão, aprovar). Depois: responder 4 caracteres, sem abrir nada. Contagem de passos; o WhatsApp não roda no navegador do teste |
| **Confere antes de cobrar:** financeiro corrige o título suspeito, o motor só cobra depois | Pest `ConferenciaFinanceiroSimulacaoTest` + `ConferenciaTest` + jsdom `forja-conferencia-celular` (6/6), UC-MOTOR-390..395 | antes: o financeiro não entrava na tela (só o dono). Depois: entra pelo menu "Conferir cobranças", corrige o celular ali e abre o título na lente A receber; "Está certo" segue só do dono |

**Isolamento:** o admin do tenant 99 abriu Agenda, Motor e Financeiro e não viu nada "UX98"; o 98 viu.

### 10 atritos que sobraram, por ganho de nota por hora

| # | Atrito (medido) | Tarefa · ganho | Esforço | Quem decide |
|---|---|---|---|---|
| 1 | Cadastro de cliente abre em Pessoa jurídica; o de balcão é CPF | T5 · +0,5 | 0,5 h | código |
| 2 | "Salvar orçamento" desligado até "Conferir no servidor" | T4 · +0,5 | 1 h | código (a conferência é regra de preço: manter o cálculo, só juntar os cliques) |
| 3 | Lista de vendas abre numa visão sem a venda; precisa trocar a pílula | T6 · +0,5 | 1 h | código |
| 4 | OS nova sem atalho para cadastrar veículo quando já existe outro | T3 · +1 | 1,5 h | código |
| 5 | "Voltar" da OS leva à lista, não ao Quadro onde se avança a etapa | T3 · +1 | 1 h | código |
| 6 | Venda de balcão: 7 cliques para meta 5 | T1 · +0,5 | 2 h | código |
| 7 | OS de caminhão: 21 cliques para meta 16 | T3 · +1,25 | 3 h | código |
| 8 | Cliente novo não aparece na lista até buscar | T5 · achado | 0,5 h | código |
| 9 | Conferência: o link para a Unificada não abre o título direto; quem só tem `contas_receber.view` não corrige; título sem cliente não tem conserto ali | Confere antes de cobrar | 2 h | código |
| 10 | Financeiro muda o valor na Unificada sem a dupla confirmação do dono | Confere antes de cobrar | — | **[W]** (regra de valor) |

A semana da gráfica já passou de 9,75. Os itens 1 a 8 levam o sistema inteiro de 9,61 para perto de 9,97.

## 11. Jornadas entre telas (T18+) — o trabalho que passa de um módulo para outro

> Seção criada em 2026-12-21. As T1–T17 medem uma tarefa dentro de uma tela ou de um módulo. Aqui o
> foco é a **passagem**: o que o usuário leva de uma tela para a próxima, e o que precisa digitar de
> novo, procurar de novo ou desfazer. Mesma máquina (spec, `Medidor`, `calcularNota`, seeder).

**O que o medidor passou a contar** (`medidor.ts`, sem mudar a régua das T1–T17):

- **redigitação** — `lembrar(chave, alvo)` lê da tela um dado que já existe (nome do cliente, valor). Se
  o teste precisar digitar esse mesmo dado numa tela seguinte, o medidor registra a redigitação como
  defeito (−0,5).
- **contexto perdido** — `conferirContexto(descrição, alvo)` exige que a tela seguinte já mostre o dado
  da anterior (a OS mostra o cliente; a lista de faturas já vem filtrada). Se não mostrar, é defeito.
- **volta** — toda navegação para uma tela já visitada na mesma tarefa fica listada em `voltas`. É só
  informativo: não tira nota, porque voltar ao quadro pode ser o caminho certo.

Os três saem no JSON de cada tarefa (`redigitacoes`, `contextos_perdidos`, `voltas`). Cada defeito nasce
de algo **lido na tela**, nunca de uma suposição.

### Mapa das jornadas

✅ = passagem coberta por uma T · ❌ = sem T (ninguém mede hoje).

| Persona | Jornada de ponta a ponta | Passagem | Coberta por |
|---|---|---|---|
| Balcão (Larissa, 1280) | cadastra o cliente → vende → consulta a venda e reimprime → recebe o fiado | cadastro do cliente | ✅ T5 |
| | | cliente recém-cadastrado → venda, sem redigitar | ✅ **T23** |
| | | venda com pagamento misto | ✅ T1 |
| | | venda → consulta e reimpressão | ✅ T6 |
| | | venda a prazo → título no Financeiro → baixa do **mesmo** título | ❌ (a T2 baixa um título do seeder, não o da T1) |
| | | troca ou devolução da venda | ✅ **T24** |
| Gráfica: vendedor | orçamento → aceite do cliente → OS | orçamento com catálogo | ✅ T4, T8 |
| | | aceite público → OS aparece para o vendedor | ✅ T7 |
| Gráfica: PCP e operador | arte → prova → impressão → etapas → instalação | prova da arte → libera a impressão | ✅ T9 → T10 |
| | | OS etapa por etapa | ✅ T11 |
| | | ficha da OS → agenda da instalação | ✅ T12 |
| | | compra de material → consumo na OS | ✅ **T25** |
| Gráfica: financeiro | OS entregue → NFS-e → cobrança | OS entregue → NFS-e da OS, sem redigitar | ✅ **T26** (até a prévia) |
| | | título vencido → botão de cobrança | ✅ T15 |
| Oficina (Martinho) | OS do caminhão → peças e mão de obra → etapa → faturar | abrir OS e avançar etapa | ✅ T3 |
| | | OS concluída → venda ou título | ✅ **T27** |
| Reparo (assistência técnica) | recebe o aparelho → abre a OS → registra a peça → muda de etapa → entrega | da recepção à entrega no quadro | ✅ **T19** |
| | | OS entregue → cobrança do serviço | ✅ **T28** |
| Dono decidindo o dia | abre o dia → vê o que espera por ele → decide → confere que saiu da fila | no celular, pelo gerente | ✅ T16 |
| | | no computador, pela Jana (tela única) | ✅ **T18** |
| | | valor mudado pelo financeiro espera o dono | ✅ T17 |
| | | decisão aprovada → efeito no módulo (mensagem ao cliente) | ❌ (o envio fica desligado de propósito) |
| Financeiro: mensalidade | assinatura → fatura → título → baixa → fatura paga → NFS-e da fatura | a jornada inteira, contando redigitação e contexto perdido | ✅ **T20** |
| | | boleto da fatura → enviado ao cliente | ❌ (nada é enviado em teste) |

**Passagens sem T (3, eram 9):** venda a prazo → baixa do próprio título · decisão aprovada → efeito ·
boleto → envio. As duas últimas dependem de envio real e ficam fora por segurança.

### As tarefas novas

| # | Persona | Tarefa | Meta (cliques) | Fonte da meta | Resultado |
|---|---|---|---|---|---|
| T18 | Dono (1280) | abrir o dia na Jana, aprovar uma decisão, recusar outra com o motivo, e conferir que as duas saíram da fila (no banco: `aprovada` e `recusada`) | 4 — aprovar 1 + Depois 1 + Não fazer 1 + motivo 1 | `Jana/TelaUnica.casos.md` UC-JUNICA-11 (decidir na conversa, uma por vez) | medido no CI |
| T19 | Recepção e técnico do reparo (1280) | abrir a OS do aparelho, registrar a peça, levar ao diagnóstico e a pronto no quadro, e conferir na folha que foi entregue | 17 — Nova OS 1 + cliente 1 + marca 2 + aparelho 2 + modelo 2 + salvar 1 + peça 3 + quadro 1 + arrastar ao diagnóstico 1 + arrastar a pronto 1 + abrir o card 1 + abrir a folha 1 | `Repair/JobSheet/Create.casos.md` UC-JSC-03 · `AddParts.casos.md` UC-JSP-01/06 · `ProducaoOficina/Index.casos.md` UC-RPOE-06/07 | medido no CI |
| T20 | Financeiro (1280) | da assinatura do mensalista à fatura, ao título, à baixa, à fatura paga e à NFS-e da fatura **só até a prévia** | 7 — assinatura 1 + faturas 1 + título 1 + Recebi 1 + Confirmar 1 + voltar à fatura 1 + NFS-e 1 | `RecurringBilling/Index.casos.md` UC-RBSUB-05 · `Faturas/Index.casos.md` UC-RBFAT-08 · US-RB-066 (fatura paga pelo título) | medido no CI |
| T21 | Vendedor de gráfica (1280) | na Venda V3, orçar lona por medida com ilhós, abrir o PDF, conferir o envio (sem clicar) e virar venda (no banco: total, área de 3 casas e situação) | 6 — produto 1 + ilhós 1 + adicionar 1 + salvar orçamento 1 + PDF 1 + transformar em venda 1 | `Sells/CreateV3.casos.md` UC-V443/V446/V448/V420 | medido no CI |
| T22 | Gerente de gráfica (1280) | montar o catálogo pronto trocando um preço (no banco: material, produto em m² ligado e o preço digitado) | 2 — abrir 1 + criar 1 | `ComunicacaoVisual/Materiais.casos.md` UC-CVCAT-04 | medido no CI |

**Travas de segurança.** A T18 aprova só o que **não** envia ("Sim, aprovar" ou "Sim, guardar o
rascunho"): se o botão disser "mandar", o teste para. A T20 nunca clica em "Emitir NFSe", e confere no
banco que nenhuma `nfse_emissoes` nasceu. A NFS-e automática da fatura paga
(`NFSE_FATURA_RECORRENTE_BIZ`) fica vazia no CI. Nenhum boleto é gerado. Os dados do reparo e da
mensalidade são do tenant fictício 98 (`VisregUsabilidadeTarefasSeeder`). As telas React do reparo
estão ligadas no CI **só para o 98**.

**QA de verdade.** Cada T nova confere o resultado no banco: o status das duas decisões, o estágio e as
peças da OS, a fatura `paid` e zero NFS-e. O teste de isolamento passou a abrir também a Jana, o quadro
do reparo e as faturas com o admin do 99, e confere no banco que o 99 não tem OS, fatura nem decisão
"UX98".

### Vendas, Produção e Serviços (T23–T28)

Specs em `e2e/usabilidade-tarefas/tarefas2-{vendas,producao,servicos}.spec.ts`; cada frente tem o seu seeder
(`VisregJornada{Vendas,Producao,Servicos}Seeder`). "Antes" é a 1ª medição, com a tela como estava no `main`.

| # | Persona | Tarefa | Meta (cliques) | Fonte da meta | Antes | Depois |
|---|---|---|---|---|---|---|
| T23 | Balcão (1280) | cadastrar a cliente dentro da venda e vender, sem redigitar o nome | 5 — cadastrar 1 + cadastrar e usar 1 + produto 1 + restante em dinheiro 1 + salvar 1 | `Sells/Create.casos.md` UC-S09 | 10 | 10 |
| T24 | Balcão (1280) | devolver 1 de 5 peças e levar outra com o vale | 10 — ações 1 + devolução 1 + resolução 2 + causa 2 + vale 1 + concluir 1 + produto 1 + salvar 1 | `SellReturn/Ocorrencias/Registrar.casos.md` UC-DVREG-10/12/13/19/23 · UC-SADI-02 | 4 (travou) | 10 |
| T25 | Compras e produção (1280) | da lona comprada até o consumo lançado na OS que esperava por ela | 7 — compra 1 + OS 1 + conferir material 1 + apontar 1 + etapa 1 + material 1 + baixar 1 | UC-PCAGM-02/04 · UC-FLX-18 | 4 (travou) | 10 |
| T26 | Financeiro da gráfica (1280) | da OS entregue à NFS-e **só até a prévia**, sem redigitar | 3 — entregues 1 + OS 1 + emitir NFS-e 1 | UC-CVOSL-01 · UC-CVOSF-01 · US-NFSE-009 | 7 | 10 |
| T27 | Oficina (1280) | concluir a OS do caminhão, gerar a venda e abrir o título | 4 — card 1 + concluir 1 + confirmar 1 + título 1 | `ServiceOrders/Show.casos.md` UC-OSH-09/26 | 7,5 | 10 |
| T28 | Reparo (1280) | da OS entregue à baixa do título | 5 — concluídas 1 + OS 1 + título 1 + Recebi 1 + confirmar 1 | `Repair/JobSheet/Show.casos.md` UC-JSS-09 | 4 (travou) | 10 |

Notas medidas em ambiente local (mesma máquina do CI: spec, `Medidor`, `calcularNota`); a do CI é a que vale.

**QA de cada uma:** erro, permissão e isolamento 98 × 99, sempre conferindo o banco. A T26 nunca clica em
"Emitir NFSe". Nada é enviado: sem boleto, PIX, mensagem ou nota.

### Proposta para [W] decidir (não aplicada)

**(a) Tela nova de tarefa nasce com a sua T.** Hoje uma tela de trabalho pode entrar no `main` sem
nenhuma T. Proposta: toda tela nova que conclui uma tarefa (salvar, aprovar, baixar, entregar) entra
com uma T no `tarefas.spec.ts` e com a meta registrada na tabela da seção dela. Telas só de leitura
ficam de fora. Quem confere é o revisor do PR. Um gate automático só viria depois de medir quantos PRs
de tela nova ele acusaria (§5 manda medir o falso-positivo antes).

**(b) Promover a catraca a required depois de N runs estáveis.** Medido no histórico
(`governance/usabilidade-historico.json`, 367 runs de 06/12 a 20/12, 4.624 comparações nota-a-nota
entre runs seguidos): **15 quedas acima de 0,25 (4,1% dos runs)**, todas da T6 e todas perto da
meia-noite UTC. É o defeito de fuso que o #12850 corrige (a visão "Hoje" procurava o dia seguinte).
Nenhuma outra tarefa teve queda falsa. Proposta: depois do #12850, contar **30 runs seguidos no `main`**
sem queda que volte sozinha no run seguinte. Aí promover o job "Usabilidade por tarefa · catraca" a
required, com a taxa de falso-vermelho medida de novo nessa janela. Se ela passar de 2%, o job segue
advisory. A promoção é flip [W] ([ADR 0336](../../decisions/0336-gates-design-promocao-por-mordida-provada-emenda-0314.md)).

---
Evolução: 2026-12-06 — criado (PR #12024), 6 tarefas, números do CI.
2026-12-07 — medição automática: nota calculada pelo script, série histórica no main (push + agendamento), catraca advisory em PR; T6 passou a esperar a lista carregar (a leitura anterior era antes do `fetch`).
2026-12-14 — §10 semana da gráfica: T8–T16 (vendedor, produção, PCP, compras, financeiro a 1280; dono no celular com o gerente a 390) + teste de isolamento do tenant 99; nota fiscal só até a prévia e cobrança sem envio; mapa tarefa → tela.
2026-12-14 — resultado medido da §10: semana da gráfica 9,96, sistema inteiro 9,61; T13 de 4 para 10; nota por tela e por função do gerente; 10 atritos por ganho/hora.

2026-12-14 — T17 (valor mudado pelo financeiro espera o dono confirmar no celular, decisão [W]): tarefa nova na semana da gráfica, meta 4 cliques; o financeiro entra com um usuário próprio que não é o dono (VisregUsabilidadeTarefasSeeder::USER_FINANCEIRO).

2026-12-21 — §11 jornadas entre telas: mapa das jornadas por persona (9 passagens sem T), T18 (decisões do dia na Jana), T19 (reparo da recepção à entrega), T20 (mensalidade até a NFS-e em prévia); medidor conta redigitação, contexto perdido e voltas; proposta (a) T obrigatória para tela nova e (b) catraca a required após 30 runs estáveis (falso-vermelho medido 4,1%, todo da T6/fuso).

2026-12-21 — T21 (orçamento por m² na Venda V3, da medida à venda), em arquivo próprio (`venda-m2-v3.spec.ts`); meta 6 cliques, porque o orçamento salvo fica aberto com PDF e envio. T22 (catálogo pronto da gráfica), meta 2 cliques, no mesmo arquivo. A flag `useV3SellsGravar` passa a ligada na lane, como em produção.

2026-12-30 — T11 com a aprovação da arte: as funções da gráfica que agem sozinhas passaram a nascer ligadas (US-COMVIS-088, decisão [W]), então a OS nova espera alguém registrar quem do cliente aprovou a arte. A T11 abre a ficha pelo "Resolver" da lista, registra e segue pelas quatro etapas na própria ficha, que tem os mesmos botões; meta de 4 para 5 cliques (a decisão nova), caminho de 6 (quem volta à lista faz 7). A T8 passou a ler o número da OS como o aviso o escreve ("OS-2026-00002 criada"); antes ficava sem o número e a T11 pegava a primeira OS da lista. A T4 travou com as regras de preço ligadas e mostrou um defeito da calculadora: o "Salvar orçamento" clicado logo depois de mudar um campo não gravava (`Index.casos.md` UC-CVREG-23, consertado no mesmo PR).
