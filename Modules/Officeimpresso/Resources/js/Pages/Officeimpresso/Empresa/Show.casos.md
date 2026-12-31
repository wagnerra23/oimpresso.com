---
id: modules-officeimpresso-pages-empresa-show-casos
casos: Ficha da empresa licenciada · /officeimpresso/computadores e /officeimpresso/licenca_computado/licencas/{id}
irmaos: Show.charter.md (lei) · Show.tsx (código)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a ficha mostra o cadastro da empresa e as máquinas do desktop, cujo registro guarda senha e serial; a visão é cross-empresa para a operadora, então escopo e payload são Tier 0.
owner: wagner
last_run: "2026-12-22"
revalidacao_2026_12_22: "A flag e a Blade saíram: UC-EMP-01 foi reescrito e o cabeçalho perdeu o link da tela antiga. Os outros casos não mudam de veredito."
---

# Casos de Uso & Aceite — Ficha da empresa licenciada

> Derivados do [empresa-parity.md](../../../../../../../memory/requisitos/Officeimpresso/empresa-parity.md),
> do [RUNBOOK-empresa.md](../../../../../../../memory/requisitos/Officeimpresso/RUNBOOK-empresa.md) e da
> decisão D1 de [W] em 2026-10-12 (a operadora vê a ficha de qualquer empresa, com a regra nomeada no
> código) — **não do `Show.tsx`**.
> Testes: `Modules/Officeimpresso/Tests/Feature/ComputadoresEmpresaShowContratoTest.php` (leitura),
> `tests/js/officeimpresso-empresa-licencas.test.tsx` (cartão de licenças e último contato) e
> `ComputadoresEmpresaAcoesContratoTest.php` (ações) — lane `officeimpresso-pest`, MySQL,
> tenant 98 × 99.
> Status: 🧪 escrito e na allowlist, veredito ainda não emitido.

## UC-EMP-01 · As duas rotas abrem a ficha React, sem caminho antigo · `must`

**Dado** o suporte com acesso **Quando** abre `/officeimpresso/computadores` ou a ficha de uma empresa
**Então** recebe `Officeimpresso/Empresa/Show`, com `computadores` e `assinatura` adiadas **E** o mesmo com
`?legacy=1`: a Blade e a flag `useV2OfficeimpressoEmpresa` saíram em 2026-12-22 ([W], RUNBOOK-empresa §F5).

Status: 🧪

## UC-EMP-04 · Versões e último acesso reais · `must`

**Dado** a empresa com versão obrigatória no cadastro e duas máquinas **Quando** a ficha abre **Então**
mostra a versão obrigatória **E** o último acesso da máquina mais recente.

Status: 🧪

## UC-EMP-15 · Status de cada máquina · `must`

**Dado** uma máquina bloqueada e outra liberada **Quando** a tabela carrega **Então** cada uma sai com o
próprio `bloqueado`.

Status: 🧪

## UC-EMP-19 · `/computadores` mostra a empresa da sessão · `must` `[T0]`

**Dado** um usuário da operadora **Quando** abre `/officeimpresso/computadores` **Então** a ficha é a
da empresa da sessão.

Status: 🧪

## UC-EMP-20 · A operadora abre a ficha de qualquer empresa pela URL · `must` `[T0]`

**Dado** a decisão D1 **Quando** o usuário da operadora abre a ficha de outra empresa pelo id **Então**
recebe a ficha dela **E** um id sem empresa responde 404.

Status: 🧪

## UC-EMP-21 · Máquina é DTO; senha, serial e token não saem · `must` `[T0]`

**Dado** uma máquina com serial gravado **Quando** a tabela carrega **Então** a linha tem exatamente
`id, dt_cadastro, user_win, pasta_instalacao, versao_exe, ip_interno, caminho_banco, dt_ultimo_acesso,
bloqueado` **E** o serial não aparece em lugar nenhum da resposta.

Status: 🧪

## UC-EMP-08 · Editar a configuração do desktop · `must`

**Dado** um usuário da operadora com `officeimpresso.empresa.gerenciar` **Quando** salva caminho do banco,
versão obrigatória e versão disponível no modal "Editar" **Então** os três ficam gravados na empresa da URL
**E** um caminho com mais de 255 caracteres volta como erro no campo `caminho_banco_servidor`, sem gravar
nada (empresa-parity D3: a regra antiga validava `caminho_banco`, que o formulário não manda).

Status: 🧪

