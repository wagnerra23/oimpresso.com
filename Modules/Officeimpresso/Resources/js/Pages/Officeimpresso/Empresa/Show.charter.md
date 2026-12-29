---
page: /officeimpresso/computadores
component: Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresa/Show.tsx
status: draft
owner: wagner
parent_module: Officeimpresso
last_validated: '2026-10-13'
related_prototype: prototipo-ui/cowork/Wagner/officeimpresso-page.jsx
related_visual_comparison: memory/requisitos/Officeimpresso/Empresa-Show-visual-comparison.md
related_runbook: memory/requisitos/Officeimpresso/RUNBOOK-empresa.md
related_us: [US-OI-011, US-OI-012]
related_adrs:
  - 0104-processo-mwart-canonico-unico-caminho
  - 0093-multi-tenant-isolation-tier-0
  - 0066-format-date-shift-3h-preservado-legacy-clientes
charter_version: 1
---

# Charter — Ficha da empresa licenciada

**Rotas:** `/officeimpresso/computadores` (empresa da sessão) e
`/officeimpresso/licenca_computado/licencas/{id}` (qualquer empresa).

**Missão.** Mostrar ao suporte da operadora o cadastro, a assinatura e as máquinas de uma empresa com o
desktop Office Impresso, com o caminho para o pacote e para o log.

**Padrão de tela:** PT-03 Detalhe.
**Plano:** [RUNBOOK-empresa.md](../../../../../../../memory/requisitos/Officeimpresso/RUNBOOK-empresa.md) ·
**Paridade:** [empresa-parity.md](../../../../../../../memory/requisitos/Officeimpresso/empresa-parity.md) ·
**Casos:** [Show.casos.md](./Show.casos.md).

## Âncora de design

`officeimpresso-page.jsx` → `EmpresaDrawer`. A ficha é página (como a Blade), não drawer. As
ações da empresa entram como modal ("Editar", Dialog — parity D6) e confirmação (bloquear empresa).

## Goals

- Ficha: nome, razão social, endereço, telefone, versões, caminho do banco, último contato e situação.
- Data final e dias restantes só quando a assinatura existe.
- Cartão **Licenças** (pedido [W] 2026-12-21): em uso (máquinas liberadas) · contratadas, lidas da
  assinatura do RecurringBilling pelo CNPJ (sem número = "Não informado", sem assinatura viva = "Sem
  assinatura no RB") · livres · bloqueadas, e aviso quando há mais máquinas liberadas que o contratado.
  O pacote do superadmin não é mais lido (decisão [W] 2026-12-21).
- "Último contato", não "último acesso": a API grava a data quando a máquina procura o servidor e só
  depois confere o bloqueio. Máquina bloqueada com contato aparece como "recusado".
- Situação da mensalidade ao lado do status: "Em dia", "Em atraso" ou "Sem mensalidade vinculada" — só a
  palavra, lida da empresa das mensalidades pelo CNPJ (decisão [W] 2026-12-21, UC-EMP-28).
- Tabela das máquinas da empresa com status e link de log; "Ver log da empresa"; "Ver pacote".
- "Editar" (caminho do banco, versão obrigatória, versão disponível) e "Bloquear/Liberar empresa", só para
  quem tem `officeimpresso.empresa.gerenciar` na operadora.
- "Bloquear/Liberar" por máquina, com motivo obrigatório, só para quem tem `officeimpresso.licencas.gerenciar`
  na operadora — o mesmo POST e as mesmas regras do drawer da lista de licenças.

## Non-Goals (NÃO faz)

- ❌ Editar `officeimpresso_numerodemaquinas`: a Blade não tem o input; seria capacidade nova.
- ❌ Filtrar o id da URL pela sessão — decisão D1 de [W] em 2026-10-12: a operadora vê qualquer empresa.
  **Exceção** (pedido [W] 2026-12-21, UC-EMP-27): empresa em `support_excluded_business_ids` (a 247)
  responde 404 para quem não é superadmin — a mesma lista que tira a empresa do Modo Suporte.

## Anti-hooks

- ❌ Não serializa `Licenca_Computador` nem `Business`: DTOs explícitos (empresa-parity item 45).
- ❌ A mensalidade não traz valor, vencimento, número de fatura nem contato: a prop é `{ situacao }` e só.
  E não vira "Em dia" sem ter sido conferida — sem CNPJ, sem contato ou sem fatura é `sem_vinculo`.
- ❌ Não reformata a data final no navegador: ela chega formatada pelo backend com a mesma conta do
  `@format_date` ([ADR 0066](../../../../../../../memory/decisions/0066-format-date-shift-3h-preservado-legacy-clientes.md)).
- ❌ Bloquear a empresa não é toggle cego: a tela manda `bloquear` (a intenção) e o backend recusa o
  pedido que já está cumprido — um duplo clique não libera um cliente que se quis bloquear.
- ❌ `permissions` não autoriza nada: só esconde botão. A guarda é `authorizeEmpresa()` (AcessoOperador).
- ❌ Não volta a ter caminho dual: a flag `useV2OfficeimpressoEmpresa` e a Blade `computadores` saíram no
  cutover de 2026-12-22 ([W]).

## Divergências declaradas

- Dias restantes com **sinal**: a Blade usa `Carbon::today()->diffInDays($end)`, que no Carbon 3 do
  projeto devolve negativo para assinatura vencida. O empresa-parity item 14 previa valor absoluto
  (semântica do Carbon 2); porta-se o que a Blade mostra hoje.
- Último acesso da ficha vem da máquina mais recente, não de `business.dt_ultimo_acesso`, que não tem
  escritor (mesma decisão da lista, empresas-parity D1).
- O limite de máquinas saiu da lista de dados da ficha e foi para o cartão Licenças, junto da conta de
  em uso e livres, que a Blade nunca teve. A Blade também chamava de "Último Acesso" um contato que pode
  ter sido recusado; aqui é "Último contato" (pedido [W] 2026-12-21).
- Status com `StatusBadge kind="licenca"` (`empresa_bloqueada`/`maquina_bloqueada`/`ativa`), não um
  `kind="empresa"` novo (parity D7): os valores já existem e significam exatamente isto.

## Dados / props

```
Officeimpresso/Empresa/Show (Inertia)
  permissions:  eager → { empresa: bool, gerenciar: bool }
  empresa:      eager → { id, name, razao_social, rua, telefone, versao_obrigatoria, versao_disponivel,
                          caminho_banco_servidor, ultimo_acesso, bloqueado, pacote_url }
  computadores: Inertia::defer → Array<{ id, dt_cadastro, user_win, pasta_instalacao, versao_exe,
                                         ip_interno, caminho_banco, dt_ultimo_acesso, bloqueado }>
  assinatura:   Inertia::defer → { licencas_contratadas|null, assinatura_rb, fim|null, dias_restantes|null, em_uso, bloqueadas }
  mensalidade:  Inertia::defer → { situacao: 'em_dia' | 'em_atraso' | 'sem_vinculo' }
```

## Testes

`Modules/Officeimpresso/Tests/Feature/ComputadoresEmpresaShowContratoTest.php` (lane
`officeimpresso-pest`, MySQL, tenant 98 × 99) — UC-EMP-01, 04, 15, 19, 20, 21, 25.
`Modules/Officeimpresso/Tests/Feature/ComputadoresEmpresaAcoesContratoTest.php` (mesma lane) — UC-EMP-08,
09, 16, 22, 23, 24.
`Modules/Officeimpresso/Tests/Feature/SituacaoPagamentoTest.php` (mesma lane) — UC-EMP-28 (regra);
o payload `{ situacao }` da ficha também é UC-EMP-28, em `ComputadoresEmpresaShowContratoTest.php`.
