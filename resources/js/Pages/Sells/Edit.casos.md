---
id: resources-js-pages-sells-edit-casos
casos: Editar venda · /sells/{id}/edit
irmaos: Edit.charter.md (lei) · tests/Feature/Sells/SellsEditContratoTest.php (defesa)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2027-01-02"
---

<!-- REVALIDAÇÃO 2026-12-29 (G-6): o alerta do cliente diz "Dívida total do cliente" no lugar de "Cliente vencido" (UC-SEDIT-10, texto ampliado). O valor e o envio não mudam. -->
<!-- REVALIDAÇÃO 2026-12-28 (G-6): a edição oferece as formas livres com o nome da lista (UC-S16, em `Create.casos.md`); o que volta gravado não muda (UC-SEDIT-31, novo). Os outros UCs não mudam de texto. -->

<!-- REVALIDAÇÃO 2026-12-28 (G-6): salvar mantém os segundos da data e o par do prazo (UC-SEDIT-52, novo). Os outros UCs não mudam de texto. -->

<!-- REVALIDAÇÃO 2026-12-17 (UC-SEDIT-20, kit e adicional). A linha passa a guardar as peças do kit e os
     adicionais e a mandá-los ao salvar; a quantidade do item com adicional fica travada. Linha sem kit nem
     adicional: nada muda — UC-SEDIT-01..19 seguem com os status que tinham. UC-SEDIT-20 nasce 🧪. -->

<!-- REVALIDAÇÃO 2026-12-17 (UC-SEDIT-19, item em caixa). A linha passa a guardar a unidade e a mandá-la ao
     salvar; o desconto fixo de linha em caixa vai para a caixa. Linha na unidade do produto: nada muda no
     que a tela mostra nem no que envia — UC-SEDIT-01..18 seguem com os status que tinham. UC-SEDIT-19 nasce 🧪. -->

<!-- REVALIDAÇÃO 2026-12-17 (UC-JUNICA-36, preço preenchido pela Jana). A faixa aplica também o preço do item
     (`rascunhoJana.precos`) e o Descartar devolve o preço gravado, com a linha mandando os valores gravados.
     Sem rascunho da Jana, nada muda (`tests/js/sells-edicao-venda.test.ts` verde). -->

<!-- REVALIDAÇÃO 2026-12-17 (UC-JUNICA-36, desconto preenchido pela Jana). A faixa do rascunho da Jana
     passa a aplicar também o desconto da venda (`rascunhoJana.desconto`) na abertura e a devolver o
     desconto gravado no Descartar. Sem rascunho da Jana, nada muda: UC-SEDIT-01..12 seguem
     (`tests/js/sells-edicao-venda.test.ts` verde; `tests/js/sells-edit-rascunho-jana.test.tsx` cobre o desconto). -->

<!-- REVALIDAÇÃO 2026-12-16 (UC-JUNICA-36, quantidade preenchida pela Jana). O .tsx ganha a faixa
     do rascunho da Jana e manda `rascunho` + `total_mostrado` no salvar só quando a prop `rascunhoJana`
     vem preenchida e a venda não mudou depois. Sem rascunho da Jana (prop null), o re-populate, o
     payload e o salvar são os de antes: UC-SEDIT-01..12 não mudam (`tests/js/sells-edicao-venda.test.ts`
     verde, e `tests/js/sells-edit-rascunho-jana.test.tsx` cobre o caminho novo). -->

