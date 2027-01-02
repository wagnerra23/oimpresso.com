---
id: resources-js-pages-sells-show-casos
casos: Detalhe da venda · /sells/{id}
irmaos: Show.charter.md (lei) · tests/Feature/Sells/SellsShowContratoTest.php (defesa)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2027-01-01"
---

<!-- REVALIDAÇÃO 2027-01-01 (G-6), segunda: o item com desconto fecha até o centavo também na janela antiga (UC-VSHOW-54, novo), a devolução abatida não vira dinheiro (UC-VSHOW-55, novo) e as parcelas abertas aparecem (UC-VSHOW-56, novo). Os testes de tela da venda foram
     reexecutados e passam. Nenhum UC anterior muda de texto. -->
<!-- REVALIDAÇÃO 2027-01-01 (G-6): no celular o item da venda ocupa a linha inteira (UC-VSHOW-52, novo), o item com desconto mostra o que foi pago por ele (UC-VSHOW-53, novo) e a coluna da direita não abre vão antes das transições. Os testes de tela da venda foram
     reexecutados e passam. No computador os itens ficam iguais; nenhum UC anterior muda de texto. -->
<!-- REVALIDAÇÃO 2026-12-31 (G-6): bonificação e devolução na página e nos papéis (UC-VSHOW-49, novo) e a medida do item (UC-VSHOW-50, novo). Os testes de tela da venda e dos papéis
     foram reexecutados e passam. Venda comum, sem bonificação, devolução nem medida, fica igual; nenhum UC anterior muda de texto. -->
<!-- REVALIDAÇÃO 2026-12-29 (G-6), por leitura do diff do .tsx: a tela deixou de mandar código de serviço e ISS fixos para a janela da NFS-e, que é o UC-VSHOW-44. Os outros UCs não mudam de texto nem foram reexecutados. -->
<!-- REVALIDAÇÃO 2026-12-28 (G-6): o tempo relativo do histórico conta pela hora da empresa (UC-VSHOW-38, novo). Os outros UCs não mudam de texto. -->
<!-- REVALIDAÇÃO 2026-12-28 (G-6), 2ª: a aba Fiscal da gaveta segue a mesma regra da página na venda só de serviço (UC-VSHOW-35, texto ampliado); a contagem de Pagamentos soma o que entrou
     pelo Financeiro e venda paga não oferece cobrança nova (UC-VSHOW-34, texto ampliado); a hora do histórico é a da empresa (UC-VSHOW-37, novo). Os outros UCs não mudam de texto. -->
<!-- REVALIDAÇÃO 2026-12-28 (G-6): a página lista o que entrou pelo Financeiro (UC-VSHOW-34), não oferece NF-e em venda só de serviço (UC-VSHOW-35) e junta registros repetidos do histórico (UC-VSHOW-36).
     Nenhum UC anterior muda de texto. -->
<!-- REVALIDAÇÃO 2026-12-28 (G-6): os papéis da venda saíam em branco e com dados de exemplo (UC-VSHOW-42 e 43, novos). Os outros UCs não mudam de texto. -->
<!-- REVALIDAÇÃO 2026-12-25 (G-6): a venda recebida pelo Financeiro mostra o valor pago e, sem pagamento lançado, diz "Recebida pelo Financeiro" e quanto falta (UC-SH-21, em `Index.casos.md`).
     UC-VSHOW-31 reexecutado e passa. Nenhum UC desta tela muda de texto. -->
<!-- REVALIDAÇÃO 2026-12-25 (G-6): a tela passou a listar os valores à parte da venda (UC-VSHOW-32). Os outros UCs não mudam de texto. -->

<!-- REVALIDAÇÃO 2026-12-25 (G-6): a tela juntou o crediário da loja com o prazo de cancelar da SEFAZ. Os cinco testes de contrato da tela
     (SellsShow*ContratoTest, UC-VSHOW-01 a 08, 17, 22 a 26 e 28) foram reexecutados e passam. Nenhum UC muda de texto. -->

<!-- REVALIDAÇÃO 2026-12-24 (G-6): crediário. A venda em parcelas mostra as parcelas, quem retirou e imprime carnê e promissória
     (UC-VLOJ-133 e 137). Venda sem parcelas fica igual. Casos em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`; nenhum UC desta tela muda de texto nem foi reexecutado. -->

<!-- REVALIDAÇÃO 2026-12-24 (G-6): esta tela, com a chave `cupom_de_presente` ligada, o menu Imprimir ganha "Cupom de presente" (UC-TROCP-03, em `SellReturn/Presente.casos.md`).
     Desligada, o menu é o de antes. Nenhum UC muda de texto ou de status. -->

<!-- REVALIDAÇÃO 2026-12-24 (G-6), por leitura do diff do .tsx: desde 11/12 a tela ganhou só as linhas de item sem cadastro da venda importada (UC-VSHOW-28); os totais e os pagamentos seguem iguais. Nenhum UC desta tela muda
de texto ou de status. Os casos novos do QA são do servidor e nascem com teste próprio. -->

# Casos de Uso & Aceite — Detalhe da venda

> Tela **Tier-0 topo do débito** (`node scripts/qa/exposicao-tier0.mjs` em 2026-07-27:
> `exposure_score 11`, categorias `dinheiro,estoque,fiscal` — 1ª de 89 telas quentes sem teste de
> comportamento). Os 3 arquivos que pareciam cobri-la (`Wave1ShowBaselineTest`,
> `Wave1ShowInertiaTest`, `SellsShowCoworkTest`) são **estruturais**: leem o `.tsx`/Controller com
> `file_get_contents` e casam string. Provam que o código está ESCRITO — nenhum prova que a
> resposta faz o que o charter promete.
>
> **Status:** ✅ passa (com prova no manifesto G-7) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.
>
> **De onde os casos saem (ordem de fonte, `memory/how-trabalhar.md`):** `Show.charter.md`
> §Goals/§Non-Goals · `memory/requisitos/Sells/RUNBOOK-show.md` §2/§9/§10 ·
> `memory/requisitos/Sells/CASOS-USO-PIPELINE-VENDAS.md` §CU-07 · ADR 0093 · ADR 0143 · ADR 0101.
> O `SellController@show` foi lido só pra **confirmar** — nenhum caso deriva dele (teste derivado
> do código é tautológico, `memory/proibicoes.md` §5 2026-06-05).

---

## UC-VSHOW-01 · Abrir uma venda que não é da minha empresa não mostra nada
- **Persona:** qualquer operador — o isolamento entre empresas não pode depender de ninguém "não digitar o id errado".
- **Aceite:** Dado uma venda que pertence a OUTRO business · Quando abro `/sells/{id}` · Então recebo 404 e nenhum dado da venda alheia viaja no payload.
- **Âncora:** `Show.charter.md` §Goals ("Multi-tenant Tier 0: scope `business_id` no controller") + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) (Tier 0 IRREVOGÁVEL) + `RUNBOOK-show.md` §10 ("NÃO usar `withoutGlobalScopes`").
- **Teste:** `tests/Feature/Sells/SellsShowContratoTest.php` — lane `sells-pest.yml` (MySQL real, biz=1 vs biz=2).
- **Status: 🧪** — **recibo:** `vendor/bin/pest tests/Feature/Sells/SellsShowContratoTest.php` com `DB_CONNECTION=mysql` na lane `sells-pest.yml`, [run 30292772351](https://github.com/wagnerra23/oimpresso.com/actions/runs/30292772351) (2026-07-27): **7 passed, 37 assertions**, zero skip. Continua 🧪 (não ✅) porque o `casos-results-publish` colhe JUnit só do último run VERDE de **main** — sobe a ✅ quando o manifesto G-7 regravar pós-merge. Sem fingir prova.

---

## UC-VSHOW-02 · Quem não tem direito de ver venda não abre a venda
- **Persona:** Larissa configurando perfis — um usuário de estoque/produção não deve enxergar o financeiro da venda.
- **Aceite:** Dado um usuário do MESMO business sem `sell.view`, sem `direct_sell.access` e sem `view_own_sell_only` · Quando abro `/sells/{id}` · Então a venda **não** é entregue (403 do gate, ou 302/401 da camada de auth) — nunca 200.
- **Âncora:** `Show.charter.md` §Goals ("Permission gate: `sell.view` OR `direct_sell.access` OR `view_own_sell_only`") + `RUNBOOK-show.md` §2 pré-condições / §9 DoD.
- **Teste:** `tests/Feature/Sells/SellsShowContratoTest.php` — cria user próprio, sem a role `Admin#{biz}` (senão o `Gate::before` do `AuthServiceProvider:41` liberaria tudo e o caso mediria o cenário errado).
- **Status: 🧪** — mesma condição do UC-VSHOW-01.

---

## UC-VSHOW-03 · Vendedor com acesso restrito só abre as próprias vendas
- **Persona:** vendedor com comissão — vê o que vendeu, não a carteira dos colegas.
- **Aceite:** Dado um usuário que tem **apenas** `view_own_sell_only` · Quando abro uma venda criada por OUTRO usuário do mesmo business · Então recebo 404 (a venda não é resolvida pra mim). Ter também `direct_sell.access` (adicionar venda) não muda isso: vale a regra da lista (UC-SIDX-13 de `Index.casos.md`).
- **Âncora:** `Show.charter.md` §Goals (mesma linha do gate) + `RUNBOOK-show.md` §2 (a restrição `created_by` faz parte da policy legacy preservada na migração).
- **Teste:** `tests/Feature/Sells/SellsShowContratoTest.php` — pré-condições provam que o user tem SÓ a permissão restrita e que a venda é mesmo de outro criador.
- **Status: 🧪** — mesma condição do UC-VSHOW-01.

---

## UC-VSHOW-04 · Os números de dinheiro da venda são os do banco
- **Persona:** Larissa / Kamila — "quanto essa venda ainda deve?" respondido pela tela, sem conferir no relatório.
- **Aceite:** Dado uma venda de R$ 100,00 com dois pagamentos registrados (R$ 30,00 + R$ 25,00) e `payment_status = partial` · Quando abro `/sells/{id}` · Então o cabeçalho traz **Total** = 100,00, **Pago** = 55,00 (a soma real dos pagamentos), **Status** = parcial, e **Falta** fecha em 45,00.
- **Âncora:** `Show.charter.md` §Goals ("4 KPIs grandes (canon V2): Total / Pago / Falta / Status pgto") + REGRA MESTRE valor/estoque de [`memory/proibicoes.md`](../../../../memory/proibicoes.md). "Falta" é derivada no front (`Show.tsx:303 (verificado@d4afe95)`), então o contrato do backend é Total + Pago + Status coerentes.
- **Regressão que defende:** um KPI "Pago" que não some os pagamentos faz a tela **mentir sobre a dívida do cliente** — a mesma família do incidente `num_uf` (R$ 204,99 gravado como R$ 20.499.605, 16 vendas infladas ×100k antes de alguém ver).
- **Teste:** `tests/Feature/Sells/SellsShowContratoTest.php` — estado semeado por INSERT direto (não pelo fluxo sob teste), tolerância de centavo pelo `decimal(22,4)`.
- **Status: 🧪** — mesma condição do UC-VSHOW-01.

---

## UC-VSHOW-05 · A venda abre rápido: o detalhe pesado vem depois
- **Persona:** Larissa no monitor de 1280px — clica na venda e o cabeçalho aparece na hora; linhas/pagamentos/histórico chegam em seguida.
- **Aceite:** Dado a venda carregando · Quando o primeiro response chega · Então ele traz `headline` e `permissions` mas **não** traz `detail`; e quando o front pede `detail` (o `<Deferred data="detail">`), ele chega com as linhas da venda.
- **Âncora:** `Show.charter.md` §Goals ("Detail prop deferred via `Inertia::defer()`") + §UX Targets (p95 first-paint < 800ms) + `RUNBOOK-show.md` §10 ("NÃO eager-load 8 `with()` na resposta inicial") + [RUNBOOK-inertia-defer-pattern](../../../../memory/requisitos/_DesignSystem/RUNBOOK-inertia-defer-pattern.md).
- **Por que as DUAS metades:** só asserir "`detail` ausente" passaria se alguém simplesmente **deletasse** a prop. A segunda metade prova que o dado existe e chega quando pedido.
- **Teste:** `tests/Feature/Sells/SellsShowContratoTest.php`.
- **Status: 🧪** — mesma condição do UC-VSHOW-01.

---

## UC-VSHOW-06 · Abrir a venda não muda a venda
- **Persona:** Wagner auditando — consultar um documento nunca altera o documento nem faz o pipeline andar sozinho.
- **Aceite:** Dado uma venda em qualquer estágio · Quando abro `/sells/{id}` e a tela renderiza · Então `updated_at`, `final_total`, `payment_status` e `current_stage_id` continuam idênticos.
- **Âncora:** `Show.charter.md` §Non-Goals ("❌ Edição inline" · "❌ Mudança de stage FSM direto — `current_stage_id` é trait-protected") + [ADR 0143](../../../../memory/decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md) (só `ExecuteStageActionService` transiciona).
- **Teste:** `tests/Feature/Sells/SellsShowContratoTest.php` — pré-condição anti-vácuo confirma que a request percorreu o caminho inteiro (200 + `component` + `headline`) antes de afirmar "nada mudou".
- **Status: 🧪** — mesma condição do UC-VSHOW-01.

---

## UC-VSHOW-07 · O histórico da venda chega a quem abre a venda
- **Persona:** Wagner — *"sem ninguém ter autorizado"*: dá pra ver **quem** fez **o quê** e **quando**, sem abrir o banco.
- **Aceite:** Dado uma venda com trilha registrada · Quando abro `/sells/{id}` e o detalhe carrega · Então a trilha chega em `detail.activities` com a descrição do que aconteceu e a data.
- **Âncora:** [`CASOS-USO-PIPELINE-VENDAS.md`](../../../../memory/requisitos/Sells/CASOS-USO-PIPELINE-VENDAS.md) §CU-07 ("Timeline auditável visível ao operador" — §Estado atual: *"registra tudo, mas não tem UI que exiba"*) + `Show.charter.md` §Mission ("atividades").
- **Escopo honesto:** este caso cobre a trilha do `activity_log` que o `show()` já entrega. A timeline de **transições FSM** (`sale_stage_history` com from/to stage, role e side-effects) que o CU-07 descreve por inteiro ainda **não** é coberta aqui — está no backlog abaixo.
- **Teste:** `tests/Feature/Sells/SellsShowContratoTest.php` — fato semeado por INSERT antes da leitura (independente do fluxo sob teste).
- **Status: 🧪** — mesma condição do UC-VSHOW-01.

## Volumes no protocolo de entrega (US-SELL-073 · UC-FLX-23)

> **Âncora:** aceite da **US-SELL-073** (`memory/requisitos/Sells/SPEC.md`) e o **UC-FLX-23** do catálogo de
> fluxos (*"gera o protocolo com itens, volumes e quem recebeu"*). O protocolo `ENT-NNNN` da venda é
> gravado pela entrega do app (`POST /api/app/pedidos/{id}/entrega`, contrato
> [`tela-22-entrega.md`](../../../../memory/requisitos/AppMobile/api/tela-22-entrega.md)), que já guardava
> itens conferidos e quem recebeu. Esta entrega acrescenta o **total de volumes**, opcional para não
> quebrar o app que já está nos celulares. A venda é a mesma deste detalhe; desde 2026-10-21 o detalhe mostra o
> protocolo na seção Entrega (UC-VSHOW-22/23). Prova: `tests/Feature/Sells/AppPedidoEntregaContratoTest.php`.

## UC-ENTR-01 · O protocolo grava os volumes junto com os itens e quem recebeu · `must`
- **Aceite:** Dado uma venda na etapa de Entrega com as 2 linhas conferidas · Quando o app registra a entrega com `volumes: 3` · Então a resposta 201 traz `volumes: 3` e `recebido_por`, a linha de `app_entregas` tem `volumes = 3` e os ids das 2 linhas em `itens`, e a venda vai para `delivered`. Repetir a mesma `Idempotency-Key` com `volumes: 3` devolve o mesmo protocolo; com `volumes: 5` → `422 idempotencia_conflito`.
- **Teste:** `tests/Feature/Sells/AppPedidoEntregaContratoTest.php` — `UC-ENTR-01`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-ENTR-02 · Volumes inválido é recusado e nada é gravado · `must`
- **Aceite:** Dado a mesma venda · Quando o app manda `volumes` 0, -1, 2.5, `"tres"` ou 10000 · Então cada um volta `422 validacao` com `campos.volumes`, nenhuma linha em `app_entregas` nem reserva de chave, e a venda segue em `paid`.
- **Teste:** `tests/Feature/Sells/AppPedidoEntregaContratoTest.php` — `UC-ENTR-02`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-ENTR-03 · Sem o campo volumes a entrega funciona como antes · `must`
- **Aceite:** Dado o corpo do app antigo, sem `volumes` · Quando registra a entrega · Então 201 com `ENT-NNNN`, `volumes: null` na resposta e na linha, venda em `delivered`; a repetição da mesma chave com o mesmo corpo devolve o mesmo protocolo (o campo novo não mudou o hash do corpo antigo).
- **Teste:** `tests/Feature/Sells/AppPedidoEntregaContratoTest.php` — `UC-ENTR-03`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-ENTR-04 · Volumes no pedido de outra empresa não grava nada · `[T0]` `must`
- **Aceite:** Dado uma venda de outro business na etapa de Entrega · Quando o usuário registra a entrega dela com `volumes: 4` · Então `404 nao_encontrado`, nenhuma linha em `app_entregas` e a venda alheia segue em `paid`. Controle positivo: o mesmo corpo na venda da própria empresa grava `volumes = 4` com o `business_id` do usuário.
- **Teste:** `tests/Feature/Sells/AppPedidoEntregaContratoTest.php` — `UC-ENTR-04`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-22 · A entrega registrada pelo app aparece no detalhe da venda · `must`
- **Persona:** quem atende o cliente que liga perguntando se a mercadoria chegou: abre a venda e vê quando foi entregue, quem recebeu, quantos volumes e os itens, sem pedir ao entregador.
- **Aceite:** Dado uma venda sem protocolo · Quando abro `/sells/{id}` · Então `detail.entrega` é nulo e a seção Entrega não aparece. Dado o protocolo `ENT-NNNN` gravado pelo app com quem recebeu, 3 volumes, a linha da venda conferida e o motivo de não ter assinatura · Então `detail.entrega` traz protocolo, data, quem recebeu, `volumes: 3`, o item com nome do produto e quantidade, e o motivo; com assinatura, uma URL assinada de 10 min. Volumes não informados chegam nulos e a tela escreve "Não informado".
- **Âncora:** aceite aberto da US-SELL-073 (`memory/requisitos/Sells/SPEC.md`) + UC-FLX-23 do catálogo de fluxos.
- **Teste:** `tests/Feature/Sells/SellsShowEntregaContratoTest.php` — `UC-VSHOW-22`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-23 · A entrega de outra empresa não aparece na venda · `[T0]` `must`
- **Aceite:** Dado uma linha de `app_entregas` de outro business apontando para o mesmo `transaction_id` · Quando abro a venda · Então `detail.entrega` é nulo e o nome de quem recebeu não está no JSON. Controle positivo: gravado o protocolo da própria empresa, ele aparece e o alheio continua fora.
- **Teste:** `tests/Feature/Sells/SellsShowEntregaContratoTest.php` — `UC-VSHOW-23`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-28 · O item da venda importada cujo produto não existe mais aparece como texto · `[T0]` `must`
- **Persona:** quem abre uma venda antiga trazida do Delphi e precisa ver tudo o que foi vendido, inclusive o item cujo produto já foi apagado.
- **Aceite:** Dado uma venda sem item em texto · Quando abro `/sells/{id}` · Então `detail.itens_texto` é uma lista vazia. Dado o item "PS2 · Placa PS 2mm · 3 UN" gravado pelo importador em `itens_historico_texto` · Então ele vem em `detail.itens_texto` com código, descrição, quantidade, unidade e valor unitário, não vira linha de venda, e a tela o mostra na tabela de itens com "produto não cadastrado", sem link. Um item em texto de outra empresa apontando para a mesma venda não aparece nem está no JSON.
- **Âncora:** decisão [W] 2026-12-15, "2A" (`memory/decisions/proposals/2026-12-14-mesmo-produto-repetido-na-venda-decisao-w.md`).
- **Teste:** `tests/Feature/Sells/SellsShowItensTextoContratoTest.php` — `UC-VSHOW-28`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-41 · Antes de emitir a NF-e, a prévia é o XML de verdade e avisa o que conferir · `must`

