---
id: modules-superadmin-pages-superadmin-minhaassinatura-index-casos
casos: Superadmin · Minha assinatura · /subscription
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é a tela em que o cliente vê quanto paga. Valor diferente do que a Blade mostrava confunde a cobrança; histórico sem filtro de negócio mostra a assinatura de outro cliente.
owner: wagner
last_run: "2026-12-28"
---

# Casos de Uso & Aceite — Superadmin · Minha assinatura (`/subscription`)

> **Âncora:** US-SUPER-003 do [SPEC](../../../../../../../memory/requisitos/Superadmin/SPEC.md)
> (assinaturas) + a ficha da thread 07 + o charter ao lado. Os UCs derivam disso, nunca do `Index.tsx`.

## UC-SAMA-01 · A tela responde em Inertia, não em Blade · `must`

**Dado** um usuário com `superadmin.access_package_subscriptions` **Quando** abre `/subscription`
**Então** recebe Inertia com o componente `superadmin/MinhaAssinatura/Index`.

Status: 🧪

## UC-SAMA-02 · Sem a permissão é barrado ENQUANTO quem tem passa · `must` `[T0]`

**Dado** um usuário sem a permissão **Quando** acessa **Então** recebe 403, e o mesmo teste prova
que o usuário com a permissão recebe 200.

Status: 🧪

## UC-SAMA-03 · O histórico é só do próprio negócio · `must` `[T0]`

**Dado** uma assinatura do negócio 98 e outra de um segundo negócio **Quando** o usuário do 98
abre a tela **Então** o histórico traz a dele e **não** traz a do outro negócio.

Status: 🧪

## UC-SAMA-04 · O valor sai no mesmo texto que a Blade mostrava · `must` `[T0]`

**Dado** a moeda do sistema e a precisão/posição do negócio **Quando** o valor é formatado
**Então** o texto é o do accounting.js da Blade: `1.005` com 2 casas vira `1,00` (não `1,01`),
`1234567.895` vira `1.234.567,90`, e com 0 casas e símbolo depois `99.5` vira `100 <símbolo>`.

Status: 🧪

## UC-SAMA-06 · Quem pode abrir a tela vê o item no menu · `should`

**Dado** um usuário com `superadmin.access_package_subscriptions` e **sem** acesso às configurações
do negócio **Quando** ele abre qualquer tela **Então** o item "Assinatura" está no menu de
configurações, apontando para `/subscription`.

> Auditoria do Superadmin (2026-11-05, eixo 5 §5): o menu exigia `business_settings.access` além da
> permissão da rota — quem abria a tela não tinha o item.

Status: 🧪

## UC-SAMA-05 · Pacote privado não aparece para quem não é superadmin · `must`

**Dado** um pacote ativo marcado como privado **Quando** um admin de negócio abre a tela **Então**
o pacote não está na lista.

Status: 🧪

## UC-SAMA-07 · Avisar antes de o plano acabar ou o limite encher · `must`

**Dado** o aviso ligado pela plataforma para a empresa e o plano ou o teste a poucos dias do fim, vencido, ou um limite perto de encher **Quando** o administrador abre
qualquer tela **Então** o aviso aparece no menu e leva à assinatura, que mostra o uso de cada limite. Quem não administra não vê.

Status: 🧪

## UC-SAMA-09 · Mudar de plano no meio do período com a conta certa · `must`

**Dado** um plano pago em vigor e a troca liberada pela plataforma para essa empresa (nasce desligada) **Quando** o negócio escolhe outro pacote **Então** vê o que ainda não usou do atual, quanto
paga pelo novo e, se sobrar, quantos dias a mais ganha. O plano atual vale até a confirmação do pagamento; o novo começa nesse
dia, por um período inteiro, e o antigo termina na véspera. Nada é cobrado sozinho e pedido repetido não duplica.

Status: 🧪

## UC-SAMA-10 · Baixar de plano avisa o que passa do limite · `must`

**Dado** um pacote menor que o uso de hoje **Quando** o negócio confere a troca **Então** vê, antes de pedir, cada limite que já
passou e cada módulo que deixa de ter.

Status: 🧪

## UC-SAMA-12 · Plano vencido só lê, por qualquer caminho · `must`

**Dado** a regra de somente leitura ligada pela plataforma para essa empresa (nasce desligada) e o plano vencido **Quando** ela
grava pela tela, pela API, pelo aplicativo ou pelos endereços antigos de ativar e duplicar **Então** recebe o aviso do plano e nada muda; ler segue
normal, o programa de mesa também, e ao pagar volta a gravar. Bater o ponto e dar ciência no espelho, que são do trabalhador, não param.

Status: 🧪

## UC-SAMA-13 · Cancelada, a empresa usa até o fim do período pago · `must` `[T0]`

**Dado** uma assinatura vigente **Quando** a equipe da plataforma cancela **Então** ela para de renovar, os módulos do plano seguem
abertos até o último dia pago e a tela diz "Cancelada" com a data; no dia seguinte fecham. Por inadimplência o acesso termina
na hora, e quem já estava cancelada antes desta regra continua como está. A que já estava bloqueada ou
esperando pagamento não volta a valer por ter sido cancelada com outro motivo. Assinatura nova paga vale por cima.

Status: 🧪

> 2026-12-25 · [CC] revalidado (bump `last_run`): entraram os UC-SAMA-07, 09, 10 e 12; `SuperadminMinhaAssinaturaContratoTest`, `TrocaDePlanoTest` e `RegrasPorEmpresaTest` verdes. Os testes de navegador rodam só na lane deles.
