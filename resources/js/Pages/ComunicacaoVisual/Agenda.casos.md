---
id: resources-js-pages-comunicacao-visual-agenda-casos
casos: Agenda de instalação · /comunicacao-visual/agenda
irmaos: Agenda.charter.md (lei) · Agenda.tsx (código)
tecnica: Caso de uso = narrativa do coordenador + critério de aceite verificável (Dado/Quando/Então)
por_que: a agenda só serve se mostrar a semana da empresa certa e se a recusa por falta de janela aparecer para quem agenda; dado de outra empresa na grade ou no formulário é vazamento.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — instalação de vários dias (UC-CVAG-07); os outros UCs seguem como estavam. ---- 2026-12-24 — o dia sugerido deixa de ser a segunda-feira que já passou (UC-CVAG-06, cv-agenda.test.tsx); os outros UCs seguem como estavam. ---- 2026-12-14 — onda E parte 1: a Agenda ganhou as abas do módulo no topo, mostra a etapa da OS em português no formulário e abre com a OS escolhida quando vem da ficha (?os=, Ordem.casos.md UC-CVOSF-05, OsFichaContratoTest na lane verticais-pest). Os outros UCs não foram rodados nesta data. ---- 2026-12-07 — a lista de OS do formulário passou a vir pelo prazo prometido, com o prazo no rótulo (UC-CVPRZ-05); roda na lane verticais-pest deste PR (PrazoPrometidoContratoTest); os outros UCs não foram rodados nesta data. ---- 2026-10-21 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Agenda de instalação (`/comunicacao-visual/agenda`)

> **Âncora:** SPEC [US-COMVIS-007](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md) — DoD
> "Agenda calendário (semanal)" e "Bloqueia sem janela … dizendo com quem e quando" — e o UC-FLX-21 do
> catálogo de fluxos. A regra de conflito em si é da API e está em
> [`Index.casos.md`](Index.casos.md) UC-CVINST-01..07; aqui fica só o que é da tela.

> Sem impacto em valor ou estoque.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVAG-01 | A semana lista só as instalações desta empresa que caem nela, sem as canceladas | must `[T0]` | US-COMVIS-007 · UC-FLX-21 | `AgendaTelaContratoTest` | 🧪 |
| UC-CVAG-02 | Equipe e OS do formulário são só desta empresa, e OS concluída fica fora | must `[T0]` | US-COMVIS-007 | `AgendaTelaContratoTest` | 🧪 |
| UC-CVAG-03 | Sem permissão não abre; quem só vê abre sem poder agendar | must | US-COMVIS-007 | `AgendaTelaContratoTest` | 🧪 |
| UC-CVAG-04 | A recusa sem janela aparece como alerta com quem e quando | must | US-COMVIS-007 · UC-FLX-21 | `cv-agenda.test.tsx` | 🧪 |
| UC-CVAG-05 | Cada instalação da grade abre a tela da instalação | should | US-COMVIS-007 · UC-PCV-25 | `cv-agenda.test.tsx` | 🧪 |
| UC-CVPRZ-05 | A OS a agendar vem com o prazo prometido e a que vence antes aparece primeiro | should `[T0]` | CR-EXT-08 · US-COMVIS-003 | `PrazoPrometidoContratoTest` | 🧪 |

## UC-CVAG-01 · A semana lista só as instalações desta empresa que caem nela, sem as canceladas · `must` `[T0]`

**Dado** hoje terça 20/10/2026 e instalações da empresa em 21/10 e 28/10, uma cancelada em 22/10 e uma da
empresa 99 em 21/10 **Quando** o coordenador abre a agenda **Então** a semana exibida começa na segunda 19/10,
e a agenda (prop deferida) traz só a de 21/10 desta empresa; pedir qualquer dia da semana seguinte abre a
semana de 26/10, que traz a de 28/10.

Status: 🧪

## UC-CVAG-02 · Equipe e OS do formulário são só desta empresa, e OS concluída fica fora · `must` `[T0]`

**Quando** o coordenador abre a agenda **Então** a lista de equipe tem as pessoas desta empresa e nenhuma da
99, e a lista de OS tem as OS abertas desta empresa, sem a concluída e sem a da 99.

Status: 🧪

## UC-CVAG-03 · Sem permissão não abre; quem só vê abre sem poder agendar · `must`

**Quando** quem não tem permissão da CV abre a agenda **Então** 403. Com `comvis.os.view` abre e não pode
agendar; com `comvis.os.update_status` pode agendar.

Status: 🧪

