---
id: pages-linhacuidado-profissionais-casos
casos: Profissionais da associação · /linha-cuidado/profissionais
irmaos: Profissionais.charter.md (lei) · Profissionais.tsx (tela)
tecnica: Caso de uso = narrativa da associação + critério de aceite verificável (Dado/Quando/Então)
por_que: profissional sem registro conferido escrevendo no prontuário é exercício ilegal da profissão; convite que entrega uma conta existente abre a nota privada de outra pessoa; vínculo removido que continua valendo é vazamento entre associações (Tier 0).
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar os testes do lote C3."
related_us: [US-LC-016, US-LC-017]
---

# Casos de Uso & Aceite — Profissionais da associação (`/linha-cuidado/profissionais`)

> **Âncora:** ADR 0472 (D1–D6) e ADR 0464 D1; SPEC US-LC-016 e US-LC-017; lista fechada C3-01..C3-04 do plano VivaFibro. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-LCPR-00 | chegar pelo menu com `linhacuidado.profissionais`; sem ela, sem item e 403 | must | `ProfissionalVariasAssociacoesContratoTest` |
| UC-LCPR-01 | convite cria usuário novo; login da própria associação e repetido recusados; sem permissão 403 | must | `ProfissionalVariasAssociacoesContratoTest` (C3-01) |
| UC-LCPR-02 | profissional troca de associação e só vê os pacientes da ativa | must | `ProfissionalVariasAssociacoesContratoTest` (C3-01) |
| UC-LCPR-03 | remover o vínculo corta o acesso no request seguinte | must | `ProfissionalVariasAssociacoesContratoTest` (C3-02) |
| UC-LCPR-04 | sem conferência, suspenso ou vencido: lê e não escreve; conferência com fonte e sem autoconferência | must | `ConselhoConferidoContratoTest` (C3-03) |
| UC-LCPR-05 | só o conselho certo escreve, nas 7 profissões, por um serviço só | must | `ConselhoConferidoContratoTest` (C3-04) |

---

## UC-LCPR-00 · Chego na tela pelo menu · `must`
- **Aceite:** Dado usuário com `linhacuidado.access` e `linhacuidado.profissionais` e a empresa com o pacote `linhacuidado_module` · Quando abre o sistema · Então o item "Profissionais" está no grupo SAÚDE e leva a `/linha-cuidado/profissionais` (200). Sem `linhacuidado.profissionais`, o item some e a rota responde 403.
- **Teste:** `ProfissionalVariasAssociacoesContratoTest` — `UC-LCPR-00`.
- **Status: 🧪**

## UC-LCPR-01 · Convidar profissional de outra associação · `must`
- **Persona:** secretaria da associação recebendo uma nutricionista que já atende pela associação vizinha.
- **Aceite:** Dado o usuário ou e-mail do login dela · Quando convida · Então nasce nesta associação um usuário NOVO para ela, ligado ao login dela. Login desta mesma associação é recusado; convidar de novo quem já está vinculado é recusado; sem a permissão, 403.
- **Teste:** `ProfissionalVariasAssociacoesContratoTest` — `C3-01 · UC-LCPR-01`.
- **Status: 🧪**

## UC-LCPR-02 · Um login, várias associações · `must`
- **Aceite:** Dado a profissional na equipe de um plano na associação A e de outro na B · Quando entra com o login dela · Então vê só os pacientes de A; quando escolhe B no seletor de empresa · Então vê só os de B e o paciente de A responde 404; voltando para A, o inverso. A 1ª entrada em B grava o aceite do convite.
- **Teste:** `ProfissionalVariasAssociacoesContratoTest` — `C3-01 · UC-LCPR-02`.
- **Status: 🧪**

## UC-LCPR-03 · Remover o acesso corta na hora · `must`
- **Aceite:** Dado a profissional dentro da associação B · Quando B remove o vínculo (ou desliga o usuário dela) · Então o próximo request dela volta para o login de origem, B some do seletor e o paciente de B responde 404. Em chamada JSON, 403.
- **Teste:** `ProfissionalVariasAssociacoesContratoTest` — `C3-02 · UC-LCPR-03`.
- **Status: 🧪**

## UC-LCPR-04 · Registro conferido na consulta pública · `must`
- **Aceite:** Dado uma nutricionista da equipe · Quando ela não tem registro, ou o registro está pendente, suspenso ou com a conferência vencida (365 dias) · Então abre o prontuário e recebe 403 ao escrever. Quando a associação registra a conferência como ativo, com o endereço da consulta · Então ela escreve. Conferência sem endereço, ou feita pelo próprio profissional, é recusada.
- **Teste:** `ConselhoConferidoContratoTest` — `C3-03 · UC-LCPR-04`.
- **Status: 🧪**

## UC-LCPR-05 · O conselho certo para cada profissão · `must`
- **Aceite:** Dado um profissional com só um conselho conferido · Então ele escreve só nas profissões daquele conselho (CREFITO vale para fisioterapia e terapia ocupacional), nas 7 profissões; os 7 módulos perguntam ao mesmo serviço.
- **Teste:** `ConselhoConferidoContratoTest` — `C3-04 · UC-LCPR-05`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Aviso ao profissional quando a conferência estiver a 30 dias de vencer.
- **[BACKLOG]** Driver automático de consulta do conselho, quando algum conselho oferecer API estável.

## Trilha do tempo
- 2026-12-02 · [CC] carimbado por criar-tela.mjs e preenchido com a US-LC-016/017 (lote C3 do VivaFibro · ADR 0472). Refs: UI-0013 · ADR 0264 G-1/G-2.