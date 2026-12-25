---
id: resources-js-pages-ponto-colaboradores-edit-casos
casos: Configuração de ponto de um colaborador · /ponto/colaboradores/{id}/editar
irmaos: Edit.charter.md (lei) · SDD-espelho-e-jornada-v1.0.md §6.5 (contrato) · Index.casos.md (a tela irmã)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é aqui que se decide quem entra na apuração CLT e com qual período de vínculo — um período impossível contamina todo cálculo de jornada a jusante.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

# Casos de Uso & Aceite — Configuração de ponto do colaborador

> **Âncora:** `CU-PONTO-12` do [SDD §6.5](../../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md)
> + [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md) + o
> `Edit.charter.md` ao lado. Os UC derivam do **contrato**, nunca do `Edit.tsx` — teste derivado do
> código é tautológico ([proibicoes §5](../../../../../memory/proibicoes.md) 2026-06-05).
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-COLEDT-01 | Abrir a configuração de colaborador de outro empregador → 404 | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `ColaboradorContratoTest` | ✅ verde na lane |
| UC-COLEDT-03 | A chave "Usa banco de horas" trava para ligar quando a escala não tem banco de horas, e diz por quê | should | `ponto_escalas.permite_banco_horas` + ajuda da tela ("Exige escala com banco de horas ativo") + onda F backend | `ListasFiltroServidorContratoTest` + `ponto-onda-f-backend.test.tsx` | 🧪 teste cita o UC, sem veredito |
| UC-COLEDT-02 | Desligamento anterior à admissão é recusado | must | charter §Automation hooks + CLT (período de vínculo) | `ColaboradorContratoTest` | ✅ verde na lane |
| UC-COLEDT-04 | Vincular colaborador a escala de outro empregador é recusado | must `[T0]` | `CU-PONTO-12` + ADR 0093 | `ColaboradorContratoTest` | ⬜ contrato nasce no PR do lote 0.1 |

**[BACKLOG]** (contrato em uma fonte só, ou pergunta ainda aberta ao [W] — não vira UC sem teste):

- `[BACKLOG]` O charter pergunta em §Pendências se alternar `controla_ponto` / `usa_banco_horas` tem
  efeito **retroativo** sobre apuração já gravada. Hoje o §Anti-hooks só *afirma* que o efeito é
  prospectivo, com um "(confirmar com backend)" ao lado — ou seja, é inferência pendente, e o
  [SDD §6.6](../../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md) é explícito em não
  promover inferência de charter a lei. Testar isso agora seria carimbar uma resposta que ninguém deu.
- ~~`[BACKLOG]` A tela grava `escala_atual_id` validando só `exists:ponto_escalas,id`~~ —
  **RESOLVIDO 2026-12-22**, virou `UC-COLEDT-04`: o caso posta o id alheio direto na rota, e a regra
  passou a ser `Rule::exists('ponto_escalas','id')->where('business_id', <empresa da sessão>)`.
- `[BACKLOG]` Nenhum caso cobre o efeito de salvar sobre a **apuração já existente** do colaborador
  (o `ApuracaoDia` não é recalculado). É comportamento de serviço, não de tela, e o dono do tema é o
  `ApuracaoService`.

---

## UC-COLEDT-01 · Abrir a configuração de colaborador de outro empregador → 404 · `must` `[T0]`

- **Persona:** plataforma multi-tenant. Matrícula, CPF, PIS e datas de admissão/desligamento são dado
  pessoal de trabalhador (LGPD Art. 7º) — e a rota é adivinhável, porque o id é sequencial.
- **Aceite:** Dado o id de um colaborador que pertence a **outro** empregador · Quando acesso
  `/ponto/colaboradores/{id}/editar` · Então recebo **404** — nunca 200 com o dado dele, nunca 500.
- **Teste:** `Modules/Ponto/Tests/Feature/ColaboradorContratoTest.php` — `UC-COLEDT-01`.
- **Contrato:** `CU-PONTO-12` (*"abrir por id um recurso de outro business responde 404"*) ·
  US-PONTO-007 · charter §Non-Goals (*"Não edita colaborador de outro business"*).
- **Regressão que defende:** `ColaboradorController@edit` usa `Colaborador::findOrFail($id)` **sem**
  filtro de empregador escrito à mão — quem devolve o 404 é o global scope, que faz o `findOrFail`
  não achar. É defesa única, e é a mesma família que o [SDD §9 D-5](../../../../../memory/requisitos/Ponto/SDD-espelho-e-jornada-v1.0.md)
  nomeia em outros três handlers. Se o trait sair do model, esta rota passa a servir o cadastro de
  qualquer trabalhador da instalação, e nenhum outro teste do módulo cobre este caminho.