<!-- REVALIDAÇÃO 2026-10-20 (US-SELL-072, trava após nota). Este PR não muda o .tsx; a última
     mudança dele é a seção Reparo (#8578, 2026-10-03), já revalidada no comentário do UC-SEDIT-12
     abaixo. Muda o servidor: SellPosController@update recusa item/valor/cliente com nota e valor
     com pagamento, e SellController@edit passa a mandar a prop `trava`. Venda sem nota nem
     pagamento segue o caminho de antes — UC-SEDIT-01..12 não têm nota nem pagamento no fixture
     (o UC-SEDIT-10 tem pagamento, mas só faz GET) — status mantidos. UC-SEDIT-13..18 nascem 🧪. -->

<!-- REVALIDAÇÃO 2026-10-02 (G-6: o .tsx mudou — UC-SEDIT-09, conserto da edição React).
     Mudanças no .tsx: pré-fill pelo preço antes do desconto, subtotal na regra do servidor
     (desconto fixo por unidade) e payload pro SellPosController@update. Revalidação por alcance:
     UC-SEDIT-01..07 exercem o GET do SellController@edit (guards, defer, leitura pura, payload do
     form); deles, este PR só muda `urls.submit` (/sells → /pos), que nenhum dos 7 asserta —
     status mantidos. UC-SEDIT-08 (paliativo) segue ativo.
     UC-SEDIT-09 nasce 🧪. -->
<!-- REVALIDAÇÃO 2026-10-02 (alerta "Cliente vencido"): SellController@edit passa a mandar
     `customer.dues_total` a partir do número cru da dívida, não do texto pt-BR re-parseado. Só o
     campo `customer.dues_total` do payload muda; UC-SEDIT-01..09 não o assertam — status mantidos.
     UC-SEDIT-10 nasce 🧪. -->
<!-- REVALIDAÇÃO 2026-10-02 (paliativo removido): SellController@edit deixa de devolver 409 na
     navegação React. Muda só o UC-SEDIT-08 (aceite reescrito, volta a 🧪); UC-SEDIT-05/06/07 e o
     prefill passam a pedir /sells/{id}/edit sem ?react=1 — mesmo payload, status mantidos. -->
<!-- REVALIDAÇÃO 2026-10-02 (G-6: o .tsx mudou — UC-SEDIT-12, seção Reparo). O .tsx ganhou a
     seção Reparo e os campos repair_* no envio, só quando o `form` traz `reparo` (venda de
     reparo). Venda comum: `reparo` = null, nada muda no que a tela mostra nem no que envia —
     UC-SEDIT-01..11 seguem com os status que tinham. UC-SEDIT-12 nasce 🧪. -->

# Casos de Uso & Aceite — Editar venda

> Tela que **move dinheiro e estoque no mesmo request** (a venda editada regrava `final_total`,
> linhas e pagamentos) — logo vive sob a **REGRA MESTRE valor/estoque** de
> [`memory/proibicoes.md`](../../../../memory/proibicoes.md). Está **em uso em produção**
> (`route-hits:14hit@2026-08-22`) e até aqui não tinha `casos.md` nem um único teste de
> **comportamento**: os arquivos que pareciam cobri-la — `Wave1EditBaselineTest`,
> `Wave1EditInertiaTest`, `SellsEditCoworkTest`, `SellsEditParkingLotP1P2P3Test`,
> `CommissionSplitEditorTest` — são **estruturais** (leem o `.tsx`/Controller com
> `file_get_contents` e casam string). Provam que o código está ESCRITO; nenhum prova que a
> resposta HTTP faz o que o charter promete.
>
> Fecha o item **2 do §10 Roadmap** do [`SDD-tela-venda-v1.0.md`](../../../../memory/requisitos/Sells/SDD-tela-venda-v1.0.md)
> ("Contrato das 6 telas sem `casos.md`"), na mesma forma já validada em `Show.casos.md`.
>
> **Status:** ✅ passa (com prova no manifesto G-7) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.
>
> **De onde os casos saem (ordem de fonte, [`memory/how-trabalhar.md`](../../../../memory/how-trabalhar.md)):**
> `Edit.charter.md` §Goals/§Non-Goals/§UX Targets · [`RUNBOOK-edit.md`](../../../../memory/requisitos/Sells/RUNBOOK-edit.md)
> §2 pré-condições / §5 estados / §9 DoD / §10 pegadinhas · `SDD-tela-venda-v1.0.md` §3.1 Tier 0
> e §3.2 (o incidente `num_uf`, que é contrato de não-regressão) · ADR 0093 · ADR 0143 · ADR 0358.
> O `SellController@edit` (`:2636`) foi lido só pra **confirmar** — nenhum caso deriva dele
> (teste derivado do código é tautológico, `memory/proibicoes.md` §5 2026-06-05).
>
> **Tenant:** fictício **98** ([ADR 0358](../../../../memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)) —
> `biz=4` (ROTA LIVRE) é proibido em teste, fixture ou exemplo.

---

## UC-SEDIT-01 · Editar uma venda que não é da minha empresa não abre nada
- **Persona:** qualquer operador — o isolamento entre empresas não pode depender de ninguém "não digitar o id errado". Aqui o risco é maior que na leitura: quem abre o editor recebe o payload inteiro da venda alheia (linhas, preços, cliente, pagamentos).
- **Aceite:** Dado uma venda de OUTRO business, dentro ou fora do prazo de edição · Quando abro `/sells/{id}/edit` · Então recebo 404 e nenhum dado da venda alheia viaja no payload.
- **Âncora:** `Edit.charter.md` §Non-Goals ("❌ Edição de venda doutra biz (Tier 0 firstOrFail → 404)") + `RUNBOOK-edit.md` §10 ("NÃO usar `Transaction::find($id)` sem scope `business_id` — Tier 0 viola") + [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` — lane `sells-pest.yml` (MySQL real, tenant 98 vs o 2º business semeado).
- **Status: 🧪** — a prova de main ainda não foi capturada no manifesto (Pest só roda no CI/CT 100 · ADR 0062; o run desta preparação está registrado no fechamento do backlog). Sobe a ✅ quando o manifesto G-7 for regravado a partir de um run VERDE de `main`. Sem fingir prova.

---

## UC-SEDIT-02 · Quem não tem direito de alterar venda não abre o editor
- **Persona:** Larissa configurando perfis — um usuário de estoque/produção até consulta a venda, mas não pode chegar na tela que reescreve preço e quantidade.
- **Aceite:** Dado um usuário do MESMO business sem `direct_sell.update` e sem `so.update` · Quando abro `/sells/{id}/edit` · Então o editor **não** é entregue (403 do gate, ou 302/401 da camada de auth) — nunca 200.
- **Âncora:** `RUNBOOK-edit.md` §2 pré-condições ("Permissão `direct_sell.update` OU `so.update`") + §9 DoD ("Permission gate `direct_sell.update`/`so.update`").
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` — cria user próprio, **sem** a role `Admin#{biz}` (senão o `Gate::before` do `AuthServiceProvider:41` liberaria tudo e o caso mediria o cenário errado).
- **Status: 🧪** — mesma condição do UC-SEDIT-01.

---

## UC-SEDIT-03 · Venda que já teve devolução não pode mais ser editada
- **Persona:** Wagner/Kamila na retaguarda — com a devolução já registrada, mexer na venda de origem descasa o estoque e o valor devolvidos do documento que os gerou.
- **Aceite:** Dado uma venda que tem uma devolução associada (`return_parent_id`) · Quando abro `/sells/{id}/edit` pelo caminho Inertia · Então recebo **422** com a mensagem de bloqueio, e **não** o formulário.
- **Âncora:** `Edit.charter.md` §Non-Goals ("❌ Edição de venda com return associada → backend 422") + §Endpoints alimentadores (`GET /sells/{id}/edit` se `return_exist` → 422 JSON) + `RUNBOOK-edit.md` §10 e §5 (estado `bloqueado return_exist`).
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` — a devolução é semeada por INSERT (fato independente), não pelo fluxo sob teste.
- **Status: 🧪** — mesma condição do UC-SEDIT-01.

---

## UC-SEDIT-04 · Passado o prazo de edição, a venda trava
- **Persona:** Wagner definindo `transaction_edit_days` — venda antiga é documento fechado; reabrir depois do prazo bagunça fechamento de caixa e apuração.
- **Aceite:** Dado `transaction_edit_days = 30` e uma venda de 90 dias atrás · Quando abro `/sells/{id}/edit` pelo caminho Inertia · Então recebo **422** com a mensagem de prazo — e uma venda equivalente com data de hoje abre normalmente (200).
- **Âncora:** `Edit.charter.md` §Non-Goals ("❌ Edição após `transaction_edit_days` expirar → backend 422") + `RUNBOOK-edit.md` §5 (estado `bloqueado edit_days`) + §9 DoD.
- **Por que as DUAS metades:** só asserir o 422 passaria se alguém travasse a tela para **todo mundo**. A segunda metade prova que o bloqueio é do prazo, não da tela.
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php`.
- **Status: 🧪** — mesma condição do UC-SEDIT-01.

---

## UC-SEDIT-05 · O editor abre rápido: o formulário pesado vem depois
- **Persona:** Larissa no monitor de 1280px — clica em editar e o cabeçalho da venda aparece na hora; produtos, pagamentos e dropdowns chegam em seguida.
- **Aceite:** Dado a venda carregando · Quando o primeiro response chega · Então ele traz `headline`, `permissions` e `urls` mas **não** traz `form`; e quando o front pede `form` (o `<Deferred data="form">`), ele chega com as linhas da venda.
- **Âncora:** `Edit.charter.md` §Goals ("Form deferred via `Inertia::defer()`" + o wrap `<Deferred data="form" fallback={FormSkeleton}>`) + §UX Targets (p95 first-paint < 800ms) + `RUNBOOK-edit.md` §9 DoD ("Defer payload + Deferred wrap frontend") + [RUNBOOK-inertia-defer-pattern](../../../../memory/requisitos/_DesignSystem/RUNBOOK-inertia-defer-pattern.md).
- **Por que as DUAS metades:** só asserir "`form` ausente" passaria se alguém simplesmente **deletasse** a prop. A segunda metade prova que o dado existe e chega quando pedido.
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php`.
- **Status: 🧪** — mesma condição do UC-SEDIT-01.

---

## UC-SEDIT-06 · Abrir o editor não altera a venda
- **Persona:** Wagner auditando — abrir a tela de edição e desistir não pode mexer em valor, em pagamento, nem fazer o pipeline andar sozinho.
- **Aceite:** Dado uma venda em qualquer estágio · Quando abro `/sells/{id}/edit` e a tela renderiza (inclusive o payload deferido) · Então `updated_at`, `final_total`, `payment_status` e `current_stage_id` continuam idênticos.
- **Âncora:** `Edit.charter.md` §Goals ("FSM safety: NUNCA setar `current_stage_id` no useForm") + §Non-Goals ("❌ Mudança de status pra cancelled/completed direto — FSM via ActionPanel") + `RUNBOOK-edit.md` §4 e §10 + [ADR 0143](../../../../memory/decisions/0143-fsm-pipeline-live-prod-marco-2026-05-12.md) (só `ExecuteStageActionService` transiciona) + REGRA MESTRE valor/estoque.
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` — pré-condição anti-vácuo confirma que a request percorreu o caminho inteiro (200 + `component` + `headline`) antes de afirmar "nada mudou".
- **Status: 🧪** — mesma condição do UC-SEDIT-01.

---

## UC-SEDIT-07 · Os valores que o editor pré-preenche são os do banco
- **Persona:** Larissa corrigindo uma venda — o que aparece no formulário tem que ser o que está gravado. Se o pré-fill mente, ela "corrige" em cima de número errado e **salva o número errado**.
- **Aceite:** Dado uma venda com quantidade e preço unitário conhecidos (a fixture do teste é a fonte — valor literal não vem pro git, `memory/proibicoes.md` Tier 0) · Quando o payload `form` chega · Então `transaction.final_total`, a quantidade e o preço unitário da linha batem **exatamente** com o que está no banco, sem cair em fallback nem em arredondamento.
- **Âncora:** REGRA MESTRE valor/estoque ([`proibicoes.md`](../../../../memory/proibicoes.md)) + `SDD-tela-venda-v1.0.md` §3.2 (incidente `num_uf` 2026-06-05: `final_total` inflado ~×100.000 em 16 vendas de `biz=4`) + `Edit.charter.md` §Goals ("Form deferred ... pre-fill aguarda payload pesado") + o incidente de pré-fill "venda em branco" reportado em prod (2026-06-10).
- **Divisão de trabalho (para não duplicar régua):** o [`SellsEditPrefillContractTest`](../../../../tests/Feature/Sells/SellsEditPrefillContractTest.php) já congela a **FORMA** do payload (aliases flat, lista sequencial, linha filha excluída). Este caso cobre outra propriedade — o **VALOR** que chega nesses campos. São contratos diferentes sobre o mesmo payload.
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` — estado inicial semeado por INSERT (não pelo fluxo sob teste), tolerância de centavo pelo `decimal(22,4)`.
- **Status: 🧪** — mesma condição do UC-SEDIT-01.

---

## UC-SEDIT-08 · Editar venda abre a tela React (paliativo de 2026-10-01 removido em 2026-10-02)
- **Persona:** Larissa corrigindo uma venda pela lista React.
- **Por que existe:** a tela React de edição **não salva** — o "Salvar" envia `PUT /sells/{id}`, e o `SellController` não tem `update` (500; 4 ocorrências no log de prod, todas biz=4: 03/07, 28/07 ×2, 29/08). Além disso a tela lê o preço da linha **já com desconto** e reaplica o desconto: corrigida só a rota, salvar sem mexer mudaria o valor da venda. Decisão [W] 2026-10-01: até o conserto completo, a edição abre o **Blade**, que salva pelo `SellPosController@update`.
- **Aceite (desde 2026-10-02):** Dado uma venda editável · Quando a navegação React pede `/sells/{id}/edit` · Então a resposta é **200 com o componente `Sells/Edit`**, sem `X-Inertia-Location` · E a visita de página inteira (link aberto direto, F5) também devolve `Sells/Edit` _(desde 2026-12-17, [W], grupo D das telas duplicadas; até então caía na view `sell.edit`)_ · E `?classico=1` ainda devolve a view `sell.edit`, que grava no mesmo `SellPosController@update`. As checagens de permissão, prazo, devolução e business (UC-SEDIT-01..04) seguem valendo nos dois caminhos.
- **Histórico:** de 2026-10-01 a 2026-10-02 a navegação React recebia **409 com `X-Inertia-Location`** (paliativo) e a tela React só abria com `?react=1`. Removido por [W] depois do conserto do UC-SEDIT-09 (a tela salva pelo `SellPosController@update` e salvar sem mexer não muda o valor).
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` (UC-SEDIT-08).
- **Status: 🧪** _(nasce sem run.)_

---

## UC-SEDIT-09 · A edição React salva — e salvar sem mexer não muda nada
- **Persona:** Larissa corrigindo quantidade, preço ou desconto de uma venda.
- **Por que existe:** a tela React nunca salvou em prod (UC-SEDIT-08) e, corrigida só a rota, mudaria o valor ao salvar sem alteração. Decisão [W] 2026-10-02 (opção B): conserto completo, com o paliativo do UC-SEDIT-08 mantido até a validação e removido por [W] em 2026-10-02.
- **Regras (VALOR — REGRA MESTRE):**
  - o "Salvar" envia para `PUT /pos/{id}` = `SellPosController@update`, o caminho do form Blade;
  - o pré-fill usa o preço **antes** do desconto (`unit_price_before_discount`), e o desconto **fixo é por unidade**, como o servidor aplica (rótulo `R$/un`);
  - linha **não mexida** volta com os valores **gravados**, intactos — vendas da tela de criação React gravam `unit_price_inc_tax` sem o desconto da linha, e recalcular "consertaria" a linha em silêncio;
  - o `final_total` é do **servidor**, **por diferença**: resíduo = total gravado − F(linhas e desconto gravados); total novo = F(linhas e desconto enviados) + resíduo. Salvar sem mudar devolve **exatamente** o total gravado; o resíduo carrega o que a tela não edita (embalagem, despesas, arredondamento, pontos);
  - todo número vai como texto pt-BR com 4 casas (`1,1250`): com ponto e 3 casas o `num_uf` leria milhar (incidente 2026-06-05);
  - a data aceita o ISO cru que a tela manda (`uf_datetime_input`).
- **Aceite:** Dado uma venda com linhas a 10% e 5 fixo/un, uma linha inconsistente (inc sem desconto), desconto de 10% no pedido e total gravado **210,1234** · Quando salva pela tela React sem mexer · Então total, linhas e estoque ficam **idênticos** · Quando muda a quantidade de uma linha de 2 para 3 (preço com desconto 90) · Então o total vira **291,1234** (= 210,1234 + 90 × 0,9) e o estoque daquela linha cai 1, os outros intactos · E a página entrega `urls.submit` = `/pos/{id}`.
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` (UC-SEDIT-09, lane `sells-pest`) + `tests/js/sells-edicao-venda.test.ts` (regras da tela, lane `sells-v3-dominio-gate`).
- **Status: 🧪** _(nasce sem run.)_

---

## UC-SEDIT-10 · O alerta de dívida do cliente mostra o valor certo e não a chama de vencida
- **Persona:** Larissa abrindo uma venda pra corrigir — o aviso de que o cliente deve dinheiro tem que trazer o mesmo valor que o Blade e o extrato mostram. Um aviso 100× maior faz ela cobrar errado ou desconfiar da tela.
- **Por que existe:** smoke em produção 2026-10-02 (biz=1): a tela React mostrava 100× a dívida que o Blade mostrava na mesma venda. O payload re-parseava o texto já formatado em pt-BR, e a vírgula decimal sumia.
- **Aceite:** Dado um cliente cuja única venda está em aberto · Quando o payload `form` chega · Então `customer.dues_total` é igual à dívida calculada por `Util::getContactDue` (a mesma conta do Blade), nos casos **500,00**, **1.234,56** (com separador de milhar) e **0** (venda quitada — sem alerta) · E o alerta diz "Dívida total do cliente", na tela nova e na antiga, porque soma também o que vence hoje ou depois.
- **Âncora:** REGRA MESTRE valor ([`proibicoes.md`](../../../../memory/proibicoes.md) — parsing de número pt-BR, separador de milhar tem 3 dígitos) + `SDD-tela-venda-v1.0.md` §3.2 (incidente `num_uf`) + paridade com o Blade `sell.edit` (`customerDue`).
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` (UC-SEDIT-10, dataset com os 3 casos) — contato próprio criado no teste, dívida conferida antes pela mesma função do Blade. · o texto: `tests/Feature/Sells/SellsTelaDaVendaContratoTest.php` e `tests/js/sells-edit-divida-total.test.tsx`.
- **Status: 🧪** _(nasce sem run.)_

---

## UC-SEDIT-11 · Editar uma venda de reparo pela lista não apaga as datas do reparo
- **Persona:** Larissa corrigindo, pela lista de vendas, uma venda que nasceu como reparo.
- **Por que existe:** o `after_sale_saved` do Repair grava os campos de reparo só quando vêm no request, mas zerava a **entrega** (`repair_due_date`) e a **conclusão** (`repair_completed_on`) quando não vinham. A edição pela lista (esta tela e o `sell.edit` Blade) não manda campo de reparo nenhum — só o PDV de reparo (`/pos/{id}/edit?sub_type=repair`) manda. Achado em 2026-10-02 ao seguir com a venda de reparo na edição.
- **Aceite:** Dado uma venda de reparo com entrega e conclusão gravadas · Quando salva sem enviar esses campos · Então as duas datas ficam **iguais** (e um campo de reparo enviado, como o número de série, é gravado — prova que o hook rodou) · Quando o PDV de reparo envia as datas **vazias** · Então elas são limpas, como antes.
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` (UC-SEDIT-11, lane `sells-pest`).
- **Status: 🧪** _(nasce sem run.)_

---

## UC-SEDIT-12 · A edição de uma venda de reparo mostra e salva a seção Reparo
- **Persona:** Larissa corrigindo, pela lista de vendas, o aparelho, o status ou as datas de uma venda de reparo.
- **Por que existe:** reparo é um **tipo de venda** (decisão [W] 2026-10-01). O PDV React já tem a seção Reparo na criação (UC-S05/S06 do Sells/Create); a edição pela lista não tinha, e os campos de reparo só eram editáveis pelo PDV de reparo do módulo.
- **Regras:**
  - a seção aparece **só** na venda de reparo (`sub_type = repair`) com o módulo na assinatura; venda comum não muda;
  - as opções são as mesmas do PDV de reparo (status, marcas, aparelhos, modelos com checklist, garantias), escopadas pelo business;
  - os valores vêm do que está gravado; as datas vão cruas do banco ("AAAA-MM-DDTHH:mm") e voltam em ISO, sem passar pelo formato da empresa;
  - salvar manda os mesmos campos do PDV; data ou defeitos esvaziados vão vazios para limpar. Número de série, senha e padrão não limpam (o `ConvertEmptyStringsToNull` vira "" em null e o hook só grava não-nulos — o PDV Blade também não limpa).
- **Aceite:** Dado uma venda de reparo com status, série, entrega, defeitos e checklist gravados · Quando a tela pede o `form` · Então `reparo.valor` traz esses valores (entrega `2026-10-10T14:00`, defeitos em lista, checklist como objeto) e `reparo.opcoes` traz os status do próprio business · Dado uma venda comum · Então `reparo` é null.
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` (UC-SEDIT-12, lane `sells-pest`) + `tests/js/sells-reparo-venda.test.ts` (envio da edição, lane `sells-v3-dominio-gate`).
- **Status: 🧪** _(nasce sem run.)_

---

## Venda com nota ou pagamento trava itens e valores (US-SELL-072)

> **Âncora:** decisão [W] 2026-10-20, textual — *"Trava itens e valores após nota"*. Com nota
> fiscal válida na venda (NF-e/NFC-e autorizada ou em contingência, NFS-e emitida), itens, valores
> e cliente não se editam: cancela-se a nota antes. Com pagamento só os valores travam. Campos de
> texto seguem editáveis. Vale para o update desta tela e do Blade (os dois vão a
> `SellPosController@update`). VALOR: regra mestre — a trava só recusa, não calcula.
> Prova: `tests/Feature/Sells/SellsTravaAposNotaContratoTest.php` (lane `sells-pest`).

## UC-SEDIT-13 · Com nota, itens, valores e cliente não mudam
- **Aceite:** Dado uma venda com NF-e autorizada (ou NFS-e emitida) · Quando o update pede outra quantidade, ou outro cliente · Então volta "Venda com nota autorizada: cancele a nota para alterar itens e valores." e total, linhas e estoque ficam iguais.
- **Status: 🧪** _(nasce sem run.)_

## UC-SEDIT-14 · Com nota, a observação ainda se edita
- **Aceite:** Dado uma venda com NF-e autorizada · Quando só a observação muda (valores iguais) · Então a observação é gravada e total, linhas e estoque ficam iguais (não passa pelo recálculo).
- **Status: 🧪** _(nasce sem run.)_

## UC-SEDIT-15 · Nota cancelada não trava
- **Aceite:** Dado uma venda cuja NF-e foi cancelada · Quando a quantidade muda · Então o update grava a nova quantidade.
- **Status: 🧪** _(nasce sem run.)_

## UC-SEDIT-16 · Com pagamento, só os valores travam
- **Aceite:** Dado uma venda com pagamento registrado e sem nota · Quando a quantidade muda · Então volta "Venda com pagamento: valores não podem ser alterados; estorne o pagamento antes." e nada muda · Quando só a observação muda · Então ela é gravada e o total fica igual.
- **Status: 🧪** _(nasce sem run.)_

## UC-SEDIT-17 · Nota de outro business não trava esta venda
- **Aceite:** Dado uma NF-e autorizada do 2º business apontando para o mesmo `transaction_id` de uma venda do business 98 · Quando a quantidade muda · Então o update grava (Tier 0).
- **Status: 🧪** _(nasce sem run.)_

## UC-SEDIT-18 · Sem nota nem pagamento, a edição é a de antes
- **Aceite:** Dado uma venda de 2 × 50,00 = 100,00 sem nota nem pagamento · Quando a quantidade vai a 3 · Então o total fica 150,00 e o estoque cai de 8 para 7, como antes desta US.
- **Status: 🧪** _(nasce sem run.)_

## UC-SEDIT-19 · Item vendido em caixa continua em caixa depois de editar
- **Persona:** Larissa corrigindo uma venda que tem item vendido em caixa, fardo ou outra unidade com multiplicador.
- **Por que existe:** a tela React recebia a linha já convertida para a caixa (2 caixas, preço da caixa) e salvava sem dizer que era caixa. O servidor gravava **2 unidades** no lugar de 24, devolvia 22 ao estoque e tirava a unidade da linha. O total em dinheiro não mudava, então ninguém via.
- **Regras (VALOR e ESTOQUE — REGRA MESTRE):**
  - a linha manda de volta `sub_unit_id`, `product_unit_id` e `base_unit_multiplier`, como o form Blade (`sale_pos/product_row.blade.php`);
  - o multiplicador vai como **número**: o servidor divide por ele sem `num_uf`;
  - o edit converte preço e imposto para a caixa, mas não o desconto **fixo** (gravado por unidade base); a tela multiplica o desconto fixo pelo multiplicador, e o servidor divide de volta;
  - o nome da unidade aparece embaixo da quantidade.
- **Aceite:** Dado 24 unidades a 5,00 com 0,50 fixo/un de desconto (total 108,00), gravadas como 2 caixas de 12 · Quando o editor abre · Então a linha mostra 2 caixas a 60,00 com 6,00 de desconto · Quando salva sem mexer · Então linha, unidade, total (108,00) e estoque (76) ficam iguais · Quando muda para 3 caixas · Então a linha grava 36 unidades em caixa, o total vira 162,00 (= 108 + 54) e o estoque cai 12 (76 → 64).
- **Teste:** `tests/js/sells-edicao-venda.test.ts` (UC-SEDIT-19) + `tests/Feature/Sells/SellsEditContratoTest.php` (UC-SEDIT-19, lane `PHP / Pest (Sells · MySQL)`).
- **Status: 🧪** _(nasce sem run.)_

## UC-SEDIT-20 · Kit e adicional continuam na venda depois de editar
- **Persona:** Larissa corrigindo uma venda que tem um kit (combo) ou um item com adicional.
- **Por que existe:** as peças do kit e os adicionais são linhas filhas que a tela React não mostra, e ela salvava sem elas. O servidor apagava as peças (devolvendo-as ao estoque) e os adicionais, sem mudar o total.
- **Regras (VALOR e ESTOQUE — REGRA MESTRE):**
  - a linha do kit manda `product_type = combo` e a lista `combo` (linha, produto, variação, quantidade de cada peça), como `sale_pos/product_row.blade.php`;
  - kit sem mudança de quantidade devolve a quantidade gravada de cada peça; mudou, a peça vai na proporção (peças por kit × kits), com 4 casas;
  - adicional volta como está (`modifier`, `modifier_sell_line_id`, `modifier_quantity`, `modifier_price`, `modifier_set_id`, como `add_selected_modifiers.blade.php`); a quantidade do item com adicional fica travada na tela, com o aviso "Com adicional: a quantidade não muda aqui.";
  - as quantidades das filhas vão como número: o servidor não passa `num_uf` nelas;
  - o total por diferença (UC-SEDIT-09) soma os adicionais gravados no lado de antes, como já soma os enviados no lado de depois. Sem isso o adicional entrava duas vezes (66,00 virava 72,00) — pego pelo Pest deste caso.
- **Aceite:** Dado 2 kits a 30,00 (3 peças por kit, 6 gravadas) e um adicional de 2 × 3,00 (total 66,00, estoque da peça 94) · Quando o editor abre · Então a tela tem uma linha só, com o kit e as peças · Quando salva sem mexer · Então peças (6), adicional (2), total (66,00) e estoque (94) ficam iguais · Quando muda para 3 kits · Então as peças vão a 9, o total a 96,00 (= 66 + 30) e o estoque cai 3 (94 → 91) · E sem as filhas no envio (o defeito antigo) as peças somem e o estoque volta a 100.
- **Teste:** `tests/js/sells-edicao-venda.test.ts` + `tests/js/sells-edit-rascunho-jana.test.tsx` (UC-SEDIT-20) + `tests/Feature/Sells/SellsEditContratoTest.php` (UC-SEDIT-20, lane `PHP / Pest (Sells · MySQL)`).
- **Status: 🧪** _(nasce sem run.)_

## UC-SDUP-07 · O topo do rascunho duplicado mostra de qual venda veio
- **Persona:** vendedor que duplicou um pedido e abre o rascunho para conferir.
- **Aceite:** Dado a V-150 duplicada · Quando o rascunho abre na edição · Então o topo mostra "Duplicada de #V-150" com link para a origem; uma venda que não nasceu de duplicação não mostra nada. A origem vem da mesma empresa (o mesmo `origensDaDuplicacao` da lista e do drawer, UC-SDUP-04..06).
- **Âncora de contrato:** pedido P-035 (`Create.casos.md`). Preços da cópia: D-05, decidida em 2026-11-04 (tabela de hoje do cliente; ver UC-SDUP-12).
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-07 …`.
- **Status: ⬜** — contrato nasce neste PR (2026-10-29); veredito pendente da lane. É a primeira mudança de comportamento do `.tsx` desde 2026-10-03: o `last_run` sobe por ela.

---

## UC-SDUP-12 · O rascunho duplicado lista os itens que mudaram de preço
- **Persona:** vendedor que confere a cópia antes de finalizar.
- **Como usa:** abre o rascunho; um aviso no topo diz quais itens vieram com o preço da tabela de hoje, com o preço antigo e o novo.
- **Aceite:** Dado a cópia de uma venda cujo item foi de 20,00 para 25,00 pela tabela do cliente · Quando abro o rascunho · Então o topo lista esse item com 20,00 → 25,00; a venda de origem não mostra lista.
- **Âncora de contrato:** decisão D-05 (`Create.casos.md`) · `SellController::precosQueMudaramNaCopia`.
- **Teste:** `tests/Feature/Sells/SellsDuplicarContratoTest.php` (lane `PHP / Pest (Sells · MySQL)`) — `UC-SDUP-12 …`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog — achados sem teste ainda (prosa honesta, sem id)

- ~~**[BACKLOG] Desconto de linha aplicado duas vezes ao editar pela tela React**~~ → virou o **UC-SEDIT-09** (2026-10-02), com conserto e teste.

Itens medidos ao derivar os casos acima. **Não são UC** (nenhum teste os cita) e nenhum foi
corrigido — mexer em guard de venda é Tier 0, decisão [W].

- **Preparação da edição V3, 2026-10-30 (sem merge/ativação):** `AcessoEdicaoVenda`
  resolveu a venda por `business_id` antes do prazo e consultou devolução na mesma empresa.
  UC-SEDIT-01 foi ampliado para venda alheia recente e antiga (404 em ambas); UC-SEDIT-03
  ganhou controle positivo com devolução de outro business, sem bloquear a venda local.
  Os dois cenários passaram no CT100, banco `_test`, tenant fictício 98.
  Recibo completo e limites: `memory/sessions/2026-10-30-session-02-venda-v3-edicao.md`.
  Os status deste contrato não foram promovidos: o manifesto de main ainda precisa do run.
- **[BACKLOG]** O charter §Goals promete "Header h1 24px ... + stage FSM", mas o `headline`
  entrega `current_stage_key => null` fixo (`SellController@edit:2955`, comentado como "FSM ADR
  0143 (lazy)"). Contrato do charter à frente do código — pela precedência (`proibicoes.md`),
  corrigir o perdedor é ato de quem fechar esse item, não conserto silencioso aqui.

## UC-SEDIT-21 · Venda cancelada não volta a valer pela edição `[V0]` `[must]`
- **Fonte:** revisão de QA de 24/12/2026, a pedido de [W] ("Consertar e provar").
- **Aceite:** Dado uma venda cancelada · Quando salvo a edição dela como finalizada · Então é recusado, ela segue cancelada, o título segue cancelado e o saldo não muda.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-SEDIT-21`.
- **Regressão que defende:** venda valendo de novo, com a cobrança reaberta e o estoque sem baixar.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-CARNED-01 · Refazer as parcelas
- **Persona:** vendedora
- **Aceite:** Dado uma venda com carnê · Quando abre a edição · Então vê as parcelas, e só pede para refazer se marcar, começando pelas que faltam
- **Teste:** `tests/js/loja-editar-venda-com-carne.test.tsx`
- **Regressão que defende:** carnê apagado sem ninguém pedir
- **Status: ⬜** (contrato nasce neste PR)

## UC-CARNED-02 · O motivo da recusa
- **Persona:** vendedora
- **Aceite:** Dado a edição recusada · Então a mensagem do servidor aparece; erro de verdade segue como erro
- **Teste:** `tests/js/loja-editar-venda-com-carne.test.tsx`
- **Regressão que defende:** tela de erro no lugar do motivo
- **Status: ⬜** (contrato nasce neste PR)

## UC-SEDIT-22 · Salvar a edição de uma venda paga não apaga o pagamento `[V0]` `[must]`
- **Persona:** quem corrige uma observação ou endereço numa venda que já foi paga.
- **Aceite:** Dado uma venda de 60,00 paga · Quando salva a edição sem mexer no pagamento · Então o pagamento continua lá e a venda segue paga.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-SEDIT-22`.
- **Regressão que defende:** a tela não manda pagamento, e o servidor entendia que era para apagar os que existiam.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-23 · Saber quais vendas perderam pagamento pela edição `[V0]`
- **Persona:** quem cuida do sistema, antes de decidir o que acertar.
- **Aceite:** Dado uma venda que perdeu o pagamento ao salvar a edição e outra com o pagamento excluído pela tela · Quando roda `sells:pagamentos-apagados` · Então só a primeira aparece, com empresa, número e valor, sem cliente, e nada é gravado.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-SEDIT-23`.
- **Regressão que defende:** acertar venda no escuro, ou misturar exclusão feita de propósito.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-24 · Salvar a edição sem mexer não apaga o que a tela não mostra `[V0]` `[must]`
- **Persona:** quem corrige uma observação numa venda que tem entrega, atendente, despesa extra ou garantia no item.
- **Aceite:** Dado uma venda com todos os campos preenchidos, inclusive os que a tela não mostra · Quando abre e salva sem mexer · Então nenhuma coluna da venda nem do item muda, nem a garantia, o total e o estoque · E o campo mandado vazio de propósito é apagado · E vale para a tela aberta antes desta publicação.
- **Teste:** `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` — `UC-SEDIT-24` (compara a linha inteira do banco).
- **Regressão que defende:** campo ausente no envio virava nulo ou zero: entrega, mesa, atendente, embalagem, pontos, despesa extra (com o total cobrando a despesa que sumiu), observação e atendente do item, segunda unidade e garantia.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-25 · O orçamento salvo pela edição continua orçamento `[V0]` `[must]`
- **Persona:** vendedora que corrige um orçamento antes de o cliente aprovar.
- **Aceite:** Dado um orçamento ou uma proforma · Quando abre e salva sem mexer · Então continua orçamento ou proforma e na lista certa · E só vira rascunho quando a pessoa escolhe Rascunho.
- **Teste:** `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` + `tests/js/edicao-nao-inventa-valor.test.tsx` — `UC-SEDIT-25`.
- **Regressão que defende:** a tela lia o orçamento como rascunho e o devolvia assim, e ele sumia da lista de orçamentos.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-26 · Saber quais empresas usam os campos que a edição apagava `[V0]`
- **Persona:** quem cuida do sistema, antes de decidir o que recuperar.
- **Aceite:** Quando roda `sells:campos-da-edicao` · Então vê, por empresa, quantas vendas usam cada campo e quantas foram editadas desde 02/10/2026, sem venda, cliente nem valor, e nada é gravado.
- **Teste:** `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` — `UC-SEDIT-26`.
- **Regressão que defende:** procurar no escuro o que se perdeu.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-31 · Abrir e salvar sem mexer, com o usuário em inglês, não muda a venda `[V0]`
- **Persona:** empresa antiga, com o idioma do usuário em inglês e a tela em português.
- **Aceite:** Dado uma venda com observações e pagamento que alguém escreveu · Quando abro a edição · Então os dados para gravar são os mesmos nos dois idiomas, sem traduzir o que foi escrito · E salvar sem mexer deixa a venda, os itens e os pagamentos iguais, campo a campo.
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` — `UC-SEDIT-31`.
- **Regressão que defende:** o texto mostrado na tela voltar no formulário e ser gravado no lugar do original.
- **Status: 🧪**

## UC-SEDIT-40 · Outra pessoa mudou a venda enquanto a tela estava aberta `[V0]`
- **Persona:** duas pessoas do balcão com a mesma venda aberta.
- **Aceite:** Dado que outra pessoa salvou a venda ou um item dela depois que eu abri · Quando salvo · Então sou avisado e nada é gravado · E, se eu confirmar, a minha vale · E pagamento ou etapa que andou no meio não conta · E a tela aberta antes desta publicação salva como sempre.
- **Teste:** `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` — `UC-SEDIT-40`.
- **Regressão que defende:** quem salva por último apagava, sem saber, o que o outro mudou.
- **Status: 🧪**

## UC-SEDIT-41 · Abrir e salvar a venda não empurra a data `[V0]` `[must]`
- **Persona:** quem corrige um item da venda de ontem à noite.
- **Aceite:** Dado uma venda das 22h40 do dia 20 · Quando abro e salvo três vezes sem mexer na data · Então ela continua às 22h40 do dia 20 · E a tela antiga (`?classico=1`) mostra a mesma data.
- **Teste:** `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` — `UC-SEDIT-41`.
- **Regressão que defende:** o campo vinha com 3 horas a mais e cada salvamento gravava a soma; a venda da noite ia para o dia seguinte. Listas e recibos seguem a ADR 0066.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-42 · O número de série digitado na venda fica guardado e volta na edição `[V0]` `[must]`
- **Persona:** quem vende aparelho e digita o IMEI no item.
- **Aceite:** Dado uma venda gravada com o número A1 no item · Quando abro para editar · Então A1 está no campo · E salvar sem mexer mantém, apagar apaga, e a tela aberta antes desta publicação não apaga a observação do item · E salvar com anexo, que troca a quebra de linha, não repete os números · E, com a regra `numero_de_serie` desligada, nada é ligado nem recusado · E o recibo, com a descrição ligada no modelo, mostra a série como texto.
- **Teste:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` + `tests/js/sells-edicao-venda.test.ts` — `UC-SEDIT-42`.
- **Regressão que defende:** as telas mandavam `imei_number`, nenhum código do servidor lia, e o número sumia sem aviso.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-43 · Com a regra ligada, a venda leva a peça registrada, e a mesma peça não é vendida duas vezes `[V0]` `[must]`
- **Persona:** a loja que controla peça por peça.
- **Aceite:** Dado A1 registrado no produto · Quando vendo com A1 · Então a peça aparece como vendida nesta venda · E outra venda com A1 é recusada dizendo em qual venda ela saiu, sem gravar venda nem mexer no saldo · E número não registrado só fica escrito · E peça de outra empresa ou de outro produto nunca é ligada · E o orçamento só liga ao virar venda, também pela API sem falar dos itens.
- **Teste:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` — `UC-SEDIT-43`.
- **Regressão que defende:** a ligação era feita à mão, depois, em Números de série.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-44 · Trocar o número no item troca a peça uma vez, e salvar sem mexer não troca nada `[V0]` `[must]`
- **Persona:** quem corrige a venda.
- **Aceite:** Dado um item com A1 e A2 · Quando troco A2 por A3 · Então A2 volta ao estoque e A3 sai · E salvar de novo não muda nada, e o saldo não anda · E mais números que peças é recusado · E peça que voltou e foi para outra venda continua na outra.
- **Teste:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` — `UC-SEDIT-44`.
- **Regressão que defende:** peça presa a um item que não a tem mais.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-45 · Cancelar ou excluir a venda, ou tirar o item, solta a peça uma vez `[V0]` `[must]`
- **Persona:** quem desfaz a venda.
- **Aceite:** Dado uma venda com A1 · Quando cancelo, excluo ou tiro o item · Então A1 volta a ficar livre · E desfazer de novo não tira A1 de quem a comprou depois.
- **Teste:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` — `UC-SEDIT-45`.
- **Regressão que defende:** a peça ficava como vendida numa venda que não existe mais.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-46 · Na venda com nota ou de acerto, o número de série não muda, e a tela diz por quê `[V0]` `[must]`
- **Persona:** quem abre uma venda já faturada para corrigir o número.
- **Aceite:** Dado uma venda com nota autorizada, ou de acerto de consignação · Quando abro para editar · Então o campo está fechado, com o motivo escrito · E o pedido que muda o número é recusado com o motivo, sem gravar nada · E sem mexer no número a observação da venda continua salvando · E vale com a regra `numero_de_serie` ligada ou desligada.
- **Teste:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` + `tests/js/sells-edit-serie-travada.test.tsx` — `UC-SEDIT-46`.
- **Regressão que defende:** a venda travada só grava os textos livres; o número digitado sumia e a tela dizia "salvo".
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-47 · A cópia da venda nasce sem o número da peça vendida `[V0]` `[must]`
- **Persona:** quem copia a venda para vender de novo ao mesmo cliente.
- **Aceite:** Dado a regra ligada e uma venda com A1 registrado e outras palavras na observação do item · Quando copio · Então a cópia fica com a observação sem A1, e a origem não muda · E número não registrado é copiado · E com a regra desligada a observação é copiada inteira.
- **Teste:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` — `UC-SEDIT-47`.
- **Regressão que defende:** a cópia levava o número da peça já vendida e era recusada ao virar venda.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-48 · Número que não está registrado avisa, sem impedir a venda `[V0]` `[must]`
- **Persona:** quem digita o número e erra um dígito.
- **Aceite:** Dado a regra ligada e um produto que pede série, ou já tem peça registrada · Quando a venda é gravada com um número que não está em Números de série · Então ela é gravada e a mensagem, em amarelo, diz qual número não foi achado · E salvar de novo sem mexer não repete o aviso · E observação sem dígito, outro produto e regra desligada não avisam.
- **Não avisa:** venda feita sem internet, venda pela API e "salvar e imprimir", que abre o recibo no lugar da mensagem.
- **Teste:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` — `UC-SEDIT-48`.
- **Regressão que defende:** o número errado passava calado e a peça certa seguia em estoque.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane `sells-pest`)

## UC-SEDIT-49 · A venda recusada mantém o que a pessoa digitou `[V0]` `[must]`
- **Persona:** quem corrige vários itens e erra um número.
- **Aceite:** Dado campos alterados na edição · Quando o servidor recusa e devolve a tela com o motivo · Então tudo o que foi digitado continua nos campos, e o arquivo escolhido também · E salvar de novo manda o texto digitado · E, se outra pessoa mudou a venda no meio, o aviso do UC-SEDIT-40 ainda aparece.
- **Teste:** `tests/js/sells-edit-recusa-mantem-o-digitado.test.tsx` — `UC-SEDIT-49`.
- **Regressão que defende:** a resposta vem sem o `form`, que chega depois; o formulário desmontava e era preenchido de novo com o que estava gravado.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane)

