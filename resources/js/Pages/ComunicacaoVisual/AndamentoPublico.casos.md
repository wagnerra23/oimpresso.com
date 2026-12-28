---
id: resources-js-pages-comunicacao-visual-andamento-publico-casos
casos: Andamento do pedido para o cliente · /andamento-cv/{token}
irmaos: AndamentoPublico.charter.md (lei) · AndamentoPublico.tsx (código)
tecnica: Caso de uso = narrativa + critério de aceite verificável (Dado/Quando/Então)
por_que: o cliente liga para saber do pedido, e a gráfica para de produzir para responder.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — nasce com a tela; Pest (MySQL) e vitest passaram na máquina de desenvolvimento, o veredito vem do CI do PR."
---

# Casos de Uso & Aceite — Andamento do pedido para o cliente (`/andamento-cv/{token}`)

> **Âncora:** SPEC [US-COMVIS-039 a 049](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md). Só leitura.

| UC | Caso | Prioridade | Teste | Status |
|---|---|---|---|---|
| UC-CVAND-01 | O cliente acompanha sem ligar | must `[LGPD] | `CombinadoMediaEGrandeContratoTest` | 🧪 |
| UC-CVAND-03 | Entrega em partes: quantas já saíram | must `[LGPD]` | `CombinadoMediaEGrandeContratoTest` · `tests/js/cv-media-e-grande.test.tsx` | 🧪 |
| UC-CVAND-02 | Link que não vale mais | must `[T0] | `CombinadoMediaEGrandeContratoTest` | 🧪 |

## UC-CVAND-01 · O cliente acompanha sem ligar · `must` `[LGPD]`

**Dado** o link de andamento de uma OS em impressão **Quando** o cliente abre no celular **Então** vê as etapas, a de agora marcada, o prazo e as peças, sem valor, nome nem endereço.
Teste: `CombinadoMediaEGrandeContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

## UC-CVAND-02 · Link que não vale mais · `must` `[T0]`

**Dado** um código errado, uma OS cancelada, a função desligada ou 90 dias depois da entrega **Quando** alguém abre o link **Então** recebe 404, sem dizer por quê.
Teste: `CombinadoMediaEGrandeContratoTest`.

Status: 🧪

## UC-CVAND-03 · Entrega em partes: quantas já saíram · `must` `[LGPD]`

**Dado** uma OS com parte das peças entregue **Quando** o cliente abre o link **Então** cada peça diz quantas saíram ("30 de 50 entregues"), sem dizer quem recebeu.
Teste: `CombinadoMediaEGrandeContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪
