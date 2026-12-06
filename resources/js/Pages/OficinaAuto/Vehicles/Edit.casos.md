---
id: resources-js-pages-oficina-auto-vehicles-edit-casos
casos: Editar veículo do cliente · /oficina-auto/veiculos/{id}/edit
irmaos: Edit.charter.md (lei) · ../../../../../memory/requisitos/OficinaAuto/SDD-tela-ordem-servico-v1.0.md (§6 CU)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-06"
last_run_ci: "2026-11-05 revalidado: lane PHP / Pest (OficinaAuto · MySQL), run 42066537594 no commit do teste do contact_id — VehicleCrudTest e VehicleMultiTenantTest PASS; VehicleContactTenantContratoTest com os 2 casos de outra empresa vermelhos de propósito (código antigo) e os 2 controles verdes. A tela mudou em 2026-10-27 (#9888, lembrete por data), coberta pelo LembreteRevisaoContratoTest da lane sells-pest. ---- 2026-11-05 revalidado: o .tsx não mudou desde #9888 (commit 2026-10-27, o campo Próxima revisão (data) já descrito na revalidação de 2026-10-26); entra UC-OVREV-03 (o cron de lembrete pula empresa sem o pacote), provado em Modules/OficinaAuto/Tests/Feature/LembreteRevisaoContratoTest.php. ---- 2026-10-26 revalidado: a tela ganhou o campo opcional Próxima revisão (data) — nenhum UC existente muda; o campo é provado por UC-OVREV-02 (Modules/OficinaAuto/Tests/Feature/LembreteRevisaoContratoTest.php, 8 passed no CT 100, cópia isolada do branch). ---- 2026-10-06 revalidado: a tela ganhou o campo opcional Próxima revisão (km) — nenhum UC existente muda; o campo é provado por web cadastro e edição aceitam a próxima revisão (tests/Feature/Sells/AppOsApiContratoTest.php). Antes: 0 UC executado, trio nasceu em 2026-09-23"
related_us: [US-OFICINA-001, US-OFICINA-002]
related_cu: [CU-OFI-02, CU-OFI-15]
---

# Casos de Uso & Aceite — Editar veículo do cliente (Edit)

> **Nasce neste PR** (chip Onda 2 do passo 5, [ADR 0351](../../../../../memory/decisions/0351-sdd-from-source.md)).
> Deriva do §6 [`CU-OFI-02`](../../../../../memory/requisitos/OficinaAuto/SDD-tela-ordem-servico-v1.0.md)
> e do fluxo **F10** do §5.3 — **não** do `Edit.tsx`. Gêmeo do `Create.casos.md` (mesmo conjunto
> de campos; a diferença é atualizar em vez de criar).
>
> ⚠️ **Piloto LIVE.** Os casos **fotografam** o comportamento vivo.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.
>
> ⚖️ **Força:** lane `PHP / Pest (OficinaAuto · MySQL)` — **ADVISORY**: reprova visível, **não
> bloqueia merge**.

## Rastreabilidade

| UC | O que defende | Peso | Âncora (CU/US) | Teste |
|---|---|---|---|---|
| UC-OVE-01 | corrigir o cadastro persiste | must | CU-OFI-02 · US-OFICINA-001 | `VehicleCrudTest` |
| UC-OVE-02 | editar não apaga a ponte com o sistema antigo | should | CU-OFI-02 · US-OFICINA-002 | `VehicleCrudTest` |
| UC-OVE-03 | trocar o cliente só aceita cliente da própria empresa | must | CU-OFI-15 · US-OFICINA-001 | `VehicleContactTenantContratoTest` |
| UC-OVREV-01 | a meta de km avisa o cliente quando o km estimado chega perto | should | US-AUTO-014 · decisão [W] 2026-10-26 | `LembreteRevisaoContratoTest` |
| UC-OVE-04 | corrigir a placa e re-buscar os dados técnicos, como no cadastro | should | CU-OFI-03 · US-OFICINA-012 | `tests/js/oficina-veiculo-ux.test.tsx` |
| UC-OVREV-02 | a data da próxima revisão avisa 7 dias antes, só com opt-in, uma vez por meta | should | US-AUTO-014 · decisão [W] 2026-10-26 | `LembreteRevisaoContratoTest` |

---

## UC-OVE-01 · Corrigir o cadastro e o dado ficar corrigido
- **Persona:** atendente que digitou a placa errada, ou que recebeu o chassi depois.
- **Aceite:** Dado um veículo já cadastrado · Quando os campos de identificação são alterados e
  salvos · Então a alteração persiste.