## UC-SEDIT-50 · A venda nova pede o número quando o produto já tem peça registrada `[V0]` `[must]`
- **Persona:** a loja que registrou as peças e não marcou "controla série" no cadastro.
- **Aceite:** Dado a regra ligada e um produto com peça em Números de série · Quando ele entra na venda nova · Então a linha mostra o campo do número · E produto sem peça registrada, peça de outra empresa e regra desligada não mudam nada.
- **Teste:** `tests/Feature/Sells/NumeroDeSerieNaVendaTest.php` + `tests/js/loja-de-roupa-demonstracao.test.tsx` — `UC-SEDIT-50`.
- **Regressão que defende:** a venda gravava sem o número e sem aviso, e a peça seguia em estoque.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane)

## UC-SEDIT-51 · Descartar o rascunho devolve a venda gravada `[V0]`
- **Persona:** quem recuperou um rascunho antigo e desistiu dele.
- **Aceite:** Dado um rascunho recuperado · Quando clico em "Descartar rascunho" · Então os campos voltam ao que está gravado e o rascunho some · E, se a venda gravada não chegar, o digitado continua · E abrir a venda e sair sem mexer não guarda rascunho nem pergunta na próxima vez.
- **Teste:** `tests/js/sells-edit-descartar-rascunho.test.tsx` — `UC-SEDIT-51`.
- **Regressão que defende:** o botão sumia e os campos seguiam com o rascunho, que era guardado de novo meio segundo depois.
- **Status: ⬜** (contrato nasce neste PR; veredito pendente da lane)