Status: 🧪 (nasce sem run). Até 2026-12-24 o segundo passo da janela mostrava um XML inventado na tela.
**Dado** uma venda fechada, **quando** avanço para a prévia, **então** o XML vem do mesmo código da emissão, sem gastar número
nem enviar, e a janela avisa nota do mesmo cliente e valor nos últimos 7 dias, nota já autorizada e preço 5 vezes acima ou abaixo do cadastro.
- **Teste:** `Modules/NfeBrasil/Tests/Feature/ConferenciaDasNotasTest.php` — `UC-VSHOW-41`.

## UC-VSHOW-42 · O resumo, o recibo de 80mm e o orçamento A4 saem no papel, e só eles · `must`

Status: 🧪 (nasce sem run). Até 2026-12-28 os três saíam em branco: a regra que esconde o sistema na impressão escondia também o pai da folha.
**Dado** uma venda aberta, **quando** abro "Recibo térmico (80mm)" ou "Orçamento A4" no menu Imprimir, ou "Resumo" na gaveta, e mando imprimir,
**então** o papel traz a folha inteira, sem menu, botões nem página em branco; o recibo usa o papel escolhido na impressora e os outros saem em A4;
fechada a folha, imprimir qualquer outra tela não muda.
- **Âncora:** o papel do balcão entregue ao cliente (`_components/FolhaParaImprimir.tsx`, `resources/css/sells-kb975-print.css`).
- **Teste:** `e2e/sells-venda-impressa.spec.ts` (navegador, mídia de impressão e PDF) e `tests/js/sells-papel-da-venda.test.tsx` — `UC-VSHOW-42`.

## UC-VSHOW-43 · O papel diz só o que está gravado, e a conta fecha com o total · `must`

Status: 🧪 (nasce sem run). Antes, toda empresa imprimia o mesmo endereço, telefone e inscrição de exemplo, e o orçamento prometia prazo, revisão,
imposto e validade que ninguém tinha escrito.
**Dado** uma venda da loja, **quando** abro um dos papéis, **então** ele traz nome, CNPJ (o da loja ou, sem ele, o da empresa), inscrição, endereço e
contato do cadastro, e o que não está cadastrado não vira linha; as condições do orçamento são a observação da venda e, sem observação, não há condição;
itens, frete, desconto e acréscimo somam o total gravado; cada forma de pagamento sai já sem o troco. Loja de outra empresa nunca entra.
- **Âncora:** Tier 0 multi-tenant (ADR 0093); o papel entregue ao cliente é promessa da empresa, não do sistema.
- **Teste:** `tests/Feature/Sells/EmpresaNoPapelContratoTest.php` e `tests/js/sells-papel-da-venda.test.tsx` — `UC-VSHOW-43`.

## UC-VSHOW-08 · O orçamento aberto mostra se o custo mudou desde que foi feito
- **Persona:** Wagner — *"o que é negociado nunca é o que é empregado"*: ao reabrir um orçamento, quer ver com que custo ele foi calculado e quanto da margem sobrou com o custo de hoje.
- **Aceite:** Dado um orçamento (venda em rascunho) cuja linha guardou custo 20,00 no dia, e uma compra recebida hoje a 30,00 · Quando abro `/sells/{id}` com `view_purchase_price` · Então `detail.custo` traz, para a linha, guardado 20,00 e hoje 30,00 marcada como mudou, totais 40,00 → 60,00 e margem 60,0% → 40,0%. Sem a permissão, `detail.custo` é nulo e nenhum custo vai no JSON. Venda finalizada não traz o bloco.
- **Âncora:** catálogo da tela de fluxos UC-FLX-34 (`prototipo-ui/cowork/Wagner/fluxos-data.jsx`) + SPEC Sells US-SELL-067/068 + gate de custo `view_purchase_price` do Blade (`Produto/Index.casos.md` UC sobre `view_purchase_price`).
- **Teste:** `tests/Feature/Sells/SellsShowCustoOrcamentoContratoTest.php` — números à mão no cabeçalho do teste; usuários novos com permissões exatas (o admin do seed liberaria tudo).
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-20 · O orçamento aberto mostra se o cliente já abriu a proposta · `must`
- **Persona:** vendedor que mandou o link do orçamento e precisa saber se ligar de volta.
- **Aceite:** Dado um orçamento aberto pelo cliente duas vezes (primeira 20/10 10:00, última 11:30) e outro nunca aberto · Quando abro `/sells/{id}` · Então `detail.acesso` traz `aberto: true`, as duas datas e `vezes: 2` no primeiro, e `aberto: false`, `vezes: 0` no segundo; a tela mostra "Aberto pelo cliente em 20/10 10:00 (2 vezes, a última em 20/10 11:30)" ou "Ainda não aberto pelo cliente". Venda finalizada e rascunho comum não trazem o bloco (`acesso` nulo).
- **Âncora:** aceite 2 da US-SELL-070 (`memory/requisitos/Sells/SPEC.md`) + UC-FLX-04 do catálogo da tela de fluxos (`app/Domain/Fsm/Modelos/CasosDoPrototipo.php`). O gate de quem vê é o do próprio `/sells/{id}` (UC-VSHOW-02/03).
- **Teste:** `tests/Feature/Sells/QuoteAccessTelaContratoTest.php` — `UC-VSHOW-20`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-21 · Outro business não vê a abertura do orçamento · `[T0]` `must`
- **Aceite:** Dado o orçamento aberto do business 98 · Quando um usuário do 99 com `sell.view` pede o detalhe · Então 404 e nada da abertura no corpo. E uma linha de acesso gravada com o business 99 apontando para um orçamento do 98 não conta: o detalhe e a lista seguem "não aberto" para ele. Controle positivo: o dono do 98 lê as 2 aberturas do orçamento A.
- **Âncora:** aceite 5 da US-SELL-070 + ADR 0093.
- **Teste:** `tests/Feature/Sells/QuoteAccessTelaContratoTest.php` — `UC-VSHOW-21`.
- **Status: 🧪** — roda na lane `sells-pest`.

---

## Pesquisa de satisfação depois da entrega (US-SELL-071 · UC-FLX-25)

> **Âncora:** aceite da **US-SELL-071** (`memory/requisitos/Sells/SPEC.md`) e o **UC-FLX-25** do catálogo
> de fluxos (Entregue + 2 dias, envia a pesquisa; nota baixa abre atendimento). Nesta entrega é o backend:
> a rotina diária `sells:pesquisa-entrega` grava uma linha por venda em `transaction_satisfaction_surveys`,
> envia pelo CSAT do WhatsApp ou por e-mail respeitando o opt-in LGPD do cliente, e a nota baixa vira
> tarefa no agendamento do CRM (`crm_schedules`). Liga por empresa em
> `business.common_settings['sells_pesquisa_entrega']`, desligada por padrão. A tela ainda não mostra as
> respostas — fica no backlog abaixo. Prova: `tests/Feature/Sells/PesquisaSatisfacaoEntregaContratoTest.php`.

## UC-VSHOW-09 · Com a pesquisa desligada (padrão), nenhuma venda recebe pesquisa · `must`
- **Aceite:** Dado uma empresa que não ligou a pesquisa e uma venda entregue há 2 dias · Quando a rotina roda · Então nenhuma linha é gravada e nenhum e-mail sai.
- **Teste:** `tests/Feature/Sells/PesquisaSatisfacaoEntregaContratoTest.php` — `UC-VSHOW-09`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-10 · Entregue há 2 dias recebe a pesquisa; há 1 dia, cancelada ou de outra empresa não · `[T0]` `must`
- **Aceite:** Dado no business 98 a venda A entregue há 2 dias, B entregue há 1 dia, C entregue há 2 dias e cancelada depois, e no business 99 a venda D entregue há 2 dias · Quando a rotina roda para o 98 · Então só A recebe a pesquisa (1 e-mail, linha `enviado` no business 98); B, C e D ficam sem linha.
- **Teste:** `tests/Feature/Sells/PesquisaSatisfacaoEntregaContratoTest.php` — `UC-VSHOW-10`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-11 · Rodar de novo não manda outra pesquisa para a mesma venda · `must`
- **Aceite:** Dado a venda A já pesquisada · Quando a rotina roda no dia seguinte · Então 0 pesquisas novas, A segue com 1 linha e 1 e-mail no total.
- **Teste:** `tests/Feature/Sells/PesquisaSatisfacaoEntregaContratoTest.php` — `UC-VSHOW-11`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-12 · Cliente que recusou WhatsApp e e-mail não recebe, e fica o motivo · `must`
- **Aceite:** Dado uma venda entregue há 2 dias cujo cliente tem `whatsapp_consent` e `email_consent` falsos · Quando a rotina roda · Então nenhum e-mail sai e a linha fica `nao_enviado` com motivo `opt_out`.
- **Teste:** `tests/Feature/Sells/PesquisaSatisfacaoEntregaContratoTest.php` — `UC-VSHOW-12`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-13 · Nota igual ou abaixo do limite abre um atendimento ligado à venda, uma vez · `must`
- **Aceite:** Dado duas vendas pesquisadas, uma com nota 2 e outra com nota 4, e o limite padrão 2 · Quando a rotina roda · Então 1 tarefa no agendamento do CRM, do business 98 e ligada à venda de nota 2 (`crm_followup_invoices`); a de nota 4 não ganha tarefa. Rodar de novo cria 0.
- **Teste:** `tests/Feature/Sells/PesquisaSatisfacaoEntregaContratoTest.php` — `UC-VSHOW-13`.
- **Status: 🧪** — roda na lane `sells-pest`.

