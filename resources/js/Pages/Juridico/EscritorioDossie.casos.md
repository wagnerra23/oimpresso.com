---
id: pages-juridico-escritoriodossie-casos
casos: Jurídico · /juridico/escritorio/casos/{id}/dossie
irmaos: EscritorioDossie.charter.md (lei) · EscritorioDossie.tsx (tela)
tecnica: Caso de uso = narrativa do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: dado de saúde do cliente de um escritório aparecendo para outro, ou rascunho de IA saindo numa peça, quebra sigilo profissional e LGPD.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR do lote J2"
related_us: [US-JURIDICO-019]
---

# Casos de Uso & Aceite — Jurídico · /juridico/escritorio/casos/{id}/dossie

> **Âncora:** ADR 0468, SPEC US-JURIDICO-019, LOTE-J2.md. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESCDOS-00 · A prévia mostra só prova aceita · `must`
- **Aceite:** Dado um caso da 98 com uma prova conferida e outra só lida pela IA, ligada como forte a um quesito · Quando o advogado abre `/juridico/escritorio/casos/{id}/dossie` · Então a prévia lista só a conferida, sem o caminho do arquivo, o quesito ligado só à não conferida aparece como lacuna, nenhum texto lido por OCR aparece, e a visita fica no registro como `dossie_visto`.
- **Teste:** `DossieContratoTest` — `UC-ESCDOS-00`.
- **Status: 🧪**

## UC-ESCDOS-01 · Sem a revisão completa não gera · `must`
- **Aceite:** Dado o caso da 98 · Quando o advogado manda gerar sem marcar os quatro itens da revisão (ou marcando só três) · Então cada item faltante volta com erro e nada é gravado em `jr_dossies` nem no registro.
- **Teste:** `DossieContratoTest` — `UC-ESCDOS-01`.
- **Status: 🧪**

## UC-ESCDOS-02 · Gerar grava a versão com o hash e o registro · `must`
- **Aceite:** Dado o caso da 98 com a revisão completa · Quando o advogado gera · Então o PDF fica no disco privado, `jr_dossies` ganha a versão 1 com o sha256 do arquivo salvo, as páginas e quem gerou, e o registro grava `exportado` com versão, hash e número de provas; gerar de novo cria a versão 2.
- **Teste:** `DossieContratoTest` — `UC-ESCDOS-02`.
- **Status: 🧪**

## UC-ESCDOS-03 · Baixar uma versão · `must`
- **Aceite:** Dado uma versão gerada · Quando o advogado baixa o PDF · Então recebe `application/pdf` e o download fica no registro (`documento_baixado` com o id da versão).
- **Teste:** `DossieContratoTest` — `UC-ESCDOS-03`.
- **Status: 🧪**

## UC-ESCDOS-04 · Isolamento 98 × 99 · `must`
- **Aceite:** Dado o caso da 99 · Quando o advogado da 98 abre, gera ou baixa o dossiê dele · Então 404 e nada é gravado; o advogado da 99 também recebe 404 ao abrir ou baixar o dossiê da 98, por qualquer caminho.
- **Teste:** `DossieContratoTest` — `UC-ESCDOS-04`.
- **Status: 🧪**

## UC-ESCDOS-05 · Versão só se inclui · `must`
- **Aceite:** Dado uma versão gerada · Quando alguém tenta mudar ou apagar · Então é recusado.
- **Teste:** `DossieContratoTest` — `UC-ESCDOS-05`.
- **Status: 🧪**
