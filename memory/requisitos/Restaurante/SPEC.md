---
id: requisitos-restaurante-spec
module: Restaurante
status: ativo
version: "0.2"
last_updated: "2026-12-28"
lifecycle: em-construcao
related_adrs:
  - "0503-restaurante-vira-modulo-emenda-0277"
  - "0093-multi-tenant-isolation-tier-0"
  - "0358-doutrina-de-teste-tenant-98-supersede-0101"
owner: [W]
---

# Especificação funcional — Restaurante

> Convenção do ID: `US-REST-NNN`. A ordem segue a [ADR 0503](../../decisions/0503-restaurante-vira-modulo-emenda-0277.md).

## User stories

### US-REST-001 · Módulo liberado por pacote — **P1**

> owner: claude · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Restaurante/Services/RestauranteAcesso.php` · `Modules/Restaurante/Http/Controllers/DataController.php` · `Modules/Restaurante/Routes/web.php`

**Testado em:** `Modules/Restaurante/Tests/Feature/RestauranteAcessoContratoTest.php`

**DoD:** a regra de acesso libera só com o pacote `restaurante_module` da empresa e a permissão
`restaurante.access` (98 com pacote entra, 99 sem pacote não, usuário sem permissão não); o pacote e a
permissão aparecem no superadmin e nos papéis; as 3 rotas de instalação existem; o módulo está conectado à Jana.

### US-REST-002 · As 5 telas no módulo, com as URLs de hoje — **P1**

> owner: claude · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Restaurante/Routes/web.php` · `Modules/Restaurante/Http/Controllers/KitchenController.php` · `Modules/Restaurante/Http/Controllers/BookingController.php` · `Modules/Restaurante/Http/Controllers/DataController.php` · `Modules/Restaurante/Resources/js/Pages/Restaurante/`

**Testado em:** `Modules/Restaurante/Tests/Feature/RestauranteAcessoContratoTest.php` (os contratos de cada tela seguem em CozinhaContratoTest, PedidosContratoTest, MesasContratoTest, ModificadoresContratoTest e ReservasContratoTest, cobrindo os UC das telas)

**DoD:** cozinha, pedidos, mesas, modificadores e reservas abrem nas URLs de hoje a partir do módulo, atrás
do pacote; sem o pacote, 403; no menu, cada tela é um item do grupo RESTAURANTE ([W] 2026-12-22, UC-SB-26); o PDV continua mostrando mesa e garçom pelas chaves de "Recursos do negócio".

### US-REST-003 · Sem Blade nas telas do restaurante — **P2**

> owner: claude · priority: p2 · status: doing · type: story

**Implementado em:** _pendente_

**DoD:** as Blades das 5 telas saem; o censo `blade-migration-census.mjs` mostra 5 híbridos a menos.

**Andamento (2026-12-17):** Cozinha e Pedidos saíram da Blade (híbridos 5 → 3; a impressão do item veio para a tela
React, UC-PEDR-05). Mesas, Modificadores e Reservas só listam em React; o cadastro ainda abre a Blade. Cada uma sai
depois que o cadastro em gaveta estiver no `main` (decisão da coordenação, sem perder capacidade).

### US-REST-004 · O adicional baixa o insumo do estoque — **P1**

> owner: claude · priority: p1 · status: done · type: story

**Implementado em:** `app/Utils/TransactionUtil.php` · `app/Observers/InsumoDoRascunhoObserver.php` · `Modules/Restaurante/Http/Controllers/ModifierSetsController.php` · `Modules/Restaurante/Resources/js/Pages/Restaurante/Modificadores/_components/EditorConjunto.tsx`

**Testado em:** `tests/Feature/Restaurante/AdicionalBaixaInsumoContratoTest.php`

**DoD:** o adicional era cobrado e não tirava nada do estoque. Cada opção pode ter um insumo (variação, quantidade e
unidade); a venda finalizada baixa quantidade do adicional × quantidade do insumo, e editar, tirar, cancelar, excluir e
devolver acertam o saldo e o lote uma vez só. Rascunho e orçamento não baixam; o total, a nota e o cupom não mudam;
insumo de outra empresa é recusado. A cópia da venda, a peça guardada, a margem mínima e a unidade excluída seguem a mesma
conta, e a empresa escolhe a quantidade do rascunho antigo. Casos UC-MODIF-08 a UC-MODIF-18.
