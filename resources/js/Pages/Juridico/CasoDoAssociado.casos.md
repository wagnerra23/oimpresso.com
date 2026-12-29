---
id: pages-juridico-casodoassociado-casos
casos: Jurídico · caso · /juridico/casos/{id}
irmaos: CasoDoAssociado.charter.md (lei) · CasoDoAssociado.tsx (tela)
tecnica: Caso de uso = narrativa do advogado da associação + critério de aceite verificável (Dado/Quando/Então)
por_que: parte do dossiê que o associado não liberou aparecendo é quebra de consentimento; valor de benefício calculado aqui é risco de erro caro e fora do escopo; assinatura que não confere com o texto invalida a procuração; prazo errado perde o direito do associado.
owner: wagner
last_run: "2026-12-21"
last_run_ci: "pendente — lane verticais-pest (MySQL) do PR do lote J1"
related_us: [US-JURIDICO-001, US-JURIDICO-003, US-JURIDICO-004, US-JURIDICO-005, US-JURIDICO-006, US-JURIDICO-007, US-JURIDICO-008, US-JURIDICO-010, US-JURIDICO-012]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-JURC-14; os demais UCs não mudam. -->

# Casos de Uso & Aceite — Jurídico · caso (`/juridico/casos/{id}`)

> **Âncora:** ADR 0461, LGPD art. 7º I e 37, MP 2.200-2/2001, CPC arts. 219, 220 e 224, Lei 9.784/99 art. 66 e SPEC US-JURIDICO-001/003/004/005. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-JURC-01 | o caso traz só as partes do dossiê liberadas | must | `JuridicoCasoContratoTest` |
| UC-JURC-02 | laudo conjunto concluído aparece quando liberado; o em andamento, não | must | `JuridicoCasoContratoTest` |
| UC-JURC-03 | ler o CNIS fictício grava vínculos, tempo e PDF; sem o CNIS liberado, 403 | must | `JuridicoCasoContratoTest` |
| UC-JURC-04 | exportação com PDF, planilha e resumo, sem valor de benefício | must | `JuridicoCasoContratoTest` |
| UC-JURC-05 | procuração com o perfil OAB; o texto baixado é o que se assina | must | `JuridicoCasoContratoTest` |
| UC-JURC-06 | .p7s conferido contra o texto; texto diferente, emissor fora da ICP ou papel errado, recusados | must | `JuridicoCasoContratoTest` |
| UC-JURC-07 | prazo processual em dias úteis com recesso, administrativo em dias corridos; cumprido | must | `JuridicoCasoContratoTest` |
| UC-JURC-08 | situação e tipo do caso mudam e ficam no registro | should | `JuridicoCasoContratoTest` |
| UC-JURC-09 | simulador LC 142 do Direitos sobre o CNIS do caso, sem contar concomitância duas vezes | must | `JuridicoCasoContratoTest` |
| UC-JURC-10 | o advogado vê se o associado pediu aviso e marca o prazo como perícia, recurso ou audiência | must | `JuridicoAssociadoAppContratoTest` |
| UC-JURC-11 | encerrar o caso pede o resultado (deferido, negado, sem decisão); reabrir apaga | must | `JuridicoRelatorioContratoTest` |
| UC-JURC-12 | peças com rascunho só do que foi liberado; o advogado revisa, gera e é o único que assina | must | `JuridicoPecasAgendaContratoTest` |
| UC-JURC-13 | prazo aberto na agenda da associação só com data e título genérico | must | `JuridicoPecasAgendaContratoTest` |

---

## UC-JURC-01 · Só o que foi liberado · `must`
- **Aceite:** Dado o associado que liberou só o CNIS · Quando o advogado abre o caso · Então o dossiê tem uma parte só, `cnis`.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-01`.
- **Status: 🧪**

## UC-JURC-02 · Laudo conjunto concluído · `must`
- **Aceite:** Dado um laudo conjunto concluído e outro em andamento no plano, e a parte `laudo_conjunto` liberada · Quando o advogado abre o caso · Então só o concluído aparece, com a conclusão; o CNIS, não liberado, não aparece e não pode ser lido.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-02`.
- **Status: 🧪**

## UC-JURC-03 · Ler o CNIS · `must`
- **Aceite:** Dado o extrato fictício · Quando o advogado cola o texto e anexa o PDF · Então grava 5 vínculos, 11748 dias sem concomitância (214 de concomitância), o hash do texto e o PDF no disco privado, e registra `cnis_importado`. Texto sem vínculo · Então erro. Caso sem o CNIS liberado · Então 403 para ler e exportar.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-03`.
- **Status: 🧪**

## UC-JURC-04 · Exportar para a ferramenta de cálculo · `must`
- **Aceite:** Dado o CNIS lido · Quando o advogado exporta para Cálculo Jurídico e para Previdenciarista · Então cada .zip tem `cnis.pdf`, `vinculos.csv`, `resumo.json` e `LEIA-ME.txt` com o passo de importação do destino, e nenhum valor de benefício. Sem leitura · Então 404. Destino fora da lista · Então 404.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-04`.
- **Status: 🧪**

