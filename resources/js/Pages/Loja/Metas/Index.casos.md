---
id: resources-js-pages-loja-metas-index-casos
casos: Metas do mês · /loja/metas
irmaos: Index.charter.md (lei) · Index.tsx
tecnica: Caso de uso = narrativa da operadora + critério de aceite verificável (Dado/Quando/Então)
por_que: a vendedora cobra o que esta tela mostra; o número daqui tem de ser o que a folha paga.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "nasce neste PR; veredito pendente do Vitest do ci.yml"
---

<!-- REVALIDAÇÃO 2026-12-25 (G-6): sem o módulo das faixas no plano, a tela diz onde fica o percentual fixo; e largura dos campos estreitos (`w-NN!`), que o campo padrão alargava por cima do nome (UC-VLOJ-754). -->

# Casos de Uso & Aceite — Metas do mês

> 2026-12-25: o percentual do cartão "Vendido" compara só as lojas que têm meta, e a tela diz isso (UC-VLOJ-740).

> A conta, a folha e a separação entre empresas ficam em UC-VLOJ-227 a 230 (`tests/Feature/Domain/Loja/MetasDaLojaTest.php`). Aqui, o que é da tela.

## UC-METAL-01 · Quanto falta, por dia
- **Persona:** vendedora
- **Aceite:** Dado 30% da meta a 10 dias do fim · Quando abre · Então lê quanto falta, quanto por dia e o que falta para a próxima faixa; passou de 100%, a barra fica cheia e diz "meta batida"
- **Teste:** `tests/js/loja-metas.test.tsx`
- **Regressão que defende:** barra que passa do fim da tela
- **Status: ⬜** (contrato nasce neste PR)

## UC-METAL-02 · A vendedora vê a dela
- **Persona:** vendedora
- **Aceite:** Dado quem não gere metas · Quando abre · Então vê "Sua meta", sem lojas e sem botão de gravar
- **Teste:** `tests/js/loja-metas.test.tsx`
- **Regressão que defende:** botão que dá erro ao clicar
- **Status: ⬜** (contrato nasce neste PR)

## UC-METAL-03 · Gravar a meta da loja
- **Persona:** gerente
- **Aceite:** Dado o mês aberto · Quando digita 2.500,00 e salva · Então grava 2500 na loja e no mês da tela; trocar o mês recarrega
- **Teste:** `tests/js/loja-metas.test.tsx`
- **Regressão que defende:** meta gravada no mês errado
- **Status: ⬜** (contrato nasce neste PR)