- **Regressão que defende:** edição silenciosa que não grava — o atendente acha que corrigiu e
  a OS sai com o dado velho.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/VehicleCrudTest.php`
- **Status: 🧪**

## UC-OVE-02 · Editar não apaga a ponte com o sistema antigo
- **Persona:** [W] auditando a migração do cliente legado.
- **Aceite:** Dado um veículo que veio da importação · Quando é editado pela tela · Então o
  identificador de origem **continua lá** — a rastreabilidade com a base legada sobrevive à edição.
- **Regressão que defende:** perder a reconciliação com o sistema antigo na primeira correção de
  cadastro (falha silenciosa, só descoberta meses depois).
- **Teste:** `Modules/OficinaAuto/Tests/Feature/VehicleCrudTest.php`
- **Status: 🧪**

## UC-OVE-03 · Trocar o cliente só aceita cliente da própria empresa `[T0]`
- **Persona:** invariante multi-tenant ([ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)).
- **Aceite:** Dado um veículo do business A e um cliente do business B · Quando a edição troca o
  cliente para o do business B · Então a edição é recusada no campo do cliente e o dono não muda.
- **Regressão que defende:** a venda derivada da OS sair em nome de um cliente de outra empresa.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/VehicleContactTenantContratoTest.php`
- **Status: 🧪**

## UC-OVE-04 · Corrigir a placa e re-buscar os dados técnicos
- **Persona:** atendente que cadastrou a placa errada.
- **Aceite:** Dado o veículo em edição · Quando corrige a placa e clica Buscar (ou Enter) · Então a mesma consulta do cadastro preenche os campos técnicos e o retorno é anunciado ao leitor de tela. Proprietário não é consultado (escopo LGPD do Create).
- **Regressão que defende:** a consulta existir só no cadastro e a correção exigir redigitar chassi, motor e cor.
- **Teste:** `tests/js/oficina-veiculo-ux.test.tsx`
- **Status: 🧪**

## UC-OVREV-01 · A meta de km avisa o cliente quando o km estimado chega perto
- **Persona:** dono da oficina que quer o cliente de volta na revisão.
- **Aceite:** Dado um veículo com "Próxima revisão (km)" e duas OS com km em dias diferentes · Quando
  o km estimado de hoje (média diária entre as duas últimas OS × dias desde a última) fica a até 500 km
  da meta · Então o cliente entra na lista do dia. Com uma OS só, ou km que não cresce, não estima.
  Veículo, contato e OS de outra empresa não entram.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/LembreteRevisaoContratoTest.php`
- **Status: 🧪**

## UC-OVREV-02 · A data da próxima revisão avisa 7 dias antes, só com opt-in, uma vez por meta
- **Persona:** cliente que aceitou receber aviso pelo WhatsApp.
- **Aceite:** Dado um veículo com data de próxima revisão · Quando faltam 7 dias ou menos · Então o
  cliente entra na lista, desde que tenha consentido (`whatsapp_consent` sim; vazio ou não, fica de
  fora). Cada meta avisa uma vez; aviso recusado pelo envio não conta; meta nova avisa de novo. Sem o
  envio do WhatsApp ligado, nada sai e nada é registrado.
  A data se informa no campo "Próxima revisão (data)" do cadastro (criar e editar); data inválida
  volta com erro e não grava; apagar o campo tira a meta.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/LembreteRevisaoContratoTest.php`
- **Status: 🧪**

---

## UC-OVREV-03 · O lembrete agendado só sai para empresa com o pacote do Oficina Auto
- **Persona:** dono da plataforma (superadmin) que vende o módulo por pacote.
- **Aceite:** Dado duas empresas com veículo de revisão devida e cliente com opt-in, uma com o pacote
  `oficina_auto_module` e outra sem · Quando o `oficinaauto:lembretes-revisao` roda (agendado, sem
  `--business`) · Então só a empresa com o pacote avisa; a outra aparece como "pulada" e nada é enviado
  nem registrado para ela. Com `--business` de empresa sem o pacote, o mesmo.
- **Regressão que defende:** cliente de empresa que não contratou (ou cancelou) o módulo receber WhatsApp
  em nome dela (auditoria 2026-11-05, eixo 5).
- **Status: 🧪**

## Backlog (prosa honesta — vira UC quando ganhar teste que o cite)

- `[BACKLOG]` Editar um veículo de outro negócio não é alcançável (o isolamento está provado no
  `Index.casos.md` UC-OVI-02 e no `Show.casos.md` UC-OVS-02; falta o caso específico da edição).
- `[BACKLOG]` A tela de edição tem **paridade exata de campos** com a de cadastro — hoje isso é
  afirmado pelo charter, não por teste.
