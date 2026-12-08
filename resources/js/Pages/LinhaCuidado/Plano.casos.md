---
id: pages-linhacuidado-plano-casos
casos: Plano de cuidado · /linha-cuidado/planos/{id}
irmaos: Plano.charter.md (lei) · Plano.tsx (tela)
tecnica: Caso de uso = narrativa da equipe multiprofissional + critério de aceite verificável (Dado/Quando/Então)
por_que: profissional fora da equipe abrindo o caso é quebra de sigilo; conselho digitado à mão desliga o papel do registro profissional; meta sem dono não é cobrada por ninguém; apagar quem saiu da equipe perde a trilha do caso.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "_pendente_ — o veredito entra quando a lane verticais-pest (MySQL) rodar LinhaCuidadoEquipeMetasContratoTest."
related_us: [US-LC-002, US-LC-003, US-LC-004, US-LC-005, US-LC-006, US-LC-007, US-LC-009]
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
| UC-LCP-07 | a equipe registra o instrumento no marco; escore gravado com a regra; marco repetido recusado; fora da equipe e 99 → 404 | must | `LinhaCuidadoInstrumentosContratoTest` |
| UC-LCP-08 | instrumento sem licença (FIQR) não aparece nem grava; com licença, o total sai da conta única | must | `LinhaCuidadoInstrumentosContratoTest` |
| UC-LCP-09 | marcos basal, 4, 8 e 12 semanas com data prevista e lembrete do marco vencido | must | `LinhaCuidadoInstrumentosContratoTest` |
| UC-LCP-10 | sem consentimento nada se publica; registrar e revogar o consentimento, que não se apaga; tudo no log | must | `LinhaCuidadoEvolucaoPublicadaContratoTest` |
| UC-LCP-11 | a porta dos módulos aceita só profissional da equipe; a linha do tempo mostra autor e papel; a 99 recebe 404 | must | `LinhaCuidadoEvolucaoPublicadaContratoTest` |
| UC-LCP-12 | gráfico único de FIQR, PGIC e EVA por marco, na mesma escala 0–100%; a linha do tempo só tem o publicado | must | `LinhaCuidadoPainelEvolucaoContratoTest` |
| UC-LCP-13 | profissional da equipe escreve no mural do plano; carteira lê e não escreve; 99 → 404; mensagem não se altera | must | `LinhaCuidadoMuralContratoTest` |
| UC-LCP-14 | trilha de dor com o progresso visível à equipe; o profissional marca a lição vista; texto sem promessa de tratamento | should | `LinhaCuidadoTrilhaContratoTest` |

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

## UC-LCP-07 · A equipe registra o instrumento no marco · `must`
- **Persona:** médico da equipe (US-LC-003).
- **Aceite:** Dado um profissional da equipe · Quando registra a EVA no basal (7) e o PGIC no marco de 4 semanas (5) · Então cada resposta grava o escore, a versão da regra e a origem "equipe", e o log ganha "registrou um instrumento no marco". Repetir o marco, valor fora da faixa e PGIC no basal são recusados. Fora da equipe e a empresa 99 recebem 404 e nada grava.
- **Teste:** `LinhaCuidadoInstrumentosContratoTest` — `UC-LCP-07`.
- **Status: 🧪**

## UC-LCP-08 · Instrumento sem licença não aparece · `must`
- **Aceite:** Dado o FIQR sem licença liberada · Quando a equipe abre o plano · Então a lista tem só EVA e PGIC, e registrar o FIQR é recusado. Com a licença liberada, 21 itens iguais a 5 dão o total 50 (função 15 + impacto 10 + sintomas 25, Bennett 2009); 20 itens são recusados.
- **Teste:** `LinhaCuidadoInstrumentosContratoTest` — `UC-LCP-08`.
- **Status: 🧪**

## UC-LCP-09 · Marcos com data e lembrete · `must`
- **Aceite:** Dado um plano com basal há 5 semanas e a EVA do basal registrada · Quando a equipe abre o plano · Então os marcos vêm na ordem basal, 4, 8 e 12 semanas com a data prevista; o basal não tem lembrete, o de 4 semanas tem (PGIC e EVA pendentes) e o de 8 semanas ainda não.
- **Teste:** `LinhaCuidadoInstrumentosContratoTest` — `UC-LCP-09`.
- **Status: 🧪**

