---
id: resources-js-pages-oficina-auto-agenda-casos
casos: Agenda da oficina · /oficina-auto/agenda
irmaos: Agenda.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-25"
related_us: [US-OFICINA-049]
related_cu: [CU-OFI-20, CU-OFI-15]
---

# Casos de Uso & Aceite — Agenda da oficina

> **Status:** ✅ passa (com prova no manifesto) · 🧪 teste cita o UC, sem veredito no manifesto · ⬜ não verificado · ❌ quebrou.
> A tela nasce neste PR: o veredito do Pest e do navegador é da lane.
> A agenda do app das lojas tem contrato próprio em `tests/Feature/Sells/AppOficinaAgendaApiContratoTest.php`.

## UC-OAG-01 · Ver quem chega em cada dia
- **Persona:** balcão da oficina, começando o dia.
- **Aceite:** Dado entradas marcadas · Então cada dia diz quantos veículos tem e a lista vem por hora · E o que já virou OS ou foi cancelado não aparece · E quem não veio fica em "Não vieram", com o dia, por 30 dias. · E carro com placa e sem marca nem modelo aparece como "Veículo", nunca como "Sem veículo".
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php` + `tests/js/oficina-agenda.test.tsx` + `tests/Browser/OficinaAuto/OficinaAutoTelasBrowserTest.php`
- **Status: 🧪**

## UC-OAG-02 · Marcar uma entrada
- **Aceite:** Quando escolhe veículo, dia, hora e motivo · Então a entrada é gravada, mesmo que outra tenha o mesmo horário, e a tela mostra o dia marcado · E dia que já passou é recusado, com o motivo, sem perder o que foi digitado.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php` + `tests/js/oficina-agenda.test.tsx`
- **Status: 🧪**

## UC-OAG-03 · Confirmar ou cancelar
- **Aceite:** Quando confirma · Então a entrada passa a "Confirmado" · Quando cancela e aceita a pergunta · Então ela sai da agenda · E o que já virou OS ou já foi cancelado não muda.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php` + `tests/js/oficina-agenda.test.tsx`
- **Status: 🧪**

## UC-OAG-04 · O veículo chegou
- **Aceite:** Quando clica "Chegou, abrir OS" · Então a Nova OS abre com o veículo, o cliente e o motivo · E ao criar a OS a entrada fica atendida e ligada a ela.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php` + `tests/js/oficina-agenda.test.tsx` + `tests/js/oficina-os-create-ux.test.tsx`
- **Status: 🧪**

## UC-OAG-05 · Entrada que mudou não gera OS solta
- **Aceite:** Dado que a entrada já foi atendida ou cancelada, ou que o veículo foi trocado no formulário · Quando cria a OS · Então ela não é criada e o formulário diz por quê.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php` + `tests/js/oficina-os-create-ux.test.tsx`
- **Status: 🧪**

## UC-OAG-06 · Uma oficina não vê a outra
- **Aceite:** Dado entrada e veículo de outra empresa · Então não aparecem, não podem ser marcados, confirmados nem cancelados, e não viram OS.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php`
- **Status: 🧪**

## UC-OAG-07 · Só mexe quem pode
- **Aceite:** Dado quem só consulta OS · Então vê a agenda sem botão de ação, e o servidor recusa a mudança · E quem não vê OS recebe 403.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php` + `tests/js/oficina-agenda.test.tsx`
- **Status: 🧪**

## UC-OAG-08 · Agenda cheia abre no mesmo tempo
- **Aceite:** Dado mais entradas · Então o número de consultas ao banco é o mesmo.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/AgendaDaOficinaTest.php`
- **Status: 🧪**

## UC-OAG-09 · Box, mecânico, remarcar e falta (função `equipe`)
- **Aceite:** Dado a função ligada · Então cada entrada mostra box e mecânico, e dá para reservar, remarcar e registrar que não veio · E dois carros não ficam no mesmo box ou mecânico na mesma hora · Dado a função desligada · Então a agenda é a de antes.
- **Teste:** `tests/js/oficina-agenda.test.tsx` + `Modules/OficinaAuto/Tests/Feature/Casos/MediaEquipeTest.php`
- **Status: 🧪**