## UC-JURC-05 · Procuração gerada · `must`
- **Aceite:** Dado o perfil OAB do advogado · Quando gera a procuração · Então o texto traz a OAB, o hash é o do texto e o download devolve exatamente o texto. Contrato sem campo obrigatório · Então erro no campo.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-05`.
- **Status: 🧪**

## UC-JURC-06 · Assinatura ICP-Brasil · `must`
- **Aceite:** Dado a procuração · Quando chega um .p7s de outro texto, de emissor fora da ICP-Brasil ou do papel `advogado` (que não assina procuração) · Então é recusado. Quando chega o .p7s do outorgante sobre o texto exato · Então é gravado com o hash do documento e a tela mostra assinado; um segundo do mesmo papel é recusado.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-06`.
- **Status: 🧪**

## UC-JURC-07 · Prazos · `must`
- **Aceite:** Dado uma intimação em 04/12/2026 com 15 dias úteis e uma ciência em 02/12/2026 com 30 dias corridos · Quando o advogado inclui os prazos · Então vencem em 27/01/2027 (recesso de 20/12 a 20/01) e 04/01/2027 (01/01 é feriado, depois fim de semana). Marcar cumprido grava a data; a caixa mostra o próximo prazo aberto. Tipo fora da lista · Então erro.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-07`.
- **Status: 🧪**

## UC-JURC-08 · Situação do caso · `should`
- **Aceite:** Dado o caso novo · Quando o advogado muda tipo e situação · Então grava e registra `caso_alterado` com os campos. Situação fora da lista · Então erro.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-08`.
- **Status: 🧪**

## UC-JURC-09 · Simulador LC 142 · `must`
- **Aceite:** Dado o caso com o CNIS liberado · Quando o advogado simula antes de ler o CNIS · Então aviso para ler antes. Lido o CNIS fictício, com o vínculo 4 marcado como com deficiência, sexo F e 50 anos · Então 264 meses com e 126 sem deficiência, grau grave com 348 meses apurados, pelo simulador do Direitos. Sem pedir · Então nada é simulado. Sexo inválido · Então erro na tela.
- **Teste:** `JuridicoCasoContratoTest` — `UC-JURC-09`.
- **Status: 🧪**

## UC-JURC-10 · Prazo que vira aviso ao associado · `must`
- **Aceite:** Dado o associado que pediu aviso no app · Quando o advogado abre o caso · Então vê que ele pediu e o formulário de prazo oferece perícia, recurso e audiência. Marca perícia com o que levar · Então o prazo grava o tipo de aviso e o que levar. Tipo fora da lista · Então erro. No caso do escritório · Então não há aviso.
- **Teste:** `JuridicoAssociadoAppContratoTest` — `UC-JURC-10` (com UC-JURP-05/06).
- **Status: 🧪**

## UC-JURC-11 · Resultado do caso encerrado · `must`
- **Aceite:** Dado o caso em andamento · Quando o advogado encerra sem dizer como terminou, ou com resultado fora da lista · Então erro. Encerrado como deferido · Então grava o resultado. Reaberto · Então o resultado some (o relatório da associação conta só o que está encerrado).
- **Teste:** `JuridicoRelatorioContratoTest` — `UC-JURC-11`.
- **Status: 🧪**

## UC-JURC-12 · Peças pré-preenchidas · `must`
- **Aceite:** Dado o caso com só o CNIS liberado e o extrato fictício lido · Quando o advogado abre o caso · Então requerimento ao INSS, recurso ao CRPS e petição inicial aparecem como peças, com rascunho: benefício do caso, tempo do CNIS (32 anos, 2 meses e 8 dias) e "extrato do CNIS" nos documentos — sem laudo (não liberado), sem CPF ou endereço (ficam para o advogado) e sem prometer resultado. Gerar sem a qualificação · Então erro. Completo · Então o texto sai com o OAB do advogado e só o advogado assina; assinatura do outorgante é recusada.
- **Teste:** `JuridicoPecasAgendaContratoTest` — `UC-JURC-12`.
- **Status: 🧪**

## UC-JURC-13 · Agenda da associação · `must`
- **Aceite:** Dado prazos do caso em dezembro (perícia, prazo sem aviso, audiência cumprida), um de fevereiro, um de caso revogado e um da 99 · Quando o calendário da 98 pede dezembro com o tipo "Jurídico: perícias e prazos" · Então só 10/12 "Jurídico: perícia" e 11/12 "Jurídico: prazo", sem a descrição; sem link para quem não é advogado e com link para a caixa para o advogado. Sem o tipo marcado ou sem o pacote · Então nada.
- **Teste:** `JuridicoPecasAgendaContratoTest` — `UC-JURC-13`.
- **Status: 🧪**

## UC-JURC-14 · Depois das 21h, o prazo novo conta a partir de hoje `[must]`
- **Persona:** o advogado que lança a intimação à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando incluo um prazo · Então a data da intimação sugerida e enviada é 20/12, e o vencimento não sai um dia depois.
- **Teste:** `tests/js/juridico-hoje-no-fuso-do-brasil.test.tsx` — `UC-JURC-14` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- (vazio)

## Trilha do tempo
- 2026-12-02 · [CC] criado com as US-JURIDICO-001/003/004/005 (lote J1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-02 · [CC] UC-JURC-09 (US-JURIDICO-006) depois do Direitos (#11750) no main.
- 2026-12-04 · [CC] UC-JURC-10 (US-JURIDICO-007, aviso de prazo) e UC-JURC-11 (US-JURIDICO-008, resultado do caso encerrado).
- 2026-12-04 · [CC] UC-JURC-12 (US-JURIDICO-010, peças pré-preenchidas) e UC-JURC-13 (US-JURIDICO-012, agenda da associação).
