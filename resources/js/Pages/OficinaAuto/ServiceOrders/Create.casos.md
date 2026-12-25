---
id: resources-js-pages-oficina-auto-service-orders-create-casos
casos: Abrir OS · /oficina-auto/service-orders/create
irmaos: Create.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "UC-OCR-11 a 19 nascem com o formulário novo; os de tela rodam no vitest; veredito pendente da lane PHP / Pest (OficinaAuto · MySQL)"
related_us: [US-OFICINA-001, US-OFICINA-003, US-OFICINA-027, US-OFICINA-038, US-OFICINA-039, US-AUTO-005]
related_cu: [CU-OFI-04, CU-OFI-07, CU-OFI-15, CU-OFI-19]
---

# Casos de Uso & Aceite — Abrir OS (Create)

> **Contrato 🧪 (régua por tela · Onda 0b/ADR 0320).** Cada UC cita um teste que já existe (G-2).
> **Status 🧪** (em prova) porque o teste é Pest e ainda não está no manifesto de vereditos — subir
> pra ✅ exige um run coletado no CT100. Mesmo estado do golden `Sells/Create`.
>
> **Status:** ✅ passa (manifesto) · 🧪 em prova (teste cita o UC, sem veredito) · ⬜ não verificado · ❌ quebrou.

---

## UC-OCR-01 · Abrir OS com veículo existente redireciona pro Show
- **Persona:** atendente (veículo no balcão).
- **Aceite:** Dado um veículo cadastrado · Quando abre a OS (POST) · Então persiste e redireciona pro Show.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderCrudTest.php`
- **Status: 🧪**

## UC-OCR-02 · order_type rejeita 'locacao' (erradicação ADR 0265)
- **Persona:** invariante de domínio (Oficina = reparo, não locação).
- **Aceite:** Dado uma tentativa de abrir OS com `order_type=locacao` · Quando submete · Então o backend rejeita (`in:manutencao,mecanica`, ADR 0265).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/OficinaFioUsavelAdr0265Test.php`
- **Status: 🧪**

## UC-OCR-03 · OS nasce em status 'aberta' (FSM canon)
- **Persona:** invariante de processo.
- **Aceite:** Dado uma OS recém-aberta · Quando é criada · Então nasce `aberta`; status não é campo do form (quem move é o FSM, ADR 0143/0265).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/FsmTransitionTest.php`
- **Status: 🧪**

## UC-OCR-04 · vehicle_id/contact_id de outro business rejeitado (Tier 0)
- **Persona:** invariante de segurança.
- **Aceite:** Dado vehicle/contact do business B · Quando um usuário do business A tenta vincular na criação · Então rejeitado server-side (ADR 0093).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderVehicleTenantContratoTest.php`
- **Status: 🧪**

