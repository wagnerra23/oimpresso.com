---
casos: Uma contagem de estoque · /estoque/contagens/{contagem}
irmaos: Show.charter.md (lei) · Show.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a aprovação muda o saldo e o valor do estoque; a conta precisa ser feita à mão e conferida por outra pessoa.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente da lane Domain · Pest (MySQL)"
---

# Casos de Uso & Aceite — Uma contagem

> Os casos desta tela são os da loja, em
> [`regras-da-loja.casos.md`](../../../../../memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md); aqui fica só o mapa.
> Testes: `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php` (98 × 99) e `tests/js/contagem-de-estoque.test.tsx`.

| Caso | O que defende |
|---|---|
| UC-VLOJ-117 | o leitor soma, a leitura reenviada não soma de novo, o número errado se corrige |
| UC-VLOJ-119 | a venda feita depois de contar não vira falta |
| UC-VLOJ-120 | só a diferença aprovada mexe no saldo, uma vez |
| UC-VLOJ-121 | quem contou não aprova; o administrador aprova |
| UC-VLOJ-122 | quem só conta não vê saldo, diferença nem custo |
| UC-VLOJ-123 | peça não lida aparece e só vira zero com confirmação |
| UC-VLOJ-124 | contar de novo congela o saldo da hora |
| UC-VLOJ-125 | a mesma falta não é tirada duas vezes |
| UC-VLOJ-128 | falta maior que o saldo de agora é recusada inteira |
| UC-VLOJ-129 | a tela: foco no leitor, falha de rede, recontar e aprovar |
| UC-VLOJ-566 a 568 | leitora de RFID: etiqueta conta uma vez, a desconhecida se liga e conta (`tests/js/loja-ultimos-casos.test.tsx`, servidor em `InventarioPorRfidTest.php`) |

> Os casos abaixo são do estoque em geral ([US-ESTOQUE-008](../../../../../memory/requisitos/Estoque/SPEC.md)).
> Testes: `tests/Feature/Estoque/ContagemPelaRegraTest.php` e `tests/js/contagem-de-estoque.test.tsx`.

| Caso | O que defende |
|---|---|
| UC-SUPRI-51 | a tela também abre pela regra `contagem_de_estoque` de suprimentos, sem a chave da loja |
| UC-SUPRI-52 | diferença acima do limite da empresa só fecha depois de contar o item de novo, sem dizer o saldo |
| UC-SUPRI-53 | com `contagem_aprovada_por_outro`, quem abriu não aprova, nem sendo administrador |
| UC-SUPRI-54 | a câmera do celular lê o código e soma como o leitor; sem câmera, a tela diz e segue digitando |
