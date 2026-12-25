---
id: modules-connector-resources-js-pages-api-avisos-casos
casos: Avisos a outros sistemas · /connector/avisos
irmaos: Avisos.charter.md (lei) · Avisos.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é por onde dado da empresa sai para outro programa; quem escolhe o destino tem de ser ela, e só ela.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Avisos a outros sistemas

> Testes: [`AvisosDaEmpresaContratoTest.php`](../../../../../Tests/Feature/AvisosDaEmpresaContratoTest.php).

## UC-CONN-46 · A empresa cuida dos próprios destinos · `must` `[T0]`

**Dado** a regra liberada pela plataforma para a empresa **Quando** o administrador dela abre a tela **Então** cadastra um
destino, vê o segredo uma vez, desativa, e a venda e a auditoria passam a ser avisadas; o destino e os avisos de outra empresa
não aparecem nem são alcançados pelo número.

Status: 🧪

## UC-CONN-47 · Sem a regra, ou sem ser administrador, não abre · `must` `[T0]`

**Dado** a regra desligada, que é como nasce, ou uma pessoa da equipe que não é administradora **Quando** abre a tela, cadastra
ou desativa **Então** recebe 403 e nada é gravado.

Status: 🧪

## UC-CONN-50 · Aviso que falhou vai de novo · `must` `[T0]`

**Dado** um aviso que esgotou as tentativas **Quando** a pessoa filtra os não entregues e toca em "Enviar de novo" **Então** ele
volta para a fila com o mesmo identificador, uma vez só mesmo com dois cliques. Aviso entregue, de destino desativado ou de outra
empresa não é reenviado, e a tela diz o motivo. O histórico mostra os avisos mais antigos sob pedido.

Status: 🧪