## UC-EMP-09 · Bloquear e liberar a empresa inteira · `must`

**Dado** a empresa liberada **Quando** o suporte confirma "Bloquear empresa" **Então** ela fica bloqueada
**E** um segundo pedido de bloquear (duplo clique, outra aba) volta erro e **não** a libera **E** "Liberar
empresa" a libera.

Status: 🧪

## UC-EMP-16 · Bloquear e liberar uma máquina com motivo · `must`

**Dado** um usuário da operadora com `officeimpresso.licencas.gerenciar` **Quando** bloqueia uma máquina
pela ficha **Então** sem motivo (menos de 5 letras) nada muda **E** com motivo a máquina fica bloqueada, o
histórico (`licenca_log`) registra o evento com o negócio do EQUIPAMENTO **E** a tabela recarregada mostra
o novo status.

Status: 🧪

## UC-EMP-22 · A ficha diz o que o usuário pode fazer · `must`

**Dado** um usuário só com `officeimpresso.access` **Quando** abre a ficha **Então** `permissions.empresa`
é falso e a tela não mostra "Editar" nem o bloqueio da empresa **E** com `officeimpresso.empresa.gerenciar`
é verdadeiro **E** `permissions.gerenciar` (bloquear máquina) só vale com
`officeimpresso.licencas.gerenciar`. O botão escondido não é a guarda: o controller recusa do mesmo jeito.

Status: 🧪

## UC-EMP-23 · Usuário de empresa cliente não mexe em outra empresa · `must` `[T0]`

**Dado** um usuário de empresa CLIENTE que recebeu `officeimpresso.empresa.gerenciar` **Quando** tenta
editar ou bloquear outra empresa **Então** recebe 403 nas duas ações **E** nenhuma coluna da empresa
alvo muda (`AcessoOperador`: a permissão só vale na operadora).

Status: 🧪

## UC-EMP-24 · Usuário de empresa cliente não bloqueia máquina de outra empresa · `must` `[T0]`

**Dado** um usuário de empresa CLIENTE com `officeimpresso.licencas.gerenciar` **Quando** tenta bloquear
uma máquina de outra empresa **Então** recebe 403 **E** a máquina não muda **E** nada entra no histórico.

Status: 🧪

## UC-EMP-25 · Cartão de licenças conta em uso e bloqueadas · `must`

**Dado** a empresa com duas máquinas liberadas e uma bloqueada **Quando** a assinatura carrega **Então**
`em_uso` sobe 2 **E** `bloqueadas` sobe 1 (a máquina bloqueada não ocupa licença) **E** o cartão mostra
livres = contratadas − em uso **E** "contratadas" vem da assinatura viva do RecurringBilling na empresa
das mensalidades, ligada pelo CNPJ só com dígitos (soma quando há mais de uma) **E** assinatura sem o
número mostra "Não informado", sem assinatura viva mostra "Sem assinatura no RB", e assinatura cancelada
ou de outra empresa não conta.
Origem: pedido [W] 2026-12-21 (consultar licenças livres de uma empresa) + decisão [W] 2026-12-21 (o
número mora na assinatura do RB; o pacote do superadmin deixou de ser lido).
Testes: `ComputadoresEmpresaShowContratoTest`, `LicencasContratadasTest`, `officeimpresso-empresa-licencas.test.tsx`.

Status: 🧪

## UC-EMP-26 · "Último contato" diz que a máquina bloqueada foi recusada · `should`

**Dado** uma máquina bloqueada com data de contato **Quando** a tabela carrega **Então** a coluna se chama
"Último contato" **E** a linha mostra "recusado" sob a data, porque a API grava o contato antes de
conferir o bloqueio. Origem: pedido [W] 2026-12-21.

Status: 🧪

## UC-EMP-28 · Mensalidade em dia ou em atraso, sem valor · `must` `[T0]`

**Dado** que as mensalidades ficam na empresa das mensalidades (247) e o atendimento na operadora
(decisão [W] 2026-12-21) **Quando** a ficha carrega **Então** a prop adiada `mensalidade` é só
`{ situacao }`, com `em_atraso` se o contato de mesmo CNPJ (só dígitos) naquela empresa tem fatura
vencida e não paga (`overdue`, ou `open` com vencimento antes de hoje), `em_dia` se tem fatura e nenhuma
em atraso, e `sem_vinculo` sem CNPJ, sem contato ou sem fatura. Cancelada e estornada não contam;
contato de outra empresa com o mesmo CNPJ não conta.

