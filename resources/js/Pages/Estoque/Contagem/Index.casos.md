---
casos: Contagem de estoque · /estoque/contagens
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é por aqui que a contagem nasce; setor, loja e empresa errados fariam contar (e ajustar) a peça errada.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente da lane Domain · Pest (MySQL)"
---

# Casos de Uso & Aceite — Contagem de estoque (lista)

> Os casos desta tela são os da loja, em
> [`regras-da-loja.casos.md`](../../../../../memory/requisitos/Vestuario/_telas/regras-da-loja.casos.md); aqui fica só o mapa.
> Testes: `tests/Feature/Domain/Loja/ContagemDeEstoqueTest.php` (98 × 99) e `tests/js/contagem-de-estoque.test.tsx`.

| Caso | O que defende |
|---|---|
| UC-VLOJ-116 | desligada não existe; ligada, só abre para quem conta ou aprova, e o menu acompanha |
| UC-VLOJ-118 | contagem por categoria, marca ou coleção |
| UC-VLOJ-125 | uma contagem aberta por loja |
| UC-VLOJ-126 | sugestão do dia: só os itens que mais venderam na loja |
| UC-VLOJ-468 | contagem rotativa: a lista do dia pela curva ABC, a mais atrasada primeiro |
| UC-VLOJ-127 | [T0] empresa vizinha e loja que não é do usuário |
