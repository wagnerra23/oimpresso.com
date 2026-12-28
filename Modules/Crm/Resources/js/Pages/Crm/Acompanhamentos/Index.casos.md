---
id: modules-crm-pages-crm-acompanhamentos-index-casos
casos: Crm · Acompanhamentos · /crm/follow-ups
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a agenda comercial mostra compromissos de clientes e leads. Errar o escopo vaza agenda de outro negócio ou de colega que não devia ver; errar o desvio Inertia × DataTables entrega JSON cru no lugar da tela.
owner: wagner
last_run: "2026-12-14"
last_run_nota: "2026-12-14 onda F de usabilidade (só apresentação): contador de filtros ligados, vazio que diz o próximo passo (ou \"Limpar filtros\"), carga adiada com \"Tentar de novo\". Nenhuma prop nem rota mudou; UCs relidos contra o diff, nenhum muda. 2026-11-30 Grupo 5 (PR #11630): botões de 26px, a busca saiu do DataTable e foi para a barra (CrmBusca, mesma rota e mesmo q) e o SubNav perdeu a barra de rolagem vertical. Vitest do CRM verde (48). UCs relidos contra o diff: nenhum muda de comportamento. 2026-11-26 CRM-30: aba Garantia e janela de abrir chamado (UC-CRMACO-25/26, novos); os UCs anteriores não mudam, a lista e o rodapé seguem iguais fora da aba. 2026-11-25 CRM-03: gavetas, janelas e menus montam no .cockpit (prop container) — nenhum UC muda de comportamento; UCs relidos contra o diff. 2026-11-25 CRM-33: gaveta do acompanhamento na forma do protótipo (480px, seções em caixa alta, Informação adicional); nenhum UC muda. 2026-11-25 CRM-10/11: cabeçalho único do CRM (título, contexto, selo, Adicionar lead) e barra de abas — nenhum UC muda de comportamento; UCs relidos contra o diff."
last_run_ci: "_pendente_ — o trio nasce na thread Crm/03. O veredito por UC entra no manifesto quando a lane verticais-pest rodar; até lá o Status é 🧪."
---