## Entrega prometida no cabeçalho (US-PCP-028 · UC-FLX-06)

> **Âncora:** UC-FLX-06 do catálogo de fluxos (`app/Domain/Fsm/Modelos/CasosDoPrototipo.php`) + decisão [W]
> 2026-10-20 registrada no `PrometerPrazoDaVenda`: a data prometida fica na venda (`transactions.due_date`,
> PROJETO_DT_FIM do Office Comercial), digitada pelo vendedor ou gravada na aprovação pela fila dos postos.

## UC-VSHOW-14 · O cabeçalho mostra a entrega prometida ao cliente · `must`
- **Aceite:** Dado uma venda com data prometida 30/11/2026 e outra sem data · Quando abro o detalhe · Então a primeira traz `headline.prazo_prometido = 2026-11-30` e o cabeçalho mostra "Entrega prometida: 30/11/2026" ao lado da data e do local; a segunda traz `null` e o cabeçalho não mostra nada de prazo.
- **Teste:** `tests/Feature/Sells/SellsPrazoEntregaContratoTest.php` — `UC-VSHOW-14`.
- **Status: 🧪** — roda na lane `sells-pest`; nasce sem run.

## UC-VSHOW-17 · O detalhe mostra a nota da pesquisa e o atendimento aberto, só com `sell.view` · `must` `[T0]`
- **Por quê:** aceite 5 da US-SELL-071 — quem cuida da venda vê como o cliente avaliou a entrega e se já há atendimento.
- **Aceite:** Dado uma venda com pesquisa respondida com nota 2 e uma tarefa de atendimento do mesmo business · Quando abro o detalhe com `sell.view` · Então chega nota 2, status `respondido` e a tarefa · E se a tarefa for de outro business, ela não aparece · E com só `view_own_sell_only` a pesquisa não vem.
- **Teste:** `tests/Feature/Sells/SellsShowContratoTest.php` — `UC-VSHOW-17`.
- **Status: 🧪** — roda na lane `sells-pest`.

---

## Cobrança da venda leva só o saldo em aberto (US-SELL-055)

> **Âncora:** aceite da **US-SELL-055** (`memory/requisitos/Sells/SPEC.md`): Pix gerado pela venda e
> conciliado sozinho pelo retorno do banco. O retorno (`LancarPagamentoDaCobrancaNaVenda`) só lança o
> pagamento que cabe no saldo; a cobrança então tem de nascer com o saldo, e não pode haver duas
> valendo ao mesmo tempo. Endpoint: `POST /sells/{id}/emitir-cobranca`, chamado pelo drawer de cobrança
> do detalhe da venda. Prova: `tests/Feature/Sells/SellsEmitirCobrancaSaldoContratoTest.php`.

## UC-VCOB-01 · A cobrança leva o saldo em aberto, não o total da venda · `must`
- **Aceite:** Dado uma venda de 500,00 com 200,00 já pagos · Quando emito a cobrança Pix · Então o gateway recebe 30000 centavos (300,00), com origem na venda.
- **Teste:** `tests/Feature/Sells/SellsEmitirCobrancaSaldoContratoTest.php` — `UC-VCOB-01`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCOB-02 · Venda quitada não gera cobrança · `must`
- **Aceite:** Dado uma venda de 500,00 com 500,00 pagos · Quando emito a cobrança · Então `422` e o gateway não é chamado.
- **Teste:** `tests/Feature/Sells/SellsEmitirCobrancaSaldoContratoTest.php` — `UC-VCOB-02`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCOB-03 · Não há duas cobranças em aberto para a mesma venda · `must`
- **Aceite:** Dado uma cobrança da venda emitida e ainda no prazo · Quando emito outra · Então `409` com o id da que existe, e o gateway não é chamado.
- **Teste:** `tests/Feature/Sells/SellsEmitirCobrancaSaldoContratoTest.php` — `UC-VCOB-03`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCOB-04 · Cobrança paga só libera outra depois de entrar como pagamento · `must`
- **Aceite:** Dado uma cobrança paga de 200,00 ainda sem pagamento lançado na venda · Quando emito outra · Então `409`. Depois que o pagamento `PG-COB-<id>` entra na venda, emitir de novo cobra 30000 centavos.
- **Teste:** `tests/Feature/Sells/SellsEmitirCobrancaSaldoContratoTest.php` — `UC-VCOB-04`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCOB-05 · O drawer de cobrança mostra o Pix para o cliente pagar · `must`
- **Aceite:** Dado uma cobrança Pix da venda emitida e no prazo · Quando abro o detalhe da venda · Então `cobranca.cob.pix_emv` traz o copia-e-cola, e o drawer mostra o QR, o texto e o botão Copiar. Depois que a cobrança é paga, `pix_emv` volta nulo e o código some. Logo após emitir, o drawer fica aberto mostrando o código.
- **Teste:** `tests/Feature/Sells/SellsEmitirCobrancaSaldoContratoTest.php` — `UC-VCOB-05`.
- **Status: 🧪** — roda na lane `sells-pest`.

## Cancelar a venda (US-SELL-077 · decisões [W] 2026-10-26)

> **Âncora:** US-SELL-077 (`memory/requisitos/Sells/SPEC.md`). A ação FSM `cancelar_venda` (botão do drawer e do app)
> roda `CancelarVendaCascade`, que agora começa por `CancelamentoDaVenda`. Prova:
> `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php`.

