---
id: modules-fisio-pages-fisio-agenda-index-casos
casos: Fisio · Agenda · /fisio/agenda
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do fisioterapeuta + critério de aceite verificável (Dado/Quando/Então)
por_que: a agenda decide quem é atendido e quando. Sessão marcada em cima de outra, falta que não bloqueia quem falta sempre, ou paciente de outra clínica na semana são erro de operação ou vazamento Tier 0.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — FisioAgendaTelaTest entra na lane Verticais · MySQL; o veredito é da lane."
related_us: [US-FISIO-014, US-FISIO-015]
---

# Casos de Uso & Aceite — Fisio · Agenda (`/fisio/agenda`)

> **Âncora:** etapa 04 §3.2 (A1, A4, A5, A7, A10, A12) e o protótipo `Agenda.dc.html`. Os UCs derivam da etapa e do protótipo, não do `.tsx`.
>
> **Status:** ✅ passa · 🧪 teste cita o UC, sem veredito coletado · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FAG-01 | a agenda nasce com os tipos de atendimento, só na empresa que a abriu | should | `FisioAgendaTelaTest` |
| UC-FAG-02 | sessão marcada aparece na semana do profissional, sem o recado do paciente | must | `FisioAgendaTelaTest` |
| UC-FAG-03 | outra clínica não vê, não marca, não muda nem desmarca | must | `FisioAgendaTelaTest` |
| UC-FAG-04 | sem `fisio.editar` a agenda abre só para ler | must | `FisioAgendaTelaTest` |
| UC-FAG-05 | desmarcar aponta quantos da lista de espera servem na vaga | must | `FisioAgendaTelaTest` · `fisio-agenda-acoes.test.tsx` |
| UC-FAG-06 | mudar o status da sessão pela agenda, só nas transições do serviço | must | `FisioAgendaTelaTest` · `fisio-agenda-acoes.test.tsx` |
| UC-FAG-07 | pôr e tirar paciente da lista de espera | should | `FisioAgendaTelaTest` |
| UC-FAG-08 | liberar o app do paciente travado por faltas | must | `FisioAgendaTelaTest` · `fisio-agenda-acoes.test.tsx` |
| UC-FAG-09 | escolher o paciente por busca, sem contar acento, nos diálogos do Fisio | should | `fisio-usabilidade-onda3.test.tsx` |
| UC-FAG-10 | a hora da agenda é a da clínica, em qualquer computador | must | `fisio-relogio-da-clinica.test.tsx` |
| UC-FAG-11 | quem chegou conta em "confirmadas" | should | `FisioAgendaTelaTest` |

---

## UC-FAG-01 · Tipos de atendimento prontos na primeira vez · `should`
- **Persona:** fisioterapeuta abrindo a agenda pela primeira vez.
- **Aceite:** Dado uma clínica sem tipos · Quando abre `/fisio/agenda` · Então existem Avaliação (60 min), Sessão (50), Reavaliação (60) e Teleconsulta (30) para ela, e nenhuma outra clínica ganha tipo.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php`
- **Status: 🧪**

## UC-FAG-02 · Marcar em três campos e ver na semana `[T0]` · `must`
- **Persona:** fisioterapeuta entre um atendimento e outro.
- **Aceite:** Dado paciente, tipo e horário livre · Quando marca · Então o atendimento aparece na semana como "aguardando", com o nome curto do paciente, e a leitura não traz o recado do paciente. Horário ocupado responde com o pedido de encaixe (regra do serviço, US-FISIO-014).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php`
- **Status: 🧪**

## UC-FAG-03 · Agenda não cruza clínicas `[T0]` · `must`
- **Aceite:** Dado um atendimento da 98 · Quando um usuário da 99 tenta mudar o status, desmarcar, marcar com o paciente da 98 ou pô-lo na lista de espera · Então tudo responde 404 e nada muda; a semana da 99 não mostra o atendimento.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php`
- **Status: 🧪**

## UC-FAG-04 · Só ler sem `fisio.editar` · `must`
- **Aceite:** Dado um usuário com `fisio.access` e sem `fisio.editar` · Quando abre a agenda · Então vê a semana; marcar e desmarcar respondem 403.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php`
- **Status: 🧪**

