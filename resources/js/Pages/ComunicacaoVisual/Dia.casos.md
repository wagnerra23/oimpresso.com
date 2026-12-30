---
id: resources-js-pages-comunicacao-visual-dia-casos
casos: Dia da equipe · /comunicacao-visual/dia
irmaos: Dia.charter.md (lei) · Dia.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: instalador sem a ordem do dia liga para o escritório a cada parada; o de fora da equipe não pode ver o serviço dos outros.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Dia da equipe (`/comunicacao-visual/dia`)

> **Âncora:** SPEC US-COMVIS-064. Só com a função "equipe_de_rua" ligada; desde 2026-12-30 ela nasce ligada em quem tem o pacote (US-COMVIS-089).

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVRUA-01 | Só instala o que ficou pronto | must | US-COMVIS-064 · lista de casos da comunicação visual | `EquipeDeRuaContratoTest` | 🧪 |
| UC-CVRUA-05 | O dia na ordem da hora | must | US-COMVIS-064 · lista de casos da comunicação visual | `EquipeDeRuaContratoTest` | 🧪 |
| UC-CVRUA-06 | Cada um vê o que é dele | must | US-COMVIS-064 · lista de casos da comunicação visual | `EquipeDeRuaContratoTest` | 🧪 |
| UC-CVRUA-10 | Treinamento em dia | must | US-COMVIS-064 · lista de casos da comunicação visual | `EquipeDeRuaContratoTest` | 🧪 |
| UC-CVRUA-12 | Quanto cada instalador ganha | must `[V0]` | US-COMVIS-064 · lista de casos da comunicação visual | `EquipeDeRuaContratoTest` | 🧪 |
| UC-CVRUA-13 | Nada de outra empresa | must `[T0]` | US-COMVIS-064 · lista de casos da comunicação visual | `EquipeDeRuaContratoTest` | 🧪 |
| UC-CVRUA-16 | O dia na tela | should | US-COMVIS-064 · lista de casos da comunicação visual | `tests/js/cv-visita-e-rua.test.tsx` | 🧪 |

### UC-CVRUA-01 · Só instala o que ficou pronto · `must`

**Dado** a função desligada **Então** nada muda. Ligada, registrar a chegada numa OS que ainda está em produção é recusado.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-05 · O dia na ordem da hora · `must`

**Quando** abro o dia **Então** vejo instalações e visitas em ordem, com telefone, caminho no mapa e a que dura mais de um dia.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-06 · Cada um vê o que é dele · `must`

**Dado** alguém só com `comvis.campo` **Quando** abre o dia ou uma instalação **Então** vê apenas as da equipe dele, sem preço.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-10 · Treinamento em dia · `must`

**Dado** uma instalação em altura **Quando** escalo alguém sem o treinamento valendo na data **Então** é recusado, também ao remarcar.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-12 · Quanto cada instalador ganha · `must` `[V0]`

**Dado** o valor por instalação **Quando** peço o período **Então** cada concluída paga, a refação não paga, e aparecem no prazo e remarcadas.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-13 · Nada de outra empresa · `must` `[T0]`

**Quando** uso o id de instalação, ocorrência ou foto da empresa 99 **Então** 404.
Teste: `EquipeDeRuaContratoTest`.

Status: 🧪

### UC-CVRUA-16 · O dia na tela · `should`

**Quando** o instalador abre **Então** vê a ordem, o caminho e a instalação que continua no dia seguinte.
Teste: `tests/js/cv-visita-e-rua.test.tsx`.

Status: 🧪

## Depois do percurso de 24/12

### UC-CVRUA-29 · A recusa por treinamento ensina o caminho · `must`

**Dado** alguém com treinamento vencido ou sem cadastro **Quando** agendo **Então** a recusa diz de quem é, quando venceu e onde cadastrar, e na agenda há o link para o cartão Treinamentos.
Teste: `EquipeDeRuaContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪
