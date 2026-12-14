---
id: resources-js-pages-nfe-brasil-tributacao-import-csv-charter
page: /nfe-brasil/tributacao/import
component: resources/js/Pages/NfeBrasil/Tributacao/ImportCsv.tsx
related_prototype: n/a (herda PT-02 Formulário; segue o Padrão de Tela)
owner: wagner
status: draft
last_validated: "2026-07-11"
parent_module: NfeBrasil
related_us: [US-NFE-010]
related_adrs: [114, 101, 93]
tier: B
charter_version: 1
---

# Page Charter — /nfe-brasil/tributacao/import (DRAFT)

> **Status:** draft criado em 2026-07-11 no lote de cobertura de charters. Wagner aprova **Non-Goals + Anti-hooks** ANTES de virar `status: live`.
>
> Backend: `Modules/NfeBrasil/Http/Controllers/ImportRegrasController@show|preview|aplicar` (rotas `nfe-brasil.tributacao.import.*`, permissão `nfe.tributacao.manage`: no `show` pelo middleware `PermissaoNfe` da rota, desde 2026-11-24 (UC-NFIM-14); no `preview` pelo FormRequest; no `aplicar` no Controller). Form de upload em 2 passos (preview → aplicar) para importar regras tributárias NCM em massa. US-NFE-010 fase 3.

---

## Mission
Deixar o responsável fiscal cadastrar/atualizar muitas regras tributárias de uma vez via CSV, com um passo de conferência antes de gravar: faz upload, vê o preview (válidas + erros linha a linha) e só então aplica. O import é idempotente pela chave (NCM + UF origem + UF destino), evitando duplicidade.

---

## Goals — Features (faz)
- Passo 1: form de upload de CSV (máx 5 MB, `.csv`/`.txt`) com `useForm` + `forceFormData`, mostrando o cabeçalho esperado (`colunas_obrigatorias`) e exemplo.
- Passo 2: preview vindo do flash (`preview`): contagem de válidas/erros, tabela de erros (linha + motivo) e amostra das primeiras 10 linhas válidas com alíquotas formatadas em %.
- Aplicação idempotente sob confirmação explícita (diálogo `ConfirmarAcao` do DS desde 2026-12-06; antes `confirm()` nativo), que persiste as linhas válidas guardadas em sessão (sem re-upload) e redireciona pro índice com resumo (criadas/atualizadas/falhas).
- Toasts de sucesso/erro em preview e aplicar; link de voltar pra `/nfe-brasil/tributacao`.
- Explica as regras do formato: `uf_destino` vazio = "todas" (Nível 3), CSOSN ou CST mutuamente exclusivos, alíquotas em decimal.

---

## Non-Goals — Features (NÃO faz)
- ❌ Não edita regra individualmente (isso é o `RegraForm`).
- ❌ Não persiste nada no passo de preview — só parseia e mostra; a gravação é exclusiva do `aplicar`.
- ❌ Não valida regra de negócio fiscal profunda (correção de alíquota vs NCM real) além do parse/validação do service.
- ❌ Não importa para outro tenant — `aplicar` escopa por `business.id` da sessão (Tier 0, ADR 0093); as regras entram só no negócio corrente.

---

## UX targets
- p95 < 1500ms (admin) ; cabe em 1280px (ROTA LIVRE) ; AppShellV2 ; container `max-w-5xl`.

---

## Automation hooks (faz)
- `aplicar` grava `activity('nfe.tributacao')` (log de auditoria com business_id + resumo) via Spatie activitylog.
- Linhas válidas do preview ficam num arquivo em `storage/app/nfe-import-csv/{business}/{usuário}/`; a sessão guarda só a referência (`nfe_import_csv_conferencia`) e o carimbo do business. O aplicar consome e apaga o arquivo; lote abandonado some em 24h (UC-NFIM-15, desde 2026-11-24 — até lá as linhas iam inteiras para a sessão).

---

## Anti-hooks (NÃO faz automaticamente)
- ❌ Não aplica o import sem confirmação explícita do usuário (diálogo do DS; o `confirm()` nativo foi trocado em 2026-12-06 sem mudar a regra).
- ❌ Preview nunca grava — upload/preview é read-only sobre o arquivo.
- ❌ Não reprocessa nem reenvia sozinho em caso de falha (erro retorna sem mudanças).

---

## Pendências antes de `status: live`
- [ ] Wagner aprova Non-Goals + Anti-hooks
- [ ] Smoke visual 1280/1440 (screenshot) — validar preview com erros e com >10 linhas
- [x] Abrir a tela pede `nfe.tributacao.manage` — 2026-11-24, UC-NFIM-14
- [x] Confirmar limite de 5 MB e comportamento com CSV malformado (encoding/separador) — feito em 2026-11-24 (UC-NFIM-10/11)