## UC-VCAN-01 · Cancelar devolve o estoque, libera o lote e marca a venda como cancelada `[E0]` `[must]`
- **Aceite:** Dado uma venda final de 3 un (saldo 7 depois dela, lote de compra com 3 vendidas) · Quando é cancelada · Então o saldo volta a 10, o lote fica com 0 vendidas, e a venda fica `cancelled` com `cancelled_at`.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-01`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-02 · O que a devolução já repôs não volta duas vezes `[E0]` `[must]`
- **Aceite:** Dado a mesma venda com 1 un já devolvida (saldo 8) · Quando é cancelada · Então o saldo vai a 10 (volta 2, não 3).
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-02`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-03 · Venda com dinheiro recebido não cancela e diz o que falta `[V0]` `[must]`
- **Aceite:** Dado a venda com R$ 60,00 recebidos · Quando peço o cancelamento (direto ou pela ação FSM) · Então é recusado com "A venda tem R$ 60,00 recebidos (1 pagamento(s)). Devolva ou remova os pagamentos na própria venda e cancele de novo.", e nada muda: saldo 7, venda `final`.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-03`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-04 · Cancelar duas vezes não devolve o estoque duas vezes `[E0]` `[must]`
- **Aceite:** Dado uma venda já cancelada · Quando o cancelamento roda de novo · Então nada muda (saldo segue 10).
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-04`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-05 · Orçamento com reserva consumida pela FSM devolve a reserva `[E0]` `[must]`
- **Aceite:** Dado um orçamento (rascunho) com reserva consumida de 2 un (saldo 8) · Quando é cancelado · Então o saldo volta a 10 e a reserva fica `released`.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-05`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-06 · A conferência de estoque fecha depois de cancelar `[E0]` `[must]`
- **Aceite:** A diferença entre o saldo gravado e o saldo recalculado pelos movimentos (`getVariationStockMisMatch`) é a mesma antes e depois de cancelar.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-06`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-07 · Outra empresa não cancela a venda `[T0]` `[must]`
- **Aceite:** Dado uma venda de outro business · Quando o cancelamento é pedido · Então "Venda não encontrada", saldo e status intactos.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-07`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-08 · Venda sem pagamento: o título fica cancelado, não apagado `[V0]` `[must]`
- **Aceite:** Dado uma venda sem pagamento com título no Financeiro · Quando é cancelada · Então o título continua existindo com status `cancelado`.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-08`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-09 · A venda cancelada sai do extrato e do histórico do cliente `[V0]` `[must]`
- **Aceite:** Dado um cliente com uma venda final de 100,00, uma cancelada de 60,00 e um rascunho de 30,00 · Quando o extrato soma as vendas · Então soma 100,00. O mesmo filtro (fora `draft` e `cancelled`) vale para a lista de clientes, o histórico de compras do CRM e o LTV da Caixa Unificada.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-09`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-10 · Cancelar a venda cancela a NF-e e a NFC-e dela `[must]`
- **Aceite:** Dado uma venda com nota autorizada · Quando a venda é cancelada pela FSM · Então o `CancelarNfeJob` é despachado para aquela nota, o job chama o cancelamento na SEFAZ e a nota continua no banco.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-10`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-11 · Nota fora do prazo recusa o cancelamento e a venda fica como estava `[must]`
- **Aceite:** Dado uma NF-e ou NFC-e depois do prazo que a SEFAZ do estado aceita (24 horas e 30 minutos, salvo o estado com prazo próprio em `nfebrasil.prazo_cancelamento`) · Quando a venda é cancelada · Então a recusa diz o prazo, a venda segue `final`, o estoque não volta e nenhum job sai.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-11`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-12 · Nota em processamento ou sem protocolo recusa o cancelamento `[must]`
- **Aceite:** Dado uma nota enviando, em contingência ou sem protocolo de autorização · Quando a venda é cancelada · Então a recusa diz o motivo e a venda segue `final`.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-12`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-13 · Nota de outra empresa não entra no cancelamento `[T0]` `[must]`
- **Aceite:** Dado uma nota de outra empresa com o mesmo id de venda · Quando a venda é cancelada · Então a nota de fora não recusa, não vira documento e não dispara job.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-13`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-14 · Nota já cancelada não dispara job e continua no banco `[must]`
- **Aceite:** Dado uma venda com nota `cancelada` · Quando a venda é cancelada · Então nenhum job sai e a nota continua registrada.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-14`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-15 · Motivo curto chega à SEFAZ com o tamanho exigido `[must]`
- **Aceite:** Dado um motivo com menos de 15 caracteres · Quando a venda é cancelada · Então o job recebe o motivo com o prefixo "Cancelamento da venda:".
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-15`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-16 · Nota que não cancelou vira alerta só da empresa no cockpit `[T0]` `[must]`
- **Aceite:** Dado um `CancelarNfeJob` que esgotou as tentativas · Quando ele desiste · Então fica um alerta `nfe_cancelamento_falhou` por documento, e o cockpit Fiscal só o mostra para a empresa da nota.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaContratoTest.php` — `UC-VCAN-16`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VCAN-17 · Cancelar a venda cancela no banco a cobrança aberta dela `[V0]` `[must]`
- **Fonte:** decisão [W] 2026-12-11 — "o boleto cai junto com a venda" (quem pode cancelar a venda tem a autoridade sobre a cobrança dela). Auditoria: `memory/sessions/2026-12-11-auditoria-integridade-pontes-entre-modulos.md`, lacuna 1.
- **Aceite:** Dado uma venda com boleto ou Pix emitido e não pago, ligado à venda ou ao título dela · Quando a venda é cancelada · Então, depois de gravado o cancelamento, a cobrança é cancelada no banco e fica `cancelada`; cobrança já paga não é tocada. Se o banco não responder, a fila tenta de novo só as que ficaram abertas e, esgotadas as tentativas, fica um alerta `cobranca_cancelamento_falhou` da empresa, um por venda.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaCobrancaContratoTest.php` — `UC-VCAN-17`.
- **Regressão que defende:** o cliente pagar o boleto de uma venda cancelada, com o dinheiro caindo num título cancelado.
- **Status: ⬜** — aguarda o run da lane `sells-pest`.

## UC-VCAN-18 · Cobrança de outra empresa não é tocada `[T0]` `[must]`
- **Aceite:** Dado uma cobrança da empresa 99 apontando o mesmo id de venda · Quando a venda da 98 é cancelada · Então só as cobranças da 98 são canceladas; a da 99 segue como estava.
- **Teste:** `tests/Feature/Sells/CancelamentoDaVendaCobrancaContratoTest.php` — `UC-VCAN-18`.
- **Status: ⬜** — aguarda o run da lane `sells-pest`.

## UC-VCAN-19 · Cancelar venda recebida pelo Financeiro pede o estorno antes `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado uma venda de 60,00 recebida na tela do Financeiro, sem pagamento lançado na venda · Quando mando cancelar · Então é recusado com a pendência do recebimento; a venda segue finalizada, o título quitado e o saldo igual. Completa a UC-VCAN-03, que só via o pagamento lançado na venda.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-VCAN-19`.
- **Regressão que defende:** venda cancelada com o dinheiro do cliente dentro e sem devolução.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-VCAN-20 · Cancelar no fluxo pronto do ramo desfaz a venda inteira `[V0]` `[must]`
- **Persona:** quem cancela a venda na gaveta, em empresa que usa um fluxo pronto (gráfica, comunicação visual, loja…).
- **Aceite:** Dado uma venda a prazo de 60,00, com 3 peças, em qualquer fluxo pronto de venda · Quando cancelo · Então o estoque volta, a venda fica cancelada, a conta a receber e a cobrança em aberto são canceladas · E com dinheiro recebido a tela recusa, diz o valor e nada muda · E o cliente não recebe aviso · E a pergunta diz isso em português.
- **Regressão que defende:** a ação "Cancelar" do fluxo pronto não tinha efeito gravado e só trocava a etapa: a venda continuava valendo no estoque e no financeiro.
- **Âncora de contrato:** `SaleStageAction::efeito()`. Vale para os fluxos já aplicados, sem mudar registro. Venda cancelada antes por esse caminho não é tocada.
- **Teste:** `tests/Feature/Sells/CancelarNoFluxoProntoTest.php`, `tests/Feature/Sells/GraficaVendaComMedidaTest.php` (venda por medida, com as OS) e `tests/js/sells-cancelar-fluxo-pronto.test.tsx` — `UC-VCAN-20`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## UC-VCAN-21 · "Marcar perdido" vale para orçamento, não para venda fechada `[V0]` `[must]`
- **Persona:** vendedor de comunicação visual com PCP, na etapa Enviado.
- **Aceite:** Dado uma venda já fechada parada em Enviado · Quando marco como perdida · Então a tela recusa e aponta o Cancelar; etapa, estoque e conta a receber ficam como estavam · E o orçamento segue virando Perdido, com o motivo.
- **Regressão que defende:** a venda fechada ia para Perdido com o estoque baixado e a conta a receber aberta.
- **Teste:** `tests/Feature/Sells/CancelarNoFluxoProntoTest.php` — `UC-VCAN-21`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

## Comissão por regra da venda (US-COMM-015 · lacunas [W] 2026-10-27)

> Só o cálculo, pelo servidor (`GET /sells/{id}/comissao-por-regra`), atrás da flag `SELLS_COMISSAO_POR_REGRA`
> desligada. A tela ainda não mostra; não toca o `Show.tsx`. Números do exemplo: linha A 3 × 100,00, linha B
> 2 × 50,00 (as duas da categoria C), linha D 1 × 80,00 sem categoria.

## UC-COMR-01 · A regra mais específica vale por linha `[V0]` `[must]`
- **Persona:** gerente que fecha a comissão do mês.
- **Aceite:** Dado regra geral do vendedor 2%, da categoria C 5% e do produto A só daquele vendedor 10% · Quando a comissão da venda é calculada · Então a linha A paga 30,00 (produto), a B 5,00 (categoria), a D 1,60 (geral) e o vendedor soma 36,60.
- **Teste:** `tests/Feature/Sells/ComissaoPorRegraContratoTest.php` — `UC-COMR-01`.
- **Regressão que defende:** duas regras somando na mesma linha, ou a geral vencendo a do produto.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## UC-COMR-02 · O técnico da OS ganha pela regra do papel técnico `[V0]` `[must]`
- **Persona:** gerente que fecha a comissão do mês.
- **Aceite:** Dado a venda faturada de uma OS cujo técnico é T e a regra do papel técnico de 4,50 por unidade do produto A · Quando a comissão é calculada · Então T recebe 13,50, as regras do vendedor não valem para ele e a venda soma 50,10.
- **Teste:** `tests/Feature/Sells/ComissaoPorRegraContratoTest.php` — `UC-COMR-02`.
- **Regressão que defende:** o técnico herdando a regra do vendedor, ou ficando de fora da venda que veio da OS.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## UC-COMR-03 · A quantidade devolvida sai da comissão `[V0]` `[must]`
- **Persona:** gerente que fecha a comissão do mês.
- **Aceite:** Dado 1 unidade da linha A devolvida · Quando a comissão é calculada · Então a linha A paga 20,00 ao vendedor e o técnico recebe 9,00.
- **Teste:** `tests/Feature/Sells/ComissaoPorRegraContratoTest.php` — `UC-COMR-03`.
- **Regressão que defende:** pagar comissão sobre mercadoria que voltou.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## UC-COMR-04 · Com a flag desligada nada muda `[must]`
- **Persona:** cliente que ainda não ligou a comissão por regra.
- **Aceite:** Dado a flag desligada (padrão) · Quando alguém pede a comissão por regra · Então a rota responde 404.
- **Teste:** `tests/Feature/Sells/ComissaoPorRegraContratoTest.php` — `UC-COMR-04`.
- **Regressão que defende:** o cálculo novo aparecer para quem não ligou.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## UC-COMR-05 · Regra e venda de outra empresa não entram `[T0]` `[must]`
- **Persona:** gerente de uma empresa (tenant 98), com outra empresa como adversária.
- **Aceite:** Dado uma regra de 50% em outra empresa · Quando a comissão da venda é calculada · Então a venda continua somando 50,10; e quem é de outra empresa recebe 404 ao pedir a comissão desta venda.
- **Teste:** `tests/Feature/Sells/ComissaoPorRegraContratoTest.php` — `UC-COMR-05`.
- **Regressão que defende:** vazamento de regra ou de venda entre empresas.
- **Status: ⬜** — não verificado; aguarda o run da lane `sells-pest`.

## Margem da venda pelo custo médio (US-PROD-024 fase 2)

Na venda finalizada, para quem vê custo, o detalhe traz a margem pelo custo médio vigente na data da venda. Só aparece com a flag `COMPRAS_CUSTO_MEDIO_MOVEL` ligada. Protótipo: `prototipo-ui/cowork/Wagner/vendas-detalhe-margem.html` (a faixa na tela entra depois do OK do [W]).

## UC-VSHOW-24 · Venda finalizada mostra a margem pelo custo médio da data da venda `[V0]` `[must]`
- **Aceite:** Dada uma venda finalizada em 20/10 com 3 un a 20,00 e o custo médio da variação 15,00 desde 19/10 (e 30,00 só a partir de 25/10) · Quando quem tem `view_purchase_price` abre o detalhe · Então `detail.margem` traz receita 60,00, custo 45,00, margem 15,00 e 25,0%, e a linha com custo médio 15,00 e margem 25,0%. Um item sem custo médio na data fica fora da conta e conta em `itens_sem_custo`.
- **Âncora:** SPEC Produto US-PROD-024 (fase 2) + `CustoMedioMovel::noMomento`.
- **Teste:** `tests/Feature/Sells/SellsShowMargemCustoMedioContratoTest.php` — `UC-VSHOW-24`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-25 · Sem `view_purchase_price`, com a flag desligada ou fora de venda finalizada, a margem não vai ao navegador `[must]`
- **Aceite:** Sem a permissão, `detail.margem` é nulo e `margem_pct` não aparece no corpo. Com a flag desligada, nulo. Em orçamento (rascunho), nulo.
- **Âncora:** gate de custo `view_purchase_price` (UC-VSHOW-08) + flag desligada por padrão.
- **Teste:** `tests/Feature/Sells/SellsShowMargemCustoMedioContratoTest.php` — `UC-VSHOW-25`.
- **Status: 🧪** — roda na lane `sells-pest`.

## UC-VSHOW-26 · O custo médio de outra empresa não entra na margem `[T0]` `[must]`
- **Aceite:** Um custo médio gravado no business 99 para a mesma variação não vale: a venda do 98 sem custo médio próprio mostra `itens_sem_custo` 1 e receita 0.
- **Âncora:** ADR 0093.
- **Teste:** `tests/Feature/Sells/SellsShowMargemCustoMedioContratoTest.php` — `UC-VSHOW-26`.
- **Status: 🧪** — roda na lane `sells-pest`.

---

## UC-VSHOW-27 · Excluir a venda pede confirmação no diálogo do DS, e cancelar não chama o servidor · `should`

**Dado** quem tem permissão de excluir, na tela da venda
**Quando** clica em "Excluir"
**Então** abre o diálogo "Excluir a venda #<nº>?" dizendo que não dá para desfazer (antes era o `window.confirm` do navegador)
**E** "Cancelar" fecha sem chamar o servidor; "Excluir venda" envia o mesmo `DELETE` de antes.
**E** falha ao imprimir vira toast com o motivo e "Tentar de novo" (antes `window.alert`).

- **Âncora:** Constituição UI v2 / PRE-MERGE-UI (confirmação e aviso pelos componentes do DS) · PT-01 §Estados (erro com saída). O servidor do `DELETE` não muda.
- **Teste:** `tests/js/sells-show-confirmacoes.test.tsx` — `UC-VSHOW-27 …` (2 casos).

Status: 🧪

## UC-VSHOW-32 · A venda mostra tudo o que soma no total · `should`

**Dado** uma venda com valores que não são produto (mão de obra e serviço de terceiro da OS, franquia, taxa)
**Quando** abre a tela da venda
**Então** cada valor aparece junto dos itens, com o nome gravado na venda, e a soma fecha com o total
**E** venda sem esses valores fica igual, e a origem "OS" abre a própria ordem de serviço.

- **Âncora:** segunda volta da oficina na empresa de demonstração (25/12/2026): a venda de uma OS listava só as peças do estoque, bem menos que o total.
- **Teste:** `tests/js/sells-venda-da-oficina.test.tsx` · `tests/Unit/Services/ValoresAParteDaVendaTest.php` — `UC-VSHOW-32 …`.

Status: 🧪

## UC-VSHOW-29 · A venda aberta direto pelo endereço mostra o menu lateral · `must`

**Dado** quem abre `/sells/{id}` por um link, pelo F5 ou vindo de outra tela com carga inteira
**Quando** a página carrega
**Então** o menu lateral vem montado (antes: "Menu vazio, sem itens disponíveis"). O mesmo vale para `/purchases/{id}`.

- **Âncora:** ensaio de demonstração de 2026-12-24 · `app/Http/Middleware/AdminSidebarMenu.php` (é ele que monta o menu do shell).
- **Teste:** `tests/Feature/Sells/VendaAbertaDiretoContratoTest.php` — `UC-VSHOW-29 …`.

Status: 🧪

## UC-VSHOW-30 · O histórico da venda fala português · `should`

**Dado** uma venda com pagamento nas vagas livres de forma (a primeira é o Pix) e registro de criação
**Quando** abre o Histórico
**Então** lê "Pix" (ou o nome que a empresa deu) e "Venda criada", sem `custom_pay_1`, `Created` nem `sales.transaction`.

- **Âncora:** ensaio de demonstração de 2026-12-24 · `App\Services\AppLojas\RegistrarVendaRapida` (custom_pay_1 = Pix).
- **Teste:** `tests/Feature/Sells/VendaAbertaDiretoContratoTest.php` — `UC-VSHOW-30 …`.

Status: 🧪

## UC-VSHOW-31 · A venda diz o que foi feito e quanto falta · `should`

**Dado** a venda que nasceu de uma OS, com um produto só e a nota da linha listando as peças
**Quando** abro a venda
**Então** leio as peças embaixo do produto, com medida e valor, e, sem pagamento, "Falta receber" com o valor no lugar de "Venda à vista zerada ou a receber".

- **Âncora:** ensaio de demonstração da gráfica de 2026-12-24 · `Modules/ComunicacaoVisual/Services/OsViraVenda.php` (grava a nota).
- **Teste:** `tests/js/sells-show-confirmacoes.test.tsx` · `tests/Feature/Sells/VendaAbertaDiretoContratoTest.php` — `UC-VSHOW-31 …`.

Status: 🧪

## UC-VSHOW-34 · A venda mostra o que entrou pelo Financeiro numa lista própria · `must`

**Dado** uma venda recebida, no todo ou em parte, pela tela do Financeiro
**Quando** abro a venda (página ou gaveta)
**Então** leio "Recebido pelo Financeiro" com data, forma e valor de cada baixa, só para leitura
**E** ela não aparece entre os pagamentos da venda, nem repete o pagamento ou o boleto que já está lá
**E** a baixa desfeita não aparece
**E** o recibo de 80 mm e o resumo impressos trazem também essas formas; desconto e imposto retido na baixa não são forma de pagar no resumo
**E** a aba Pagamento da gaveta conta os dois, e a venda já paga não oferece "Emitir cobrança".

- **Âncora:** UC-SH-21 (o pago é o maior entre a venda e o Financeiro, nunca a soma) · `PagamentoDaVendaPeloFinanceiro::recebimentosForaDaVenda()`.
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` · `tests/js/sells-tela-da-venda.test.tsx` — `UC-VSHOW-34 …`.
- **Fora:** o recebido na parcela de um agrupamento é do grupo, não da venda: segue o aviso de olhar no Financeiro.

