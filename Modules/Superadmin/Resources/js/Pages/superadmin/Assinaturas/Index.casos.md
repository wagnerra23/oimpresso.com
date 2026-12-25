---
id: modules-superadmin-pages-superadmin-assinaturas-index-casos
casos: Superadmin · Assinaturas · /superadmin/superadmin-subscription
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a tela onde o vocabulário do banco e o vocabulário do negócio NÃO coincidem — `trial` não é status, `approved` significa duas coisas conforme a data, e `declined` não é cancelamento. Sem casos travando a tradução, a próxima sessão "simplifica" o mapa e a tela passa a reportar cobrança errada sem quebrar nada visivelmente.
owner: wagner
last_run: "2026-12-25"
revalidacao_2026_12_21_abas: "O `.tsx` ganhou as abas do módulo no slot `below` do PageHeader (`SuperadminTabs` → `ModuleTabs`, lista nos `ghosts` do item Super Admin do DataController), no lugar do dropdown `moduleNav` que saiu ([W] 2026-12-21). Mudança só de navegação no cabeçalho; nenhum UC deste arquivo fala dela e nenhum muda de veredito."
revalidacao_2026_12_21: "O `.tsx` mudou só no CABEÇALHO: shared/PageHeader com `moduleNav` vira o canon @/Components/PageHeader (`subtitle`), sem o menu do módulo ao lado do título (pedido [W] 2026-12-21). Nenhum UC deste arquivo fala do cabeçalho; nenhum muda de veredito."
revalidacao_2026_08_21: "O `.tsx` mudou de verdade nesta onda (SA-O4b): a tabela ganhou coluna de ações com kebab, e entrou a gaveta de dois modos. Não é toque cosmético — é comportamento novo, e por isso os UCs novos (UC-SAASS-11 a 16) nascem junto, cada um com fixture própria. Os UCs 01-10 não mudam de veredito: a leitura da lista continua idêntica."
last_run_ci: "_pendente_ — o trio nasce nesta onda (SA-O4a). O veredito por UC entra no manifesto quando a lane rodar; até lá o Status é 🧪, nunca ✅."
---

> ℹ️ **`last_run` 2026-08-21 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- Modules/Superadmin/Resources/js/Pages/superadmin/Assinaturas/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de Uso & Aceite — Superadmin · Assinaturas (`/superadmin/superadmin-subscription`)