## UC-FAG-05 · Vaga liberada vai para a lista de espera · `must`
- **Persona:** recepção quando um paciente desmarca.
- **Aceite:** Dado um paciente na lista de espera que aceita manhã · Quando a recepção abre a sessão da manhã na semana, diz quem desmarcou e clica em "Desmarcar sessão" · Então a sessão fica desmarcada com quem desmarcou, a mensagem diz que 1 paciente da lista de espera serve no horário, e a tela mostra a vaga liberada com esse número.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php` · `tests/js/fisio-agenda-acoes.test.tsx`
- **Status: 🧪**

## UC-FAG-06 · Mudar o status da sessão pela agenda `[T0]` · `must`
- **Persona:** recepção durante o dia.
- **Aceite:** Dado uma sessão aguardando · Quando quem tem `fisio.editar` clica nela na semana · Então vê só os próximos status que a regra permite (Confirmar, Chegou, Iniciar atendimento, Marcar falta); confirmar grava o status e a hora da confirmação. Assinar a evolução ou a avaliação na ficha conclui a sessão junto, quando há uma só sessão daquele paciente com quem assinou, no dia, em "Chegou" ou "Em atendimento"; com duas ou nenhuma, só assina. Como reserva, em atendimento a tela oferece "Concluir sessão": o servidor usa a evolução ou a avaliação assinada no dia ou, se a assinatura ficou para outro dia, a que o mesmo profissional assinou depois, e marca "Realizado"; sem ela, recusa e diz para assinar na ficha. Um registro conclui uma sessão só, e o de um dia que tem outra sessão deles em aberto não serve para a anterior. Transição inválida volta com o motivo; sem `fisio.editar` responde 403 e o bloco só leva à ficha.
- **Âncora:** etapa 04 §3.2 A10.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php` · `tests/js/fisio-agenda-acoes.test.tsx`
- **Autorização:** Wagner, 2026-12-24: "Pôr o botão" (Concluir sessão na agenda) e "Sim, com os dois casos" (concluir ao assinar, com a avaliação inicial e a evolução de outro dia).
- **Status: 🧪**

## UC-FAG-07 · Lista de espera pela agenda · `should`
- **Aceite:** Dado um paciente da clínica · Quando a recepção clica em "Pôr na lista" e escolhe dias e turnos · Então ele aparece na lista com a preferência em texto; "Tirar" o remove da lista. A 99 recebe 404 ao tirar um paciente da 98 e o leitor recebe 403.
- **Âncora:** etapa 04 §3.2 A7.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php`
- **Status: 🧪**

## UC-FAG-08 · Liberar o app de quem faltou `[T0]` · `must`
- **Persona:** fisioterapeuta que conversou com o paciente depois das faltas.
- **Aceite:** Dado um paciente com o agendamento pelo app travado por faltas · Quando a sessão dele é aberta na semana · Então aparece "Liberar agendamento pelo app"; clicar destrava o paciente e guarda a hora do desbloqueio. Paciente sem trava não mostra o botão. A 99 recebe 404 e o leitor 403.
- **Âncora:** etapa 04 §3.2 A21.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php` · `tests/js/fisio-agenda-acoes.test.tsx`
- **Status: 🧪**

## UC-FAG-09 · Achar o paciente digitando · `should`
- **Aceite:** Em "Nova sessão" e "Pôr na lista" · Quando a pessoa digita parte do nome, em qualquer ordem e sem acento · Então só os pacientes com todas as palavras aparecem, e escolher um preenche o campo. Se a lista ainda não chegou, a tela diz "Carregando pacientes…" e oferece carregar de novo, em vez de dizer que não há paciente.
- **Regressão que defende:** lista longa em que só dava para rolar; lista que falhou parecendo clínica sem paciente.
- **Teste:** `tests/js/fisio-usabilidade-onda3.test.tsx`
- **Status: 🧪**

## UC-FAG-10 · A hora é a da clínica · `must`
- **Aceite:** Dado uma sessão às 14h · Quando a agenda, o painel da Fisio ou o app do paciente abre num computador ou celular em outro fuso · Então a sessão aparece às 14h, no dia dela. O mesmo vale para a data e a hora das assinaturas, dos documentos e das respostas na ficha.
- **Regressão que defende:** o navegador convertia a hora, e a sessão das 14h aparecia em outro horário (visto na clínica de demonstração em 2026-12-25).
- **Teste:** `tests/js/fisio-relogio-da-clinica.test.tsx`
- **Status: 🧪**

## UC-FAG-11 · Quem chegou está confirmado · `should`
- **Aceite:** Dado um paciente marcado que não confirmou antes · Quando a recepção marca "Chegou" (ou a sessão começa ou termina) · Então ele conta em "confirmadas" no resumo do dia. Quem só está marcado não conta.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioAgendaTelaTest.php`
- **Status: 🧪**

## Trilha do tempo
- 2026-12-25 · volta na clínica de demonstração — UC-FAG-10 e UC-FAG-11, com teste escrito junto. UC-FAG-01..09 inalterados: rota, corpo e regra são os mesmos.
- 2026-12-24 · usabilidade, onda 3 — paciente por busca (UC-FAG-09) e aviso com "Tentar de novo" quando a semana, o resumo ou a espera não carregam. UC-FAG-01..08 inalterados: rota, corpo e regra são os mesmos.
- 2026-12-01 · US-FISIO-072 — só forma (padrão premium do protótipo): rótulo da vaga liberada "qui 10:00", números em mono tabular, "Tirar" discreto. Casos revalidados: nenhum UC muda de comportamento. O botão "Oferecer pelo WhatsApp" do protótipo não entra: a Agenda ainda não tem a oferta automática da vaga.
