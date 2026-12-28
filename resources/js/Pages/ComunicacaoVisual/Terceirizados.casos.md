---
id: resources-js-pages-comunicacao-visual-terceirizados-casos
casos: Instaladores terceirizados · /comunicacao-visual/terceirizados
irmaos: Terceirizados.charter.md (lei) · Terceirizados.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: terceirizado sem NR-35 em dia é risco de acidente e de multa.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "2026-12-24 — conserto dos casos reprovados na avaliação independente; veredito vem do CI do PR. ---- 2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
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

## Depois da avaliação (24/12)

### UC-CVTER-07 · Conclui só no dia e com a OS pronta · `must`

**Quando** o terceirizado tenta concluir antes do dia, com a OS em produção, ou assinar com o próprio nome **Então** é recusado.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVTER-08 · O preço dele entra no custo da obra · `must` `[V0]`

**Dado** o serviço combinado por um valor **Quando** é concluído **Então** o valor entra no custo da OS; antes disso, não.
Teste: `PontosETerceirizadosContratoTest`.

Status: 🧪

### UC-CVTER-09 · O serviço feito vira conta a pagar · `must` `[V0]`

**Dado** o serviço concluído **Quando** lanço no Financeiro **Então** nasce uma despesa só, na unidade escolhida, e a baixa é feita lá; sem a permissão de despesa o botão não existe.
Teste: `PontosETerceirizadosContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

## Depois do percurso de 24/12

### UC-CVTER-10 · Mudar o dia ou desmarcar · `must`

**Dado** o serviço marcado para o terceirizado **Quando** mudo o dia **Então** documento e horário são conferidos de novo e o link dele continua o mesmo. **Quando** desmarco com o motivo **Então** o link fecha e a OS guarda o registro.
Teste: `PontosETerceirizadosContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVTER-11 · O certificado fica anexado · `must`

**Quando** anexo o certificado de cada documento **Então** ele se abre pela lista. O vencido diz que venceu, e a OS vem com o nome do cliente.
Teste: `PontosETerceirizadosContratoTest` · `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪

### UC-CVTER-12 · Aviso velho sai da tela · `should`

**Dada** a recusa por documento vencido **Quando** renovo o documento e salvo **Então** ela some. **Quando** desmarco o serviço **Então** o link que não abre mais some junto.
Teste: `tests/js/cv-rua-consertos.test.tsx`.

Status: 🧪