Status: 🧪

## UC-VSHOW-35 · Venda só de serviço não oferece NF-e nem conta em peças · `must`

**Dado** uma venda em que todos os itens são serviço (pela natureza que o contador decidiu ou, sem ela, pelo tipo do item no cadastro)
**Quando** abro a venda ainda sem nota
**Então** a próxima ação oferece só a NFS-e, e a quantidade do serviço sai sem unidade ("1", e não "1 Pc(s)")
**E** a aba Fiscal da gaveta oferece só "Emitir NFS-e", pergunta antes de mandar e, com a nota já emitida, diz onde ela está
**E** com uma mercadoria na venda, ou na dúvida, nada muda: as duas notas continuam.

- **Âncora:** `SeparacaoNotasDaVenda` (US-NFE-069): a natureza decidida pelo contador vale sobre o cadastro.
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` · `tests/js/sells-tela-da-venda.test.tsx` — `UC-VSHOW-35 …`.

Status: 🧪

## UC-VSHOW-44 · A janela da NFS-e não mostra alíquota inventada · `must`

**Dado** uma venda com serviço
**Quando** abro "Emitir NFS-e"
**Então** o código do serviço e o ISS dizem "Da configuração", que é de onde a nota os tira, e o rascunho não traz alíquota nem valor de ISS
**E** a tela não mostra mais 5% e 1.01 fixos.

- **Âncora:** UC-NFSEM-15 (a nota usa a alíquota da empresa).
- **Teste:** `tests/js/sells-hoje-no-fuso-do-brasil.test.tsx` — `UC-VSHOW-44 …`.

Status: 🧪

## UC-VSHOW-49 · Nenhum papel cobra bonificação, e a devolução aparece para descontar · `must` `[V0]`

**Dado** uma venda de 259,50 gravada como bonificação
**Quando** abro a página, a gaveta, o recibo de 80 mm, o resumo, o recibo de sempre ou a ordem de entrega
**Então** nenhum diz "falta", "a receber" ou "em aberto": é entrega sem cobrança, e nem a tela oferece receber ou emitir cobrança, nem a segunda via pelo link oferece "Pagar". A venda igual, a prazo, cobra 259,50.
**E** se o cliente devolveu 86,50 de uma venda a prazo, a falta continua 259,50, a mesma do Financeiro (a parcela da venda não muda, regra de 2026-12-10), e cada papel (ordem de entrega, recibo de sempre, recibo de 80 mm, resumo na tela e em PDF) diz "Devolução a descontar 86,50" e fecha em "Fica a pagar 173,00"
**E** com 100,00 pagos na hora, faltam 159,50 e ficam 73,00; na venda paga inteira não há falta nem desconto a mostrar; se a empresa não imprime a falta no recibo de sempre, a devolução sai entre os pagamentos, sem o fecho
**E** a mensagem de WhatsApp da gaveta, na bonificação, diz "entrega sem cobrança" e não oferece "Cobrança amigável"; a janela antiga da venda diz "Bonificação, sem cobrança" e resta zero.

- **Âncora:** `App\Services\Sells\CobrancaDaVenda`, a única conta para todos os papéis; a dívida é a de `PagamentoDaVendaPeloFinanceiro`.
- **Teste:** `tests/Feature/Sells/GraficaVendaComMedidaTest.php`, `tests/js/sells-papel-da-venda.test.tsx` e `tests/js/sells-tela-da-venda.test.tsx` — `UC-VSHOW-49 …`.

Status: 🧪

## UC-VSHOW-50 · A medida do item aparece onde a venda aparece · `should`

**Dado** 3 peças de 0,73 × 2,37 m vendidas por medida
**Quando** abro a página da venda, o recibo de 80 mm, o orçamento A4, o resumo ou o recibo de sempre
**Então** o item diz "3 peças de 0,73 × 2,37 m", como a gaveta já dizia. Antes, só a área: 5,19.
**E** a quantidade diz a unidade ("5,19 m²"), também no serviço; item sem medida fica como sempre, e a observação do item segue saindo só se a empresa escolheu.

- **Teste:** `tests/Feature/Sells/GraficaVendaComMedidaTest.php`, `tests/js/sells-papel-da-venda.test.tsx` e `tests/js/sells-tela-da-venda.test.tsx` — `UC-VSHOW-50 …`.

Status: 🧪

## UC-VSHOW-51 · Venda paga, com etapa pela frente, não diz que o ciclo acabou · `should`

**Dado** uma venda paga que ainda está em Aprovado, com a produção por fazer
**Quando** abro a página da venda
**Então** o cartão diz "Pagamento recebido · Etapa atual · Aprovado". Antes dizia "Ciclo concluído · Venda finalizada · Aprovado".
**E** paga e na última etapa segue "Ciclo concluído".

- **Teste:** `tests/js/sells-gaveta-itens-a-vista.test.tsx` — `UC-VSHOW-51 …`.

Status: 🧪

## UC-VSHOW-52 · No celular, o subtotal de cada item aparece · `should`

**Dado** uma venda aberta no celular
**Quando** olho os itens
**Então** o produto ocupa a linha inteira e, embaixo, vem a conta, "5,19 m² × R$ 50,00", com o subtotal à direita. Antes a tabela cortava o subtotal e não rolava.
**E** o desconto só aparece no item que tem; item não cadastrado e valor à parte seguem a mesma linha. No computador, as cinco colunas de sempre.

- **Teste:** `tests/js/sells-tela-da-venda.test.tsx` — `UC-VSHOW-52 …`.

Status: 🧪

## UC-VSHOW-53 · Em Ver a venda, o item com desconto mostra o que foi pago por ele · `must` `[V0]`

**Dado** 5,19 m² a 50,00 com 10% de desconto no item (ou 5,00 por m²)
**Quando** abro a página da venda
**Então** leio 50,00 no unitário, 25,95 no desconto e 233,55 no subtotal: a conta fecha, e é o mesmo subtotal da gaveta. Antes lia 45,00, "10,00" e 259,50.
**E** o desconto é sempre o da linha inteira, em reais; item sem desconto fica como sempre; na bonificação é igual.
**E** se nenhuma leitura do desconto fecha com o total da venda, o subtotal fica o gravado, como na gaveta, e o desconto anotado aparece ao lado.

- **Âncora:** `PrecoPagoDaLinha::daPropriaLinha()`, a mesma da gaveta (UC-SH-34). Só leitura: nada gravado muda.
- **Teste:** `tests/Feature/Sells/GraficaVendaComMedidaTest.php` — `UC-VSHOW-53 …`.

Status: 🧪

## UC-VSHOW-36 · O histórico não repete a mesma gravação · `should`

**Dado** uma gravação que deixou três registros iguais da mesma pessoa em poucos segundos
**Quando** abro o Histórico
**Então** leio uma linha só; os registros continuam guardados
**E** de outra pessoa, de outro minuto ou de outro tipo, cada um tem a sua linha, e dois pagamentos iguais são sempre duas linhas.

- **Âncora:** defeito visto em produção ("Venda alterada" repetida).
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` — `UC-VSHOW-36 …`.