- **Por que o assert é o status, e não a ausência de uma chave:** existe mais de uma correção legítima
  (escopar a query, uma policy, um middleware). O contrato é *"não me deixa ver"*, e 404 é a forma que
  o `CU-PONTO-12` fixa — deliberadamente 404 e não 403, porque 403 confirmaria que o id existe.
- **Status: 🧪 verde no CT 100, sem veredito de lane.**

---

## UC-COLEDT-02 · Desligamento anterior à admissão é recusado · `must`

- **Persona:** gestor de RH corrigindo cadastro. Um vínculo que termina antes de começar não é um
  detalhe cosmético: admissão e desligamento delimitam a janela em que a jornada é apurada, e uma
  janela invertida produz período negativo em tudo que consome essas datas.
- **Aceite:** Dado um colaborador do meu empregador · Quando salvo com desligamento **anterior** à
  admissão · Então a gravação é **recusada** e o operador recebe o erro apontando o campo de
  desligamento — e o cadastro permanece como estava.
- **Teste:** `ColaboradorContratoTest.php` — `UC-COLEDT-02`.
- **Contrato:** charter §Automation hooks (*"validação server-side (`desligamento > admissao`, `escala
  exists`)"*) · charter §Goals (*"admissão (obrigatória)"*) · CLT (o vínculo tem início e, se houver
  fim, ele é posterior).
- **Regressão que defende:** validação de data cruzada é o primeiro tipo de regra que some num
  refactor de `FormRequest` — some sem erro, sem log e sem ninguém notar, porque o caminho feliz
  continua funcionando. O caso afirma **as duas metades**: que a resposta não é sucesso **e** que o
  erro chega ao operador no campo certo. Só a primeira passaria também num 500.
- **Status: 🧪 verde no CT 100, sem veredito de lane.**

- 2026-12-12 · revalidado na onda de usabilidade do Ponto (PR claude/ux-ponto): mudanças só de apresentação (header canon, rótulos acessíveis, confirmação no DS, feedback de erro no campo). Nenhum UC muda de aceite nem de status.

- 2026-12-14 · revalidado na onda F de usabilidade do Ponto (PR claude/admiring-brahmagupta-n35u12-ponto): só apresentação — ajuda do banco de horas sem jargão. Nenhuma regra de marcação, banco de horas, apuração ou fechamento mudou; nenhum UC antigo muda de aceite nem de status.

---

## UC-COLEDT-03 · A chave "Usa banco de horas" trava para ligar quando a escala não tem banco de horas · `should`

- **Aceite:** Dado as escalas do meu empregador, cada uma com `permite_banco_horas` · Quando a escala escolhida não tem banco de horas (ou não há escala) · Então a chave fica desabilitada para LIGAR e a tela diz o motivo; se a chave já estiver ligada, ela segue destravada para desligar e a tela pede para desligar ou trocar a escala — a tela **não muda o valor sozinha** e o servidor **não ganhou regra nova** no salvar; escala de outro empregador não vem na lista.
- **Teste:** [`ListasFiltroServidorContratoTest.php`](../../../../../Modules/Ponto/Tests/Feature/ListasFiltroServidorContratoTest.php) — `UC-COLEDT-03` (prop `escalas[].permite_banco_horas`, 98 × 99) · [`tests/js/ponto-onda-f-backend.test.tsx`](../../../../../tests/js/ponto-onda-f-backend.test.tsx) — `UC-COLEDT-03`.
- **Âncora:** coluna `ponto_escalas.permite_banco_horas` (migration 2026-04-18) + texto de ajuda já existente na tela + pedido da onda F (#12356). Nenhuma regra de banco de horas mudou (o ApuracaoService segue lendo só `usa_banco_horas`).
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

- 2026-12-14 · onda F backend (PR claude/onda-f-backend-ponto): prop `escalas` ganha `permite_banco_horas`; a chave trava com explicação. Só exibição — sem regra nova no update.

## UC-COLEDT-04 · Vincular colaborador a escala de outro empregador é recusado · `must` `[T0]`

- **Persona:** o RH de uma empresa. O id da escala vem do corpo do PUT; o select escopado da tela
  não impede um PUT montado à mão.
- **Aceite:** Dado o meu colaborador e uma escala de **outro** empregador · Quando salvo a
  configuração com o id dessa escala · Então a validação recusa no campo `escala_atual_id` e o
  vínculo não muda. A escala do **meu** empregador grava (controle no mesmo caso).
- **Teste:** `Modules/Ponto/Tests/Feature/ColaboradorContratoTest.php` — `UC-COLEDT-04`.
- **Contrato:** `CU-PONTO-12` + [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md).
- **Regressão que defende:** a escala decide a jornada que a apuração usa. Vincular a escala alheia
  apuraria o colaborador com a jornada de outra empresa e vazaria a existência dela.
- **Status: ⬜** — contrato nasce no PR do lote 0.1 (2026-12-22); veredito pendente da lane.
