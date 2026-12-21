---
id: modules-producao-pages-producao-ordens-index-casos
casos: Produção · Ordens de Serviço · /producao/ordens
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do gestor + critério de aceite verificável (Dado/Quando/Então)
por_que: OS de outra empresa na lista é vazamento Tier 0; valor para quem não vê venda expõe preço; etapa errada esconde atraso.
owner: wagner
last_run: "2026-12-21"
---

# Casos de Uso & Aceite — Produção · Ordens de Serviço (`/producao/ordens`)

> **Âncora:** `prototipo-ui/cowork/Wagner/os-page.jsx` (rota `os`). Fonte do caso: decisão [W] 2026-12-21
> + o protótipo; o código só confirma. Teste: `Modules/Producao/Tests/Feature/ProducaoOrdensContratoTest.php`.

## UC-PCOS-01 · Vejo todas as OS da minha empresa numa lista só · `must`

**Dado** uma OS por item da Produção e uma OS da Comunicação Visual na minha empresa, e uma OS de outra empresa
**Quando** abro Ordens de Serviço **Então** vejo as duas da minha empresa com número, cliente, produto, responsável e
prazo · A OS da outra empresa não aparece · Prazo que vence antes vem em cima.

Status: 🧪

## UC-PCOS-02 · A etapa de cada OS cai no passo certo do stepper · `must`

**Dado** OS em etapas diferentes **Então** cada linha traz o rótulo da etapa da fonte e o passo do stepper
(orçado · aprovação de arte · produção · acabamento · expedição · entregue) · Concluída/entregue e cancelada não
contam como abertas · Aberta com prazo antes de hoje vem marcada atrasada.

Status: 🧪

## UC-PCOS-03 · Valor só para quem vê venda · `must`

**Dado** uma OS por item cuja linha da venda tem preço 120,00 e quantidade 3 **Quando** quem tem `sell.view` abre a
lista **Então** o valor é 360,00 · Para quem não tem, o valor vem vazio.

Status: 🧪

## UC-PCOS-04 · A porta da tela · `must`

**Dado** a flag `useV2ProducaoOrdens` desligada para a empresa **Então** a tela responde 404 · Ligada, quem não passa
no gate de nenhuma fonte recebe 403 · Quem só tem a permissão da CV vê só as OS da CV.

Status: 🧪

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Chego na tela pelo menu: "Ordens de Serviço" no grupo PRODUÇÃO, logo após "Painel de produção", só com a flag e o acesso a uma fonte (onda 3).
- **[BACKLOG]** Abas Abertas · Atrasadas · Todas · por passo, filtro por responsável e busca (onda 2, a Page).
- **[BACKLOG]** Nova OS, aprovar arte e ações em lote do protótipo: dependem de decisão sobre onde a OS nasce fora da venda.

## Trilha do tempo
- 2026-12-21 · [CC] trio carimbado por criar-tela.mjs e movido para o módulo; UCs escritos a partir do protótipo e da decisão [W]. Onda 1 = backend + teste.
