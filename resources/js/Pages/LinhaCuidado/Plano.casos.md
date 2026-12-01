---
id: pages-linhacuidado-plano-casos
casos: Plano de cuidado · /linha-cuidado/planos/{id}
irmaos: Plano.charter.md (lei) · Plano.tsx (tela)
tecnica: Caso de uso = narrativa da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: profissional fora da equipe abrindo o caso é quebra de sigilo; conselho digitado à mão desliga o papel do registro profissional; meta sem dono não é cobrada por ninguém; apagar quem saiu da equipe perde a trilha do caso.
owner: wagner
last_run: "2026-12-01"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar LinhaCuidadoEquipeMetasContratoTest."
related_us: [US-LC-002, US-LC-004]
---

# Casos de Uso & Aceite — Plano de cuidado (`/linha-cuidado/planos/{id}`)

> **Âncora:** ADR 0461 D3 (CarePlan/CareTeam/Goal, papéis por conselho), D4 (log) e SPEC US-LC-002 e US-LC-004. Padrão de tela PT-03 Detalhe. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-LCP-01 | só quem está na equipe (ou a carteira) abre; fora da equipe e a 99 → 404; abrir fica no log | must | `LinhaCuidadoEquipeMetasContratoTest` |
| UC-LCP-02 | profissional entra com papel → conselho, registro e UF; 99 e repetido recusados; cuidador sem conselho | must | `LinhaCuidadoEquipeMetasContratoTest` |
| UC-LCP-03 | um coordenador por plano; o coordenador monta a equipe | must | `LinhaCuidadoEquipeMetasContratoTest` |
| UC-LCP-04 | metas de 3 profissionais no mesmo plano, com responsável, prazo e situação | must | `LinhaCuidadoEquipeMetasContratoTest` |
| UC-LCP-05 | o profissional cria e atualiza só as metas dele | must | `LinhaCuidadoEquipeMetasContratoTest` |
| UC-LCP-06 | sair da equipe não apaga; meta aberta segura a saída; o paciente não sai | must | `LinhaCuidadoEquipeMetasContratoTest` |

---

## UC-LCP-01 · Só a equipe abre o caso · `must`
- **Aceite:** Dado um plano com médico e fisioterapeuta na equipe · Quando o médico abre · Então vê o plano, a equipe (paciente, médico e fisioterapeuta) e pode criar meta, sem gerir a equipe; o acesso grava `plano_visto`. Usuário da empresa fora da equipe e usuário da 99 recebem 404, inclusive ao gravar meta.
- **Teste:** `LinhaCuidadoEquipeMetasContratoTest` — `UC-LCP-01`.
- **Status: 🧪**

## UC-LCP-02 · Incluir profissional pelo papel de conselho · `must`
- **Aceite:** Dado quem tem `linhacuidado.editar` · Quando inclui um psicólogo sem registro e UF · Então erro de validação. Com registro e UF · Então entra com conselho CRP (o conselho enviado no formulário é ignorado) e UF em maiúsculas. O mesmo usuário de novo, usuário da 99 e papel "paciente" são recusados. Cuidador entra com nome, sem conselho. Cada inclusão fica no log. Sem `linhacuidado.editar` e sem ser coordenador, 403.
- **Teste:** `LinhaCuidadoEquipeMetasContratoTest` — `UC-LCP-02`.
- **Status: 🧪**

## UC-LCP-03 · Coordenador do caso · `must`
- **Aceite:** Dado médico e fisioterapeuta na equipe · Quando definem o médico e depois a fisioterapeuta como coordenador · Então só a fisioterapeuta coordena. O paciente não pode ser coordenador (404). A coordenadora, sem `linhacuidado.editar`, inclui um psicólogo na equipe.
- **Teste:** `LinhaCuidadoEquipeMetasContratoTest` — `UC-LCP-03`.
- **Status: 🧪**

## UC-LCP-04 · Metas de 3 profissionais no mesmo plano · `must`
- **Persona:** equipe da fibromialgia (médico, fisioterapeuta, psicólogo) — critério de pronto do MVP.
- **Aceite:** Dado médico, fisioterapeuta e psicólogo na equipe · Quando cada um recebe uma meta com prazo · Então o plano tem 3 metas, uma por profissão, todas "proposta", e a equipe inteira vê as 3. Prazo antes do início do plano e responsável que não é profissional da equipe são recusados.
- **Teste:** `LinhaCuidadoEquipeMetasContratoTest` — `UC-LCP-04`.
- **Status: 🧪**

## UC-LCP-05 · Cada profissional cuida das metas dele · `must`
- **Aceite:** Dado a fisioterapeuta sem `linhacuidado.editar` · Quando cria meta para ela · Então grava; para o médico, 403. Ao atualizar a dela para "em andamento" tentando trocar o responsável · Então a situação muda e o responsável fica. O médico não altera a meta da fisioterapeuta (403). Criação e alteração ficam no log.
- **Teste:** `LinhaCuidadoEquipeMetasContratoTest` — `UC-LCP-05`.
- **Status: 🧪**

## UC-LCP-06 · Sair da equipe sem apagar · `must`
- **Aceite:** Dado o médico com meta aberta · Quando tentam tirá-lo · Então erro. O paciente não sai da equipe do próprio plano. A fisioterapeuta sem meta aberta sai: a linha fica com `saiu_em` e ela perde o acesso ao plano (404).
- **Teste:** `LinhaCuidadoEquipeMetasContratoTest` — `UC-LCP-06`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Instrumentos comuns nos marcos basal, 4, 8 e 12 semanas (US-LC-003) e gráfico único de evolução (US-LC-005).
- **[BACKLOG]** Mudar a situação do plano (concluir ou cancelar grava o fim; reabrir respeita um plano aberto por linha) — o servidor já valida; falta o caso com teste.

## Trilha do tempo
- 2026-12-01 · [CC] carimbado por criar-tela.mjs e preenchido com a US-LC-002/004 (lote 1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