# Casos de Uso & Aceite — Crm · Acompanhamentos (`/crm/follow-ups`)

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10558). Nada do
> comportamento coberto pelos UCs mudou. Lane `PHP / Pest (Verticais · MySQL)` disparada no branch, run
> [42224015385](https://github.com/wagnerra23/oimpresso.com/actions/runs/42224015385): `CrmAcompanhamentosContratoTest` 21 testes, 135 asserções · `CrmRegistroEscopoTest` 3 testes, 15 asserções, 0 skipped (verde).

> **Âncora:** o [charter](Index.charter.md) (Goals e Anti-hooks), o SPEC do Crm §0 ("Follow-up
> agendado — funcional") e as permissões que a tela Blade já exigia
> (`crm.access_all_schedule` / `crm.access_own_schedule`). Os UCs não derivam do `.tsx`.

---

## UC-CRMACO-01 · A lista responde em Inertia · `must`

**Dado** que tenho `crm.access_all_schedule`
**Quando** abro `/crm/follow-ups`
**Então** recebo Inertia `Crm/Acompanhamentos/Index`, não a view `crm::schedule.index`.

Status: 🧪

---

## UC-CRMACO-02 · Visita Inertia não vira JSON do DataTables · `must`

**Dado** que o browser manda `X-Inertia` e `X-Requested-With` juntos
**Quando** a tela pede a lista
**Então** recebe a prop `acompanhamentos` — e um ajax **sem** `X-Inertia` (o da tela clássica)
continua recebendo o JSON do DataTables.

Status: 🧪

---

## UC-CRMACO-03 · Acompanhamento de outro negócio não aparece · `must` `[T0]`

**Dado** um acompanhamento no meu negócio e outro em outro negócio
**Quando** abro a lista
**Então** vejo o meu e não vejo o do outro negócio.

Status: 🧪

---

## UC-CRMACO-04 · Quem só vê os próprios vê só os atribuídos a ele · `must`

**Dado** que tenho só `crm.access_own_schedule`
**Quando** abro a lista
**Então** vejo os acompanhamentos atribuídos a mim e não os do colega — e quem tem
`crm.access_all_schedule` vê o do colega.

Status: 🧪

---

## UC-CRMACO-05 · Sem permissão é barrado · `must`

**Dado** um usuário sem nenhuma das duas permissões
**Quando** abre `/crm/follow-ups`
**Então** recebe 403 — e o mesmo teste prova que quem tem a permissão recebe 200.

Status: 🧪

---

## UC-CRMACO-06 · A aba recorrente lista só os recorrentes · `should`

**Dado** um acompanhamento avulso e um recorrente
**Quando** abro a aba "Acompanhamento recorrente"
**Então** vejo só o recorrente, e a aba principal não mostra o recorrente.

Status: 🧪

---

## UC-CRMACO-07 · `?classico=1` devolve a tela Blade · `should`

**Dado** que a escrita ainda vive nos modais da Blade
**Quando** abro `/crm/follow-ups?classico=1`
**Então** recebo a view `crm::schedule.index`.

Status: 🧪

---

## Escrita (thread Crm/07, PR-a)

> **Âncora:** SPEC do Crm §0 ("Follow-up agendado — funcional"), o modal "Adicionar
> acompanhamento" do protótipo (`crm-blade.jsx` → `TelaAcompanhamentos`) e as regras que o
> `ScheduleController` já aplicava na Blade (escopo por `business_id`, "só os meus").
> O modal grava pelas MESMAS rotas (`store`/`update`/`destroy`); nenhum endpoint novo.

## UC-CRMACO-08 · Adicionar grava no meu negócio · `must`

**Dado** que tenho `crm.access_all_schedule` e um contato do meu negócio
**Quando** salvo o modal "Adicionar acompanhamento" com as datas do campo de data e hora
**Então** o acompanhamento fica gravado no meu negócio, com o início que escolhi e atribuído a quem marquei.

Status: 🧪

---

## UC-CRMACO-09 · Editar altera, mas não troca o negócio · `must` `[T0]`

**Dado** um acompanhamento do meu negócio
**Quando** salvo o modal "Editar acompanhamento" — mesmo que o pedido traga outro `business_id`
**Então** o título muda e o acompanhamento continua no meu negócio.

Status: 🧪

---

## UC-CRMACO-10 · Acompanhamento de outro negócio não se edita nem se exclui · `must` `[T0]`

**Dado** um acompanhamento de outro negócio
**Quando** tento editar ou excluir pelo id dele
**Então** recebo 404 nas duas ações e ele continua lá, sem alteração.

Status: 🧪

---

## UC-CRMACO-11 · Excluir remove o acompanhamento · `must`

**Dado** um acompanhamento do meu negócio
**Quando** confirmo "Excluir"
**Então** ele sai do banco e da lista.

Status: 🧪

---

## UC-CRMACO-12 · Contato de outro negócio é recusado · `must` `[T0]`

**Dado** um contato que pertence a outro negócio
**Quando** tento adicionar um acompanhamento para ele
**Então** recebo erro de validação em `contact_id` e nada é gravado — e o mesmo vale para atribuir a um usuário de outro negócio (`user_id`).

Status: 🧪

---

## UC-CRMACO-13 · A linha traz os valores do modal de edição · `should`

**Dado** um acompanhamento na lista
**Quando** abro "Editar"
**Então** o modal já vem com atribuídos, tipo e datas (início em formato de campo de data e hora).

Status: 🧪

---

## Escrita (thread Crm/07, PR-b)

> **Âncora:** SPEC do Crm §0 ("Follow-up agendado — funcional") e as telas Blade
> `crm::schedule.create_recursive_follow_up` e `crm::schedule_log.create`, com as regras que o
> `store`/`update` do `ScheduleController` e o `store` do `ScheduleLogController` já aplicavam
> (escopo por `business_id`). Nenhum endpoint novo.

## UC-CRMACO-14 · Adicionar recorrente grava no meu negócio · `must`

**Dado** que tenho `crm.access_all_schedule`
**Quando** salvo o modal "Adicionar acompanhamento recorrente" com "acompanhamento por" e "em dias"
**Então** o acompanhamento fica gravado no meu negócio, marcado como recorrente, com os dias e o critério escolhidos e sem datas.

Status: 🧪

---

## UC-CRMACO-15 · Editar recorrente altera e não troca o negócio · `must` `[T0]`

**Dado** um acompanhamento recorrente do meu negócio
**Quando** salvo o modal "Editar acompanhamento recorrente" — mesmo que o pedido traga outro `business_id`
**Então** o título e os dias mudam, ele continua recorrente e continua no meu negócio.

Status: 🧪

---

## UC-CRMACO-16 · Adicionar registro grava o log e o status · `must`

**Dado** um acompanhamento do meu negócio
**Quando** salvo "Adicionar registro" com as datas do campo de data e hora e um status
**Então** o registro fica gravado com o início que escolhi, e o acompanhamento passa ao status escolhido.

Status: 🧪

---

## UC-CRMACO-17 · Registro em acompanhamento de outro negócio é recusado · `must` `[T0]`

**Dado** um acompanhamento de outro negócio
**Quando** tento adicionar um registro pelo id dele
**Então** recebo 404 (como em editar e excluir), nenhum registro é gravado e o status dele não muda.

Status: 🧪

## UC-CRMACO-18 · Antecipado só aceita contato, usuário e fatura do negócio · `must` `[T0]`

**Dado** um acompanhamento antecipado (`follow_ups[<contato>][user_id][]`, `[invoices][]`)
**Quando** algum contato, usuário atribuído ou fatura é de outro negócio
**Então** o servidor recusa com erro no campo e nada é gravado. Com os do meu negócio, grava no meu
negócio e troca `{customer_name}` pelo nome do **meu** contato.

> Antes, nada disso era validado: o contato de outro negócio entrava no título pelas etiquetas
> `{customer_name}`/`{invoice_numbers}`, e as faturas dele eram vinculadas ao acompanhamento
> (pendente 2 do `_saida-07`). O `CrmUtil` também filtra contato e faturas pelo negócio, como
> segunda linha que vale para o comando recorrente.

Status: 🧪

## UC-CRMACO-19 · O antecipado monta "Quem vai receber" na própria tela · `must` `[T0]`

**Dado** a tela de acompanhamentos
**Quando** clico em **Acompanhamento antecipado**, escolho o critério (status do pagamento, pedidos
ou nome) e peço **Próximo**
**Então** a lista "Quem vai receber" vem do `getFollowUpGroups` em JSON — uma linha por contato, com
as faturas dele e o atribuído padrão — e **só com contatos do meu negócio**. Salvar cria um
acompanhamento por linha, pelo mesmo `store`. A tela clássica segue recebendo o partial Blade.

> Âncora: protótipo `crm-blade-forms.jsx` → AntecipadoForm. A notificação do formulário Blade
> ficou fora deste modal (vai desligada) — registrado no `_saida-07c`; entrou depois, no UC-CRMACO-21.

Status: 🧪

## UC-CRMACO-20 · Rodapé por status e tipo, e drawer de detalhe com os registros · `should` `[T0]`

**Dado** a lista de acompanhamentos filtrada
**Então** o rodapé mostra o total e as contagens por status e por tipo **da consulta inteira**, não só
da página de 25
**E quando** clico numa linha, abre o drawer de detalhe (informações, descrição e os registros do
acompanhamento), com **Log de acompanhamento** e **Marcar concluído** no rodapé
**E** os registros de acompanhamento de outro negócio não abrem.

> Âncora: protótipo `crm-blade.jsx` → TelaAcompanhamentos (Rodape + Drawer). Registros em
> `GET /crm/follow-up-log?schedule_id=…&lista=1`; o modal Blade segue com o HTML. Pendente 2 do
> `_saida-03`.

Status: 🧪

## UC-CRMACO-21 · O antecipado envia notificação como a Blade · `should`

**Dado** o modal "Acompanhamento antecipado" com a lista "Quem vai receber" montada
**Quando** marco **Enviar notificação**, escolho o canal (e-mail; o SMS saiu da tela porque o envio nunca existiu, auditoria Crm 2026-12-22 I-12), quanto antes e a unidade, e salvo
**Então** cada acompanhamento criado grava `allow_notification = 1` com o canal, o "antes" e a unidade
escolhidos
**E** sem marcar, grava com a notificação desligada.

> Âncora: Blade `crm::schedule.create_advance_follow_up` (bloco "Enviar notificação": e-mail marcado,
> 1 hora antes) e o `CrmUtil::addFollowUp`, que normaliza os mesmos campos dos outros modais.
> Pendente 2 do `_saida-07c`.

Status: 🧪

## UC-CRMACO-22 · Registro segue o escopo de quem vê só os próprios · `must`

**Dado** um vendedor que só pode ver os próprios acompanhamentos (`crm.access_own_schedule`)
**Quando** tenta adicionar, editar ou excluir registro em acompanhamento de um colega do mesmo negócio
**Então** recebe 403 e nada é gravado nem muda
**E** no acompanhamento dele mesmo (atribuído ou criado por ele) o registro grava
**E** quem pode ver todos (`crm.access_all_schedule`) registra no acompanhamento do colega.

> Âncora: decisão **D5** ([W] 2026-10-07, `prototipo-ui/cowork/Wagner/cowork-inbox/crm/playbook/_DECISOES-W-2026-10-07.md`:
> *"restringir: store respeita access_own_schedule (mesmo escopo da leitura); o dono decide pelo papel; sem config nova"*).
> O recorte é o da leitura de um acompanhamento em `ScheduleController@edit` (atribuído **ou** criado por mim).
> Achado do `_saida-07` (pendente 3). Teste: `Modules/Crm/Tests/Feature/CrmRegistroEscopoTest.php`.

Status: 🧪

## UC-CRMACO-23 · Editar ou excluir registro de outro negócio dá 404 · `must` `[T0]`

**Dado** um registro num acompanhamento de outro negócio
**Quando** tento editá-lo (mesmo sem trocar o status) ou excluí-lo
**Então** recebo 404 e o registro não muda.

> Âncora: ADR 0093 (isolamento por `business_id`) + UC-CRMACO-17, que já cobria o adicionar. Antes da
> thread Crm/10, o `update` só conferia o negócio quando vinha `status`, e o `destroy` nunca conferia.
> Teste: `Modules/Crm/Tests/Feature/CrmRegistroEscopoTest.php`.

Status: 🧪

## UC-CRMACO-24 · A linha traz a informação adicional · `should`

**Dado** um acompanhamento com informação adicional gravada (`followup_additional_info`)
**Quando** a lista carrega
**Então** a coluna "Informação adicional" mostra os pares "chave: valor" separados por " · ", e fica vazia
quando não há nada gravado.

> Âncora: protótipo `crm-blade.jsx` → `TelaAcompanhamentos` (coluna `extra`) e a Blade, que lista o mesmo
> campo como "chave : valor" (`ScheduleController` addColumn `additional_info`). Pendência CRM-32, medida em
> produção em 2026-11-25: a coluna faltava na tela nova.
> Teste: `Modules/Crm/Tests/Feature/CrmAcompanhamentosContratoTest.php`.

Status: 🧪

## Aba Garantia (US-CRM-094, fatia 3)

> Chamado de garantia é acompanhamento com `garantia=1` (ChamadoGarantiaService, fatia 1). Tudo atrás de
> `CRM_GARANTIA_SLA_ENABLED`, desligada por padrão. Pendência CRM-30 do inventário produção × protótipo
> (2026-11-25), protótipo `crm-blade.jsx` → `TelaAcompanhamentos`, aba "Garantia".

## UC-CRMACO-25 · A aba Garantia lista os chamados pelo vencimento, no escopo de quem vê · `must` `[T0]`

**Dado** a chave ligada e chamados de garantia no meu negócio e em outro
**Quando** abro Acompanhamentos
**Então** a aba lista só os chamados do meu negócio, do vencimento mais antigo ao mais novo
**E** cada um traz o estado do prazo: encerrado (concluído ou cancelado), vencido, vencendo (vence em até 4h) ou no prazo
**E** a venda ou a OS, a fila e o responsável
**E** quem só vê os próprios (`crm.access_own_schedule`) vê só os chamados em que é responsável
**E** com a chave desligada a prop não vem e a aba não aparece.

> Âncora: US-CRM-094 critério 7 + ADR 0093. A janela de 4h é a do protótipo (`SLA.vencendo`); o aviso ao
> responsável é a fatia 2, que ainda não existe, e por isso a tela não promete aviso.
> Teste: `Modules/Crm/Tests/Feature/CrmAcompanhamentosContratoTest.php`.

Status: 🧪

## UC-CRMACO-26 · Abrir chamado acha a venda ou a OS pelo número, só do cliente nesta empresa · `must` `[T0]`

**Dado** a chave ligada
**Quando** abro um chamado com o cliente, o número da venda ou da OS e o defeito relatado
**Então** o chamado nasce no meu negócio, ligado à venda, com o prazo da política
**E** número de venda de outra empresa, cliente de outra empresa ou defeito com menos de 5 letras dão 422 e nada é gravado
**E** com a chave desligada a rota dá 404.

> Âncora: US-CRM-094 critérios 1, 2 e 5 + ADR 0093. O modal do protótipo pede "Venda ou OS" como texto
> ("POS-2026-0471 ou OS-2026-0312"); o servidor procura o número entre as vendas e as OS do cliente.
> Teste: `Modules/Crm/Tests/Feature/CrmAcompanhamentosContratoTest.php`.

Status: 🧪
