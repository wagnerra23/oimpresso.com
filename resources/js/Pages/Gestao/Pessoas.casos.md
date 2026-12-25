---
casos: Gestao/Pessoas
irmaos: Pessoas.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Gestao/Pessoas

> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Prova: `tests/Feature/GestaoPessoas/PessoasTest.php` (MySQL real, dados fictícios) e a abertura da tela em
> `tests/gestao-telas.test.tsx`.

---

## UC-PES-01 · O responsável vê a equipe dele e os setores abaixo; a pessoa vê só a si
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-02 · O substituto aprova no lugar do responsável só nas datas combinadas
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-03 · O responsável do setor aprova a licença da equipe; de outro setor, não
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-04 · Documento fica cifrado e restrito, avisa antes de vencer, e renovar tira o aviso
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-05 · Só a própria pessoa confirma que leu
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-06 · Avaliação guarda critérios e média, e o histórico fica na ficha
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-07 · Listas de entrada e de saída nascem com responsável e prazo, sem repetir
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-08 · Mudança de cargo e salário guarda o antes, espera a data e esconde o salário de quem não pode ver
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-09 · Quem leu dado de outra pessoa fica anotado; ler o próprio, não
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-10 · Reembolso pede foto, ninguém aprova o próprio, e acima do limite sobe um nível antes de virar conta
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-11 · Organograma mostra setores em árvore com responsável e pessoas
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-12 · Aniversário sem o ano e tempo de casa
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-13 · Entradas e saídas do ano por setor e motivo
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-14 · A pessoa baixa a cópia dos próprios dados; apagar só o que a lei não manda guardar, de quem saiu
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-15 · Férias do ano mostram quem do setor tira junto
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-16 · Vender férias vai até um terço e sai do saldo
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-17 · Férias coletivas lançam para o setor todo ou para ninguém
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-18 · Vaga recebe candidatos e fecha na contratação
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-19 · Pesquisa anônima: uma resposta por pessoa, sem ligação com o nome, e resultado só com cinco
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-20 · Pessoa e registro da empresa vizinha não abrem
- **Teste:** `tests/Feature/GestaoPessoas/PessoasTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-01 · A pessoa nova entra com cargo, setor, contato e data de entrada, e aparece completa na equipe
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-02 · Com a ficha ligada, quem não vê a folha não vê nem muda o salário no cadastro
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-05 · O gestor aprova ou recusa a licença com motivo, e a pessoa recebe a resposta
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-06 · Férias perto de vencer avisam antes do prazo, e não depois de tiradas
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PROV-11 · Com mais de cem pessoas no mês, as telas não fazem uma consulta por pessoa
- **Teste:** `tests/Feature/GestaoPessoas/ProvasDeGestaoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-21 · A cópia dos dados que o cadastro baixa não leva salário para quem não vê a folha
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-22 · Abrir e mudar o salário no cadastro fica anotado, com o antes e o depois
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-23 · Quem é desativado ou desligado com a tela aberta perde o acesso no próximo clique
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-24 · O substituto que começa depois do pedido vê e decide; com o responsável desligado, decide o RH
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-25 · O responsável do setor decide licença e ajuste de ponto da equipe na tela dele, e só da equipe
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## UC-PES-26 · Quem saiu no meio do mês ainda tem o espelho daquele mês, e some do seguinte
- **Teste:** `tests/Feature/GestaoPessoas/AcessoLojaEPeriodoTest.php` (o cenário Dado/Quando/Então é o corpo do teste citado).
- **Status: 🧪**

---

## Trilha do tempo
- 2026-12-25 · depois das primeiras fotos: textos no singular e no plural, sem nome repetido, e a tabela larga vira ficha no celular (UC-PES-01 e UC-PES-12).
- 2026-12-24 · nasceu com a tela, a partir da lista de casos de gestão por porte.
