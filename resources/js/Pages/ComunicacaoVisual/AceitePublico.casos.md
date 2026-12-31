---
id: resources-js-pages-comunicacao-visual-aceite-publico-casos
casos: Aceite público do orçamento · /orcamento-cv/{token}
irmaos: AceitePublico.charter.md (lei) · AceitePublico.tsx (código) · ../../../../memory/requisitos/ComunicacaoVisual/SPEC.md (US-COMVIS-023)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: o link é o único ponto em que alguém de fora decide sobre um orçamento; o que ele mostra e o que ele aceita não podem mudar sem querer.
owner: wagner
last_run: "2026-12-31"
last_run_ci: "2026-12-31 — CT 100, MySQL, com a recusa sem versão (UC-CVACEP-16): sete arquivos do aceite 93 passed · 1 skipped · 993 assertions; OrcamentoPdfAcabamentos e InstalacaoProtocoloPublico 10 passed · 55 assertions; vitest e navegador não rodados à mão nesta data, ficam com o CI. ---- 2026-12-24 — opções na proposta (UC-CVFAC-12); os outros UCs seguem como estavam. ---- 2026-12-11 — a página ganhou os acabamentos por peça e o botão do PDF (UC-CVACEP-07/08); vitest local tests/js/cv-acabamentos-orcamento.test.tsx 7 passed; os casos de servidor rodam na lane verticais-pest deste PR (OrcamentoPdfAcabamentosContratoTest); UC-CVACEP-01..06 não rodados nesta data. ---- 2026-11-10 — manifesto scripts/casos-test-results.json (generated_at 2026-11-10, #10679): UC-CVACEP-01..04 pass, 1 teste cada, OrcamentoAceitePublicoContratoTest na lane verticais-pest (MySQL). ---- REGISTRO ANTERIOR: 0 UC executado na lane — trio nasce neste PR; CT 100 (cópia isolada do branch) no corpo do PR. 2026-10-27: a tela trocou flex/grid solto por Inline/Grid (ratchet ADR 0253), sem mudar o que mostra nem o que aceita"
related_us: [US-COMVIS-023, US-COMVIS-087]
---

# Casos de Uso & Aceite — Aceite público do orçamento (`/orcamento-cv/{token}`)

> Os UC derivam da US-COMVIS-023 do [SPEC](../../../../memory/requisitos/ComunicacaoVisual/SPEC.md) e do
> charter, **não** do `.tsx` ([proibicoes §5](../../../../memory/proibicoes.md) 2026-06-05). O serviço por
> trás (`AceiteDoOrcamento`) é provado pelos `UC-CVACE-01/02` do `Index.casos.md`; aqui fica a página.

## Rastreabilidade

| UC | O que defende | Peso | Âncora | Teste |
|---|---|---|---|---|
| UC-CVACEP-01 | link válido abre a página com itens e total, sem custo, sem indexar | must | US-COMVIS-023 | `OrcamentoAceitePublicoContratoTest` |
| UC-CVACEP-02 | token que não existe dá 404 | must `[T0]` | US-COMVIS-023 | `OrcamentoAceitePublicoContratoTest` |
| UC-CVACEP-03 | aceitar pela página vira OS e a página mostra que foi enviado | must `[V0]` | US-COMVIS-023 | `OrcamentoAceitePublicoContratoTest` |
| UC-CVACEP-04 | pedir ajuste exige texto; responder de novo mostra o motivo | must | US-COMVIS-023 | `OrcamentoAceitePublicoContratoTest` |
| UC-CVACEP-05 | aceitar guarda o retrato do orçamento, o IP e o navegador | must `[V0]` `[LGPD]` | US-COMVIS-023 · auditoria 2026-11-05 S7 | `OrcamentoAceiteRetratoContratoTest` |
| UC-CVACEP-06 | o retrato não leva custo; pedir ajuste não guarda IP nem navegador | must `[LGPD]` | US-COMVIS-023 · auditoria 2026-11-05 S7 | `OrcamentoAceiteRetratoContratoTest` |
| UC-CVACEP-07 | cada peça mostra os acabamentos e as linhas fecham o total | must `[V0]` | US-COMVIS-023 · BRIEFING I2 | `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx` |
| UC-CVACEP-08 | o cliente baixa o orçamento em PDF pelo mesmo link | must | US-COMVIS-023 · BRIEFING I3 | `OrcamentoPdfAcabamentosContratoTest` · `tests/js/cv-acabamentos-orcamento.test.tsx` |
| UC-CVACEP-09 | o cliente aceita só parte das peças | must `[V0]` | US-COMVIS-030 · lista de casos da gráfica 2026-12-24 | `VersoesDoOrcamentoContratoTest` |
| UC-CVACEP-10 | sem a função, aceita inteiro | must | US-COMVIS-030 · lista de casos da gráfica 2026-12-24 | `VersoesDoOrcamentoContratoTest` |
| UC-CVACEP-11 | as partes sempre somam o total | must `[V0]` | US-COMVIS-030 · lista de casos da gráfica 2026-12-24 | `VersoesDoOrcamentoContratoTest` |
| UC-CVACEP-12 | o aceite pede o nome e uma confirmação com o total | must | US-COMVIS-023 · uso da tela 2026-12-24 | `OsDaCalculadoraContratoTest` · `tests/js/cv-media-e-grande.test.tsx` |
| UC-CVACEP-13 | antes de aceitar, o cliente vê prazo, sinal e parcelas | must `[V0]` | US-COMVIS-023 · uso da tela 2026-12-24 | `OsDaCalculadoraContratoTest` · `tests/js/cv-media-e-grande.test.tsx` |
| UC-CVACEP-14 | depois do aceite, a página diz o que falta para começar | must | US-COMVIS-023 · uso da tela 2026-12-24 | `OsDaCalculadoraContratoTest` · `tests/js/cv-media-e-grande.test.tsx` |
| UC-CVACEP-15 | quem vê uma opção não aceita a outra | must `[V0]` | US-COMVIS-087 · auditoria independente 2026-12-29 | `OrcamentoDaFachadaContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx` |
| UC-CVACEP-16 | resposta que não diz qual orçamento foi visto é recusada | must `[V0]` | US-COMVIS-087 | `OrcamentoAceitePublicoContratoTest` |