> **Âncora:** UC-SA-008 e UC-SA-009 do F1 do Cowork §2 (`cowork-inbox/SUPERADMIN-F1-2026-08-18.md`)
> — que descrevem as **ações**, entregues na SA-O4b (UC-SAASS-11 a 16) — cruzados com as invariantes do
> [RUNBOOK-assinaturas](../../../../../../../memory/requisitos/Superadmin/RUNBOOK-assinaturas.md)
> §1/§6 e com a exceção de multi-tenant da
> [ADR 0093](../../../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
> Os UCs derivam do **contrato**, nunca do `Index.tsx` nem do controller.

---

## UC-SAASS-01 · A lista responde em Inertia, não em DataTables · `must`

**Dado** que sou superadmin autenticado
**Quando** abro `/superadmin/superadmin-subscription`
**Então** recebo Inertia com o componente `superadmin/Assinaturas/Index` — não a view Blade nem
o JSON do `DataTables::of(...)`.

Status: 🧪

---

## UC-SAASS-02 · Admin de negócio é barrado ENQUANTO o superadmin passa · `must` `[T0]`

**Dado** um usuário comum de um negócio qualquer
**Quando** ele acessa a rota
**Então** recebe **403** — e o mesmo teste prova que o superadmin recebe **200**.

> As duas metades no mesmo caso de propósito: um teste que só prova o 403 fica verde se a rota
> quebrar para todo mundo.

Status: 🧪

---

## UC-SAASS-03 · A tela é cross-tenant por desenho · `must` `[T0]`

**Dado** assinaturas de **dois negócios diferentes**
**Quando** o superadmin abre a lista
**Então** as duas aparecem — nenhum escopo de `business_id` é aplicado.

> É o inverso do resto do ERP, e por isso está escrito: sem este caso, a próxima sessão "corrige"
> a ausência de escopo e esvazia a tela.

Status: 🧪

---

## UC-SAASS-04 · O enum do banco nunca chega à tela · `must`

**Dado** assinaturas nos cinco estados do enum (`approved`, `waiting`, `declined`, `expired`,
`cancelled`)
**Quando** o payload da lista é montado
**Então** cada linha traz `situacao` em PT-BR (**Ativa · Pendente · Bloqueada · Vencida ·
Cancelada**) e **nenhum** valor cru do enum aparece em campo algum do payload.

Status: 🧪

---

## UC-SAASS-05 · `approved` significa duas coisas, e a data decide · `must`

**Dado** duas assinaturas `approved` — uma com `end_date` no futuro, outra no passado
**Quando** a lista é montada
**Então** a primeira sai como **Ativa** e a segunda como **Vencida**.

> É a armadilha central da tela: ler `status` sozinho reporta assinatura morta como viva.

Status: 🧪

---

## UC-SAASS-06 · "Em trial" é derivado de data, não de status · `must`

**Dado** uma assinatura `approved` com `trial_end_date` ainda no futuro
**Quando** os KPI são calculados
**Então** ela conta no KPI **Em trial** — e uma consulta por `status = 'trial'` não existe em
lugar nenhum do caminho.

Status: 🧪

---

## UC-SAASS-07 · Bloqueada não vira cancelada · `must`

**Dado** uma assinatura `declined` (bloqueio por inadimplência)
**Quando** os KPI são calculados
**Então** ela **não** entra em *"vencidas ou canceladas"*; sai num contador próprio
(`bloqueadas`), e a tela diz que ele está fora do recorte dos 4 KPI.

Status: 🧪

---

## UC-SAASS-08 · Ordenar é whitelist, não request · `must` `[T0]`

**Dado** um pedido com `ordem=` apontando para coluna fora da lista permitida
**Quando** a consulta é montada
**Então** cai no default (`subscriptions.id` desc) e **nada** do request chega cru ao `orderBy`.

Status: 🧪

---

## UC-SAASS-09 · Filtro combinado sobrevive à paginação · `should`

**Dado** filtros de pacote e status aplicados
**Quando** navego para a página 2
**Então** os dois filtros continuam na URL e no resultado — o total não muda ao paginar.

Status: 🧪

---

## UC-SAASS-10 · A lista não escreve · `must` `[T0]`

**Dado** uma assinatura `approved` com `end_date` no passado
**Quando** o superadmin apenas **abre** a lista
**Então** o `status` no banco continua `approved` — a tela mostra "Vencida" sem gravar nada.

> Marcar `expired` na leitura transformaria abrir uma tela em escrita em massa sem trilha.
> Quem grava é o `SubscriptionLifecycleService::expire()`, por sweep.

Status: 🧪

---

## UC-SAASS-11 · Toda escrita de status passa pelo Lifecycle Service · `must` `[T0]`

**Dado** uma assinatura **pendente** (`waiting`, sem datas)
**Quando** o superadmin aplica a ação **Aprovar**
**Então** ela vira `approved` **com `start_date` e `end_date` preenchidos**, calculados a partir
do `package_details`.

> É o que separa a onda do legado. O legado fazia `$sub->status = $input['status']; save()` —
> escrita direta, sem calcular vigência e sem trilha de transição. Uma assinatura aprovada sem
> `end_date` nunca vence e nunca entra na fila de cobrança.

Status: 🧪

---

## UC-SAASS-12 · Cancelar é append-only e não encurta a vigência (R3) · `must` `[T0]`

**Dado** uma assinatura vigente
**Quando** o superadmin cancela, escolhendo um motivo e escrevendo uma observação
**Então** o registro **continua existindo** (`deleted_at` nulo), o `end_date` fica **igual ao que
era**, e o motivo e a observação ficam gravados.

> R3 do F1: cancelar **para de renovar**, o acesso continua até o fim já contratado. "Melhorar"
> isso zerando `end_date` tira no ato um acesso que o cliente pagou.

Status: 🧪

---

## UC-SAASS-13 · Transição que não se aplica não diz que salvou · `must`

**Dado** uma assinatura já aprovada
**Quando** o superadmin aplica **Aprovar** de novo
**Então** nada muda no banco **e a tela informa que nada mudou**.

> O guarda do Service devolvendo `false` não é erro — é ele funcionando. O defeito seria a tela
> dizer "salvo" para uma escrita que não houve.

Status: 🧪

---

## UC-SAASS-14 · Ação fora da lista não chega ao Service · `must` `[T0]`

**Dado** um pedido com `acao` fora de `{aprovar, vencer, cancelar}`
**Quando** ele chega ao controller
**Então** a validação rejeita e **o status no banco não muda**.

Status: 🧪

---

## UC-SAASS-15 · Vigência invertida é barrada · `should`

**Dado** um pedido de edição com **fim anterior ao início**
**Quando** ele é enviado
**Então** nada é gravado e a tela diz o porquê.

> Vigência invertida é erro de digitação, não estado válido: gravada, ela faz a assinatura nascer
> vencida e sumir da fila de cobrança sem ninguém entender por quê.

Status: 🧪

---

## UC-SAASS-16 · Escrita é barrada para quem não é superadmin · `must` `[T0]`

**Dado** um admin de negócio
**Quando** ele tenta mudar status **ou** vigência de qualquer assinatura
**Então** é barrado — **e o dado no banco continua idêntico**.

> A segunda metade é o que prova: `302` sozinho não distingue "barrado" de "redirect de
> sucesso". O veredito é o dado intacto.

Status: 🧪

---

## UC-SAASS-17 · Data ilegível não vira NULL em silêncio · `must` `[T0]`

**Dado** um pedido de vigência com uma data que **não converte**
**Quando** ele é enviado
**Então** nada é gravado e a tela diz que não conseguiu ler a data — a vigência anterior fica
**intacta**.

> Não é hipótese: `uf_date()` devolve `null` quando `session('business.date_format')` está vazia
> (`app/Utils/Util.php:299`), **sem exceção e sem sinal** — e o grupo `/superadmin` **não tem**
> `SetSessionData` no middleware, que é quem popula essa sessão. Sem guarda, o texto preenchido
> vira `null`, o caso UC-SAASS-15 nem dispara (ele compara dois nulos) e a assinatura **perde a
> vigência calada**.
>
> Foi o CI que provou, e só porque este PR tocou o `.yml` da lane: o filtro interno dela não
> listava `Modules/Superadmin/**`, então PR do módulo caía em skip-as-pass e os contratos não
> rodavam. Verde por não-execução.

Status: 🧪

---

## UC-SAASS-18 · Os formulários Blade de assinatura levam à lista · `should`

**Dado** um superadmin
**Quando** ele abre `…/superadmin-subscription/create`, `…/{id}/edit` ou `/superadmin/edit-subscription/{id}`
(pelo browser ou numa visita Inertia)
**Então** vai para a lista de assinaturas, sem o modal Blade — mudar status e editar vigência são as
gavetas da própria lista; quem não é superadmin não chega à lista por essas rotas (thread 04).

> "Adicionar assinatura" não tinha mais entrada em tela nenhuma desde que Negócios e Assinaturas
> viraram Inertia. Pelo protótipo, o botão mora no drawer do **negócio**; o `store()` que grava
> fica. A entrada nova é trabalho da tela de Negócios.

Status: 🧪

---

## UC-SAASS-19 · Bloqueado por atraso que paga volta a usar · `must`

**Dado** uma empresa bloqueada porque a mensalidade da licença venceu (assinatura `declined`)
**Quando** o pagamento dessa cobrança chega
**Então** a assinatura volta a `approved` a partir de hoje e a empresa é desbloqueada. Licença cancelada não volta por
pagamento, e o botão Aprovar da tela continua recusando a negada.

Teste: `Modules/Superadmin/Tests/Feature/PagamentoLiberaBloqueadoContratoTest.php`. Contrato: US-RB-071.

Status: 🧪

---

## UC-SAASS-20 · Empresa em teste grátis usa os módulos do pacote · `must`

**Dado** uma empresa nova em teste (assinatura `waiting`, com o fim do teste gravado)
**Quando** ela entra no sistema
**Então** usa os módulos do pacote até esse dia e perde o acesso depois, se não pagar. A empresa que já estava em teste antes
da regra só entra com `SUPERADMIN_TESTE_COM_MODULOS`.

Teste: `Modules/Superadmin/Tests/Feature/LicencaPagaEmTesteContratoTest.php`. Contrato: US-RB-075.

Status: 🧪

---

## UC-SAASS-21 · A mensalidade seguinte da licença, paga, estende a vigência · `must`

**Dado** uma licença nova aprovada (a de antes da regra, só com `SUPERADMIN_RENOVAR_COM_PAGAMENTO`)
**Quando** outra cobrança dessa licença é paga
**Então** nasce um período novo a partir do fim do atual, uma vez por cobrança; aviso repetido e valor diferente não contam.

Teste: `Modules/Superadmin/Tests/Feature/LicencaPagaEmTesteContratoTest.php`. Contrato: US-RB-075.

Status: 🧪

---

## UC-SAASS-22 · Dois pagamentos juntos dão dois períodos · `must`

**Dado** uma licença nova aprovada
**Quando** dois pagamentos diferentes dela chegam no mesmo instante
**Então** o segundo período começa onde o primeiro acaba: quem paga dois leva dois.

Teste: `Modules/Superadmin/Tests/Feature/LicencaPagaEmTesteContratoTest.php`. Contrato: US-RB-079.

Status: 🧪

---

## UC-SAASS-23 · Empresa em teste vende e cadastra dentro do limite do plano · `must`

**Dado** uma empresa nova em teste, que ainda não tem início nem fim de licença gravados
**Quando** ela vende, cadastra produto ou usuário, ou abre a tela que mostra o período da licença
**Então** o limite do plano conta do início ao fim do teste e a tela mostra essas duas datas. Nada disso é gravado na licença.

Teste: `Modules/Superadmin/Tests/Feature/LicencaPagaEmTesteContratoTest.php`. Contrato: US-RB-075.

Status: 🧪

---

## UC-SAASS-24 · Adicional pedido pela empresa é ligado, recusado ou desligado · `must`

**Dado** uma empresa que pediu a Jana Pro **Quando** a plataforma liga, depois de conferir o pagamento **Então** ela passa a valer na
hora e a tela da empresa diz "ativa". Recusar ou desligar pede um motivo, que a empresa lê. Dois cliques não mudam duas vezes, pedido
que a empresa desistiu não liga, e ligar não cria cobrança.

Teste: `Modules/Superadmin/Tests/Feature/AdicionaisDoPlanoContratoTest.php` e `tests/js/jana-pro-pedido.test.tsx`. Contrato: ADR 0140.

Status: 🧪

---

## UC-SAASS-25 · Prazo de guarda e exclusão dos dados quando o contrato acaba · `must` `[T0]`

**Dado** um prazo definido em Situação do sistema (de 90 dias para cima; zero não tem prazo) **Quando** o contrato de uma empresa acaba **Então** ela lê em
Minha assinatura até quando os dados ficam, e a plataforma vê a lista. Vencido o prazo, a plataforma marca a exclusão digitando o nome da empresa;
em sete dias dá para desistir, e quem volta a pagar sai da fila. Depois a rotina apaga os dados de clientes, usuários e acessos. Vendas, notas e
valores ficam, sem o nome de ninguém, e o prontuário de saúde fica pelo prazo da lei, sem identificar a pessoa pelo cadastro. A limpeza alcança o que
os módulos guardam: consulta marcada, responsável, dependente, inscrição em evento, parte de processo, ponto, conversa e anexo. Renovação pedida e ainda
não confirmada segura a exclusão por 30 dias, e a empresa que voltou e saiu de novo pode ser marcada outra vez. Nada se apaga sozinho, e outra empresa não é tocada.

Teste: `Modules/Superadmin/Tests/Feature/GuardaDosDadosContratoTest.php`, `tests/Feature/Domain/Loja/PessoasNosModulosTest.php` e `tests/js/guarda-dos-dados.test.tsx`.

Status: 🧪

---

## Testes mínimos (do F1 §2)

- **DQE:** 1 assinatura pendente · 1 vencida · 1 cancelada · 1 em trial · 1 bloqueada.
- **Borda:** filtro que zera a lista (vazio cita o cruzamento); última página ao filtrar; nome de
  negócio longo (elipse, sem quebra de token).
- **Plural PT-BR:** 1 assinatura / 2 assinaturas · 1 pendente / 2 pendentes.
- **Mono nunca quebra:** `dd/mm/aaaa`, identificador de transação, valor.
- **Permissão:** admin de negócio 403; superadmin 200 (UC-SAASS-02).
- **Escrita:** cada caso de ação usa fixture PRÓPRIA, recriada do zero. Reusar as fixtures de
  leitura faria o resultado depender da ordem dos casos — e a base do CT 100 persiste entre
  execuções, então "roda limpo" não vale lá.
