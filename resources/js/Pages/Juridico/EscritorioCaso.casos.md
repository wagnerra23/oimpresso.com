---
id: pages-juridico-escritoriocaso-casos
casos: Jurídico · /juridico/escritorio/casos/{id}
irmaos: EscritorioCaso.charter.md (lei) · EscritorioCaso.tsx (tela)
tecnica: Caso de uso = narrativa do advogado do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: caso do escritório aparecendo para outra empresa, ou o modo associação mudando de comportamento, quebra sigilo profissional e LGPD.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR do lote J2"
related_us: [US-JURIDICO-013, US-JURIDICO-014, US-JURIDICO-021]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-ESCAS-11; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Jurídico · /juridico/escritorio/casos/{id}

> **Âncora:** ADR 0468, SPEC US-JURIDICO-013/014, Lei 8.906/94 art. 1º II. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESCAS-00 · O caso abre com as seis abas · `must`
- **Aceite:** Dado o caso do escritório na 98 · Quando o advogado abre `/juridico/escritorio/casos/{id}` · Então vê o cliente, o benefício e as abas Visão geral, Provas, Matriz, Lacunas, Linha do tempo e Dossiê; `?aba=matriz` abre a Matriz e aba desconhecida cai na Visão geral.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-00`.
- **Status: 🧪**

## UC-ESCAS-01 · Outra empresa ou caso da associação → 404 · `must`
- **Aceite:** Dado o caso do escritório na 99 e um caso da associação na 98 · Quando o advogado da 98 tenta abrir cada um · Então 404 nos dois.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-01`.
- **Status: 🧪**

## UC-ESCAS-02 · Caso do escritório não mistura com o da associação · `must`
- **Aceite:** Dado um caso do escritório sem cliente, ou com autorização da associação · Quando é gravado · Então recusa; e o caso da associação sem autorização, plano ou paciente também recusa.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-02`.
- **Status: 🧪**

## UC-ESCAS-03 · Visão geral conta só o que existe · `must`
- **Aceite:** Dado o caso sem prova e sem quesito do benefício · Quando a aba Visão geral abre · Então não mostra porcentagem nem lacuna inventada. Dado dois quesitos do benefício, um com prova forte e outro cuja última ligação é parcial · Então completude 50% e 1 lacuna.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-03`.
- **Status: 🧪**

## UC-ESCAS-04 · CNIS, procuração e prazos do J1 no caso do escritório · `must`
- **Aceite:** Dado o caso do escritório da 98 · Quando o advogado inclui um prazo e gera a procuração pelas ações do J1 · Então os dois ficam no caso e aparecem na Visão geral, com a seção do CNIS; o mesmo caminho para o caso da 99 dá 404 e não grava nada.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-04`.
- **Status: 🧪**

## UC-ESCAS-05 · Catálogo de quesitos-guia por benefício, sem edição · `must`
- **Aceite:** Dado o catálogo v1 carregado pela migration · Quando se pede os quesitos de cada benefício pretendido · Então PcD traz D01..D10, incapacidade 12 e BPC 12 (PcD + 2), todos marcados como guia; mudar ou apagar um quesito é recusado (vira versão nova).
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-05`.
- **Status: 🧪**

## UC-ESCAS-06 · Ligar prova ao quesito na matriz · `must`
- **Aceite:** Dado o caso da 98 com uma prova · Quando o advogado liga a prova a um quesito do benefício com uma força · Então a ligação é gravada com quem registrou, a matriz mostra a situação pela última ligação de cada par, e “Sem prova” desfaz sem apagar a linha. Prova de outra empresa, quesito de outro benefício ou força inexistente são recusados.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-06`.
- **Status: 🧪**

## UC-ESCAS-07 · Enviar e baixar prova do escritório · `must`
- **Aceite:** Dado o caso da 98 · Quando o advogado envia um PDF ou imagem com tipo, título e data · Então o arquivo fica no disco privado na pasta da empresa e do caso, com sha256 e leitura pendente, e envio e download ficam no registro de acesso. Arquivo de outro formato ou tipo inexistente são recusados; a 99 não baixa a prova da 98 nem a 98 envia para o caso da 99.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-07`.
- **Status: 🧪**

## UC-ESCAS-08 · Linha do tempo única e lista de provas · `must`
- **Aceite:** Dado um evento do cliente de 2024, um laudo de 2025 e uma receita sem data · Quando a aba Linha do tempo abre · Então aparecem nessa ordem, com o marco destacado; a aba Provas lista as provas e grava a leitura no registro de acesso.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCAS-08`.
- **Status: 🧪**

## UC-ESCAS-09 · Encerrar o caso: pede o resultado e não apaga nada · `must`
- **Aceite:** Dado o caso do escritório da 98 com uma prova · Quando o advogado encerra sem resultado · Então erro no resultado; com "deferido", o caso fica `encerrado` com o resultado, a prova continua e o registro de acesso ganha `caso_encerrado`. Encerrar de novo é recusado. A 99 recebe 404. Decisão [W] de 2026-12-08: encerrar não apaga nem marca para descarte.
- **Teste:** `EncerramentoContratoTest` — `UC-ESCAS-09`.
- **Status: 🧪**

## UC-ESCAS-10 · Exportar o caso completo em ZIP · `must`
- **Aceite:** Dado o caso da 98 com uma prova com arquivo · Quando o advogado exporta o caso · Então recebe um ZIP com `caso.json`, `provas.csv`, `matriz.csv`, o arquivo original da prova e o registro de acesso, já com a própria exportação. A 99 recebe 404. Exportar é leitura: vale também no escritório em só leitura.
- **Teste:** `EncerramentoContratoTest` — `UC-ESCAS-10`.
- **Status: 🧪**

## UC-ESCAS-11 · Depois das 21h, o prazo novo conta a partir de hoje `[must]`
- **Persona:** o advogado que lança a intimação à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando incluo um prazo · Então a data da intimação sugerida e enviada é 20/12, e o vencimento não sai um dia depois.
- **Teste:** `tests/js/juridico-hoje-no-fuso-do-brasil.test.tsx` — `UC-ESCAS-11` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Conteúdo das abas, uma por onda do lote J2 (US-JURIDICO-015 a 019).

## Trilha do tempo
- 2026-12-25 · O quadro do CNIS só aparece no caso previdenciário ou quando já foi lido (UC-JURG-51, em `resources/js/Pages/Gestao/Painel.casos.md`). Testes PHP do módulo rodados neste dia; os de navegador não foram rodados. Nenhum outro UC muda.
- 2026-12-02 · [CC] criado com a US-JURIDICO-013 (fundação do lote J2, ADR 0468). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-02 · [CC] UC-ESCAS-03 (painel da Visão geral), US-JURIDICO-014.
- 2026-12-02 · [CC] UC-ESCAS-04 (ações do J1 no caso do escritório, sem cópia de código), US-JURIDICO-014.
- 2026-12-02 · [CC] UC-ESCAS-05/06 (catálogo de quesitos-guia e matriz), US-JURIDICO-017.
- 2026-12-02 · [CC] UC-ESCAS-07/08 (provas e linha do tempo), US-JURIDICO-016.
- 2026-12-24 · [CC] botão para processo, prazos e honorários (UC-JURG-01). Casos em `resources/js/Pages/Gestao/Painel.casos.md`.
