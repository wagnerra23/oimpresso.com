---
id: requisitos-repair-pii-lgpd
---

# Repair — PII / LGPD

> Documento canônico de proteção a dados pessoais no módulo Repair (OS).
> Wave 3 v3 booster D7.a — herda PiiRedactor do core + LogsActivity Spatie.
> Ver também: [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md) (Tier 0 multi-tenant), [SPEC.md](SPEC.md), [BRIEFING.md](BRIEFING.md).

## Por que importa

O módulo Repair lida com **dados pessoais do cliente** (Contact: CPF/CNPJ, nome, telefone, e-mail, endereço), **descrição de defeito** (pode revelar contexto pessoal — "celular do meu filho"), e **número de série de dispositivo** (rastreável ao proprietário).

LGPD Art. 7º — tratamento legítimo via execução de contrato (Art. 7º V) + interesse legítimo do controlador (Art. 7º IX) na prestação do serviço técnico.

## Defesa em profundidade

### 1. Isolamento multi-tenant (Tier 0 IRREVOGÁVEL)

[ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md): `business_id` global scope obrigatório em `JobSheet`, `RepairStatus`, `DeviceModel`. Cliente da biz A nunca enxerga OS da biz B.

Implementação: `App\Concerns\HasBusinessScope` aplicado no `JobSheet`. Testes cross-tenant nos tenants fictícios 98 e 99 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)).

### 2. Redação de PII nos logs de erro

O redator do núcleo é `App\Support\Privacy\PiiRedactor` (`redact()`, `redactArray()`). O Repair usa
ele por uma trait própria, `Modules/Repair/Concerns/LogsWithPiiRedactor`, que expõe
`logSafeEmergency($contexto, $e)`: loga a exceção em nível emergency com a mensagem já redigida e só
`business_id` e a classe da exceção no contexto. Usam a trait `JobSheetController`, `RepairController` e
`DeviceModelController` (o docblock dela lista seis; medido em 2026-12-22, são três).

Fora dos logs de erro **não há** redação automática: um `Log::info` novo com dado do cliente sai
cru. Quem escreve log no módulo passa pelo redator.

> ⛔ NUNCA logar `$jobSheet->customer->mobile` ou `$jobSheet->customer->tax_number` direto. Use
> `app(PiiRedactor::class)->redact(...)`.

### 3. Audit trail

Duas camadas complementares:

| Camada | Tabela | Escopo |
|---|---|---|
| FSM stage transitions | `sale_stage_history` (ADR 0143) | Mudanças de `current_stage_id` via `ExecuteStageActionService` |
| Field-level changes | `activity_log` (Spatie) | Mudanças de `status_id`, `service_staff`, `defects`, `device_*`, `completed_on` |

`JobSheet` declara `LogsActivity` trait (Wave 3 v3 booster) com `getActivitylogOptions()` listando 8 campos críticos + `logOnlyDirty()` (não loga UPDATE sem mudança real).

**Log name:** `repair_job_sheet` — facilita filtro em consulta `Activity::where('log_name', 'repair_job_sheet')`.

### 4. Retenção

`Modules/Repair/Config/retention.php` declara 1825 dias (5 anos) para `repair_job_sheets`, com
`enabled=false`. É só a declaração: **não existe** job de anonimização ou purga no módulo, e a purga
automática de PII foi descartada pelo [W] (num ERP o controle é por permissão de acesso, não por
retenção; `proibicoes.md` §5 2026-07-27). O `sale_stage_history` do FSM nunca é purgado.

## Pontos críticos de exposição (auditar antes de release)

1. **Print OS / customer copy** (`RepairController@printCustomerCopy`) — imprime nome+telefone+endereço. PDF baixado expõe PII off-system → operador deve descartar com segurança.
2. **Consulta pública de OS** — saiu do Repair. Desde o cutover de 2026-10-27, `/repair-status` só redireciona para `/consulta-os`, e a busca (empresa na URL, `business_id` filtrado, `throttle:30,1`) mora em `Modules/ConsultaOs`. O risco e a defesa são de lá.
3. **Upload de docs/fotos** (`JobSheetController@postUploadDocs`) — fotos podem capturar serial/IMEI/etiqueta cliente. Armazenamento em `arquivos` table (ADR 0123) tem `business_id` scoped + `bucket=active|archived`.
4. **Trilha de alterações da OS** (`activity_log`, `log_name` `repair_job_sheet`) — guarda o antes e depois de `defects`. Quem lê e reverte é o `Modules/Auditoria` (`RevertService`, permissões `auditoria.revert.*`). Não conferido aqui quem enxerga a tela de leitura.

## Checklist pré-merge (PR que toca Repair)

- [ ] Sem CPF/CNPJ/telefone real em commit, log, comentário, test fixture
- [ ] Test fixture usa `Contact::factory()->fake()` (Faker) — nunca dump de cliente real
- [ ] Log de erro passa por `logSafeEmergency()` ou pelo `PiiRedactor`
- [ ] Migration nova tem `business_id` indexado + FK
- [ ] Teste cross-tenant 98 × 99 ([ADR 0358](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md))

## Skills relacionadas

`multi-tenant-patterns` (Tier A) · `commit-discipline` (Tier A) · `preflight-modulo` (Tier A)

---
**Última atualização:** 2026-12-22 — redator real e trait do módulo, retenção sem job (purga descartada pelo [W]), consulta pública no ConsultaOs (lote 4.2 da auditoria). Antes: 2026-05-16, Wave 3 v3 booster D7.a/D7.b.
