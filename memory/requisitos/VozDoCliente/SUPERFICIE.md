---
name: "SUPERFÍCIE — VozDoCliente"
description: "Índice GERADO dos artefatos do módulo VozDoCliente reconhecidos pelo classificador, agrupados por papel. NÃO editar à mão."
type: reference
authority: generated
lifecycle: ativo
module: VozDoCliente
---

# 🗺️ Superfície de código — VozDoCliente

> ⚙️ **Gerado por máquina** (`scripts/governance/module-surface.mjs`). NÃO edite à mão — a próxima geração sobrescreve.
> Regenerar: `node scripts/governance/module-surface.mjs VozDoCliente --write`. Validar frescor: `--check` (exit 1 se a árvore mudou e isto não foi regenerado).
>
> **O que isto é:** o inventário completo das raízes `Modules/VozDoCliente/**` + `resources/js/Pages/VozDoCliente/**`, separado por papel — inclusive manifestos, documentação local, telas e componentes. **O que NÃO é:** cobertura/nota/status por tela (donos: `screen-coverage-map.mjs` + `casos-gate`), nem qual endpoint ainda entrega Blade em vez de Inertia (dono: `blade-migration-census.mjs` — este índice lista o arquivo, não a camada que a rota serve; a fila por módulo sai em `npm run migracao:report`), nem âncoras cross-cutting fora dessas raízes (bridge em `app/`, FSM) — essas são relações estruturadas do [SCOPE](SCOPE.md) e fatos do [BRIEFING](BRIEFING.md).

**Total mapeado:** 37 arquivos em 16 papéis.

## Controllers — 5

- [DataController.php](../../../Modules/VozDoCliente/Http/Controllers/DataController.php)
- [DecisaoController.php](../../../Modules/VozDoCliente/Http/Controllers/DecisaoController.php)
- [InstallController.php](../../../Modules/VozDoCliente/Http/Controllers/InstallController.php)
- [MeusChamadosController.php](../../../Modules/VozDoCliente/Http/Controllers/MeusChamadosController.php)
- [SinalController.php](../../../Modules/VozDoCliente/Http/Controllers/SinalController.php)

## Requests (validação) — 1

- [StoreSinalRequest.php](../../../Modules/VozDoCliente/Http/Requests/StoreSinalRequest.php)

## Services — 5

- [AbrirChamado.php](../../../Modules/VozDoCliente/Services/AbrirChamado.php)
- [ChamadoPeloAtendimento.php](../../../Modules/VozDoCliente/Services/ChamadoPeloAtendimento.php)
- [FotosDoChamado.php](../../../Modules/VozDoCliente/Services/FotosDoChamado.php)
- [PedidosPorTarefa.php](../../../Modules/VozDoCliente/Services/PedidosPorTarefa.php)
- [TriarChamado.php](../../../Modules/VozDoCliente/Services/TriarChamado.php)

## Models / Entities — 2

- [Sinal.php](../../../Modules/VozDoCliente/Entities/Sinal.php)
- [SinalMovimento.php](../../../Modules/VozDoCliente/Entities/SinalMovimento.php)

## Events / Listeners — 1

- [AcompanharTarefaDoChamado.php](../../../Modules/VozDoCliente/Listeners/AcompanharTarefaDoChamado.php)

## Console / Commands — 1

- [HabilitarVozDoClienteCommand.php](../../../Modules/VozDoCliente/Console/Commands/HabilitarVozDoClienteCommand.php)

## Providers — 2

- [RouteServiceProvider.php](../../../Modules/VozDoCliente/Providers/RouteServiceProvider.php)
- [VozDoClienteServiceProvider.php](../../../Modules/VozDoCliente/Providers/VozDoClienteServiceProvider.php)

## Rotas — 1

- [web.php](../../../Modules/VozDoCliente/Routes/web.php)

## Migrations (schema) — 5

- [2026_07_28_100000_create_voz_sinais_table.php](../../../Modules/VozDoCliente/Database/Migrations/2026_07_28_100000_create_voz_sinais_table.php)
- [2026_12_02_120000_add_tipo_tela_to_voz_sinais_table.php](../../../Modules/VozDoCliente/Database/Migrations/2026_12_02_120000_add_tipo_tela_to_voz_sinais_table.php)
- [2026_12_22_120000_add_foreign_keys_to_voz_sinais_table.php](../../../Modules/VozDoCliente/Database/Migrations/2026_12_22_120000_add_foreign_keys_to_voz_sinais_table.php)
- [2026_12_22_120000_create_voz_sinal_movimentos_table.php](../../../Modules/VozDoCliente/Database/Migrations/2026_12_22_120000_create_voz_sinal_movimentos_table.php)
- [2026_12_22_180000_add_conversa_to_voz_sinais_table.php](../../../Modules/VozDoCliente/Database/Migrations/2026_12_22_180000_add_conversa_to_voz_sinais_table.php)

## Config — 1

- [config.php](../../../Modules/VozDoCliente/Config/config.php)

## Telas (Inertia/React) — 1

- [Caixa.tsx](../../../resources/js/Pages/VozDoCliente/Caixa.tsx)

## Componentes / apoio de tela — 2

- [AcoesDoChamado.tsx](../../../resources/js/Pages/VozDoCliente/_components/AcoesDoChamado.tsx)
- [ChamadoAberto.tsx](../../../resources/js/Pages/VozDoCliente/_components/ChamadoAberto.tsx)

## Charters (lei da tela) — 1

- [Caixa.charter.md](../../../resources/js/Pages/VozDoCliente/Caixa.charter.md)

## Casos (contrato UC) — 1

- [Caixa.casos.md](../../../resources/js/Pages/VozDoCliente/Caixa.casos.md)

## Testes (Pest) — 2

- 2 em [Modules/VozDoCliente/Tests/Feature/](../../../Modules/VozDoCliente/Tests/Feature)
- _Cobertura destes arquivos é do `casos-gate`/`screen-coverage`, não deste índice._

## Demais arquivos (manifestos, docs, assets e misc) — 6

- [vozdocliente.php](../../../Modules/VozDoCliente/Resources/lang/en/vozdocliente.php)
- [vozdocliente.php](../../../Modules/VozDoCliente/Resources/lang/pt/vozdocliente.php)
- [composer.json](../../../Modules/VozDoCliente/composer.json)
- [module.json](../../../Modules/VozDoCliente/module.json)
- [SCOPE.md](../../../memory/requisitos/VozDoCliente/SCOPE.md)
- [chamado.ts](../../../resources/js/Pages/VozDoCliente/_components/chamado.ts)
