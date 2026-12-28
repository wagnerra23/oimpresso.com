---
id: requisitos-crm-chamadas-parity
titulo: Paridade de migração — /crm/call-log (Registro de chamadas) Blade↔React
tipo: parity
status: active
owner: W
criado: '2026-10-13'
tela: /crm/call-log
related:
  - ../_DesignSystem/PARITY-TEMPLATE.md
  - ./RUNBOOK-chamadas.md
related_adrs:
  - '0104-processo-mwart-canonico-unico-caminho'
  - '0093-multi-tenant-isolation-tier-0'
---

# Paridade — Registro de chamadas (`/crm/call-log`)

## Metadados

- **Tela React:** `Modules/Crm/Resources/js/Pages/Crm/Chamadas/Index.tsx` (F3 — ainda não existe)
- **Blade legado:** `Modules/Crm/Resources/views/call_logs/index.blade.php`
- **Controller:** `Modules\Crm\Http\Controllers\CallLogController`
- **Protótipo:** `prototipo-ui/cowork/Wagner/crm-blade-telas.jsx` → `Chamadas()`
- **Auditado em:** `2026-10-13` · **por:** [CL]

## Mapa campo-a-campo

| # | Feature do Blade | Na F3? | Evidência | Severidade se perdido | Defendido por |
|---|---|---|---|---|---|
| 1 | Sem `enable_crm_call_log` (config) → 403 | ✅ mesmo portão | `index()` | **alta** | F2 baseline |
| 2 | Sem `crm.view_all_call_log` nem `view_own_call_log` → 403 | ✅ | `index()` | **alta** | F2 baseline |
| 3 | Lista só registros do negócio da sessão | ✅ mesma consulta | `where('crm_call_logs.business_id')` | **alta** | F2 baseline (T0) |
| 4 | Sem `view_all_call_log` → só os registros que criou | ✅ | `where('created_by')` | **alta** | F2 baseline |
| 5 | Filtro Contato | ✅ | `contact_id` | média | F2 baseline |
| 6 | Filtro "Registro criado por" (`created_by`) | ✅ | `user_id` | média | F2 baseline |
| 7 | Filtro intervalo de datas (`start_time`) | ✅ | `start_time`/`end_time` | média | UC da F3 |
| 8 | Colunas: início · término · duração · tipo · nº do contato (+ nome no celular) · contato (+ empresa) · usuário · criado por | ✅ | `index.blade.php:45-52` | média | UC da F3 |
| 9 | Seleção de linhas + "Excluir selecionados" só para `is_admin` | ✅ | `index.blade.php:42,55-63` | média | UC da F3 |
| 10 | Exclusão em massa só dentro do negócio da sessão | ✅ mesma rota | `massDestroy()` | **alta** | F2 baseline (T0) |
| 11 | Busca textual (contato, número, usuários) | ✅ | `filterColumn` | baixa | UC da F3 |
| 12 | Protótipo: tipo como pílula (Recebida / Efetuada / Perdida) | ✅ novo | `Chamadas()` | baixa | UC da F3 |
| 13 | Protótipo: rodapé "N registro(s) selecionado(s)" | ✅ novo | `Chamadas()` | baixa | UC da F3 |

## Achados (não corrigidos neste PR)

- **B1.** A tela está desligada em todos os ambientes: `config/constants.php:83` fixa `enable_crm_call_log => false` (sem `env()`). Migrar a tela não a liga; ligar é decisão [W].
- **B2.** `massDestroy` checa só `crm_module`; não exige `is_admin` nem `view_all_call_log`. O botão some na Blade para não-admin, mas a rota aceita: quem só vê os próprios apaga o de colega do mesmo negócio pelo id.
- **B3.** `allUsersCallLog` (widget do painel) não checa permissão nenhuma além de ser ajax: qualquer usuário logado do negócio lê a contagem de chamadas de todos.

## Fora de escopo da F3
Criação de registro (vem do app pela API) e o widget `allUsersCallLog` do painel.

## Medição produção × protótipo — 2026-12-22 (design-diff, escuro, 1280px)

