---
id: pages-juridico-escritorio-casos
casos: Jurídico · /juridico/escritorio
irmaos: Escritorio.charter.md (lei) · Escritorio.tsx (tela)
tecnica: Caso de uso = narrativa do advogado do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: caso do escritório aparecendo para outra empresa, ou o modo associação mudando de comportamento, quebra sigilo profissional e LGPD.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR do lote J2"
related_us: [US-JURIDICO-013, US-JURIDICO-014]
---

# Casos de Uso & Aceite — Jurídico · /juridico/escritorio

> **Âncora:** ADR 0468, SPEC US-JURIDICO-013/014, Lei 8.906/94 art. 1º II. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESCRIT-00 · Menu JURÍDICO do escritório · `must`
- **Aceite:** Dado a empresa com `juridico_escritorio` · Quando a sidebar é montada para quem tem `juridico.access` · Então "Casos" aparece no grupo `juridico` e leva a `/juridico/escritorio`. Sem o pacote ou sem a permissão · Então nada no grupo JURÍDICO. Empresa só com o pacote da associação · Então segue o item "Jurídico" no grupo REDE.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCRIT-00`.
- **Status: 🧪**

## UC-ESCRIT-01 · Só os casos do escritório · `must`
- **Aceite:** Dado um caso do escritório e um da associação na 98 e um do escritório na 99 · Quando o advogado da 98 abre `/juridico/escritorio` · Então vê só o caso do escritório da 98, com o nome do cliente e o benefício pretendido.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCRIT-01`.
- **Status: 🧪**

## UC-ESCRIT-02 · Sem o pacote do escritório, 403 · `must`
- **Aceite:** Dado a empresa sem `juridico_escritorio` · Quando o advogado abre `/juridico/escritorio` · Então 403; a caixa da associação em `/juridico` segue como antes.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCRIT-02`.
- **Status: 🧪**

## UC-ESCRIT-03 · Abrir caso para um cliente da empresa · `must`
- **Aceite:** Dado o advogado da 98 com registro na OAB · Quando abre um caso escolhendo um cliente da 98 e o benefício pretendido · Então o caso nasce do escritório, com ele como responsável, situação “Novo” e o tipo do benefício; cliente de outra empresa, benefício inexistente ou advogado sem OAB não abrem caso.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCRIT-03`.
- **Status: 🧪**

## UC-ESCRIT-04 · A caixa mostra o próximo prazo · `must`
- **Aceite:** Dado um caso com dois prazos abertos · Quando a caixa abre · Então mostra o que vence primeiro e o marca quando vence nos próximos dias.
- **Teste:** `JuridicoEscritorioContratoTest` — `UC-ESCRIT-04`.
- **Status: 🧪**

## UC-ESCRIT-05 · "Novo caso" pela busca do menu · `must`
- **Aceite:** Dado o advogado com o escritório no menu · Quando escolhe "Novo caso" na busca ou em Criar · Então a caixa abre com a janela de novo caso à frente, e fechar a janela deixa a caixa como estava.
- **Teste:** `tests/js/juridico-novo-caso-pela-busca.test.tsx` — `UC-ESCRIT-05`; a ação no menu em `UC-SHELL-23`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Conteúdo das abas, uma por onda do lote J2 (US-JURIDICO-015 a 019).

## Trilha do tempo
- 2026-12-02 · [CC] criado com a US-JURIDICO-013 (fundação do lote J2, ADR 0468). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-02 · [CC] UC-ESCRIT-03 (abrir caso) e UC-ESCRIT-04 (próximo prazo), US-JURIDICO-014.
- 2026-12-24 · [CC] aviso de conflito de interesse no "Novo caso", com a função ligada (UC-JURG-40).
- 2026-12-24 · [CC] busca e página no servidor, por cliente, caso ou processo; cliente buscado ao abrir caso (UC-JURG-37). Casos em `resources/js/Pages/Gestao/Painel.casos.md`.
- 2026-12-31 · [CC] UC-ESCRIT-05: `?novo=1` abre o "Novo caso", para a busca do menu por ramo.