Status: 🧪

## UC-VSHOW-37 · O histórico diz a hora da empresa · `must`

**Dado** uma venda feita às 8h, alterada às 9h10 e paga às 15h30, no relógio da empresa
**Quando** abro o Histórico, num computador em qualquer fuso
**Então** leio essas mesmas horas, na ordem em que aconteceram.

- **Âncora:** a mesma hora que o resto da venda mostra. Antes a hora ia com o fuso e a tela a convertia para o do computador; e o pagamento, em outro formato, caía antes do que aconteceu mais cedo no dia.
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` — `UC-VSHOW-37 …`.
- **Fora:** as listas antigas que somam 3 horas são a ADR 0066, outra regra, e não mudam aqui.

Status: 🧪

## UC-VSHOW-38 · "Há 2h" não depende do relógio do computador · `must`

**Dado** um pagamento feito há duas horas, no relógio da empresa
**Quando** abro o Histórico num computador com o relógio adiantado ou em outro fuso
**Então** leio "há 2h".

- **Âncora:** a conta usa a hora que o servidor manda junto (`agora`), não a do computador.
- **Teste:** `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` e `tests/js/sells-historico-relogio.test.tsx` — `UC-VSHOW-38`.

Status: 🧪

## UC-VSHOW-46 · Na gaveta, a nota só sai depois da prévia `[must]` `[fiscal]`

- **Persona:** quem emite a nota pela lista de vendas.
- **Aceite:** Dado uma venda sem nota · Quando toco em "Emitir NF-e" ou "Emitir NFC-e" na gaveta · Então nada é enviado: aparece para quem sai, o total, como foi paga, os vencimentos e os avisos da ficha (UC-VSHOW-41) · Quando toco em "Confirmar e emitir" · Então a nota sai · Quando a nota não pode sair · Então leio na prévia a mesma frase e o mesmo botão que o Emitir daria (UC-VSHOW-45), e não consigo emitir; se só falta o certificado, a prévia continua à vista · E "Cancelar" fecha sem enviar · E, com a prévia aberta, some a dica de clicar em Emitir, porque os botões de cima estão travados.
- **Por quê:** antes o primeiro toque já emitia, e nota emitida por engano só se resolve cancelando.
- **Teste:** `tests/js/sells-tela-da-venda.test.tsx` · `Modules/NfeBrasil/Tests/Feature/ConferenciaDasNotasTest.php` — os `UC-VSHOW-46`; o cliente sem CPF ou CNPJ, no `UC-SH-35`.
- **Status:** 🧪 local, 2026-12-31

## UC-VSHOW-45 · Quando a nota não sai, a venda diz o que falta e traz o botão que resolve `[must]`

- **Dado** uma venda sem algo que a nota exige (NCM, cidade do cliente, certificado, imposto, cadastro da empresa ou da loja)
- **Quando** peço a nota
- **Então** leio uma frase sem número de empresa nem palavra de programa, com o nome do produto ou do cliente, e um botão que abre a tela certa. Falta rua, bairro ou outro dado do cliente: diz qual e abre o cadastro dele. Nota que a SEFAZ ainda não confirmou, número a inutilizar e nota cancelada dizem cada um o que fazer. Erro que ninguém previu vira chamado com um toque, e o texto técnico vai no chamado, não na tela
- **Por quê:** [W] 2026-12-31: "Cliente não vai me ligar para ajudar ele a emitir né."
- **Teste:** `Modules/NfeBrasil/Tests/Feature/RecusaDaNotaTest.php`
- **Status:** 🧪 local, 2026-12-31

## UC-VSHOW-47 · "Abrir a venda" abre onde se emite `[must]`

- **Dado** uma nota recusada cujo conserto é na venda (tem serviço, total zerado, sem cliente, nota cancelada)
- **Quando** toco em "Abrir a venda"
- **Então** a venda abre na gaveta, na aba Fiscal, com os botões de emitir
- **Por quê:** o botão levava à ficha `/sells/ID`, que não tem nenhum botão de emitir
- **Teste:** `Modules/NfeBrasil/Tests/Feature/RecusaDaNotaTest.php` · `tests/js/sells-sale-sheet-abas.test.tsx` (a aba pelo link)
- **Status:** 🧪 local, 2026-12-31

## UC-VSHOW-48 · A prévia que não chega diz o que houve e deixa tentar de novo `[must]`

- **Dado** que a prévia não veio: sem conexão, outra página no lugar dela, entrada vencida, sem permissão ou erro sem texto
- **Quando** toco em "Emitir NF-e" ou "Emitir NFC-e"
- **Então** leio o que houve, que nada foi enviado, e o botão "Tentar de novo" pede outra vez. A recusa com motivo do servidor continua com a frase e o botão dela
- **Por quê:** em 01/01/2027 a hospedagem pôs uma página de conferência no lugar da prévia, e a tela só dizia "Não foi possível montar a prévia"
- **Teste:** `tests/js/sells-previa-sem-motivo.test.tsx`
- **Status:** 🧪 local, 2027-01-01

## UC-VSHOW-54 · A janela antiga da venda e os papéis dizem o que foi pago pelo item, até o centavo · `must` `[V0]`

**Dado** 5,19 m² a 50,00 com 10% no item, numa venda da tela nova
**Quando** abro a janela antiga da venda, ou o extrato do cliente com itens
**Então** leio 5,00 de desconto por unidade, 45,00 de preço e 233,55 de subtotal. Antes lia 50,00 e 259,50, sem fechar com o total.
**E** 0,121 m² a 46,85 com 0,32 de desconto na linha dá 5,35 na gaveta, em Ver a venda, no papel e na janela antiga. Antes dava 5,67.
**E** meio centavo sobe em toda tela (0,15 × 49,90 = 7,49); moeda com mais de 2 casas segue sem arredondar na janela antiga.
**E** com menos de 1 m² e desconto pequeno, vale a conta mais perto do total cobrado: 0,95 m² a 10,00 com 0,30 por m² dá 9,22.

- **Âncora:** `PrecoPagoDaLinha::total()` e `daJanela()`. Só leitura: nada gravado muda.
- **Teste:** `tests/Feature/Sells/GraficaVendaComMedidaTest.php` — `UC-VSHOW-54 …`.

Status: 🧪

## UC-VSHOW-55 · Devolução abatida da conta não aparece como dinheiro que entrou · `must` `[V0]`

**Dado** uma venda a prazo de 259,50 e uma devolução de 86,50 abatida da conta
**Quando** abro a venda, a gaveta, o resumo ou o recibo de 80 mm
**Então** o "Pago" segue 86,50, a mesma conta de toda tela, e ao lado diz que é devolução abatida, sem dinheiro. Antes dizia "Entraram R$ 86,50 pela baixa do título".
**E** se depois entram 100,00, a página diz 86,50 de devolução e 100,00 pelo Financeiro.

- **Âncora:** `CobrancaDaVenda::de()` (`por_devolucao`), de `PagamentoDaVendaPeloFinanceiro::porDevolucao()`.
- **Teste:** `tests/Feature/Sells/GraficaVendaComMedidaTest.php` e `tests/js/sells-tela-da-venda.test.tsx` — `UC-VSHOW-55 …`.

Status: 🧪

## UC-VSHOW-56 · Ver a venda mostra as parcelas que faltam · `should` `[V0]`

**Dado** uma venda em 3 parcelas de 86,50
**Quando** abro a página da venda
**Então** leio cada parcela aberta, com o vencimento e a forma, como na ordem de entrega; a paga sai da lista.
**E** venda sem parcelas fica como sempre. Quando uma devolução ou um acordo muda a conta, a lista sai, e a página diz só a falta.

- **Âncora:** `OrdemDeEntregaDaVendaEmPdf::parcelasAbertas()`, a mesma conta do papel (UC-V462).
- **Teste:** `tests/Feature/Sells/GraficaVendaComMedidaTest.php` e `tests/js/sells-tela-da-venda.test.tsx` — `UC-VSHOW-56 …`.

Status: 🧪

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão (e o `casos-gate` é required com
> `enforce_admins`). Itens SEM token de UC até existir teste real.

- **[BACKLOG] Timeline de transições FSM completa** — `sale_stage_history` com autor, estágio de origem/destino, papel exigido e badges de side-effect (o corpo do §CU-07). Exige pipeline FSM semeado na fixture; hoje só a trilha `activity_log` é coberta (UC-VSHOW-07).
- **[BACKLOG] Fallback Blade preservado** — requisição sem `X-Inertia` continua caindo em `sale_pos.show` (charter §Endpoints + `RUNBOOK-show.md` §10 "NÃO esquecer fallback Blade"). Exige harness que renderize a Blade legacy sem o build do front.
- **[BACKLOG] Os 4 gaps de gestão pós-venda do charter** — aprovação do cliente, transportadora/rastreio/entrega, seleção de tipo de NF com parcelas, e histórico de pedidos no perfil do cliente. Estão marcados 🟡 (sem cobertura) em `Show.charter.md` §UCs cobertos e continuam **fora** do escopo entregue da tela — viram UC quando a feature existir e tiver teste.
- **[BACKLOG] Resposta da pesquisa por e-mail** — hoje só a nota do WhatsApp (lida pelo `CsatResponseParser`) volta para a venda; resposta de e-mail não tem leitor.
- **[BACKLOG] Atalhos de teclado E / P / Esc** — charter §Goals; hoje só há assert estrutural (`SellsShowCoworkTest` casa a string `e.key === 'e'`), que não prova o comportamento. Exige E2E Playwright.

## Como rodar a suíte
1. **Contrato (MySQL real):** lane `sells-pest.yml` no CI — `vendor/bin/pest tests/Feature/Sells/SellsShowContratoTest.php` com `DB_CONNECTION=mysql` e o seed biz=1/biz=2 da action `pest-mysql-setup`. O JUnit sobe como artifact `pest-sells-junit` e é colhido pelo `casos-results-publish.yml` (manifesto G-7).
2. ⚠️ **Não roda no container `oimpresso-staging` do CT 100** — medido em 2026-07-27: o banco `oimpresso_staging` tem 15 tabelas (sem o schema UltimatePOS), então `EstoqueFixture::schemaReady()` devolve false e os 7 casos dão `markTestSkipped` (skip gracioso, não falso-verde).
3. **Cadência:** rodar ao fim de toda mexida em `Sells/Show.tsx` ou em `SellController@show`. UC ❌ = regressão → lição + conserto.

## Trilha do tempo
- 2026-10-27 · [CC] + UC-VSHOW-24/25/26 (US-PROD-024 fase 2): `detail.margem` pelo custo médio da data da venda, atrás da flag. Só servidor; a faixa na tela espera o OK do [W] no protótipo. Teste `SellsShowMargemCustoMedioContratoTest`, nasce sem run.
- 2026-10-27 · [CC] + UC-COMR-01..05 (US-COMM-015): comissão por regra, só servidor, flag desligada. Teste `ComissaoPorRegraContratoTest`, nasce sem run. `Show.tsx` não muda.
- 2026-10-21 · [CC] + UC-VSHOW-22/23 (US-SELL-073 · UC-FLX-23): seção Entrega no detalhe, lida de `app_entregas` pelo business da venda. Teste `SellsShowEntregaContratoTest`, nasce sem run.
- 2026-10-21 · [CC] `last_run` 2026-10-20 → 2026-10-21 por conferência, não por run novo: o diff do `Show.tsx` neste PR só acrescenta a seção Entrega (import do ícone, tipo `EntregaVenda`, um `<Deferred>` e o componente), sem remover nem alterar linha existente; UC-VSHOW-01..13 não dependem dela. Os casos novos 22/23 estão 🧪 até a lane `sells-pest` rodar.
- 2026-10-21 · [CL] UC-VSHOW-14 (US-PCP-028 · UC-FLX-06): entrega prometida no cabeçalho. Teste `SellsPrazoEntregaContratoTest`, nasce sem run.
- 2026-10-21 · [CL] UC-VSHOW-20/21 (US-SELL-070 · UC-FLX-04): faixa "aberto pelo cliente" no orçamento, lida de `transaction_quote_accesses` pelo business da venda. Veio do backlog do `Quotations.casos.md`. Teste `QuoteAccessTelaContratoTest`, nasce sem run.
- 2026-10-21 · [CL] `last_run` 2026-10-20 → 2026-10-21 por conferência, não por run novo: o `Show.tsx` deste PR só acrescenta a faixa `AcessoDoOrcamento` (dentro de `ShowDetailSections`, antes da faixa de custo) e o tipo `AcessoOrcamento`; nada de UC-VSHOW-01..13 muda. Nenhum teste re-rodado aqui.
- 2026-10-21 · [CL] `last_run` 2026-10-20 → 2026-10-21 por conferência, não por run novo: o `Show.tsx` só ganhou a seção da pesquisa (componente novo + 1 linha no `ShowDetailSections`); UC-VSHOW-01..13 seguem batendo com a tela.
- 2026-10-21 · [CL] UC-VSHOW-17 sai do backlog: seção "Pesquisa de satisfação" na coluna esquerda (nota + atendimento no CRM, `sell.view`). Teste em `SellsShowContratoTest`, nasce sem run.
- 2026-10-20 · [CL] UC-VSHOW-09..13 (US-SELL-071 · UC-FLX-25): pesquisa de satisfação 2 dias depois da entrega e atendimento na nota baixa. Teste `PesquisaSatisfacaoEntregaContratoTest`, nasce sem run.
- 2026-10-20 · [CL] `last_run` 2026-07-27 → 2026-10-20 por conferência, não por run novo: desde o `last_run` o `Show.tsx` mudou só em a456273f41 (#9612, US-SELL-068), que acrescenta a faixa de custo do orçamento do UC-VSHOW-08 (63 linhas, só adições). UC-VSHOW-01..08 seguem batendo com a tela; nenhum teste foi re-rodado aqui.
- 2026-07-27 · [CC] criado — trio fechado pra `Sells/Show` (alvo #1 do débito Tier-0 de `exposicao-tier0.mjs`) com UC-VSHOW-01..07 + `SellsShowContratoTest.php` + lane `sells-pest.yml` (nenhuma das 9 lanes MySQL rodava `tests/Feature/Sells/**`). Casos derivados do charter §Goals/§Non-Goals + RUNBOOK-show + §CU-07; o Controller foi lido só pra confirmar. Ref [ADR 0264](../../../../memory/decisions/0264-governanca-executavel-trio-dominio-e2e.md).
- 2026-10-20 · [CC] + UC-ENTR-01..04 (volumes no protocolo de entrega, US-SELL-073 · UC-FLX-23) e `last_run` revalidado: a única mudança do `Show.tsx` depois de 2026-07-27 é a faixa de custo do orçamento (#9612, 2026-10-19), que é aditiva e já tem caso próprio (UC-VSHOW-08); os UC-VSHOW-01..07 tratam de isolamento, permissão, números, carga adiada, leitura sem efeito e trilha, que aquele diff não toca. Os testes rodam na lane `sells-pest`.
- 2026-12-06 · [CL] usabilidade (lote ux-vendas): excluir confirma no AlertDialog (UC-VSHOW-27), falha de impressão em toast com "Tentar de novo", tom do status de pagamento em tokens do DS (`success`/`warning`/`info` soft). Os UCs anteriores não mudam.