## UC-SEDIT-52 · Salvar sem trocar a data mantém os segundos, e meio prazo não vira o do cadastro `[must]`
- **Persona:** quem corrige uma observação e salva.
- **Aceite:** Dado uma venda gravada às 09:41:27 · Quando abro e salvo sem trocar a data · Então ela continua às 09:41:27 · E trocar a data grava a que escolhi · E o mesmo vale para a compra, o pedido de compra, a transferência e o pagamento · E, se o envio trouxer só o número ou só o tipo do prazo, o outro é o já gravado, não o do cadastro do cliente.
- **Teste:** `tests/Feature/Sells/EdicaoMantemOQueNaoVeioTest.php` — `UC-SEDIT-52`.
- **Regressão que defende:** cada salvamento zerava os segundos e contava como mudança de data.
- **Status: 🧪**

## UC-SEDIT-53 · A chave secreta de cartão da empresa não vai para o navegador `[T0]` `[must]`
- **Persona:** a vendedora que só abre uma venda para corrigir.
- **Aceite:** Dado uma empresa com a chave secreta do Stripe e a do Razorpay gravadas · Quando abro a edição ou o detalhe da venda · Então nenhuma das duas aparece na resposta, nem no formulário que chega depois, nem na edição antiga.
- **Teste:** `tests/Feature/Sells/ChaveSecretaForaDaVendaTest.php` — `UC-SEDIT-53`.
- **Regressão que defende:** o formulário levava as configurações do PDV inteiras na prop `posSettings`, que nenhuma tela usava.
- **Status: 🧪**

