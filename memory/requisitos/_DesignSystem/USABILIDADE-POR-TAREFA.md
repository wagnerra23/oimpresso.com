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
- **0,25 por clique acima da meta** (máx. 3). Meta = menor caminho com fonte: T1 = 5 (JTBD da Larissa); nas demais, o mínimo lógico da tarefa, uma decisão indispensável = 1 clique (T2 = 2: Recebi + Confirmar; T3 = 16; T4 = 4; T5 = 3; T6 = 1: o ícone de imprimir da linha; T7 = 1: o cliente clica "Aceitar orçamento");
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
| T1 | **9,5** | 9,75 | 0,25 | 7 (5) | 5,6 s | → 9,5 → 9,5 → 9,5 → 9,5 → 9,5 |
| T2 | **10** | 9,75 | ✓ | 2 (2) | 0,2 s | → 10 → 10 → 10 → 10 → 10 |
| T3 | **6,75** | 9,75 | 3 | 21 (16) | 17,5 s | → 6,75 → 6,75 → 6,75 → 6,75 → 6,75 |
| T4 | **9,5** | 9,75 | 0,25 | 6 (4) | 2,2 s | → 9,5 → 9,5 → 9,5 → 9,5 → 9,5 |
| T5 | **9** | 9,75 | 0,75 | 5 (3) | 9,4 s | → 9 → 9 → 9 → 9 → 9 |
| T6 | **9** | 9,75 | 0,75 | 3 (1) | 10,5 s | → 10 → 9 → 9 → 9 → 9 |
| T7 | **10** | 9,75 | ✓ | 1 (1) | 2,5 s | → 10 → 10 → 10 → 10 → 10 |

Última execução registrada: 2026-12-13T00:32:16Z · `6f39e0b3e3` · run 49046182880 (schedule) · 134 execução(ões) na série. Distância somada até 9,75: 5.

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

---
Evolução: 2026-12-06 — criado (PR #12024), 6 tarefas, números do CI.
2026-12-07 — medição automática: nota calculada pelo script, série histórica no main (push + agendamento), catraca advisory em PR; T6 passou a esperar a lista carregar (a leitura anterior era antes do `fetch`).
