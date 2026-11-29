---
title: "RUNBOOK — DiagnosticoFibro · confirmação item a item (US-DFIB-010/013)"
module: DiagnosticoFibro
tela: DiagnosticoFibro/Confirmacao
owner: W
status: rascunho
last_validated: "2026-11-28"
preconditions:
  - "pacote diagnosticofibro_module na empresa e modo pesquisa ou produção (DfibModos)"
  - "usuário com dfib.access e dfib.confirmar"
steps:
  - "criar a avaliação com as respostas do paciente (POST dfib.avaliacoes.store)"
  - "confirmar os 26 itens e calcular (POST dfib.conferir)"
  - "concluir diferenciais e decisão (POST dfib.registrar)"
related_adrs:
  - 0458-modulo-apoio-diagnostico-fibromialgia-dispositivo-separado
---

# RUNBOOK — confirmação item a item

Tela nova (sem Blade legado): nasce Inertia em `Modules/DiagnosticoFibro/Resources/js/Pages/DiagnosticoFibro/Confirmacao.tsx`,
com os controles no componente regulado `Resources/js/Regulado/ConfirmacaoItens.tsx`. Charter e casos ao lado do `.tsx`.

## Rotas

| Rota | Método | Nome | Quem |
|---|---|---|---|
| `/diagnostico-fibro/avaliacoes` | POST | `dfib.avaliacoes.store` | `dfib.access` — entrada das respostas do paciente |
| `/diagnostico-fibro/avaliacoes/{id}/confirmacao` | GET | `dfib.confirmacao` | `dfib.confirmar` |
| `/diagnostico-fibro/avaliacoes/{id}/conferir` | POST | `dfib.conferir` | `dfib.confirmar` — calcula, não grava |
| `/diagnostico-fibro/avaliacoes/{id}/registro` | POST | `dfib.registrar` | `dfib.confirmar` — grava o registro |
| `/diagnostico-fibro/tecnovigilancia/discordancias` | GET | `dfib.discordancias` | superadmin |

Sem login: 302 para `/login`. Modo desligado: 404 (DfibLiberado). Sem permissão: 403.

## Smoke manual (biz=1, nunca biz=4)

1. Com o modo pesquisa ligado, criar uma avaliação de teste e abrir `dfib.confirmacao`: a faixa "USO INVESTIGACIONAL" aparece.
2. Confirmar 25 itens: o botão de calcular fica desabilitado e a tela diz qual falta.
3. Confirmar o último e calcular: a conta aparece; mudar um item apaga a conta.
4. Registrar sem marcar os diferenciais: recusa. Marcar e registrar: a conclusão aparece em modo leitura.

## Mudança

Tocar `Regulado/` ou `Core/` exige registro `qms/mudancas/CR-DFIB-NNNN.md` (gate `dfib-dispositivo-gate`);
tocar o fluxo de confirmação exige usabilidade somativa antes de liberar (ADR 0458 D5, T2).