## UC-SEDIT-54 · A venda que não pode mais ser editada leva à lista, com o motivo `[must]`
- **Persona:** quem abre a edição por endereço digitado, favorito ou F5.
- **Aceite:** Dado uma venda fora do prazo, cancelada ou com devolução · Quando abro `/sells/{id}/edit`, `/sells/{id}/edit-v3` ou `/pos/{id}/edit` direto · Então caio na lista de vendas com o motivo escrito em português, com o número de dias. Se vim de outra tela, volto para ela com os filtros.
- **Regressão que defende:** a recusa voltava para a página anterior, que era a própria edição, e o navegador parava com erro de redirecionamento (visto em produção em 2027-01-01). O aviso do prazo saía como "após: days days".
- **Teste:** `tests/Feature/Sells/SellsEditContratoTest.php` — `UC-SEDIT-54`.
- **Status: 🧪**

## UC-SEDIT-55 · Corrigir a venda gravada com desconto maior que o valor grava o total certo `[V0]` `[must]`
- **Persona:** quem abre um orçamento antigo que não virou venda, e acerta o desconto.
- **Aceite:** Dado 213,90 em itens e R$ 500,00 de desconto gravado, com total zero · Quando o desconto vira R$ 10,00 · Então grava 203,90 · E 5093% gravado por engano, com total 203,01, corrigido para 5,093% grava 203,01; com duas peças em vez de três, grava 135,34 · E salvar sem mexer no valor guarda o total gravado.
- **E** a mesma conta vale na integração e no total que a Jana mostra antes de salvar.
- **E** a edição que não traz o desconto é recusada inteira, em vez de gravar a venda sem ele.
- **Conta à mão:** 3 × 71,30 = 213,90; menos 10,00 = 203,90; 213,90 × 0,94907 = 203,01; 142,60 × 0,94907 = 135,34.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` e `tests/Feature/Sells/SellsItemDaJanaContratoTest.php` — `UC-SEDIT-55`.
- **Regressão que defende:** a diferença entre o total gravado e a conta do desconto impossível era somada à venda corrigida: 490,00 no lugar de 203,90, e 11.086,04 no lugar de 203,01.
- **Status: 🧪**

## UC-SEDIT-56 · O Ctrl+Enter na edição salva o que está na tela `[V0]` `[must]`
- **Persona:** quem corrige uma venda pelo teclado.
- **Aceite:** Dado uma venda aberta para corrigir · Quando mudo quantidade e série e aperto Ctrl+Enter · Então vai tudo igual ao botão "Salvar venda" · E com uma janela aberta a tecla é da janela.
- **Teste:** `tests/js/sells-edit-atalho-de-gravar.test.tsx` — `UC-SEDIT-56`.
- **Status: 🧪**

## UC-SEDIT-57 · Corrigir a venda com desconto no item grava o total certo `[V0]` `[must]`
- **Persona:** quem corrige a quantidade ou o desconto de uma venda a prazo.
- **Fonte:** contagem no servidor, só leitura, 02/01/2027: vendas com desconto no item e total que não fecha com as linhas.
- **Aceite:** Dado 3 peças de 100,00 com 10% no item, total 270,00, gravadas pela venda nova ou pela venda da gráfica · Quando mudo para duas · Então grava 180,00 · E com quatro, 360,00; sem o desconto, 300,00; com 20%, 240,00; tirando o item, sai só o que ele custou.
- **E** salvar sem mexer guarda o total gravado, e o desconto geral, o frete e o imposto seguem valendo.
- **E** o desconto em R$ segue o que o total gravado conta: R$ 10,00 na linha inteira (venda nova) ou por peça (gráfica). Item novo ou com desconto mudado é por peça, como a tela mostra.
- **E** com vários itens, mexer em um não muda o que os outros custaram.
- **E** a Jana mostra o mesmo total antes de salvar.
- **E** a venda vinda de fora, com o total sem o desconto, e a linha que já tem o preço descontado, seguem a conta de sempre.
- **Conta à mão:** 2 × 100,00 × 0,90 = 180,00. Com 10% também na venda, 162,00.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` e `tests/Feature/Sells/SellsItemDaJanaContratoTest.php` — `UC-SEDIT-57`.
- **Regressão que defende:** a diferença era feita sobre o preço cheio da linha: três viram duas gravava 170,00, e tirar o desconto deixava 270,00.
- **Status: 🧪**

