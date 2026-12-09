---
id: pages-juridico-escritorioquesitos-casos
casos: Jurídico · /juridico/escritorio/quesitos (+ sugestão da IA na matriz e pedidos das lacunas do caso)
irmaos: EscritorioQuesitos.charter.md (lei) · EscritorioQuesitos.tsx (tela) · _components/MatrizDoCaso.tsx · _components/LacunasDoCaso.tsx
tecnica: Caso de uso = narrativa do advogado do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: rascunho de IA virando prova sem o advogado, ou dado de um escritório aparecendo para outro, quebra sigilo profissional, LGPD e a regra da OAB.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR do lote J2"
related_us: [US-JURIDICO-017, US-JURIDICO-018]
---

# Casos de Uso & Aceite — Jurídico · Quesitos, sugestão da IA e lacunas

> **Âncora:** ADR 0468 (D4 catálogo versionado, D5 zona Amarela), SPEC US-JURIDICO-017/018, Lei 8.906/94. Os UCs não
> derivam do `.tsx`. As rotas de sugestão e de pedido são do `EscritorioQuesitosController`; a UI delas vive nas abas
> Matriz e Lacunas do caso (`EscritorioCaso.tsx`).
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESQUE-00 · Catálogo por modelo, com o uso da própria empresa · `must`
- **Aceite:** Dado o catálogo-guia e um caso do escritório da 98 com uma prova de laudo ligada forte a D06 · Quando o advogado da 98 abre `/juridico/escritorio/quesitos` · Então vê os modelos incapacidade, pcd e bpc com os quesitos de cada um, o modelo pcd usado em 1 caso e "Laudo médico" em D06; a mesma tela para o advogado da 99 mostra 0 casos e nada em D06.
- **Teste:** `QuesitosContratoTest` — `UC-ESQUE-00`.
- **Status: 🧪**

## UC-ESQUE-01 · Sugestão da IA desligada devolve 404 · `must`
- **Aceite:** Dado a flag `juridico.ia_sugestao_matriz` desligada · Quando o advogado pede sugestões · Então 404 e nenhum rascunho gravado.
- **Teste:** `QuesitosContratoTest` — `UC-ESQUE-01`.
- **Status: 🧪**

## UC-ESQUE-02 · Sugestão é rascunho e a saída da IA não é confiável · `must`
- **Aceite:** Dado a flag ligada e a IA devolvendo uma sugestão válida, uma de prova de outra empresa, uma de quesito de outro benefício e uma de força inventada · Quando o advogado pede sugestões · Então só 1 rascunho `pendente` é gravado, a matriz e a completude não mudam e o texto lido da prova não é enviado à IA (flag de texto desligada).
- **Teste:** `QuesitosContratoTest` — `UC-ESQUE-02`.
- **Status: 🧪**

## UC-ESQUE-03 · Aceite grava quem e quando; descarte fica no histórico · `must`
- **Aceite:** Dado um rascunho pendente · Quando o advogado aceita · Então a ligação entra em `jr_prova_quesito` com quem aceitou, o rascunho vira `aceita` com quem e quando, e aceitar de novo é recusado. Descartar outro rascunho o marca `descartada` sem gravar ligação. A 99 não decide rascunho da 98 (404).
- **Teste:** `QuesitosContratoTest` — `UC-ESQUE-03`.
- **Status: 🧪**

## UC-ESQUE-04 · Completude por benefício conta só prova forte aceita · `must`
- **Aceite:** Dado o caso PcD com D06 forte e um rascunho pendente em D07 · Quando a completude por benefício é calculada · Então PcD 10% (1 de 10), BPC 8% (1 de 12), incapacidade 0% de 12; o rascunho não conta.
- **Teste:** `QuesitosContratoTest` — `UC-ESQUE-04`.
- **Status: 🧪**

## UC-ESQUE-05 · Lacunas do benefício pretendido com o modelo de solicitação · `must`
- **Aceite:** Dado o caso PcD com D06 forte e D01 parcial · Quando as lacunas são calculadas · Então são 9 (D01 parcial, as demais lacuna), D06 não aparece, cada lacuna traz destinatários sugeridos e um texto que não promete resultado nem orienta a conclusão do profissional.
- **Teste:** `LacunasContratoTest` — `UC-ESQUE-05`.
- **Status: 🧪**

## UC-ESQUE-06 · Pedido é registro, e a ação some quando a prova forte chega · `must`
- **Aceite:** Dado a lacuna D07 · Quando o advogado registra o pedido ao cliente · Então o pedido fica em `jr_pedidos_lacuna` (texto cifrado, quem registrou), nada é enviado, a projeção sobe e o pedido aparece "aguardando"; depois que uma prova é ligada forte a D07, D07 sai das lacunas e o pedido fica "atendido". Pedido para quesito já forte ou de outro benefício é recusado; a 99 não registra pedido no caso da 98 (404).
- **Teste:** `LacunasContratoTest` — `UC-ESQUE-06`.
- **Status: 🧪**

## UC-ESQUE-07 · Provedor de IA fora da lista dos que não treinam: nada é enviado · `must`
- **Aceite:** Dado a flag ligada, uma prova conferida com texto lido e o provedor de IA fora de `juridico.ocr.provedores_sem_treino` · Quando o advogado pede sugestões · Então a IA não é chamada (nem com título, tipo e data), a tela avisa que a sugestão está indisponível e nenhum rascunho é gravado. É a mesma trava da leitura por OCR (UC-ESPROV-02).
- **Teste:** `QuesitosContratoTest` — `UC-ESQUE-07`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Quesitos próprios do escritório e "Duplicar modelo" (protótipo Quesitos.dc.html) — exige quesito com `business_id`, decisão de schema.
- **[BACKLOG]** Pedido ao cliente pelo app (NucleoPaciente) com prazo e acompanhamento — hoje é só registro.
- **[BACKLOG]** Texto oficial dos quesitos da Recomendação Conjunta CNJ/AGU/MTPS nº 1/2015 como modelo `cnj` — só depois de transcrito e conferido na fonte.

## Trilha do tempo
- 2026-12-03 · [CC] criado com o restante da US-JURIDICO-017 (sugestão da IA, completude por benefício, tela de Quesitos) e a US-JURIDICO-018 (lacunas e pedidos). Refs: ADR 0468 · ADR 0264 G-1/G-2.
