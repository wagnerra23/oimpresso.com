---
id: resources-js-pages-loja-campanhas-index-casos
casos: Clientes para chamar · /loja/campanhas
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: mensagem a quem não autorizou é problema com a lei e com a cliente.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

# Casos de Uso & Aceite — Clientes para chamar

> A conta, a gravação e a separação entre empresas ficam em UC-VLOJ-520 a 526 (`tests/Feature/Domain/Loja/CampanhasDaLojaTest.php`). Aqui, o que é da tela.

## UC-CAMPL-01 · Chamar e marcar
- **Persona:** vendedora
- **Aceite:** Dado a lista do dia · Quando abre a mensagem e marca · Então o texto é o daquela cliente, a tela diz que nada é enviado, e grava com o motivo
- **Teste:** `tests/js/loja-atacado-e-clientes.test.tsx`
- **Regressão que defende:** marcar a cliente errada
- **Status: ⬜** (contrato nasce neste PR)

## UC-CAMPL-02 · Montar a campanha
- **Persona:** gerente
- **Aceite:** Dado só o que foi preenchido · Quando pede quantas e grava · Então o filtro vai sem os vazios e a lista abre
- **Teste:** `tests/js/loja-atacado-e-clientes.test.tsx`
- **Regressão que defende:** filtro zerado virar regra
- **Status: ⬜** (contrato nasce neste PR)