## UC-SEDIT-58 · A tela antiga e a integração não mudam o total de quem só abriu e salvou `[V0]` `[must]`
- **Persona:** quem edita pelo PDV antigo, pela tela clássica ou por um programa ligado ao sistema.
- **Aceite:** Dado 3 peças de 100,00 com R$ 10,00 de desconto na linha inteira, total 290,00 · Quando salvo sem mexer · Então segue 290,00, e não 270,00 · E com duas peças, 190,00.
- **E** a linha que ficou com 5093% (era 5,093%, UC-VALC-09) guarda o total de 284,72, e com duas peças vai a 189,81. A linha volta com o preço e o desconto como estavam gravados.
- **E** mudando o desconto, vale a conta da tela: R$ 20,00 por peça, 240,00.
- **E** a tela que manda o preço cheio com o total já descontado segue valendo o total dela.
- **Conta à mão:** 2 × 100,00 − 10,00 = 190,00; 200,00 × 0,94907 = 189,81.
- **Teste:** `tests/Feature/Sells/QaVendasCasosTest.php` — `UC-SEDIT-58`, cada caso pela tela antiga e pela integração.
- **Regressão que defende:** as duas liam o desconto da linha inteira como desconto por peça, e o percentual ao pé da letra.
- **Status: 🧪**