## UC-CVAG-04 · A recusa sem janela aparece como alerta com quem e quando · `must`

**Dado** o formulário preenchido **Quando** a API responde 422 "Horário ocupado: … de 21/10/2026 09:00 a 11:00"
**Então** aparece o alerta "Horário ocupado: não agendado" com o nome e o horário, e a agenda não recarrega.
Controle: 422 de dado inválido mostra o erro sem o alerta de bloqueio; 201 recarrega só a agenda.

Status: 🧪

## UC-CVAG-05 · Cada instalação da grade abre a tela da instalação · `should`

**Quando** o coordenador ou o instalador toca uma instalação na grade **Então** abre
`/comunicacao-visual/instalacoes/{id}`, onde ficam as fotos, a assinatura e o concluir.

Status: 🧪

## UC-CVAG-06 · O formulário sugere hoje, nunca um dia que já passou · `must`

**Dado** a semana de 21/12 aberta numa quinta, 24/12 **Quando** o coordenador abre o formulário **Então** o dia vem
24/12 e o calendário não oferece dia anterior; numa semana à frente, vem a segunda-feira dela. Sem isso o padrão era a
segunda-feira da semana, que o servidor recusa (Ordens.casos.md UC-CVJOR-06).

Status: 🧪

## UC-CVPRZ-05 · A OS a agendar vem com o prazo prometido e a que vence antes aparece primeiro · `should` `[T0]`

**Dado** OS abertas desta empresa com prazo 20/12, sem prazo e 09/12, e uma da 99 com prazo 08/12 **Quando** o
coordenador abre a agenda **Então** a lista de OS do formulário vem 09/12, 20/12 e a sem prazo, cada uma com o
prazo no rótulo ("prazo 09/12"), e sem a da 99. O prazo nasce no orçamento (Index.casos.md UC-CVPRZ-01/02).

Status: 🧪

## Instalação de vários dias (US-COMVIS-064)

### UC-CVAG-07 · A instalação de vários dias aparece em cada dia · `should`

**Dado** uma instalação de segunda a quarta **Quando** abro a semana **Então** ela aparece nos três dias.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

## Depois da avaliação (24/12)

### UC-CVAG-08 · A obra em outro endereço · `must`

**Dado** a obra num endereço que não é o do cadastro **Quando** agendo **Então** vale o informado, depois o da visita, depois o de entrega, e por fim o do cadastro; remarcar mantém.
Teste: `InstalacaoAgendaContratoTest` · `tests/js/cv-agenda.test.tsx`.

Status: 🧪

### UC-CVAG-09 · Quem está livre na semana · `must` `[T0]`

**Quando** abro a semana **Então** cada pessoa mostra, por dia, as horas ocupadas por instalação e visita, e quem está cheio ou livre; visita de outra empresa não aparece.
Teste: `AgendaTelaContratoTest` · `tests/js/cv-agenda.test.tsx`.

Status: 🧪

## Depois do percurso de 24/12

### UC-CVAG-10 · De quem é cada serviço · `must` `[T0]`

**Quando** abro a semana **Então** a lista de OS e cada bloco trazem o nome do cliente, só desta empresa, e a ida de manutenção aparece mesmo com a função de visita desligada.
Teste: `AgendaTelaContratoTest`.

Status: 🧪

### UC-CVAG-11 · Hoje começa na próxima hora · `should`

**Dado** o dia de hoje no formulário **Então** o início sugerido é a próxima hora cheia. **Quando** escolho uma hora que já passou **Então** a tela avisa e deixa agendar, porque a obra começada de manhã se registra depois (UC-CVJOR-06).
Teste: `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVAG-12 · O aviso aparece junto do botão · `must`

**Quando** agendo e a equipe já está ocupada, ou falta algo **Então** o motivo aparece logo acima de "Agendar", e o "Instalação agendada" no mesmo lugar, sem precisar rolar a tela.
Teste: `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVRUA-33 · Altura pede a análise de risco · `must`

**Quando** marco "Treinamento de altura" **Então** "Análise de risco no dia" fica marcada junto e não se desmarca. **Dada** a instalação em altura gravada sem ela **Quando** a equipe registra a chegada **Então** o sistema pede a análise antes.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVAG-13 · O aviso diz o dia e a grade vai até ele · `should`

**Quando** agendo para uma semana que não é a da tela **Então** o aviso diz o dia e a hora, e a grade passa para aquela semana com a ida nova, sem apagar o que está no formulário.
Teste: `tests/js/cv-agenda.test.tsx`.

Status: 🧪
