---
id: modules-superadmin-pages-superadmin-pacotes-index-casos
casos: Superadmin · Pacotes · /superadmin/packages
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a tela onde `0` significa o CONTRÁRIO do que parece — zero é "sem teto", não "nenhum". Sem caso travando isso, a próxima sessão "simplifica" a renderização e a grade comercial passa a dizer o oposto do contrato. E é a tela vizinha da vitrine pública `/pricing`: unificar as duas consultas expõe pacote privado ao mundo.
owner: wagner
last_run: "2026-12-22"
revalidacao_2026_12_22_lista: "A grade de cards virou lista agrupada com busca, comparação de módulos e painel de detalhe ([W] 2026-12-22). UC-SAPAC-01..12 não mudam de veredito: o catálogo segue completo e sem escrita, e o payload só ganhou `modulo_chaves`. O que é novo está nos UC-SAPAC-13..16, medidos no render por `tests/js/superadmin-pacotes-lista.test.tsx`."
revalidacao_2026_12_21_abas: "O `.tsx` ganhou as abas do módulo no slot `below` do PageHeader (`SuperadminTabs` → `ModuleTabs`, lista nos `ghosts` do item Super Admin do DataController), no lugar do dropdown `moduleNav` que saiu ([W] 2026-12-21). Mudança só de navegação no cabeçalho; nenhum UC deste arquivo fala dela e nenhum muda de veredito."
revalidacao_2026_10_05: "O `.tsx` mudou na thread Superadmin 03: a grade ganhou o botão Novo pacote, Editar em cada card e o drawer de formulário, e o cabeçalho migrou para o PageHeader canon. Os UC-SAPAC-01..08 não mudam de veredito — a leitura da grade é a mesma, e abrir a tela segue sem escrever (UC-08). O que a thread acrescenta está nos UC-SAPAC-09..11, novos e com teste."
nota_data: "O trio nasceu em 20/08, mas o PR foi RECRIADO do main fresco em 21/08 (o #6066 ficou irreconciliável depois do squash do #6064). O commit do `.tsx` é de 21/08, então o G-6 compara contra esta data — não há re-execução a declarar, o conteúdo é o mesmo do dia anterior."
last_run_ci: "_pendente_ — o trio nasce nesta onda (SA-O4c). O veredito por UC entra no manifesto quando a lane rodar; até lá o Status é 🧪, nunca ✅."
---

> ℹ️ **`last_run` 2026-10-05 → 2026-10-14 (G-6) — diff líquido ZERO no `.tsx`.**
> O #9321 carrega o PR de controle da catraca de tema escuro (thread 05): um commit pôs uma superfície clara proposital
> nesta tela para provar que a sonda reprova, e o commit seguinte reverteu. O `.tsx` é igual ao do `main`; só a data do
> último commit mudou. **Nenhum UC foi reexecutado**: o bump registra *trio reconciliado com a tela nesta data*.