## UC-CVACEP-01 · Link válido abre a página com itens e total · `must`

**Dado** um link aberto **Quando** o cliente abre `/orcamento-cv/{token}` **Então** a página
`ComunicacaoVisual/AceitePublico` mostra empresa, número, itens e o total gravado, com `situacao: aberto`,
sem nenhum campo de custo, e a resposta traz `X-Robots-Tag: noindex, nofollow` e
`Referrer-Policy: no-referrer`.

Status: ✅

## UC-CVACEP-02 · Token que não existe dá 404 · `must` `[T0]`

**Dado** um token de 48 caracteres que não está no banco **Quando** alguém o abre ou posta nele
**Então** a resposta é 404, sem dizer por quê, e nada é gravado.

Status: ✅

## UC-CVACEP-03 · Aceitar pela página vira OS · `must` `[V0]`

**Dado** um link aberto **Quando** o cliente aceita **Então** a resposta volta para a própria página com
"Orçamento aceito", a OS existe com `valor_total` igual ao total do orçamento, e a página passa a
mostrar o link como respondido.

Status: ✅

## UC-CVACEP-04 · Pedir ajuste exige texto; responder de novo mostra o motivo · `must`

**Dado** um link aberto **Quando** o cliente pede ajuste sem texto **Então** volta com o erro em
`comentario` e o orçamento não muda. **Quando** manda o texto **Então** o orçamento volta a rascunho.
**Quando** tenta responder de novo **Então** volta com o erro "já foi usado" em `decisao`.

Status: ✅

## UC-CVACEP-05 · Aceitar guarda o retrato, o IP e o navegador · `must` `[V0]` `[LGPD]`

**Dado** um link aberto **Quando** o cliente aceita **Então** o registro do aceite guarda número, valores
e itens como estavam, além do IP e do navegador. O total do retrato, o do orçamento e o da OS são o mesmo, e
a soma dos itens com os ajustes do próprio retrato chega a esse total. Mudar o orçamento depois não muda o retrato.

Status: 🧪

## UC-CVACEP-06 · O retrato não leva custo; ajuste não guarda IP · `must` `[LGPD]`

**Dado** um link aberto **Quando** o cliente pede ajuste **Então** o registro guarda o retrato, sem custo
nem margem, e não guarda IP nem navegador: só o aceite precisa dessa prova.

Status: 🧪

## UC-CVACEP-07 · Cada peça mostra os acabamentos e as linhas fecham o total · `must` `[V0]`

**Dado** um orçamento com ilhós e bainha **Quando** o cliente abre o link **Então** cada peça mostra
"+ Ilhós:" seguido do valor do ilhós e o valor da peça já com os acabamentos; a lista de totais começa em "Peças com acabamento", e
Peças com acabamento + Instalação + Entrega + Outros acréscimos − Desconto = Total gravado.
O acabamento não aparece de novo embaixo, para não parecer cobrado duas vezes. Mesmo conteúdo do PDF (`OrcamentoParaCliente`). Mesmo caso que UC-CVACB-04 do `Index.casos.md`, visto
pelo lado do cliente.