## UC-OCR-05 · O vínculo com a venda não vem do formulário `[T0]`
- **Persona:** invariante de integridade da venda derivada ([ADR 0192](../../../../memory/decisions/0192-auto-faturar-os-venda-jobsheet-observer.md)).
- **Aceite:** Dado um formulário de criação de OS com `transaction_id` de uma venda de outra empresa · Quando é salvo · Então a OS é criada sem esse vínculo.
- **Regressão que defende:** a OS apontar pra venda de outra empresa (a coluna não tem FK) e o faturamento automático da conclusão ser pulado.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/ServiceOrderTransactionIdFormContratoTest.php`
- **Status: 🧪**

## UC-OCR-06 · Sair com o formulário começado pede confirmação
- **Persona:** atendente que clicou em Cancelar no meio do preenchimento.
- **Aceite:** Dado o formulário com algo preenchido · Quando clica em Cancelar · Então aparece "Descartar a OS em preparo?" e nada é navegado até confirmar. Com o formulário intacto, Cancelar volta direto para o Pátio (ou para a Agenda, se veio dela).
- **Regressão que defende:** o check-in inteiro (KM, avarias, relato) sumir sem aviso por um clique.
- **Teste:** `tests/js/oficina-os-create-ux.test.tsx`
- **Status: 🧪**

## UC-OCR-07 · Erro do servidor aparece no topo com o nome do campo
- **Persona:** atendente que salvou com campo inválido fora da vista.
- **Aceite:** Dado um erro de validação devolvido pelo servidor · Então o topo do formulário mostra, anunciado ao leitor de tela, "Corrija N campo(s)" com o nome do campo e um link que leva até ele.
- **Regressão que defende:** botão volta de "Abrindo…" e o erro fica só no campo fora da vista — parece que nada aconteceu.
- **Teste:** `tests/js/oficina-os-create-ux.test.tsx`
- **Status: 🧪**

## UC-OCR-08 · Ctrl+Enter cria a OS de qualquer campo
- **Persona:** atendente no teclado (balcão).
- **Aceite:** Dado o foco em qualquer campo, inclusive no relato · Quando aperta Ctrl+Enter (ou ⌘+Enter) · Então a OS é enviada, como no botão Abrir OS.
- **Teste:** `tests/js/oficina-os-create-ux.test.tsx`
- **Status: 🧪**

## UC-OCR-09 · Veículo que não está cadastrado entra sem sair da OS
- **Persona:** atendente com um caminhão novo no balcão (achado do teste de usabilidade por tarefa, 2026-12-06).
- **Aceite:** Dado a Nova OS sem o veículo na busca · Quando clica em "Cadastrar veículo novo" (a placa digitada já vai preenchida) · Então o cadastro rápido de veículo (o mesmo da venda, ADR 0251) abre por cima, e ao salvar o veículo entra selecionado na OS, sem navegar. Sem a lista de tipos no payload, segue o link para o cadastro completo.
- **Regressão que defende:** o link levava a outra tela e a OS começada se perdia.
- **Teste:** `tests/js/oficina-os-create-ux.test.tsx`
- **Status: 🧪**

## UC-OCR-11 · Sem veículo ou sem relato a OS não abre
- **Aceite:** Dado a Nova OS sem veículo ou sem relato · Quando abre a OS ou aperta Ctrl+Enter · Então nada é enviado, o topo diz o que falta e o foco vai ao primeiro campo · E o aviso some quando a pessoa corrige. O servidor segue aceitando OS sem relato, que é como ela nasce da venda e do app.
- **Regressão que defende:** veículo no pátio sem ninguém saber o que o cliente reclamou.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OCR-12 · Achar o veículo por placa, modelo ou cliente
- **Aceite:** Dado a lista de veículos · Quando digita a placa com ou sem hífen, a segunda placa, o modelo ou o cliente, com ou sem acento · Então aparecem até cinco, com o total que ficou de fora · E sem resultado a tela diz que não achou.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OCR-13 · O cliente acompanha o dono do veículo
- **Aceite:** Dado um veículo com dono ativo no cadastro · Quando ele é escolhido · Então o cliente vem preenchido, e muda junto se o veículo for trocado · E o cliente escolhido à mão não é trocado.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OCR-14 · Avisa a OS já aberta e o último km
- **Aceite:** Dado um veículo com outra OS aberta e km anotado antes · Quando ele é escolhido · Então aparece o link para a OS aberta e "Última visita: X km" · E o campo de km continua vazio, porque ninguém leu o painel hoje.
- **Regressão que defende:** segunda OS para o mesmo serviço e km antigo gravado como leitura nova.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OCR-15 · Relato, avarias e box por toque
- **Aceite:** Dado a Nova OS · Quando toca nos relatos comuns, marca e desmarca avarias, escreve uma avaria fora da lista e informa o box · Então tudo vai no envio, sem repetir.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OCR-16 · Mecânico e box na abertura `[T0]`
- **Aceite:** Dado um mecânico da empresa e um box · Quando a OS é aberta · Então nasce com os dois · E usuário de outra empresa, login de cliente ou box com mais de 50 letras são recusados no campo, sem criar a OS.
- **Regressão que defende:** OS atribuída a gente de outra empresa (a coluna não tem FK).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/FormularioDaOsTest.php`
- **Status: 🧪**

## UC-OCR-17 · Mudar de aba no meio da OS pede confirmação
- **Aceite:** Dado algo digitado · Quando clica numa aba, no menu ou em Cancelar · Então a tela pergunta antes e, confirmando, vai para onde a pessoa ia · E as partes que a própria tela busca depois não perguntam nada.
- **Regressão que defende:** agora que o formulário tem as abas do módulo por perto, um clique perderia tudo.
- **Teste:** `tests/js/oficina-os-formulario.test.tsx`
- **Status: 🧪**

## UC-OCR-18 · Listas, último km e OS aberta só da própria empresa `[T0]`
- **Aceite:** Dado veículo, cliente, OS, box e usuário da empresa B · Quando a empresa A abre o formulário, inclusive com `?vehicle=` de um veículo da B · Então nada da B aparece · E na edição a própria OS não conta como "outra aberta" nem como última visita.
- **Regressão que defende:** vazamento entre empresas.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/FormularioDaOsTest.php`
- **Status: 🧪**

## UC-OCR-19 · Com boxes cadastrados, escolhe-se da lista
- **Aceite:** Dado a função `equipe` ligada e boxes cadastrados na Gestão · Quando abre o formulário · Então o campo oferece os cadastrados. Sem cadastro, aceita texto e sugere os já usados.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/FormularioDaOsTest.php`
- **Status: 🧪**

