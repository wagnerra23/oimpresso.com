---
id: resources-js-pages-financeiro-rotinas-index-casos
casos: Rotinas · /financeiro/rotinas
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso.
owner: wagner
last_run: "2026-12-24"
---

# Casos de Uso & Aceite — Rotinas do Financeiro

> **Âncora:** US-FIN-100 e US-FIN-101 do [SPEC do Financeiro](../../../../../memory/requisitos/Financeiro/SPEC.md).
>
> **Status:** ✅ passa (prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou.

## UC-FROT-01 · Desligada não existe `[must]`
- **Persona:** Eliana [E].
- **Aceite:** Dado nenhuma função ligada · Quando abre a tela ou chama uma rotina · Então responde 404; ligada uma, só ela aparece.
- **Teste:** RotinasDoFinanceiroContratoTest ("nasce desligada").
- **Status: 🧪**

## UC-FROT-02 · A prévia não grava, e o envio repetido grava uma vez `[must]`
- **Persona:** Eliana [E].
- **Aceite:** Dado uma rotina preenchida · Quando vê a prévia, confirma e o envio chega duas vezes · Então nada é gravado na prévia e só uma vez na confirmação; se os números mudaram, para.
- **Teste:** RotinasDoFinanceiroContratoTest ("a prévia não grava").
- **Status: 🧪**

## UC-FROT-03 · Só se confirma o que se viu `[must]`
- **Persona:** Eliana [E].
- **Aceite:** Dado a prévia na tela · Quando muda um campo · Então a prévia some e o botão de confirmar também.
- **Teste:** tests/js/financeiro-rotinas.test.tsx.
- **Status: 🧪**

## UC-FROT-04 · A consulta só mostra `[must]`
- **Persona:** Wagner [W].
- **Aceite:** Dado uma consulta ligada · Quando pede o resultado · Então vê o quadro e baixa a planilha; confirmar não existe e responde 404.
- **Teste:** RotinasDaEmpresaGrandeContratoTest ("a consulta mostra e não confirma").
- **Status: 🧪**

## UC-FROT-05 · Conta de outra empresa não entra `[must]`
- **Persona:** invariante de plataforma (ADR 0093).
- **Aceite:** Dado conta, pessoa ou plano da empresa vizinha · Quando tenta usar o id · Então a rotina recusa e nada é gravado.
- **Teste:** RotinasDoFinanceiroContratoTest e RotinasDaEmpresaGrandeContratoTest.
- **Status: 🧪**

## UC-FROT-06 · Quem pede não aprova `[must]`
- **Persona:** Wagner [W].
- **Aceite:** Dado alçada, troca de dados bancários ou protesto · Quando a mesma pessoa tenta aprovar · Então é recusada; outra pessoa consegue.
- **Teste:** RotinasDaEmpresaGrandeContratoTest ("alçada", "lote de pagamentos", "protesto").
- **Status: 🧪**
