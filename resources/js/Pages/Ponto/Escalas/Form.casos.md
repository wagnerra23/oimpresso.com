---
id: resources-js-pages-ponto-escalas-form-casos
casos: Criar/editar padrão de jornada (escala) · /ponto/escalas/{create,{id}/edit}
irmaos: Form.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §10 Onda 1 (varredura de atributo fantasma)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: a escala é o padrão contra o qual toda a jornada é apurada — atraso, HE e falta saem da comparação com ela.
owner: wagner
last_run: "2026-12-22"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

<!-- REVALIDAÇÃO 2026-12-22 (G-6): a tela mudou em 15/12 (turnos editáveis, #12460). Reli os casos contra a tela de hoje e nenhum muda. Sem rodar teste novo. -->

# Casos de Uso & Aceite — Formulário de escala

> **Cobre:** US-PONTO-013 (UC-ESCF-02 — a edição que não salvava).

> **Âncora:** charter §Mission/§Goals + **achado medido nesta sessão** (2026-08-02), não
> inferência. O SDD do módulo **não tem `CU-PONTO-*` para Escalas** — o §10 Onda 1 pede
> literalmente *"varrer as 4 famílias de tela não auditadas (Dashboard, Colaboradores,
> **Escalas**, Configuracoes) atrás de outros atributos fantasma"* e declara *"não fiz nesta
> corrida"*. **Esta é aquela varredura**, e ela achou dois defeitos — os UC-01 e UC-02 abaixo
> nascem deles, com recibo. Nenhum UC aqui foi derivado do `.tsx`.
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (Ponto · MySQL)` — **advisory**: fica vermelha
> visível, não bloqueia merge (SDD §8.1).
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-ESCF-01 | Os horários dos turnos configurados aparecem na edição | must | charter §Mission + achado 2026-08-02 | `EscalaFormContratoTest` | ✅ verde na lane (predição de vermelho caducou) |
| UC-ESCF-02 | Salvar a edição da escala persiste os campos | must | charter §Goals + achado 2026-08-02 | `EscalaFormContratoTest` | ✅ verde na lane (predição de vermelho caducou) |
| UC-ESCF-03 | Escala de outro empregador → 404 | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `EscalaFormContratoTest` | ✅ verde na lane |
| UC-ESCF-04 | Salvar os turnos troca o conjunto da escala e aparece na edição | must | D-ESC-TURNOS + [W] 2026-12-15 · US-PONTO-021 | `EscalaTurnosContratoTest` | 🧪 sem veredito |
| UC-ESCF-05 | Turno inválido não grava nada | must | D-ESC-TURNOS + US-PONTO-021 | `EscalaTurnosContratoTest` | 🧪 sem veredito |
| UC-ESCF-06 | Turnos da escala de outra empresa não mudam (404) | must `[T0]` | ADR 0093 + US-PONTO-021 | `EscalaTurnosContratoTest` | 🧪 sem veredito |

**[BACKLOG]:**

- `[BACKLOG]` Carga diária/semanal coerente com os turnos cadastrados (a soma dos turnos bate
  com `carga_semanal_minutos`?). É `[V0]` — minuto de jornada é valor, e a apuração compara
  contra esses números. Exige o protocolo da REGRA MESTRE antes de virar assert.
- `[BACKLOG]` `EscalaTurno` é a **única** das 10 entities sem `HasBusinessScope` direto (usa
  `BelongsToBusinessViaParent`) — SDD §9 D-6. Fechar é migration + decisão [W].

---

## UC-ESCF-01 · Os horários dos turnos configurados aparecem na edição · `must`

- **Persona:** gestor abrindo uma escala já cadastrada para conferir os turnos antes de
  atribuí-la a um colaborador. A escala é o padrão contra o qual atraso, HE e falta são
  apurados — conferir os horários é a razão de existir da tela.
- **Aceite:** Dado um turno gravado com `hora_entrada`, `hora_almoco_inicio`,
  `hora_almoco_fim` e `hora_saida` · Quando abro `/ponto/escalas/{id}/edit` · Então a tela
  apresenta **os horários gravados** — não vazios.
- **Teste:** `Modules/Ponto/Tests/Feature/EscalaFormContratoTest.php` — `UC-ESCF-01`.
- **Contrato:** charter §Mission (*"exibe (read-only por enquanto) os turnos por dia da semana
  **já configurados**"*) · §Goals (*"no edit, listagem read-only dos turnos"*).
- **Achado que motiva (medido 2026-08-02, varredura contada):**
  `EscalaController@edit` monta o turno lendo **4 atributos que não existem**:

  | o controller lê | coluna real (migration `…000003_create_ponto_escalas_table`) |
  |---|---|
  | `$t->entrada` | `hora_entrada` |
  | `$t->almoco_inicio` | `hora_almoco_inicio` |
  | `$t->almoco_fim` | `hora_almoco_fim` |
  | `$t->saida` | `hora_saida` |

  O `$fillable` de `EscalaTurno` lista as 4 formas **com** prefixo `hora_`; a busca por
  accessor/`Attribute`/`appends` na entity retorna **0**. Logo os 4 resolvem `null`, e o
  `.tsx` os tipa `string | null` renderizando `{t.entrada ?? '—'}` — **a tela mostra "—" em
  todos os horários, de toda escala, sempre**.
- **Regressão que defende:** é a **3ª instância** do padrão que o SDD §9 nomeou em D-1
  (`tem_divergencia`) e D-8 (`linhas_criadas`): *o controller lê um atributo que o modelo não
  tem, e a linguagem esconde*. Aqui quem esconde é o `?? '—'` do frontend — o mesmo papel do
  `?? 0` do D-8. O padrão apareceu agora em **3 de 8 famílias** de tela do módulo.
- **Nota de escrita:** o assert é sobre **comportamento** (*"o horário gravado aparece"*), não
  sobre a chave literal do payload — há mais de uma correção legítima (renomear no controller,
  criar accessor, ou expor via `$appends`) e um assert por chave reprovaria as outras
  arbitrariamente. Mesma disciplina que o SDD usou no CU-PONTO-02.
- **PREDIÇÃO: vermelho.** O veredito real vem da lane, não desta leitura (G-7).
- **Status: 🧪 vermelho ESPERADO.**

---

## UC-ESCF-02 · Salvar a edição da escala persiste os campos · `must`

- **Persona:** o mesmo gestor, corrigindo a carga diária de uma escala depois de um acordo.
- **Aceite:** Dado uma escala do meu business · Quando envio `PUT /ponto/escalas/{id}` com
  nome e carga novos · Então a alteração **fica gravada** e a tela não quebra.
- **Teste:** `EscalaFormContratoTest.php` — `UC-ESCF-02`.
- **Contrato:** charter §Goals (*"Formulário dual: cria (`POST`) ou edita
  (`PUT /ponto/escalas/{id}`)"*) · §Automation hooks (*"Submit via `useForm.post`/`.put`
  conforme modo"*).
- **Achado que motiva (medido 2026-08-02):** `EscalaController@update` recebe
  **`Illuminate\Http\Request`** (import na linha 7) e chama `$request->validated()`.
  Esse método **só existe em `FormRequest`** — medido no vendor:
  `grep -c "function validated" Illuminate/Http/Request.php` → **0**;
  `Illuminate/Foundation/Http/FormRequest.php:365` → é lá que ele mora. `Request` usa
  `Macroable`, então uma macro poderia supri-lo — varredura em `app/`, `Modules/`,
  `bootstrap/`, `config/` (ambas as formas de aspas) retornou **exit 1, zero ocorrências**.
  Logo a chamada lança `BadMethodCallException`.
  **Contraste no mesmo módulo:** `IntercorrenciaController@store/@update` recebem
  `IntercorrenciaRequest` (um `FormRequest`) e chamam `validated()` **legitimamente** — o
  módulo tem o padrão certo ao lado do errado.
- **Regressão que defende:** o `store()` (criar) funciona, então a tela **parece** boa: o erro
  só aparece na **edição**, que é o caminho menos exercitado. Sem teste, um 500 nessa rota
  passa despercebido até o gestor tentar corrigir uma escala.
- **Nota de escrita:** o assert lê o **estado persistido** depois do PUT, em vez de afirmar um
  status HTTP específico — assim ele continua válido qualquer que seja a correção (trocar por
  FormRequest, usar `$request->validate([...])`, ou outra).
- **PREDIÇÃO: vermelho.** O veredito real vem da lane (G-7).
- **Status: 🧪 vermelho ESPERADO.**

---

## UC-ESCF-03 · Escala de outro empregador → 404 · `must` `[T0]`

- **Persona:** plataforma multi-tenant. A escala carrega a jornada praticada pelo time —
  informação de organização interna de outro empregador.
- **Aceite:** Dado o id de uma escala de **outro** business · Quando acesso
  `/ponto/escalas/{id}/edit` · Então recebo **404** — nunca 200 com dado, nunca 500.
- **Teste:** `EscalaFormContratoTest.php` — `UC-ESCF-03`.
- **Contrato:** `CU-PONTO-12` (SDD §6.5) · US-PONTO-007 ·
  [ADR 0093](../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** `EscalaController@edit` usa `Escala::with('turnos')->findOrFail($id)`
  — **sem** `where('business_id')`. A defesa é **só** o global scope `HasBusinessScope` da
  entity, o mesmo padrão de defesa-única que o SDD §9 D-5 registra nos handlers de decisão.
  Este UC transforma a única defesa em defesa **observada**.
- **Nota de teste:** biz=1 (WR2 interno) vs stub biz=99 — **nunca biz=4**
  ([ADR 0101](../../../../memory/decisions/0101-tests-business-id-1-nunca-cliente.md)). O stub
  do business precisa **existir**: sem ele o INSERT morre na FK e o caso não exerce isolamento
  nenhum (medido na run 30778424885).
- **Status: 🧪 sem veredito.**

- 2026-12-12 · revalidado na onda de usabilidade do Ponto (PR claude/ux-ponto): mudanças só de apresentação (header canon, rótulos acessíveis, confirmação no DS, feedback de erro no campo). Nenhum UC muda de aceite nem de status.

---

## UC-ESCF-04 · Salvar os turnos troca o conjunto da escala e aparece na edição · `must`

- **Persona:** gestor de RH montando a jornada da semana de uma escala.
- **Aceite:** Dado uma escala da minha empresa · Quando salvo os turnos (um por dia, almoço opcional,
  turno que vira a noite aceito) · Então o que enviei é o que fica gravado, a edição mostra os
  horários salvos, e salvar a lista vazia apaga todos.
- **Teste:** `Modules/Ponto/Tests/Feature/EscalaTurnosContratoTest.php` — `UC-ESCF-04`.
- **Âncora:** D-ESC-TURNOS (ata 2026-09-14) + [W] 2026-12-15 *"Ponto pode editar sim e turno"* · US-PONTO-021.
- **Status: 🧪 sem veredito.**

## UC-ESCF-05 · Turno inválido não grava nada · `must`

- **Aceite:** Dado turnos já gravados · Quando envio dia repetido, saída igual à entrada, almoço sem
  par, almoço fora do expediente, fim do almoço antes do início ou dia fora de 0–6 · Então o pedido
  volta com erro no campo e os turnos gravados ficam como estavam.
- **Teste:** `EscalaTurnosContratoTest` — `UC-ESCF-05` (6 casos).
- **Status: 🧪 sem veredito.**

## UC-ESCF-06 · Turnos da escala de outra empresa não mudam (404) · `must` `[T0]`

- **Aceite:** Dado uma escala da empresa 99 · Quando a empresa 98 envia turnos para ela · Então 404 e
  os turnos dela ficam como estavam. Controle positivo: o mesmo pedido na escala da 98 grava.
- **Teste:** `EscalaTurnosContratoTest` — `UC-ESCF-06`. Empresas 98 e 99, nunca 1 nem 4.
- **Status: 🧪 sem veredito.**