Status: 🧪

## UC-EMP-27 · Empresa fora do suporte só abre para o superadmin · `must` `[T0]`

**Dado** uma empresa na lista `support_excluded_business_ids` **Quando** um usuário da operadora sem
superadmin abre a ficha dela pela URL **Então** recebe 404, na tela React e na Blade **E** a ficha da
própria operadora segue abrindo **E** o superadmin abre a ficha excluída. Origem: pedido [W] 2026-12-21
(empresa 247: mensalidades e dados que o time não deve ver).

Status: 🧪

## UC-EMP-29 · Quem tem contrato de mensalidade recebe uma cobrança só · `must` `[T0]`

**Dado** um cliente com contrato de mensalidade ativo e a assinatura que nasceu sozinha no cadastro, com o
teste vencido **Quando** rodam, na mesma noite e na seguinte, a rotina das faturas e a do fim do teste
**Então** existe uma fatura do contrato e nenhuma cobrança do fim do teste.

Status: 🧪

## UC-EMP-30 · Sem contrato valendo, o fim do teste continua sendo cobrado · `must`

**Dado** um cliente sem contrato, com contrato cancelado ou com contrato de outro CNPJ **Quando** o teste
vence **Então** a cobrança do fim do teste sai como antes.

Status: 🧪

## UC-EMP-31 · Pausado e em atraso contam como contrato; de empresa qualquer, não · `must` `[T0]`

**Dado** contratos pausado ou em atraso na empresa que cobra as mensalidades **Então** contam **E** contrato
de outra empresa com o mesmo CNPJ, ou cliente sem CNPJ, não conta.

Status: 🧪

## UC-EMP-32 · Contrato que nasce depois da cobrança do fim do teste não gera outra · `must` `[V0]`

**Dado** um cliente cujo teste venceu e já recebeu a cobrança dele **Quando** o contrato de mensalidade nasce
depois **Então** sai a fatura do contrato e nenhuma outra cobrança do teste, nem no mês seguinte **E** a que já
tinha saído é cancelada uma vez só.

Status: 🧪

## UC-EMP-33 · O contrato que nasce depois cancela a cobrança do teste em aberto · `must` `[V0]`

**Dado** uma cobrança do fim do teste em aberto, vencida ou pendente **Quando** o contrato de mensalidade nasce
**Então** ela é cancelada no banco com um pedido só **E** o cliente deve 100,00 (a fatura), não 200,00. Decisão
[W] de 2026-12-31.

Status: 🧪

## UC-EMP-34 · Paga depois de cancelada vai para Pagamentos sem destino · `must` `[V0]`

**Dado** a cobrança do teste já cancelada **Quando** o cliente paga mesmo assim, com o aviso repetido **Então** há uma
pendência de 100,00 em Pagamentos sem destino **E** a licença não muda.

Status: 🧪

## UC-EMP-35 · Já paga antes: não se mexe, avisa a equipe · `must` `[V0]`

**Dado** a cobrança do teste já paga, aqui ou só no banco **Quando** o contrato nasce **Então** a cobrança fica como
estava, nada é pedido ao banco **E** a equipe da plataforma recebe um aviso só, sem nome, documento nem valor.

Status: 🧪

## UC-EMP-36 · Banco fora do ar não impede o contrato nem deixa a cobrança esquecida · `must` `[V0]`

**Dado** o banco fora do ar **Quando** o contrato nasce **Então** ele é gravado, a cobrança segue em aberto **E** a
rotina da manhã a cancela. A simulação (`--dry-run`) não cancela nada.

Status: 🧪

## UC-EMP-37 · O que não é a cobrança do teste deste cliente não é tocado · `must` `[T0]`

**Dado** contrato de outro CNPJ, já cancelado, ou de empresa que não cobra mensalidade, ou uma compra que o cliente
fez na tela **Quando** as rotinas rodam **Então** a cobrança continua aberta e nada é pedido ao banco.

Status: 🧪

## UC-EMP-38 · A contagem de quem tem as duas só lê · `must`

**Dado** clientes com contrato e cobrança do teste **Quando** se roda `paymentgateway:teste-e-contrato` **Então** sai a
contagem por situação, com números de identificação e sem nome, documento ou valor **E** nada muda no banco.

Status: 🧪

## Fora do teste por ora

- [BACKLOG] Data final e dias restantes só quando existem (parity 11–14). O limite está no UC-EMP-25.
