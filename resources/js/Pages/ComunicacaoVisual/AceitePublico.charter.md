---
id: resources-js-pages-comunicacao-visual-aceite-publico-charter
page: /orcamento-cv/{token}
component: resources/js/Pages/ComunicacaoVisual/AceitePublico.tsx
runbook: memory/requisitos/ComunicacaoVisual/RUNBOOK-aceite-publico.md
related_us: [US-COMVIS-023, US-COMVIS-030, US-COMVIS-043]
related_prototype: n/a (tela pública fora do AppShellV2; segue o padrão de Pages/OficinaAuto/AprovacaoPublica.tsx)
status: draft
---

# Charter — Pages/ComunicacaoVisual/AceitePublico.tsx

## Persona-alvo

Cliente da gráfica (não é usuário do sistema), quase sempre no celular, abrindo o link que a gráfica
mandou. Quer conferir o que vai pagar e responder sem criar conta.

## Objetivo desta página

1. **Conferir** — empresa, número do orçamento, validade, cada item (descrição, medida, quantidade,
   valor) e os totais, com os números gravados no orçamento.
2. **Aceitar** — o nome de quem aceita e uma confirmação com o total; o orçamento vira OS na gráfica e o nome fica no aceite (UC-CVACEP-12). Antes de aceitar, a página diz prazo, sinal e parcelas, quando combinados (UC-CVACEP-13); depois, o que falta para o trabalho começar (UC-CVACEP-14).
3. **Pedir ajuste** — um texto obrigatório dizendo o que mudar; o orçamento volta para a gráfica.
4. **Saber quando não dá** — link vencido, já usado, orçamento fora da validade ou indisponível
   mostram o motivo e não mostram os botões. Link fechado porque a gráfica editou o orçamento aparece como vencido.
5. **Provar o que foi aceito** — a decisão guarda o retrato do orçamento; o aceite guarda também IP e navegador (UC-CVACEP-05..06).

Contrato comportamental: [`AceitePublico.casos.md`](AceitePublico.casos.md).

- Com a função ligada na empresa: o cliente desmarca as peças que não quer agora e o total muda na hora; o servidor confere o valor visto antes de gravar (UC-CVACEP-09..11)

## Non-Goals

- ❌ Mostrar custo, margem ou dado interno da gráfica.
- ❌ Recalcular valor na página: o total é o gravado.
- ❌ Login, cadastro ou PIN nesta versão.

## Fora desta versão

Envio automático pelo WhatsApp. O PDF já sai pelo próprio link (UC-CVACEP-08).