> ℹ️ **`last_run` 2026-08-21 → 2026-09-11 (G-6), e o que mudou na tela NÃO foi comportamento.**
> O único toque em `Index.tsx` no [#7224](https://github.com/wagnerra23/oimpresso.com/pull/7224) foi **1 linha(s) de COMENTÁRIO** —
> o path do protótipo (`prototipo-ui/cowork/…` → `prototipo-ui/cowork/Wagner/…`, topologia por dono da ADR 0397).
> Zero JSX estrutural, zero handler, zero prop, zero copy alterada (verificado: `git diff origin/main...HEAD -- Modules/Superadmin/Resources/js/Pages/superadmin/Pacotes/Index.tsx`
> só tem linhas iniciadas por `//`, `*` ou `{/*`). **Nenhum UC desta tela foi reexecutado nem revalidado**; o bump é o que o campo
> significa na prática (*trio reconciliado com a tela nesta data*), não afirmação de re-run — mesmo tratamento do #6913.

# Casos de Uso & Aceite — Superadmin · Pacotes (`/superadmin/packages`)

> **Âncora:** UC-SA-010 e UC-SA-011 do F1 do Cowork §2
> (`cowork-inbox/SUPERADMIN-F1-2026-08-18.md`) — que descrevem o **FormDrawer**, entregue na
> SA-O4d — cruzados com as regras **R5**, **R6** e **R7** do mesmo F1 e com as invariantes do
> [RUNBOOK-pacotes](../../../../../../../memory/requisitos/Superadmin/RUNBOOK-pacotes.md) §2/§7.
> Os UCs derivam do **contrato**, nunca do `Index.tsx` nem do controller.

---

## UC-SAPAC-01 · A grade responde em Inertia, não em Blade · `must`

**Dado** que sou superadmin autenticado
**Quando** abro `/superadmin/packages`
**Então** recebo Inertia com o componente `superadmin/Pacotes/Index` — não a view
`superadmin::packages.index`.

Status: 🧪

---

## UC-SAPAC-02 · Admin de negócio é barrado ENQUANTO o superadmin passa · `must` `[T0]`

**Dado** um usuário comum de um negócio qualquer
**Quando** ele acessa a rota
**Então** recebe **403** — e o mesmo teste prova que o superadmin recebe **200**.

Status: 🧪

---

## UC-SAPAC-03 · `0` chega como número, não como texto · `must`

**Dado** um pacote com `location_count = 0`
**Quando** o payload é montado
**Então** `locais` vale **`0` (número)** — o backend **não** traduz para "ilimitado".

> Quem escreve "ilimitado" é a tela, porque é ela que conhece o plural PT-BR e precisa do valor
> pra decidir. Mandar string pronta tira a decisão de quem tem o vocabulário — e é a
> "simplificação" que faria a tela mostrar `0 locais`, o oposto do que o dado significa.

Status: 🧪

---

## UC-SAPAC-04 · O catálogo é completo — inativo e privado inclusos · `must`

**Dado** um pacote inativo e um pacote privado
**Quando** o superadmin abre a grade
**Então** os dois aparecem.

> Pacote inativo aparece porque contrato antigo ainda aponta pra ele (**R6**); privado aparece
> porque esta é a tela de quem o atribui (**R7**).

Status: 🧪

---

## UC-SAPAC-05 · Esta tela e a vitrine pública NÃO veem a mesma coisa · `must` `[T0]`

**Dado** um pacote com `is_private = 1`
**Quando** comparo o que `/superadmin/packages` devolve com o que `Package::listPackages(true)`
(a consulta de `/pricing`) devolve
**Então** o privado está **na primeira e ausente da segunda**.

> É o caso que impede a "unificação" das duas consultas. Unificar para não repetir código
> vazaria grade privada para o site público — quebra a **R7**.

Status: 🧪

---

## UC-SAPAC-06 · Assinantes é contagem real, e histórica · `should`

**Dado** um pacote com assinatura já **vencida** apontando pra ele
**Quando** a grade é montada
**Então** essa assinatura **conta** em `assinantes`.

> A contagem existe pra responder "dá pra excluir este pacote?". Contar só vigentes diria que
> sim quando há contrato histórico preso a ele.

Status: 🧪

---

## UC-SAPAC-07 · Módulos liberados chegam com rótulo humano · `should`

**Dado** um pacote com uma permissão de módulo ligada em `custom_permissions`
**Quando** o payload é montado
**Então** `modulos` traz o **rótulo** do módulo, `modulo_chaves` traz a chave de cada um na mesma
ordem, e chaves desligadas não aparecem.

Status: 🧪

---

## UC-SAPAC-08 · A grade não escreve · `must` `[T0]`

**Dado** o catálogo em qualquer estado
**Quando** o superadmin apenas **abre** a tela
**Então** nenhuma linha de `packages` muda — nem `is_active`, nem `price`, nem `sort_order`.

Status: 🧪

---

## UC-SAPAC-09 · Criar e editar são drawer da grade · `must`

**Dado** um link antigo para `/superadmin/packages/create` ou `/superadmin/packages/{id}/edit`
**Então** cai na grade com o drawer aberto (`?pacote=novo` ou `?pacote=<id>`). As Blades
`packages.create` e `packages.edit` saíram na thread Superadmin 03. O botão "Novo pacote", a
tecla `n` e o "Editar" de cada card abrem o mesmo drawer.

Status: 🧪

---

## UC-SAPAC-10 · As opções do drawer só vêm com ele aberto · `must`

**Dado** a grade sem `?pacote`
**Então** `formPacote` é nulo.
**E dado** `?pacote=novo`, o drawer recebe o catálogo de módulos liberáveis e nenhum pacote.
**E dado** um id que não existe, `formPacote` é nulo e a tela diz que o pacote não foi encontrado.

Status: 🧪

---

## UC-SAPAC-11 · Criar e editar gravam o mesmo preço · `must` `[T0]`

**Dado** o mesmo texto de preço ("49.90", "1234.56", "25000.00", "0.00")
**Quando** o pacote é criado e depois editado com ele
**Então** o preço gravado é o mesmo nos dois caminhos.
**E dado** "49,90" numa edição, grava 49,90 — antes o `update()` gravava o texto cru.

> Regra mestre de valor. Decisão [W] 2026-10-05 (RUNBOOK-pacotes §5.1): o drawer envia ponto e 2
> casas, e `store()` e `update()` leem pelo mesmo `num_uf`. Os pacotes já gravados não mudam.

Status: 🧪

---

## UC-SAPAC-12 · Pacote inválido é recusado antes de gravar · `must` `[T0]`

**Dado** um pacote sem nome, ou com preço negativo, com letra ou com separador de milhar ("-5",
"abc", "1.234,56"), ou com intervalo fora de dias/meses/anos
**Quando** o superadmin tenta criar ou editar
**Então** a resposta é erro de validação no campo (422 em JSON; erro de campo no drawer) e **nenhuma**
linha de `packages` é criada ou alterada.

> Auditoria do Superadmin (2026-11-05, eixo 5 §6): os FormRequests de pacote existiam e nenhum
> controller os usava — o preço ia direto para o `num_uf`. O preço é o valor cobrado de todas as
> empresas do pacote. Formato aceito: o que o drawer envia (ponto e 2 casas) ou vírgula decimal.

Status: 🧪

---

## UC-SAPAC-13 · Pacote e contrato de cliente ficam separados · `must`

**Dado** pacotes de uso geral e contratos de um cliente só (nome `Contrato <razão social>`, criados
pelo registro do Office)
**Quando** abro a lista
**Então** cada grupo tem a sua seção, com a contagem de cada um no topo.
**E dado** dois ou mais contratos com os mesmos módulos, limites, preço, ciclo, teste e visibilidade,
eles viram **uma** linha ("N contratos iguais") que soma as assinaturas e abre a lista de clientes.
**E dado** um contrato que difere em qualquer um desses itens, ele tem a própria linha.

> Medido em produção em 2026-12-22: 87 pacotes, 81 deles contratos, 77 idênticos. Em cards, a tela
> repetia o mesmo cartão 77 vezes.

Status: 🧪

---

## UC-SAPAC-14 · A busca acha por pacote, cliente ou módulo · `must`

**Dado** o texto digitado sem acento e em qualquer caixa
**Quando** ele casa com nome, descrição ou módulo liberado
**Então** só esses pacotes ficam na tela, e o grupo de contratos iguais já aparece aberto.
**E dado** nenhum resultado, a tela diz "Nada encontrado" e como sair.

Status: 🧪

---

## UC-SAPAC-15 · Comparar mostra que módulo cada pacote libera · `should`

**Dado** a vista "Comparar módulos"
**Quando** olho a tabela
**Então** há uma coluna por pacote (contratos iguais dividem uma) e uma linha por módulo, separadas
por área, com "liberado" ou "não liberado" legível também por leitor de tela.
**E dado** "Só diferenças" ligado, somem os módulos que todos os pacotes mostrados liberam.

Status: 🧪

---

## UC-SAPAC-16 · O detalhe mostra o pacote inteiro e leva à edição · `must`

**Dado** uma linha da lista
**Quando** clico nela
**Então** o painel mostra preço e ciclo, os 4 limites por extenso ("produtos ilimitados" quando é
`0`), dias de teste, assinaturas, visibilidade e os módulos por área.
**E quando** clico em Editar pacote, o painel fecha e abre o formulário do UC-SAPAC-10.

> Chave gravada que nenhum módulo instalado declara aparece em "Sem nome no sistema", em vez de sumir.

Status: 🧪

## UC-SAPAC-17 · Módulo que depende de outro não fica sozinho no pacote · `must`

**Dado** a conferência de módulos ligada nas regras do sistema inteiro e um pacote com NFS-e e sem NF-e **Quando** salvo **Então** vejo do que falta e nada é gravado.
**E** pacote que já estava assim continua podendo mudar de preço e de nome.
Teste: `tests/Feature/Users/PlataformaDeOperacaoTest.php`

Status: 🧪

---

## Testes mínimos (do F1 §2)

- **DQE:** 1 pacote sem assinante · 1 pacote inativo · 1 pacote privado · 1 com limite `0`.
- **Borda:** catálogo vazio (vazio explica o que é um pacote); nome de pacote longo (elipse);
  pacote sem módulo liberado (a linha e o detalhe avisam "Nenhum módulo").
- **Plural PT-BR:** 1 local / 2 locais · 1 módulo / 2 módulos · 6 meses (nunca "mêses").
- **Mono nunca quebra:** valor, contadores.
- **Permissão:** admin de negócio 403; superadmin 200 (UC-SAPAC-02).