Teste: `OrcamentoPdfAcabamentosContratoTest` (UC-CVACB-04) · `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVACEP-08 · O cliente baixa o orçamento em PDF pelo mesmo link · `must`

**Dado** o link **Quando** o cliente clica "Baixar em PDF" **Então** abre `/orcamento-cv/{token}/pdf`, sem login,
com `noindex` e `no-referrer`; token desconhecido dá 404. Mesmo caso que UC-CVPDF-02 do `Index.casos.md`.

Teste: `OrcamentoPdfAcabamentosContratoTest` (UC-CVPDF-02) · `tests/js/cv-acabamentos-orcamento.test.tsx`

Status: 🧪

## UC-CVACEP-09 · O cliente aceita só parte das peças · `must` `[V0]`

**Dado** um orçamento de 383,00 com duas peças e a função ligada **Quando** o cliente desmarca uma **Então** a página mostra 297,50, o servidor confere o mesmo valor e a OS nasce com ele; a outra peça vira um orçamento em aberto de 85,50, e as duas partes somam 383,00. Se o valor visto não for o do servidor, nada é gravado.
Teste: `VersoesDoOrcamentoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

## UC-CVACEP-10 · Sem a função, aceita inteiro · `must`

**Dado** a função desligada, ou uma peça de outro orçamento **Quando** chega um aceite de parte **Então** é recusado e nada muda.
Teste: `VersoesDoOrcamentoContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

## UC-CVACEP-11 · As partes sempre somam o total · `must` `[V0]`

**Dado** descontos que não dividem redondo **Quando** o orçamento é separado **Então** parte aceita e resto somam o total de antes, centavo a centavo.
Teste: `VersoesDoOrcamentoContratoTest`.

Status: 🧪

## Opções na proposta (US-COMVIS-067)

### UC-CVFAC-12 · Comparar as opções · `must`

**Dado** uma proposta com opções **Quando** o cliente toca noutra **Então** a página passa a mostrar aquela; o que fica por conta dele aparece.
Teste: `tests/js/cv-fachada-e-veiculo.test.tsx`.

Status: 🧪

## Aceitar com clareza (US-COMVIS-023, 2026-12-24)

### UC-CVACEP-12 · O aceite pede o nome e uma confirmação com o total · `must`

**Dado** um link aberto **Quando** o cliente toca em aceitar **Então** a página pede o nome e confirma com o total na frente; sem nome, não aceita. O nome fica no aceite e a gráfica lê "Aceito pelo link por" com o nome e o dia.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

### UC-CVACEP-13 · Antes de aceitar, o cliente vê prazo, sinal e parcelas · `must` `[V0]`

**Dado** um orçamento com prazo, parcelas e sinal pedido pela empresa **Quando** o cliente abre o link ou o PDF **Então** ele vê o prazo, quanto é o sinal em reais e em quantos dias vence cada parcela, antes de aceitar. Sem nada combinado, nada aparece.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

### UC-CVACEP-14 · Depois do aceite, a página diz o que falta para começar · `must`

**Dado** um aceite feito **Quando** a página volta **Então** ela diz o que falta para o trabalho começar, como pagar o sinal ou aprovar a arte, e só o que a empresa exige.
Teste: `OsDaCalculadoraContratoTest` · `tests/js/cv-media-e-grande.test.tsx`.

Status: 🧪

### UC-CVACEP-15 · Quem está vendo uma opção não aceita a outra · `must` `[V0]`

**Dado** uma proposta com opções aberta em duas abas do mesmo link, e a segunda aba troca a opção **Quando** o cliente aceita ou pede ajuste na primeira **Então** a gráfica não recebe nada, a página mostra a opção de agora e pede para responder de novo, mesmo que as duas custem o mesmo. Responder o que está na tela funciona, e o clique duplo gera uma OS só.
Teste: `OrcamentoDaFachadaContratoTest` · `tests/js/cv-mudancas-do-combinado.test.tsx`.

Status: 🧪

### UC-CVACEP-16 · Resposta que não diz qual orçamento o cliente viu é recusada · `must` `[V0]`

**Dado** um link aberto **Quando** chega um aceite ou um pedido de ajuste sem a `versao` da página, ou com ela vazia **Então** nenhuma OS nasce, o orçamento não muda, o link não é gasto **E** a página pede para conferir e responder de novo. Com a `versao` de agora, o aceite funciona.
Teste: `OrcamentoAceitePublicoContratoTest`.

Status: 🧪
