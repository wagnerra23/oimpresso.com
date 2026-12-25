---
id: resources-js-pages-financeiro-advisor-cliente-casos
casos: Cliente do contador · /advisor/cliente/{empresa}
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-24"
---

# Casos de uso — /advisor/cliente/{empresa}

## UC-ADVC-01 — Ver o mês de quem deu acesso, e só dele
Status: 🧪 (`Modules/Financeiro/Tests/Feature/RotinasDeIntegracaoContratoTest.php`)
Dado um contador com acesso a uma empresa · Quando abre o cliente · Então vê o resultado do mês e baixa as contas; a empresa que não deu acesso, ou o tirou, responde 404.

## UC-ADVC-02 — Trocar o mês e baixar, sem botão que grava
Status: 🧪 (`tests/js/financeiro-portal-do-contador.test.tsx`)
O mês escolhido vai na página e na planilha; a tela só tem voltar, mês e baixar.


## Trilha do tempo
- 2026-12-24 · [CC] criado com a US-FIN-102, desligada por empresa.
