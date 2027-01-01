---
id: modules-crm-pages-crm-leads-index-casos
casos: Crm · Leads · /crm/leads
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a lista de leads mostra contatos em prospecção com celular, e-mail e documento. Errar o escopo vaza contato de outro negócio ou de colega que não devia ver; errar o desvio Inertia × DataTables entrega JSON cru no lugar da tela.
owner: wagner
last_run: "2026-12-29"
last_run_nota: "2026-12-29: excluir lead pela lista nova — item \"Excluir\" na coluna Ação + diálogo de confirmação com o nome; soft delete (lixeira), sem cascata; recusa por rota sem permissão e 404 cross-tenant; mesma rota leads.destroy da tela clássica, agora respondendo redirect ao Inertia; prop nova podeExcluir (UC-CRMLD-27, [T0]). 2026-12-29: textos da ficha e da edição em português (UC-CRMLD-26, só tradução). salvar a edição abre a ficha como página inteira e a mensagem de criar/editar aparece (UC-CRMLD-25, só servidor). 2026-12-25: recusar lead sem contato ou repetido só com \"Não repetir contato\" ligado; desligado, cria e avisa (UC-CRMLD-21, só servidor). 2026-12-24: lead sem contato, sem permissão e repetido (só servidor). 2026-12-14 onda F de usabilidade (só apresentação): contador de filtros ligados, vazio que diz o próximo passo (ou \"Limpar filtros\" com filtro), carga adiada com \"Tentar de novo\". Nenhuma prop mudou. 2026-11-30 Grupo 5 (PR #11630): \"Estágio de vida\" virou \"Etapa do funil\" (filtro), \"Etapa\" (coluna) e a janela de conversão; botões de 26px; a busca saiu do DataTable e foi para a barra (CrmBusca, mesma rota e mesmo q). Vitest do CRM verde (48). UCs relidos contra o diff: nenhum muda de comportamento. 2026-11-26 CRM-23/25: kanban dentro da tela (vista=kanban, prop kanban) e janela de conversão; postLifeStage e convertToCustomer passam a exigir lead visível (leadQuery) e estágio do negócio — UC-CRMLD-15/16/17 novos; UCs 01-14 relidos, o 07 (lead_view=kanban na Blade) segue igual. 2026-11-25 CRM-20/21/22/26: Leads na forma do protótipo (filtros recolhíveis, contador, Ação, selos, gaveta 480px) + UC-CRMLD-14 (Tipo e campos personalizados no payload); UCs 01-13 relidos contra o diff, nenhum muda. 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff. Também 2026-11-25 CRM-03: portais no .cockpit, nenhum UC muda. Antes: 2026-10-06 thread Crm/09: UC-CRMLD-11..13 novos; LeadController (edit/update/destroy) mudou. Lane verticais-pest no branch do #8756 (run 37451383426): UC-CRMLD-11, 12 e 13 ✓, 268 passed · 1620 assertions; as 2 falhas (UC-CRMACO-20, UC-SANEG-14) já falham no push de main 211b51697c (run 37382355413)."
last_run_ci: "_pendente_ — o trio nasce na thread Crm/02. O veredito por UC entra no manifesto quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Leads (`/crm/leads`)

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10558). Nada do
> comportamento coberto pelos UCs mudou. Lane `PHP / Pest (Verticais · MySQL)` disparada no branch, run
> [42224015385](https://github.com/wagnerra23/oimpresso.com/actions/runs/42224015385): `CrmLeadsContratoTest` 13 testes, 109 asserções, 0 skipped (verde).

> **Âncora:** o [charter](Index.charter.md) (Goals e Anti-hooks), a ficha da thread Crm/02 (lista
> + show em drawer PT-02) e as permissões que a tela Blade já exigia
> (`crm.access_all_leads` / `crm.access_own_leads`). Os UCs não derivam do `.tsx`.

---

## UC-CRMLD-01 · A lista responde em Inertia · `must`

**Dado** que tenho `crm.access_all_leads`
**Quando** abro `/crm/leads`
**Então** recebo Inertia `Crm/Leads/Index`, não a view `crm::lead.index`.

Status: 🧪

---

## UC-CRMLD-02 · Visita Inertia não vira JSON do DataTables · `must`

**Dado** que o browser manda `X-Inertia` e `X-Requested-With` juntos
**Quando** a tela pede a lista
**Então** recebe a prop `leads` — e um ajax **sem** `X-Inertia` (o da tela clássica) continua
recebendo o JSON do DataTables.

Status: 🧪

---

## UC-CRMLD-03 · Lead de outro negócio não aparece · `must` `[T0]`

**Dado** um lead no meu negócio e outro em outro negócio
**Quando** abro a lista
**Então** vejo o meu e não vejo o do outro negócio.

Status: 🧪

---

## UC-CRMLD-04 · Quem só vê os próprios vê só os atribuídos a ele · `must`

**Dado** que tenho só `crm.access_own_leads`
**Quando** abro a lista
**Então** vejo os leads atribuídos a mim e não os do colega — e quem tem `crm.access_all_leads`
vê o do colega.

Status: 🧪

---

## UC-CRMLD-05 · Sem permissão é barrado · `must`

**Dado** um usuário sem nenhuma das duas permissões
**Quando** abre `/crm/leads`
**Então** recebe 403 — e o mesmo teste prova que quem tem a permissão recebe 200.

Status: 🧪

---

## UC-CRMLD-06 · O drawer só abre lead do escopo da lista · `must` `[T0]`

**Dado** um lead meu, um lead de outro negócio e um contato do meu negócio que é cliente
**Quando** peço o detalhe de cada um (`?lead=ID`)
**Então** recebo o meu lead, e `null` para o de outro negócio e para o cliente.

Status: 🧪

---

## UC-CRMLD-07 · `?classico=1` e o kanban devolvem a tela Blade · `should`

**Dado** que a tela Blade segue disponível para quem pede
**Quando** abro `/crm/leads?classico=1` ou `/crm/leads?lead_view=kanban`
**Então** recebo a view `crm::lead.index`.

Status: 🧪

---

> **Thread Crm/06 — formulário de lead.** Âncora: D2 ([W] 2026-10-01, *"o form de lead reusa
> `Cliente/Create`"*) e os campos que a tela Blade (`contact.create` com `types = lead`) já
> pedia: fonte, estágio de vida e atribuído a. O store é o mesmo `LeadController@store`.

## UC-CRMLD-08 · "Adicionar" abre o Cliente/Create em modo lead · `must` `[T0]`

**Dado** que tenho `crm.access_all_leads` e há fonte e usuário no meu negócio e no vizinho
**Quando** abro `/crm/leads/create`
**Então** recebo Inertia `Cliente/Create` com tipo `lead`, título "Novo lead" e destino
`/crm/leads`; e as opções de fonte e de atribuído trazem só as do meu negócio.

Status: 🧪

---

## UC-CRMLD-09 · Salvar grava lead com fonte, estágio e atribuído · `must`

**Dado** o formulário de lead preenchido com nome, fonte, estágio e atribuído
**Quando** salvo
**Então** o contato é gravado no meu negócio com `type = lead` (mesmo que o payload diga
outro tipo), com a fonte, o estágio e o atribuído escolhidos, e volto para `/crm/leads`.
Sem nome, o campo acusa erro.

Status: 🧪

---

## UC-CRMLD-10 · Atribuído, fonte e estágio de outro negócio não entram · `must` `[T0]`

**Dado** um payload com usuário, fonte e estágio de outro negócio
**Quando** salvo o lead
**Então** o lead é gravado no meu negócio sem atribuído, sem fonte e sem estágio.

Status: 🧪

---

## UC-CRMLD-11 · "Editar" abre o Cliente/Edit em modo lead · `must` `[T0]`

**Dado** um lead do meu negócio, um cliente do meu negócio e um lead de outro negócio
**Quando** abro `/crm/leads/{id}/edit`
**Então** para o lead recebo Inertia `Cliente/Edit` com tipo `lead`, o nome no primeiro campo,
o atribuído atual, título "Editar lead" e destino `/crm/leads/{id}`; para o cliente e para o
lead de fora, 404.

Status: 🧪

---

## UC-CRMLD-12 · Salvar a edição grava o nome inteiro e só opções do meu negócio · `must` `[T0]`

**Dado** o formulário de edição com nome em partes (nome + sobrenome), fonte e atribuído de
outro negócio e estágio do meu
**Quando** salvo
**Então** o `name` vira as partes juntas, o tipo segue `lead`, o estágio é gravado, a fonte de
fora não entra e o usuário de fora não é atribuído; volto para a ficha do lead.

Status: 🧪

---

## UC-CRMLD-13 · Editar ou excluir pelo id não alcança cliente nem lead de fora · `must` `[T0]`

**Dado** um lead de outro negócio e um cliente do meu
**Quando** tento salvar o lead de fora, ou excluir qualquer um dos dois pela rota de leads
**Então** salvar dá 404 e o nome não muda; excluir responde sem sucesso e os dois seguem lá.
O meu próprio lead sai pela mesma rota.

Status: 🧪

## UC-CRMLD-14 · Lista e gaveta trazem Tipo e os campos personalizados · `should`

**Dado** um lead pessoa jurídica com os dois primeiros campos personalizados preenchidos
**Quando** abro a lista e a gaveta desse lead
**Então** a linha e a gaveta trazem "PJ" e os dois valores, e a tela recebe o rótulo que o negócio
deu a esses campos (ou o rótulo padrão). Lead pessoa física sai "PF".
Âncora: pendências CRM-22 e CRM-26 — no protótipo são "Pessoa de contato", "Interesse" e "Tipo";
na Blade, as colunas `custom_field_1/2` com o rótulo do negócio.

Status: 🧪

## UC-CRMLD-15 · O kanban traz os leads da lista, sem página, com o estágio · `should`

**Dado** leads do meu negócio, um deles num estágio de vida, e um lead de outro negócio
**Quando** abro a vista Kanban da tela
**Então** recebo todos os leads da mesma consulta da lista, cada um com o id do estágio, e nenhum de
outro negócio. Fora da vista Kanban esse conjunto não é calculado.
Âncora: pendência CRM-23; a Blade montava o quadro com `lead_view=kanban` sobre a mesma consulta.

Status: 🧪

## UC-CRMLD-16 · Arrastar muda o estágio só de lead que vejo, para estágio do meu negócio · `must`

**Dado** que só vejo os meus leads
**Quando** movo um lead meu para um estágio do meu negócio
**Então** o estágio muda. Estágio de outro negócio é recusado (422); lead de colega ou de outro
negócio não é encontrado (404), e nada muda neles.
Âncora: pendência CRM-23 e a regra de escopo da lista (UC-CRMLD-03/04).

Status: 🧪

## UC-CRMLD-17 · Converter só alcança lead que vejo · `must`

**Dado** um lead meu e um lead de outro negócio
**Quando** converto o meu
**Então** ele passa a cliente; convertê-lo de novo, ou converter o de outro negócio, dá 404.
Âncora: pendência CRM-25; a conversão da Blade (`lead/{id}/convert`).

Status: 🧪

---

## UC-CRMLD-18 · Lista vazia com filtro tem saída · `should`

**Dado** o filtro de etapa ligado e nenhum lead
**Quando** clico "Limpar filtros"
**Então** a tela volta para `/crm/leads` sem os filtros (a vista Lista/Kanban fica).

Status: 🧪 — `tests/js/crm-onda-f-usabilidade.test.tsx` verde no vitest local em 2026-12-14 (13/13); o veredito do CI entra no manifesto quando o job Frontend rodar no PR.

---

## UC-CRMLD-19 · Lead sem telefone e sem e-mail, com a recusa ligada · `must`

Com "Não repetir contato" ligado, lead sem telefone e sem e-mail é recusado; o telefone fixo basta.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-CRMLD-19 · com "Não repetir contato" ligado, lead sem telefone e sem e-mail é recusado; o telefone fixo basta`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMLD-20 · Telefone repetido no lead, com a recusa ligada · `must`

Ligado, o mesmo telefone duas vezes no lead avisa e não grava o segundo.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-CRMLD-20 · ligado, o mesmo telefone duas vezes no lead avisa e não grava o segundo`.

Status: 🧪 — verde em MySQL local em 2026-12-24; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMLD-21 · Com a recusa desligada, o lead entra e avisa · `must`

Desligado, o lead sem contato ou com telefone repetido é criado como antes, e quem criou lê o aviso.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-CRMLD-21 · desligado, o lead sem contato ou com telefone repetido é criado como antes, e quem criou lê o aviso`.

Status: 🧪 — verde em MySQL local em 2026-12-25; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMLD-22 · Criar lead pede a permissão, na empresa que ligou · `must`

Com "Só cria contato e manda proposta quem tem a permissão" ligado, quem não tem a permissão de leads não abre o cadastro nem grava. Desligado, continua como antes.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/ContatoNovoTest.php` — `UC-CRMLD-22 · criar lead só pede a permissão de leads na empresa que ligou; nas outras, continua como antes`.

Status: 🧪 — verde em MySQL local em 2026-12-25; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMLD-23 · Não repetir contato em qualquer tela · `must` [T0]

Com a função ligada, o cadastro completo e o rápido de cliente, de qualquer tela, pedem telefone ou e-mail e recusam o repetido na mesma empresa. Fornecedor fica de fora, contato da vizinha não conta, e na empresa que não ligou nada muda.

- **Teste:** `Modules/Crm/Tests/Feature/Vendas/PercursoDaDemonstracaoTest.php` — `UC-CRMLD-23 · com "Não repetir contato" ligado, o cadastro de cliente de qualquer tela segue a mesma regra; desligado, nada muda [T0]`.

Status: 🧪 — verde em MySQL local em 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMLD-24 · Lead sem celular é salvo · `must`

**Dado** um lead só com e-mail
**Quando** salvo o cadastro com o celular em branco, ou apago o celular na edição
**Então** o lead é gravado com o celular vazio, em vez de "algo deu errado".

- **Teste:** `Modules/Crm/Tests/Feature/CrmLeadsContratoTest.php` — `UC-CRMLD-24 · lead sem celular é salvo, e apagar o celular na edição também`.

Status: 🧪 — 2026-12-28; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMLD-25 · Depois de salvar, a ficha abre como página e a mensagem aparece · `must`

**Dado** um lead aberto na edição
**Quando** salvo
**Então** a ficha abre como página inteira, com "salvo com sucesso", e não dentro de uma janela com um aviso vermelho vazio.
**E** ao criar um lead, a lista mostra a mensagem de sucesso; com contato repetido, ela sai como atenção.

- **Teste:** `Modules/Crm/Tests/Feature/CrmLeadsContratoTest.php` — `UC-CRMLD-25 · salvar a edição abre a ficha como página inteira, com a mensagem de sucesso; criar também mostra a mensagem`.

Status: 🧪 — 2026-12-29; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMLD-26 · Ficha e edição do lead em português · `should`

**Dado** quem usa o sistema em português
**Quando** abre a ficha ou a edição de um lead
**Então** lê "Exibir lead" e "Documentos e notas" na ficha e "Lead" na edição, nunca "Conduzir", "Conduz" ou texto em inglês; "Leads", "Categoria de acompanhamento" e "Comissões" seguem traduzidos, embora as abas do módulo não apareçam mais na ficha (#13848).

- **Teste:** `Modules/Crm/Tests/Feature/CrmLeadsContratoTest.php` — `UC-CRMLD-26 · a ficha e a edição do lead falam português: "Lead", não "Conduzir", e nada em inglês no menu`.

Status: 🧪 — 2026-12-29; o veredito do CI entra no manifesto quando a lane rodar no PR.

---

## UC-CRMLD-27 · Excluir lead pela lista (lixeira, escopo, permissão) · `must` `[T0]`

**Dado** um lead na lista nova e quem pode ver leads
**Quando** escolho "Excluir" na coluna Ação e confirmo no diálogo (que mostra o nome do lead)
**Então** o lead vai para a lixeira (soft delete) e a lista recarrega; os acompanhamentos e as propostas ligados a ele continuam (sem cascata).
**E** a tela só oferece "Excluir" quando o servidor manda `podeExcluir`.
**E** quem não tem permissão de leads é recusado na própria rota (403), não só no botão.
**E** o id de exclusão não alcança lead de outro negócio nem contato que não é lead; nada é excluído, e a tela avisa (erro de validação que o `onError` mostra, não a tela de erro do Inertia).
**E** se o lead já foi excluído por um colega (concorrência), o mesmo caminho avisa e a lista recarrega — sem tela de erro.

Mesma rota (`leads.destroy`) e mesmo escopo da exclusão que a tela clássica já usava (UC-CRMLD-13, que cobre o JSON clássico); aqui o caminho é o redirect do Inertia.

- **Teste:** `Modules/Crm/Tests/Feature/CrmLeadsContratoTest.php` — `UC-CRMLD-27 · a lista nova exclui meu lead para a lixeira, barra sem permissão e não alcança outro negócio [T0]`.

Status: 🧪 — 2026-12-29; o veredito do CI entra no manifesto quando a lane rodar no PR.