---

## Trilha do tempo
- 2027-01-02 · [W+C] +UC-SEDIT-57 e 58: o total da edição conta o desconto do item, em toda tela e na integração. O que a tela manda não muda.
- 2027-01-02 · [W+C] +UC-SEDIT-56: o atalho usa a mesma peça da venda nova (`useAtalhoGravar`). O que vai no envio não muda.
- 2027-01-01 · [W+C] +UC-SEDIT-55: o total da edição quando o desconto gravado não cabe na venda. Com desconto que cabe, a conta é a mesma.
- 2027-01-01 · [W+C] +UC-SEDIT-54: a recusa de abrir a edição vai para a lista em vez de voltar para si mesma. O 422 do caminho Inertia (UC-SEDIT-03 e 04) não muda.
- 2026-12-31 · [W+C] +UC-SEDIT-53: a prop `posSettings` saiu do formulário e do tipo da tela. Nenhum outro UC muda.
- 2026-12-30 (UTC) · [W+C] revalidação G-6: #13526 passou à busca de produto o nome dos campos da empresa (UC-V459); nenhum UC da edição muda. Prova: lane sells-pest do #13662.
- 2026-12-28 · [CC] +UC-SEDIT-52: os segundos da data e o par do prazo ficam ao salvar.
- 2026-12-29 · [W+C] +UC-SEDIT-51: "Descartar rascunho" devolve a venda gravada, e só a venda mexida guarda rascunho.
- 2026-12-29 · [W+C] +UC-SEDIT-49 e 50. UC-SEDIT-46 passa a valer também com a regra desligada: o texto do item se perdia do mesmo jeito. O campo do número e o do desconto ganham largura mínima; em tela estreita a tabela rola. Na tela antiga, a venda que veio de pedido mostra a observação dela, não a do pedido.
- 2026-12-28 · [CC] +UC-SEDIT-46 a 48: número travado com nota ou acerto, cópia sem o número da peça e aviso de número não registrado, só com a regra ligada. UC-SEDIT-42 e 43 ganham o anexo e a API.
- 2026-12-28 · [CC] +UC-SEDIT-42 a 45: o número de série do item é guardado e, com a regra ligada, acompanha a peça. O campo do item mostra a observação gravada e aceita mais de uma linha. UC-SEDIT-01 a 41 não mudam.
- 2026-12-28 · [CC] +UC-SEDIT-41: a data da venda não muda ao salvar.
- 2026-12-25 · [CC] +UC-SEDIT-24, 25 e 26: o servidor mantém o que o envio não traz, o orçamento continua orçamento, e a medida por empresa. `last_run` → 2026-12-25 (G-6).
- 2026-12-24 · [CC] +UC-CARNED-01 e 02: venda com carnê pede para refazer as parcelas quando o total muda, e a recusa mostra o motivo. Servidor em UC-VLOJ-597 a 603. `last_run` 2026-12-17 → 2026-12-24 (G-6).
- 2026-12-06 · [CL] revalidação G-6 (lote ux-vendas): o aviso de anexo acima de 5 MB saiu do `window.alert` para mensagem no próprio campo (`role="alert"` + `aria-describedby`). O limite de 5 MB e o envio não mudam — nenhum UC desta tela muda. Não toca cálculo de valor nem estoque. A pergunta "recuperar rascunho" segue no `window.confirm` de propósito: tela Tier 0, fora deste lote de baixo risco.
