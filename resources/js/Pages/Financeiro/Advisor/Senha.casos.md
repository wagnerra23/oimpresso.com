---
id: resources-js-pages-financeiro-advisor-senha-casos
casos: Criar a senha do portal do contador · /advisor/senha/{contador}
irmaos: charter ao lado (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-24"
---

# Casos de uso — /advisor/senha/{contador}

## UC-ADVS-01 — Criar a senha pelo link do e-mail
Status: 🧪 (`Modules/Financeiro/Tests/Feature/RotinasDeIntegracaoContratoTest.php`)
Dado o convite de uma empresa · Quando o contador abre o link assinado e cria a senha · Então entra no portal; o link não serve de novo e a empresa não vê a senha.

## UC-ADVS-02 — Erro na tela, sem perder o caminho
Status: 🧪 (`tests/js/financeiro-portal-do-contador.test.tsx`)
Senhas diferentes ou curtas mostram o motivo na tela, e os campos voltam vazios.


## Trilha do tempo
- 2026-12-24 · [CC] criado com a US-FIN-102, desligada por empresa.
