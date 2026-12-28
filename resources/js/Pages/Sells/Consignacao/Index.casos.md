---
casos: Consignações — remessa ao revendedor · /vendas/consignacoes
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a remessa tira mercadoria do estoque e guarda o que está em poder do revendedor; valor, estoque e isolamento por empresa não mudam num refactor visual.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "criado em 2026-12-14 (roteiro Devolução V3.2, onda 8). Veredito dos UCs segue o da lane Domain · Pest (MySQL)"
---

# Casos de Uso & Aceite — Consignações

> **Fonte:** protótipo `prototipo-ui/cowork/Wagner/devolucao-v3-2.html` (`CONSIG`, modo consignação) + decisões do Luiz de 2026-12-14.
>
> **Teste:** `tests/Feature/Domain/Devolucao/ConsignacaoOnda8Test.php` — tenant 98 × vítima 99, `DatabaseTransactions`, conta à mão no cabeçalho.
> **Lane:** `Domain · Pest (MySQL)` — `.github/workflows/domain-pest.yml`.
>
> **Status:** ✅ passa (manifesto G-7) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## UC-CONS-01 · A remessa tira a mercadoria da loja e ela fica em poder do revendedor `[must]`
- **Aceite:** Dado a loja com 50 un · Quando cria a remessa de 20 un a 35,00 · Então a loja fica com 30 (lotes 30), em poder 20 (700,00), nenhuma conta a receber, o ajuste de estoque tem valor 0 e a referência CS-x · A lista mostra a remessa aberta e os KPIs 1 / 20 un / 700,00 · "Com nota" só fica guardado.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONS-01` e `UC-CONS-01b` (cancelar sem acerto devolve tudo).
- **Status: 🧪**

## UC-CONS-02 · Remessa, revendedor, local e produto de outra empresa `[T0]` `[must]`
- **Aceite:** Dado a remessa do tenant 99 · Quando o 98 abre o acerto, fecha, cancela ou pede `?ver=` · Então 404 ou nada · Revendedor, local e produto do 99 são recusados na remessa do 98 · As buscas não mostram nada do 99 · Nada muda no 99.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONS-02`.
- **Status: 🧪**

## UC-CONS-03 · Chave desligada `[must]`
- **Aceite:** Dado `VENDAS_CONSIGNACAO` desligada (ou ligada só para outra empresa) · Então a lista e as gravações respondem 404 e Nova devolução não tem o filtro Consignação.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONS-03`.
- **Status: 🧪**

## UC-CONS-04 · O ajuste da remessa não é excluído em Ajuste de estoque `[must]`
- **Aceite:** Dado uma remessa aberta ou encerrada · Quando alguém exclui o ajuste CS-x em Ajuste de estoque · Então é recusado com o número da remessa e nada muda · Cancelar a remessa continua devolvendo tudo · O ajuste comum segue excluível.
- **Teste:** `ConsignacaoOnda8Test` — `UC-CONS-04`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Posição de estoque com o que está em poder dos revendedores: hoje a remessa sai do saldo da loja e o valor só aparece em Consignações. Decisão de produto do Wagner.
- **[BACKLOG]** NF-e de remessa (5.917) e de retorno (1.918/1.919), depois do contador.

---

## Condicional da loja (`tipo=condicional`)

Os casos estão em [`regras-da-loja.casos.md`](../../../../../memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md): UC-VLOJ-100 a 105, 109 a 113 e 115.
Testes: `tests/Feature/Domain/Loja/CondicionalTest.php` e `tests/js/condicional-da-loja.test.tsx`. Sem o tipo, esta tela segue os casos acima.

## UC-CONS-05 · A nota da condicional na gaveta
- **Aceite:** Dado a chave `nota_da_condicional` · Quando abre a condicional · Então vê a nota da saída e a de cada acerto, o que falta e o prazo do ICMS, e prepara a que falta ali · Sem a chave, a gaveta é a de antes.
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx` — `UC-CONS-05`. Servidor: UC-VLOJ-650 a 659 em `tests/Feature/Domain/Loja/NotaDaCondicionalTest.php`.
- **Status: ⬜** (contrato nasce neste PR)

## UC-CONS-06 · Aviso dos 60 dias
- **Aceite:** Dado uma peça fora a 10 dias ou menos do fim da suspensão do ICMS · Quando abre a lista · Então ela aparece no aviso, e o botão abre a condicional.
- **Teste:** `tests/js/loja-notas-e-acerto.test.tsx` — `UC-CONS-06`.
- **Status: ⬜** (contrato nasce neste PR)

- 2026-12-25 · [W+C] defeitos do percurso da loja de roupa, casos UC-VLOJ em `memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md`. **UC-VLOJ-720**: a busca de cliente diz "Procurando..." até o servidor responder.
