---
id: resources-js-pages-site-situacao-casos
casos: Situação do sistema · /situacao
irmaos: Situacao.charter.md (lei) · Situacao.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: quem está com o sistema fora do ar precisa de um lugar para saber se é com ele ou com todos.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Situação do sistema

> Testes: [`PlataformaDeOperacaoTest.php`](../../../../tests/Feature/Users/PlataformaDeOperacaoTest.php), lane `acessos-pest.yml` (MySQL).
> **Status:** ✅ passa · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

## UC-SITU-01 · Ver se o sistema está no ar, sem entrar
- **Aceite:** Dado a página pública ligada nas regras do sistema inteiro e alguém sem login · Quando abre `/situacao` · Então vê cada parte funcionando ou com problema, os avisos e os últimos 30 dias · E não vê dado de empresa nenhuma, nem o ensaio da cópia · E dia sem contagem aparece como sem contagem, não como parada · E desligada, só a equipe da plataforma abre.
- **Status: 🧪**

## UC-SITU-02 · Avisar de uma parada
- **Aceite:** Dado a equipe da plataforma · Quando publica um aviso · Então ele aparece na página e numa faixa para quem usa o sistema, até ser encerrado · E quem não é da plataforma recebe 403.
- **Status: 🧪**

## UC-SITU-03 · Mudar as regras do sistema inteiro pela tela
- **Aceite:** Dado a equipe da plataforma · Quando muda uma regra no fim da página · Então ela vale para todas as empresas na hora, fica na auditoria com o antes e o depois, e desligar volta ao que era · E valor fora da faixa é recusado com o motivo · E o que está definido no servidor aparece e não muda ali · E quem não é da plataforma não recebe as regras e leva 403 ao gravar.
- **Status: 🧪**

## UC-SITU-04 · Uma empresa pesada não atrasa a fila das outras
- **Aceite:** Dado a regra "Empresas se revezam na fila" ligada e uma empresa com muitos trabalhos esperando · Quando outra pede um · Então o dela é o próximo a rodar, sem esperar os da primeira · E dentro de cada empresa a ordem é a de chegada · E trabalho que volta para a fila continua sendo da mesma empresa · E desligada, ou se a escolha falhar, a fila anda por ordem de chegada. Teste: `FilaEmRodizioTest.php`.
- **Status: 🧪**
