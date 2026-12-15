---
id: resources-js-pages-fiscal-nfse-charter
page: /fiscal/nfse
component: resources/js/Pages/Fiscal/Nfse.tsx
related_prototype: prototipo-ui/cowork/Wagner/fiscal-page.jsx
related_visual_comparison: memory/requisitos/Fiscal/fiscal-nfse-visual-comparison.md
bundle_source: fiscal-page.jsx
page_id: fiscal-nfse
url: /fiscal/nfse
module: Fiscal
status: draft
created: 2026-05-20
owner: wagner
related_us: [US-FISCAL-005]
related_adrs: [0093-multi-tenant-isolation-tier-0, 0094-constituicao-v2-7-camadas-8-principios, 0358-doutrina-de-teste-tenant-98-supersede-0101, 0104-processo-mwart-canonico-unico-caminho]
prototypes: [prototipo-ui/cowork/Wagner/fiscal-page.jsx]
---

# Charter — `Fiscal/Nfse`

## Mission

Lista navegável de **NFS-e emitidas** (Sistema Nacional NT 2024-001 — substitui emissores municipais legacy) com filtros por status + competência + busca, agregada no cockpit Fiscal.

## Goals (DoD PR #2)

1. **Lista paginada** NfseEmissao via HasBusinessScope (ADR 0093) — modelo nacional 56
2. **Filtros chip-row**: Todas, Autorizadas, Rejeitadas, Processando (pending+sent), Canceladas
3. **Seletor competência** (month picker) — default mês corrente, drill-down past months
4. **Busca**: número NFS-e + código verificação + CPF/CNPJ tomador
5. **Inertia::defer** em rows (skill inertia-defer-default)
6. **Permissão** `fiscal.nfse.view`
7. **Pest biz=1**: isolation + permission gate
8. **XML e PDF na linha** (decisão 2026-12-02): quem cuida do fiscal baixa o XML (`/nfse/{id}/xml`) e abre o PDF (`/nfse/{id}/pdf`) na própria tela. Cada ação só aparece quando a nota a tem de fato e a pessoa tem `nfse.view`

## Non-Goals (PR #2)

- ~~❌ Drawer detalhe NFS-e — não é necessário (decisão 2026-12-02): as ações XML e PDF na linha cobrem o que a gaveta daria; o hover segue mostrando `error_msg`~~ — revogado em 2026-12-11: pedido de igualar as gavetas de todas as abas do Fiscal ao protótipo, onde a aba NFS-e é a mesma lista (`FxNotasPage`) e abre o `FxNotaDrawer`. A linha abre a gaveta (UC-FNFSE-19); XML e PDF seguem na linha também
- ❌ Emissão nova — a emissão é feita **só pelas vendas** (decisão 2026-12-02, reafirmada). O botão "Emitir" que a tela ganhou em 2026-11-24 saiu
- ❌ Cancelamento UI (varia por município — backlog)
- ~~❌ Download PDF NFS-e~~ — revogado em 2026-12-02: XML e PDF viraram o Goal 8

## Anti-hooks

- 🚫 Não acessar NfseEmissao sem global scope
- 🚫 Não usar PHP `is_numeric()` na busca — `preg_replace('/\D/', '', $s)` pra CPF/CNPJ
- 🚫 Não JOIN com `transactions` ainda — dados já em `NfseEmissao->tomador_cnpj` / `->tomador_cpf` <!-- fato corrigido 2026-07-27: dizia `cpf_cnpj_tomador`, coluna que NÃO existe (schema race, recibo no rodapé). A intenção do anti-hook é literalmente a mesma. -->
- 🚫 Não mostrar `error_msg` completo na tabela (só hover/title) — pode conter PII

---

## Reconciliação factual — 2026-07-27 (`sdd-from-source`, Fase 2.6)

**Só FATO foi corrigido. Nenhuma intenção (Mission, Goals, Non-Goals, Anti-hooks) foi tocada.**

| O que dizia | O que é | Evidência |
|---|---|---|
| anti-hook citava `NfseEmissao->cpf_cnpj_tomador` | a coluna **não existe**; as reais são `tomador_cnpj` e `tomador_cpf` | varredura contada `grep -rn "cpf_cnpj_tomador" Modules/ resources/js/ database/` = **3** ocorrências, e **as outras 2 são comentários explicando que ela não existe** (`NfseCockpitController` docblock + cabeçalho do `NfseCockpitControllerTest`). Colunas reais no `$fillable` de `Modules/NFSe/Models/NfseEmissao.php` |

**Causa:** duelo de duas migrations para `nfse_emissoes` — a nova (com `cpf_cnpj_tomador`, `value_servico`, `emitted_at`) nunca rodou em produção porque a tabela já existia. O Controller foi revertido para o schema antigo, traduzindo os estados PT→EN. O anti-hook ficou congelado no vocabulário do schema que não existe.
A **intenção** ("não fazer JOIN com `transactions` ainda") continua idêntica — só o nome da coluna foi acertado.

Contexto completo: [`memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md`](../../../../memory/requisitos/Fiscal/SDD-cockpit-fiscal-v1.0.md) §5.2 e §5.4.4 · contrato de teste em [`Nfse.casos.md`](Nfse.casos.md).
