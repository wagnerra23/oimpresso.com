---
last_validated: "2026-12-24"
slug: runbook-comunicacao-visual-painel
title: "RUNBOOK — /comunicacao-visual/painel (Painel da gráfica)"
type: runbook
module: ComunicacaoVisual
page: /comunicacao-visual/painel
component: resources/js/Pages/ComunicacaoVisual/Painel.tsx
status: rascunho
updated_at: 2026-12-24
version: 0.1
owner: W
---

# RUNBOOK — /comunicacao-visual/painel (Painel da gráfica)

> Tela **nova**, sem Blade anterior. Charter: [`Painel.charter.md`](../../../resources/js/Pages/ComunicacaoVisual/Painel.charter.md) ·
> casos: [`Painel.casos.md`](../../../resources/js/Pages/ComunicacaoVisual/Painel.casos.md).

## 1. Estrutura

- `GET /comunicacao-visual/painel?dia=&mes=` → `PainelController@index`. 404 enquanto nenhum bloco estiver ligado em `comvis_recursos`; a aba também some.
- `fila`, `numeros`, `compra` e `rota` são `Inertia::defer`. Ajuste do ritmo: `PUT /comunicacao-visual/api/recursos/painel_producao/ajustes`.
- Manutenção usa o contrato `App\Contracts\Producao\ParadaDeMaquina` (tabela `pcp_paradas_maquina`, dona a Produção).
- Ligar e desligar por empresa: `php artisan comunicacao-visual:funcoes {empresa} --ligar=painel_producao`.

## 2. Âncoras de contrato

| âncora | elemento |
|---|---|
| `cabecalho` | topo com as abas |
| `fila` · `quem-atrasa` | fila e o aviso antes de passar na frente |
| `compra` · `rota` · `numeros` · `lotes` | blocos de leitura |
| `manutencao` · `combinado` | cadastros |
| `erro` | recusa da API |

## 3. Verificação

- Pest `Modules/ComunicacaoVisual/Tests/Feature/PainelDaGraficaContratoTest.php` (tenant 98 × 99, MySQL) · vitest `tests/js/cv-media-e-grande.test.tsx`.
- Smoke: ligar na empresa de demonstração, informar o ritmo e passar uma OS na frente.