- **Âncora:** `ancora.mjs Crm/Chamadas/Index` → `prototipo-ui/cowork/Wagner/crm-blade-telas.jsx`, rota `crm-chamadas` do `app.jsx` (override `governance/design/targets/roles/Crm--Chamadas--Index.json`).
- **Vivo:** staging `345ac23a25`, usuário de teste do tenant 98. Sonda `design-diff --probe` igual nos dois lados (`design-diff-lote.mjs`), `--compare prod design --check` → rc=1. D0: contrato `governance/design/contracts/crm-chamadas.contract.json` (copy casou nos dois lados).
- **JSONs da sonda** (fora do repo, pasta de notas da sessão `crm-l7-medidas-2026-12-22/Crm--Chamadas--Index/`): prod `4d57dc56d582` · design `21dfebc89975` (sha256, 12 primeiros). Método e canário: [chamadas-parity.md](chamadas-parity.md#método-e-canário-da-sonda-2026-12-22).

| Item | Veredito | Produção | Protótipo |
|---|---|---|---|
| D2 estrutura · D4 título · D6 cor (escuro, 3 marcas) | igual | título 22px / 600 | título 22px / 600 |
| D7 respiro acima do conteúdo | **diferente** | 20,5px | 36px |
| Tabela (colunas, células, alinhamento) | não medido | só a linha de vazio | linhas de exemplo |
| D9 seções do contrato · barra lateral · D1/D3/D5 | não medido | contrato: protótipo sem `data-contract` · shell: 0 elementos nos seletores · D1/D3/D5: não mecanizados | — |

O tenant 98 do staging não tem registro nesta tela; a produção mostra só a linha "nenhum registro", e a sonda compara essa linha com as linhas de exemplo do protótipo. Os `DIVERGE` de coluna/célula do `--check` vêm daí e não contam como diferença.

## Método e canário da sonda (2026-12-22)

Vale para todas as medições do Crm de 2026-12-22 (esta tela e os `*-parity.md` / `*-visual-comparison.md` vizinhos).

- **Driver:** `node scripts/design/design-diff-lote.mjs --incluir-comparadas --base-url https://staging.oimpresso.com --user-id 2 --tema dark --tela <Mod/Tela>`, com `VISREG_LOGIN_TOKEN` lido do `.env` do staging na hora (nunca gravado). O protótipo é servido do git; o vivo, do staging `345ac23a25` (origin/main `3fd59618c0` no dia; entre os dois nada mudou nas telas do Crm nem em `crm-blade*.jsx`, só `cockpit.css` e a barra lateral).
- **Rota do protótipo:** o `app.jsx` roteia o Crm por prefixo (`crm-*` → `CRM_VIEW`, linha 964), que o driver não deriva. Os tokens estão nos overrides `governance/design/targets/roles/Crm--*.json`.
- **Por que os JSONs não estão no repo:** o `resultado.json` grava a URL final do login, e quando o login para no meio do caminho essa URL leva o segredo do staging (aconteceu na 1ª tentativa de Configurações). Ficam na pasta de notas da sessão, conferidos sem o segredo, com sha256 citado em cada tela.
- **Canário (mutação conhecida):** o mesmo render do protótipo `crm-chamadas` medido três vezes. A×B, sem mudança: 0 divergências, rc=0. A×C, com `h1{font-size:30px}` e `td{text-align:center}` injetados: a sonda acusou título 22→30px e o alinhamento de 8 colunas, rc=1 (`canario-chamadas-mutacao/` na pasta de notas).
- **Canário (diferença já registrada, tela viva):** na Cliente/Index a mesma rodada acusou Saldo e OS 14px × 13px, que é o item C-26 de [cliente-index-visual-comparison.md](cliente-index-visual-comparison.md).
- **Leitura:** `SEM-DADO`, `SAÚDE … NÃO MEDI` e linha que depende de dado que o tenant de teste não tem viram **não medido**, com o motivo. `DIVERGE (a classificar)` do D7 entra como **diferente** com os dois valores.
