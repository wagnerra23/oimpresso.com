---
id: pages-juridico-escritorioprova-casos
casos: Jurídico · /juridico/escritorio/casos/{id}/provas/{prova}
irmaos: EscritorioProva.charter.md (lei) · EscritorioProva.tsx (tela)
tecnica: Caso de uso = narrativa do advogado do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: texto lido pela IA indo para o dossiê sem conferência, ou prova de outra empresa aberta, quebra a zona Amarela da ADR 0468, o sigilo profissional e a LGPD.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR do lote J2"
related_us: [US-JURIDICO-016]
---

# Casos de Uso & Aceite — Jurídico · /juridico/escritorio/casos/{id}/provas/{prova}

> **Âncora:** ADR 0468 D5, SPEC US-JURIDICO-016, Lei 8.906/94 art. 1º II. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESPROV-01 · Leitura por OCR só com a flag ligada, em fila e com a empresa · `must`
- **Aceite:** Dado o OCR desligado (padrão) · Quando o advogado envia uma prova · Então nada entra na fila e a leitura fica `pendente`. Com `juridico.ocr.ligado` · Então o job `LerProvaPorOcr` entra na fila com a empresa e a prova da 98.
- **Teste:** `ProvasOcrContratoTest` — `UC-ESPROV-01`.
- **Status: 🧪**

## UC-ESPROV-02 · O que a IA leu é rascunho, cifrado e sem citação inventada · `must`
- **Aceite:** Dado uma prova pendente e o provedor na lista sem treino · Quando a fila lê · Então a prova fica `lida` (não conferida), o texto e a sugestão ficam cifrados no banco, trecho que não está no texto é descartado, tipo fora do catálogo vira vazio e a leitura grava em jr_acessos; o texto não serve ao dossiê até a conferência. Provedor fora da lista ou PDF acima do limite de páginas → `falhou`, sem chamar a IA.
- **Teste:** `ProvasOcrContratoTest` — `UC-ESPROV-02`.
- **Status: 🧪**

## UC-ESPROV-03 · Prova aberta mostra o rascunho e grava o acesso · `must`
- **Aceite:** Dado uma prova lida da 98 · Quando o advogado abre `/juridico/escritorio/casos/{id}/provas/{prova}` · Então vê o texto, a sugestão e os trechos, e a abertura fica em jr_acessos. A prova da 98 pelo caso da 99, ou o advogado da 99 abrindo a da 98 → 404.
- **Teste:** `ProvasOcrContratoTest` — `UC-ESPROV-03`.
- **Status: 🧪**

## UC-ESPROV-04 · Conferência do advogado · `must`
- **Aceite:** Dado uma prova lida · Quando o advogado aceita com tipo e data (corrigindo ou não o texto) · Então a prova fica `conferida` com quem e quando, o texto conferido passa a servir ao dossiê, a sugestão da IA fica guardada e a conferência vai para jr_acessos com os campos corrigidos. Conferir de novo é recusado; tipo inexistente é recusado; a 99 não confere a prova da 98.
- **Teste:** `ProvasOcrContratoTest` — `UC-ESPROV-04`.
- **Status: 🧪**

## UC-ESPROV-05 · Ler de novo · `should`
- **Aceite:** Dado uma prova cuja leitura falhou · Quando o advogado pede "Ler de novo" com o OCR ligado · Então ela volta a `pendente` e entra na fila; com o OCR desligado ou prova já conferida, é recusado.
- **Teste:** `ProvasOcrContratoTest` — `UC-ESPROV-05`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** "Ligado a: Qn" em cada trecho e "O que este laudo não diz" (protótipo ProvaAberta) — dependem da matriz (US-JURIDICO-017).
- **[BACKLOG]** "+ Marcar trecho" à mão pelo advogado.

## Trilha do tempo
- 2026-12-03 · [CC] criado com a US-JURIDICO-016 (OCR como rascunho, Prova aberta, conferência). Refs: UI-0013 · ADR 0264 G-1/G-2.
