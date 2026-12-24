---
id: resources-js-pages-comunicacao-visual-link-publico-casos
casos: Página do cliente, da loja e do terceirizado · /cv/{token}
irmaos: LinkPublico.charter.md (lei) · LinkPublico.tsx (código)
tecnica: Caso de uso = o que a pessoa faz + critério de aceite verificável (Dado/Quando/Então)
por_que: link que mostra demais é vazamento; link que mostra de menos gera telefonema.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "2026-12-24 — nasce com a tela; veredito vem do CI do PR (Pest ComunicacaoVisual MySQL e vitest)."
---

# Casos de Uso & Aceite — Página do cliente, da loja e do terceirizado (`/cv/{token}`)

> **Âncora:** SPEC US-COMVIS-050. O token abre um registro só, vence e, no banco, existe apenas o resumo dele.

| UC | Caso | Prioridade | Origem | Teste | Status |
|---|---|---|---|---|---|
| UC-CVRED-09 | A rede acompanha por um link | must | US-COMVIS-050/US-COMVIS-053 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVRED-10 | A loja instala sozinha | must | US-COMVIS-050/US-COMVIS-053 · lista de casos da comunicação visual | `RedeDeLojasContratoTest` | 🧪 |
| UC-CVTER-03 | O terceirizado abre só o serviço dele | must | US-COMVIS-050/US-COMVIS-053 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |
| UC-CVPTO-03 | O QR abre a ficha da placa | must | US-COMVIS-050/US-COMVIS-053 · lista de casos da comunicação visual | `PontosETerceirizadosContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx` | 🧪 |

### UC-CVRED-09 · A rede acompanha por um link · `must`

**Quando** o cliente abre **Então** vê loja por loja nas palavras dele, sem preço nem dado interno.
Teste: `RedeDeLojasContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVRED-10 · A loja instala sozinha · `must`

**Quando** a loja manda a foto e o nome **Então** fica instalada; sem foto, não confirma.
Teste: `RedeDeLojasContratoTest`.

Status: 🧪

### UC-CVTER-03 · O terceirizado abre só o serviço dele · `must`

**Quando** ele abre o link **Então** vê endereço e peças, sem preço, manda as fotos, colhe a assinatura e conclui.
Teste: `PontosETerceirizadosContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪

### UC-CVPTO-03 · O QR abre a ficha da placa · `must`

**Quando** leem a etiqueta **Então** a ficha abre sem login e o pedido vira chamado daquele ponto.
Teste: `PontosETerceirizadosContratoTest` · `tests/js/cv-rede-e-atencao.test.tsx`.

Status: 🧪