## UC-LCP-10 · Consentimento antes de compartilhar · `must`
- **Persona:** coordenadora do caso e médico da equipe (US-LC-006 · LGPD).
- **Aceite:** Dado um plano sem consentimento · Quando o médico publica · Então é recusado e o médico não registra consentimento (403). A coordenação registra o consentimento presencial confirmando o aceite; o médico publica e o resumo entra com origem "linhacuidado". Revogado o consentimento, nova publicação é recusada, a linha do consentimento continua (não se apaga) e o log tem registrar, publicar e revogar.
- **Teste:** `LinhaCuidadoEvolucaoPublicadaContratoTest` — `UC-LCP-10`.
- **Status: 🧪**

## UC-LCP-11 · Só o profissional da equipe publica · `must`
- **Aceite:** Dado o consentimento vigente · Quando o Medicina publica pela porta `PublicacaoNaLinha` · Então a evolução grava com origem "medicina" e os escores liberados. Origem desconhecida e usuário fora da equipe (mesmo com carteira) são recusados. A equipe vê a linha do tempo com autor e papel; a empresa 99 recebe 404 ao ver, publicar e revogar, e nada grava.
- **Teste:** `LinhaCuidadoEvolucaoPublicadaContratoTest` — `UC-LCP-11`.
- **Status: 🧪**

## UC-LCP-12 · Gráfico único e linha do tempo do publicado · `must`
- **Persona:** equipe da fibromialgia (critério de pronto do MVP: "a equipe vê a evolução num gráfico único").
- **Aceite:** Dado EVA no basal (8) e nas 8 semanas (4), PGIC nas 4 semanas (6) e FIQR no basal (50, com licença) · Quando a equipe abre o plano · Então a série vem com FIQR, PGIC e EVA nessa ordem, cada ponto na ordem dos marcos e reescalado na escala do instrumento (FIQR 50%, PGIC 83,3%, EVA 80% e depois 40%). Com uma evolução publicada, a linha do tempo tem só ela: registrar instrumento e abrir o plano não entram. A empresa 99 recebe 404.
- **Teste:** `LinhaCuidadoPainelEvolucaoContratoTest` — `UC-LCP-12`.
- **Status: 🧪**

## UC-LCP-13 · Mural de discussão de caso · `must`
- **Persona:** médico e coordenação (US-LC-007).
- **Aceite:** Dado o médico na equipe · Quando escreve no mural · Então a mensagem grava no plano, com ele como autor, e não se altera; texto vazio é recusado; o log tem "escreveu no mural" sem o texto. Quem tem carteira e não está na equipe vê a mensagem com o papel do autor e recebe 403 ao escrever; a empresa 99 recebe 404. A tela mostra o aviso para não copiar registro sigiloso.
- **Teste:** `LinhaCuidadoMuralContratoTest` — `UC-LCP-13`.
- **Status: 🧪**

## UC-LCP-14 · Trilha de educação em dor · `should`
- **Persona:** fisioterapeuta ou médico da equipe, com o paciente na consulta (US-LC-009).
- **Aceite:** Dado as lições do config · Quando o médico marca "O que é a dor" como vista (duas vezes) · Então grava uma vez, com origem "equipe", e o log tem uma marcação. Lição fora do config é recusada. Quem tem carteira e não está na equipe vê as lições com a primeira concluída e as demais "a ver", e recebe 403 ao marcar; a empresa 99 recebe 404. Nenhum texto da trilha promete melhora nem fala de remédio ou dose.
- **Teste:** `LinhaCuidadoTrilhaContratoTest` — `UC-LCP-14`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Mudar a situação do plano (concluir ou cancelar grava o fim; reabrir respeita um plano aberto por linha) — o servidor já valida; falta o caso com teste.

## Trilha do tempo
- 2026-12-01 · [CC] carimbado por criar-tela.mjs e preenchido com a US-LC-002/004 (lote 1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-12-08 · [CC] UC-LCP-07..09 da US-LC-003 (instrumentos comuns nos marcos). Refs: ADR 0461 D2/D8.
- 2026-12-08 · [CC] UC-LCP-10..11 da US-LC-006 (evolução publicada e consentimento). Refs: ADR 0461 D4/D5.
- 2026-12-08 · [CC] UC-LCP-12 da US-LC-005 (gráfico único e linha do tempo). Refs: ADR 0461 D2/D8.
- 2026-12-08 · [CC] UC-LCP-13 da US-LC-007 (mural de discussão de caso). Refs: ADR 0461 D2/D4.
- **[BACKLOG]** O paciente responde os instrumentos e lê a trilha no app (US-LC-019) — tela pública nova, com casos próprios.
- 2026-12-08 · [CC] UC-LCP-14 da US-LC-009 (trilha de educação em dor). Refs: ADR 0461 D2.
