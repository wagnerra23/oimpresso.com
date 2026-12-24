---
id: resources-js-pages-comunicacao-visual-terceirizados-casos
casos: Instaladores terceirizados · /comunicacao-visual/terceirizados
irmaos: Terceirizados.charter.md (lei) · Terceirizados.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: terceirizado sem NR-35 em dia é risco de acidente e de multa.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Instaladores terceirizados (`/comunicacao-visual/terceirizados`)

> **Âncora:** SPEC US-COMVIS-076. Só com a função "terceirizados" ligada.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVTER-01 | Documento vencido não escala | must | US-COMVIS-076 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVTER-02 | Não fica em dois lugares | must | US-COMVIS-076 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |
| UC-CVTER-04 | Recebe por serviço | must `[V0]` | US-COMVIS-076 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |
| UC-CVTER-05 | Quem mudou o quê | must | US-COMVIS-076 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |
| UC-CVTER-06 | Desligada e de outra empresa | must `[T0]` | US-COMVIS-076 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` | 🧪 |

### UC-CVTER-01 · Documento vencido não escala · `must`

**Dado** o documento vencido no dia do serviço, ou nenhum **Quando** escalo **Então** é recusado.
Teste: `PontosETerceirizadosContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVTER-02 · Não fica em dois lugares · `must`

**Quando** escalo na mesma hora **Então** a recusa diz onde ele está.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVTER-04 · Recebe por serviço · `must` `[V0]`

**Dado** o serviço concluído **Quando** marco como pago **Então** sai da conta, uma vez só.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVTER-05 · Quem mudou o quê · `must`

**Quando** abro as mudanças da OS **Então** vejo data, medida e situação, de quanto para quanto, com quem e quando.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVTER-06 · Desligada e de outra empresa · `must` `[T0]`

**Então** 404.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪
