---
id: resources-js-pages-seguranca-index-casos
casos: Segurança da empresa · /seguranca
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é onde a empresa decide quem entra; uma regra errada tranca a equipe ou deixa entrar quem não devia.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Segurança

> Testes: [`SegurancaDaEmpresaTest.php`](../../../../tests/Feature/Users/SegurancaDaEmpresaTest.php), lane `acessos-pest.yml` (MySQL).
> **Status:** ✅ passa · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

## UC-SEGU-01 · Só o administrador abre, e as regras são da empresa dele · `[T0]`
- **Aceite:** Dado quem não é administrador · Quando abre ou grava em `/seguranca` · Então recebe 403 · E a regra salva numa empresa não muda a outra.
- **Status: 🧪**

## UC-SEGU-02 · Exigir o segundo fator de todos ou de algumas funções
- **Aceite:** Dado a regra ligada para uma função · Quando alguém dela entra · Então configura ou digita o código antes de usar o sistema · E quem é de outra função entra como sempre.
- **Status: 🧪**

## UC-SEGU-03 · Horário e rede valem para a equipe, nunca para o administrador
- **Aceite:** Dado segunda a sexta, das 8h às 18h, só na rede da empresa · Quando alguém da equipe está fora disso · Então não entra e quem estava dentro sai · E o administrador entra de qualquer lugar.
- **Status: 🧪**

## UC-SEGU-04 · A prévia mostra quem ficaria de fora antes de ligar
- **Aceite:** Dado alguém que entrou de outra rede nos últimos 30 dias · Quando confiro a regra · Então o nome aparece com quantas entradas.
- **Status: 🧪**

## UC-SEGU-05 · Acesso com data para acabar
- **Aceite:** Dado uma data · Quando ela passa · Então a pessoa não entra e a sessão aberta sai · E a única conta de administrador não recebe data.
- **Status: 🧪**

## UC-SEGU-06 · Ver quem está conectado e encerrar · `[T0]`
- **Aceite:** Dado uma conexão da empresa · Quando encerro · Então ela pede para entrar de novo no clique seguinte · E conexão de outra empresa responde 404.
- **Status: 🧪**

## UC-SEGU-07 · Histórico de entradas e recusas
- **Aceite:** Dado uma senha errada e uma entrada · Quando filtro ou baixo a planilha · Então vejo as duas, sem a senha digitada · E a exportação fica registrada.
- **Status: 🧪**

## UC-SEGU-08 · Avisar o que é fora do comum
- **Aceite:** Dado cinco recusas, uma entrada de madrugada e uma rede nova · Quando abro Entradas · Então vejo os três avisos.
- **Status: 🧪**

## UC-SEGU-09 · Nota de segurança
- **Aceite:** Dado o administrador sem segundo fator · Quando ele liga · Então a nota sobe.
- **Status: 🧪**

## UC-SEGU-10 · Regra de senha da empresa
- **Aceite:** Dado mínimo de 12, sem repetir as 3 últimas e validade de 90 dias · Quando alguém troca a senha · Então curta e repetida são recusadas · E depois de 90 dias o sistema pede outra.
- **Status: 🧪**

## UC-SEGU-11 · Quem pode o quê · `[T0]`
- **Aceite:** Dado uma pessoa · Quando pergunto o que ela pode · Então vejo as funções, as lojas e as permissões com o nome do formulário · E ao perguntar por uma permissão vejo quem tem e por qual função · E a planilha fica registrada · E pessoa de outra empresa responde 404.
- **Status: 🧪**

## UC-SEGU-12 · Ver quando o suporte entrou e autorizar cada entrada · `[T0]`
- **Aceite:** Dado uma entrada do suporte com motivo · Quando abro a aba Suporte · Então vejo quem, quando, como quem e por quê, só da minha empresa · E com "só depois que eu autorizar" ligado, o suporte recebe recusa até eu liberar por um prazo, e quem está dentro sai quando encerro · E quem entrou pelo suporte não libera a si mesmo · E, com a regra desligada, tudo segue como antes.
- **Status: 🧪**

## UC-SEGU-13 · Pedir e baixar todos os dados da empresa · `[T0]`
- **Aceite:** Dado a função ligada na plataforma · Quando peço a cópia com a minha senha · Então ela é feita em segundo plano, aparece pronta, baixa só para administrador da mesma empresa, some quando vence, e pedido e download ficam na auditoria · E senha errada, quarta cópia no dia, outra empresa e quem entrou pelo suporte são recusados · E desligada, a rota responde 404 e a aba não aparece.
- **Status: 🧪**

## UC-SEGU-14 · Bloquear conta sem uso
- **Aceite:** Dado o limite de 30 dias · Quando alguém tenta entrar 40 dias depois do último uso · Então é barrado com o motivo · E o administrador vê a conta marcada, libera e a pessoa entra · E administrador, conta sem histórico e limite zero seguem entrando.
- **Status: 🧪**