---

## Rastreabilidade (âncora no SDD §6 · [ADR 0351](../../../../memory/decisions/0351-sdd-from-source.md))

| UC | Peso | Âncora (CU/US) |
|---|---|---|
| UC-OCR-01 | must | CU-OFI-04 · US-OFICINA-001 · US-AUTO-005 |
| UC-OCR-02 | must `[T0]` | CU-OFI-19 · US-OFICINA-001 |
| UC-OCR-03 | must | CU-OFI-07 · US-OFICINA-003 |
| UC-OCR-04 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OCR-05 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OCR-06 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OCR-07 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OCR-08 | could | CU-OFI-04 · US-OFICINA-001 |
| UC-OCR-09 | should | CU-OFI-04 · US-OFICINA-001 · ADR 0251 |
| UC-OCR-11 | must | CU-OFI-04 · US-OFICINA-001 |
| UC-OCR-12 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OCR-13 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OCR-14 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OCR-15 | should | CU-OFI-04 · US-OFICINA-038 · US-OFICINA-039 |
| UC-OCR-16 | must `[T0]` | CU-OFI-15 · US-OFICINA-027 |
| UC-OCR-17 | should | CU-OFI-04 · US-OFICINA-001 |
| UC-OCR-18 | must `[T0]` | CU-OFI-15 · US-OFICINA-001 |
| UC-OCR-19 | could | CU-OFI-04 · US-OFICINA-027 |

> `UC-OCR-02` é o caso que **prova a erradicação de domínio** da
> [ADR 0265](../../../../memory/decisions/0265-oficina-reparo-erradica-locacao.md): a oficina é
> reparo, e o backend recusa o tipo de ordem que não pertence a esse domínio. É o contrato
> executável do que o dicionário `memory/dominio/oficina-auto.md` declara.
>
> ⚖️ **Força do veredito:** lane `PHP / Pest (OficinaAuto · MySQL)`, criada em 2026-07-27 —
> **ADVISORY**: reprova visível, **não bloqueia merge**.

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG] "Urgente, passa à frente na fila"** — está no protótipo; falta coluna em `service_orders` e regra na fila do Pátio.

## Como rodar a suíte
- **Pest (CT 100):** `docker exec oimpresso-staging php artisan test --filter=ServiceOrderCrud` (Tier 0: CT 100, nunca local).
- **Cadência:** rodar ao fim de toda mexida na tela. ❌ = regressão → lição + conserto.

## Trilha do tempo
- 2026-12-24 · [W+C] a Nova OS vira página dentro do módulo, na forma aprovada: UC-OCR-11 a 19; 06 a 09 reescritos na forma nova, mesmo comportamento. A busca de veículo sai do backlog (UC-OCR-12).
- 2026-12-22 · [CC] a OS aberta pela Agenda nasce preenchida e atende a entrada: casos UC-OAG-04 e UC-OAG-05, em `../Agenda.casos.md`.
- 2026-07-03 · [CC] contrato inicial (4 UCs 🧪) a partir do charter + Pest existente (régua por tela Onda 0b). UC sobe pra ✅ quando um run CT100 alimentar o manifesto.

## UC-OCR-10 · Avisos antes de abrir a OS (função ligada por empresa)
- **Persona:** balcão da oficina, com o cliente na frente.
- **Aceite:** Dado que a empresa ligou a função · Quando escolhe o veículo ou o cliente · Então vê dívida vencida, garantia, serviço recusado antes e revisão vencida, sem ser impedido de abrir · E km menor que o da última visita é recusado até marcar que conferiu o painel · E na empresa sem função ligada a tela não pede nada a mais.
- **Teste:** `tests/js/oficina-recursos.test.tsx` + `Modules/OficinaAuto/Tests/Feature/Casos/PequenaControleTest.php` + `Modules/OficinaAuto/Tests/Feature/Casos/TelasDosRecursosTest.php`
- **Status: 🧪**

## UC-OCR-20 · Cliente novo sem sair da OS
- **Aceite:** Dado a Nova OS (ou a edição, antes de faturar) · Quando toca em "Cadastrar cliente novo" · Então cadastra na gaveta e volta com ele escolhido, sem perder o que já preencheu.
- **Teste:** `tests/js/oficina-percurso-demonstracao.test.tsx`
- **Status: 🧪**
