---
id: requisitos-voz-do-cliente-spec
module: VozDoCliente
version: "1.0"
last_updated: "2026-12-31"
anchor_format: "v1"
status: ativo
owner: wagner
source_us: US-INFRA-002
---

# SPEC — VozDoCliente

## Autoridade e limite

Este documento registra o contrato funcional do módulo. A história original e seu
histórico de escopo continuam canônicos em
[US-INFRA-002](../Infra/SPEC.md#us-infra-002--client-signal--entidade--canal-estruturado).
O estado operacional e o que ainda não havia sido construído em 2026-07-28 estão no
[BRIEFING](BRIEFING.md). O inventário de arquivos é derivado pela máquina em
[SUPERFICIE.md](SUPERFICIE.md).

Em 2026-07-28, a fatia entregue de US-INFRA-002 foi fechada como **entidade + canal
autenticado**. Roteamento, conversão em US, contagem no brief, MCP e captura automática
de erro permaneceram fora deste contrato.

## Contrato funcional entregue

### Fatia entregue da história canônica

Uma pessoa autenticada e autorizada pôde registrar um relato dentro do ERP. O sinal
herdou o `business_id` da sessão, preservou o texto e a URL de origem e apareceu na
caixa de triagem do mesmo tenant.

Critérios de aceite:

- [x] `vozdocliente.reportar` ou `superadmin` autorizou o envio. (Desde 2026-12-11, ADR 0495, basta estar logado.)
- [x] O relato aceitou texto entre 5 e 2.000 caracteres, severidade opcional de 0 a 4
  e URL opcional de até 500 caracteres.
- [x] O `business_id` foi obtido da sessão, nunca do request.
- [x] A ausência de um business válido na sessão bloqueou a gravação.
- [x] Texto normalizado idêntico no mesmo business foi deduplicado.
- [x] Texto idêntico em businesses diferentes permaneceu independente.
- [x] `vozdocliente.triar` ou `superadmin` protegeu a caixa de triagem.
- [x] A caixa exibiu somente sinais do business da sessão, com pendentes primeiro.

Implementação:

- [`StoreSinalRequest.php`](../../../Modules/VozDoCliente/Http/Requests/StoreSinalRequest.php)
- [`SinalController.php`](../../../Modules/VozDoCliente/Http/Controllers/SinalController.php)
- [`Sinal.php`](../../../Modules/VozDoCliente/Entities/Sinal.php)
- [`web.php`](../../../Modules/VozDoCliente/Routes/web.php)
- [`create_voz_sinais_table.php`](../../../Modules/VozDoCliente/Database/Migrations/2026_07_28_100000_create_voz_sinais_table.php)

Prova automatizada:

- [`SinalCrossTenantTest.php`](../../../Modules/VozDoCliente/Tests/Feature/SinalCrossTenantTest.php)
  cobriu isolamento biz=1 × biz=99, busca por ID, contagem por tenant e deduplicação.

## Invariantes

| ID | Regra | Prova |
|---|---|---|
| R-VOZ-001 | Nenhum sinal de um business pode aparecer em outro. | `SinalCrossTenantTest.php` + global scope de `Sinal` |
| R-VOZ-002 | O cliente não escolhe `business_id`; a sessão é a autoridade. | `SinalController::store` |
| R-VOZ-003 | O mesmo relato normalizado não cria duplicata dentro do tenant. | unique `(business_id, hash_origem)` + teste |
| R-VOZ-004 | O mesmo texto em tenants diferentes representa sinais diferentes. | hash inclui `business_id` + teste |
| R-VOZ-005 | Relatar é de todo usuário logado, sem permissão nem pacote (ADR 0495). Ver e agir nos chamados exige `vozdocliente.triar` ou superadmin. | `StoreSinalRequest` (UC-SHELL-05) + `SinalController` (UC-VOZ-25) |

## Backlog ativo

Os itens abaixo permaneceram backlog em 2026-07-28 e não podem ser inferidos como
entregues pela existência deste módulo:

- ~~botão global de relato no shell~~ (entregue em 2026-12-11, US-VOZDOCLIENTE-005);
- roteamento automático para o módulo dono;
- ~~ação de triagem que converte sinal em US~~ (entregue em 2026-12-22 como Aceitar, US-VOZDOCLIENTE-009);
- contagem no brief diário;
- tools MCP;
- captura automática de erro do browser;
- migração da caixa Blade para Inertia — em 2026-10-13 a Page `VozDoCliente/Caixa` (só leitura) entrou atrás da
  flag `useV2VozDoClienteCaixa`, OFF por padrão; a flag foi ligada para todas as empresas em 2026-10-13 e a Blade removida no F5 de 2026-10-27
  ([RUNBOOK-caixa](RUNBOOK-caixa.md)).

### US-VOZDOCLIENTE-001 · Botão "Relatar" nas telas do app (porta de entrada da caixa)

> owner: maiara · sprint: 2026-W42 · priority: p1 · estimate: 6h · status: done · type: story
> blocked_by: —

**Implementado em:** `Modules/VozDoCliente/Http/Controllers/SinalController.php` · `tests/Feature/VozDoCliente/ReclamarContratoTest.php` · verificado@a81d838 (2026-12-31)
**Testado em:** `tests/Feature/VozDoCliente/ReclamarContratoTest.php`

**Aceite:** o botão abre o chamado para quem está logado (teste no tenant 98) e um chamado real da biz=1 aparece em Chamados.

- **Entregue por outro caminho:** o botão "Reclamar ou sugerir" já está no shell para todos (US-VOZDOCLIENTE-005, UC-SHELL-05 a 08), sem o pacote citado abaixo. Conferido em produção em 2026-12-31: chamado aberto pela tela na biz=1 aparece em Chamados.
- Quando a US foi escrita, a caixa ficava vazia porque o usuário não tem por onde relatar (é o "botão global de relato no shell" da lista acima).
- Botão no shell (AppShellV2), postando no canal autenticado que já existe; aparece só onde o pacote `vozdocliente_module` estiver habilitado.
- Janela planejada (cronograma de 2026-10-14): 15 → 21/out/2026.
- Pronto quando: teste Pest no tenant 98 + smoke na biz=1.

### US-VOZDOCLIENTE-002 · Habilitar o VozDoCliente na biz=1 por 7 dias

> owner: wagner · sprint: 2026-W43 · priority: p1 · estimate: 1h · status: done · type: story
> blocked_by: US-VOZDOCLIENTE-001

**Implementado em:** `Modules/VozDoCliente/Http/Controllers/SinalController.php` · `tests/Feature/VozDoCliente/ReclamarContratoTest.php` · verificado@a81d838 (2026-12-31) — fase de liberação; desde a ADR 0495 abrir chamado não depende de pacote. Conferido em produção em 2026-12-31: relato real da biz=1 na Caixa.
**Testado em:** `tests/Feature/VozDoCliente/ReclamarContratoTest.php`

**Aceite:** um relato real entra pelo botão e aparece na Caixa em produção.

- Janela planejada: 22 → 29/out/2026.
- Habilitar com `php artisan vozdocliente:habilitar` (mesmo efeito da UI do pacote) para a biz=1.
- A flag `useV2VozDoClienteCaixa` valeu para todas as empresas desde 2026-10-13 (D-CUTOVER-1310) e saiu no F5 de 2026-10-27, junto com a Blade — a caixa é só React.
- Pronto quando: um relato real entra pelo botão e aparece na Caixa, com smoke em produção (status HTTP + screenshot).

### US-VOZDOCLIENTE-003 · Teste de 7 dias do VozDoCliente na ROTA LIVRE (biz=4)

> owner: maiara · sprint: 2026-W45 · priority: p2 · estimate: 2h · status: todo · type: story
> blocked_by: US-VOZDOCLIENTE-002, US-COM-023

**Implementado em:** _pendente_ — é fase de liberação.

- Janela planejada: 05 → 12/nov/2026, depois do teste do Compras na biz=4 (US-COM-023). Uma fase por vez no mesmo cliente.
- Aviso prévio à Larissa; habilitar via `vozdocliente:habilitar`.
- Pronto quando: 7 dias sem incidente + smoke real em produção com recibo.

### US-VOZDOCLIENTE-004 · O chamado: entidade única e contrato `AbrirChamado`

> owner: — · priority: p1 · estimate: 4h · status: done · type: story
> origem: [ADR 0495](../../decisions/0495-chamado-de-suporte-com-ia.md) (proposta) — onda 1

**Implementado em:** `Modules/VozDoCliente/Services/AbrirChamado.php` · `Modules/VozDoCliente/Database/Migrations/2026_12_22_180000_add_conversa_to_voz_sinais_table.php` · `tests/Feature/VozDoCliente/ConversaContratoTest.php` · `tests/Feature/VozDoCliente/ReclamarContratoTest.php` · verificado@a81d838 (2026-12-31)
**Testado em:** `tests/Feature/VozDoCliente/ReclamarContratoTest.php` · `tests/Feature/VozDoCliente/ConversaContratoTest.php`

**Aceite:** os critérios 1 a 3 abaixo.

> Entregue (código em `Modules/VozDoCliente/Services/AbrirChamado.php` e `SinalController::store`, teste
> `tests/Feature/VozDoCliente/ReclamarContratoTest.php` UC-VOZ-17): o chamado é o registro de `voz_sinais` e o contrato `AbrirChamado` é a única porta de escrita.
> O histórico de respostas entrou com a conversa do chamado em 2026-12-22 (UC-VOZ-27 e UC-VOZ-29).

1. Tabela do chamado no `VozDoCliente` com `business_id` (Tier 0), quem abriu, canal de entrada, texto literal, tela de origem, situação e histórico de respostas.
2. Contrato `AbrirChamado` que outro módulo chama para abrir chamado; nenhum outro módulo escreve na tabela, e o `VozDoCliente` não lê tabela de outro módulo.
3. Teste: empresa 98 abre, empresa 99 não vê; texto gravado literal.

### US-VOZDOCLIENTE-005 · Botão para todos, chamado para a nossa fila de suporte

> owner: — · priority: p1 · estimate: 3h · status: done · type: story
> blocked_by: US-VOZDOCLIENTE-004

**Implementado em:** `Modules/VozDoCliente/Http/Requests/StoreSinalRequest.php` · `Modules/VozDoCliente/Http/Controllers/MeusChamadosController.php` · `tests/Feature/VozDoCliente/ReclamarContratoTest.php` · `tests/Feature/VozDoCliente/ConversaContratoTest.php` · verificado@a81d838 (2026-12-31)
**Testado em:** `tests/Feature/VozDoCliente/ReclamarContratoTest.php` · `tests/Feature/VozDoCliente/ConversaContratoTest.php`

**Aceite:** os critérios 1 e 2 abaixo.

> Entregue (código em `HandleInertiaRequests::vozDoClienteAtivo` e `StoreSinalRequest::authorize`, teste
> `ReclamarContratoTest` UC-SHELL-05/08): critério 1 (botão para todos, sem pacote nem permissão). Do critério 2, o superadmin já vê a
> caixa de todas as empresas (#12238); quem relatou vê os seus e as respostas em "Meus chamados" (UC-VOZ-26), e quem tria vê os da empresa (UC-VOZ-15).

1. O botão "Reclamar ou sugerir" aparece para todo usuário de toda empresa, sem pacote; abrir chamado não é cobrado.
2. A empresa cliente vê os próprios chamados e as respostas; a fila humana é a equipe de suporte (superadmin e a capacidade da ADR 0305), vendo todas as empresas.

### US-VOZDOCLIENTE-006 · WhatsApp e formulário abrem chamado da empresa cliente

> owner: — · priority: p1 · estimate: 5h · status: todo · type: story
> blocked_by: US-VOZDOCLIENTE-004, US-WA-330

**Implementado em:** _pendente_

1. O contato que fala com o número da WR2 fica ligado à empresa cliente (hoje só há `cliente_slug` em texto).
2. A captura no WhatsApp e o formulário por link chamam `AbrirChamado` com o texto (áudio já transcrito quando o canal transcreve).
3. Contato sem empresa ligada: o chamado vai para a fila humana identificar, e a IA não lê dado nenhum.

### US-VOZDOCLIENTE-007 · A IA responde dúvida de uso e pergunta "resolveu?"

> owner: — · priority: p1 · estimate: 8h · status: todo · type: story
> blocked_by: US-VOZDOCLIENTE-005

**Implementado em:** _pendente_

1. Manual de uso por tela, escrito para cliente (fonte `memory/GUIA-DO-SISTEMA.md` e a ajuda de cada tela); documento interno de governança nunca entra na resposta.
2. A IA responde com a tela de origem como contexto e cita a parte do manual que usou.
3. Toda resposta pergunta "resolveu?": sim fecha; não, ou resposta sem confiança, vai para a fila humana com o que a IA viu.
4. Custo de IA registrado por empresa desde a primeira resposta.

### US-VOZDOCLIENTE-008 · A IA diagnostica em só leitura e abre a tarefa de defeito

> owner: — · priority: p2 · estimate: 8h · status: todo · type: story
> blocked_by: US-VOZDOCLIENTE-007

**Implementado em:** _pendente_

1. Diagnóstico lê os dados da empresa do chamado, só leitura, sempre com o `business_id` dela; nunca dado clínico de empresa de saúde.
2. A IA nunca altera dado do cliente; pode propor a correção, quem aplica é pessoa.
3. Defeito confirmado vira tarefa para o desenvolvimento e o cliente é avisado no chamado.

### US-VOZDOCLIENTE-009 · Chamados é o módulo da equipe: aceitar, acompanhar e fechar

> owner: wagner · priority: p1 · estimate: 6h · status: doing · type: story
> origem: [ADR 0507](../../decisions/0507-forja-vira-chamados-um-caminho-so-emenda-0495.md), [W] 2026-12-22

**Implementado em:** _pendente_

> Entregue: critérios 1 a 6 (`Modules/VozDoCliente/Services/TriarChamado.php`, `MeusChamadosController`,
> `DecisaoController`, `DataController::abasDaEquipe`; testes UC-VOZ-21 a 40, UC-FORJA-03, 20 e 21). O 7 teve o ok do [W] em 2026-12-31 e roda por agendamento na máquina dele; falta conferir a primeira rodada.
> Critérios 1, 2, 5 e 6 reescritos pela [ADR 0509](../../decisions/0509-chamados-equipe-manutencao-tres-assuntos-emenda-0507.md).

1. Chamados tem só o que os clientes relataram: Entrada, Em andamento e Concluídos. Equipe e Manutenção são itens próprios.
2. Aceitar cria a tarefa com o número do chamado; superadmin libera na hora, os outros esperam a decisão dele na Jana.
3. Recusado volta com o motivo; concluído fecha (com PR, só quando a correção está no ar, UC-VOZ-42); fechar à mão pede motivo e resposta; fechado reabre.
4. O relato, o nome e a empresa não vão para a tarefa; ninguém age em chamado de outra empresa.
5. Quem relatou recebe a resposta no sistema, responde pergunta e pode dizer que ainda não resolveu.
6. O dono aprova, pede ajuste ou recusa no canal Chamados da Jana.
7. O Claude pega chamados sozinho. Só pega o que foi marcado para ele, abre PR e para na decisão do [W].

## Referências

- [SCOPE do módulo](SCOPE.md)
- [ADR 0105 — cliente como sinal](../../decisions/0105-cliente-como-sinal-guiar-sem-mandar.md)
- [ADR 0093 — isolamento multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
- [RUNBOOK — criar módulo](../Infra/RUNBOOK-criar-modulo.md)
