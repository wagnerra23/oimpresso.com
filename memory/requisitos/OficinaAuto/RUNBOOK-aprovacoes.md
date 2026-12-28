---
id: requisitos-oficina-auto-runbook-aprovacoes
title: "RUNBOOK — Aba Aprovações da oficina (OficinaAuto/Aprovacoes)"
module: OficinaAuto
tela: OficinaAuto/Aprovacoes
owner: W
status: ativo
last_validated: "2026-12-22"
related_adrs:
  - "0093-multi-tenant-isolation-tier-0"
  - "0143-fsm-pipeline-live-prod-marco-2026-05-12"
preconditions:
  - "Processo oficina_mecanica_os cadastrado na empresa (OficinaAutoFsmSeeder)"
steps:
  - "Ler o charter e o casos.md da tela antes de editar Aprovacoes.tsx"
  - "Rodar AprovacoesDaOficinaTest no CT 100 ou na lane oficinaauto-pest"
---

# RUNBOOK — Aprovações (`/oficina-auto/aprovacoes`)

Protótipo: `prototipo-ui/cowork/Wagner/oficina-page.jsx` §Aprovacoes. Contrato: `Aprovacoes.charter.md`
e `Aprovacoes.casos.md` (UC-OAS-01 a 08).

## Peças

| Peça | Onde |
|---|---|
| Rota | `GET /oficina-auto/aprovacoes` → `AprovacoesController@index` |
| Listas e soma | `Modules/OficinaAuto/Services/AprovacoesDaOficina.php` (só leitura) |
| Tela | `resources/js/Pages/OficinaAuto/Aprovacoes.tsx` |
| Mudar etapa e enviar link | `ServiceOrders/_components/acoesDaOs.ts`, usado também pelo Pátio e pela gaveta |
| Testes | `AprovacoesDaOficinaTest` · `tests/js/oficina-aprovacoes.test.tsx` |

## Regras

- **Com o cliente:** OS na etapa Aguardando aprovação, ou em etapa anterior (ou fora do fluxo) com o
  orçamento já enviado. **Sem envio:** OS em diagnóstico sem pedido gravado.
- **Valor parado:** soma dos itens não excluídos das OS `pending`. Mesma definição de
  `ServiceOrder::total_items`; o UC-OAS-02 confere os dois caminhos.
- **Espera:** conta do último envio. Reenviar zera a contagem, porque o servidor grava só o último.
- **Enviar o orçamento** são dois pedidos: a etapa (`enviar_orcamento`) e depois o link. Se o segundo
  falhar, a OS já está na lista de cima, com o botão para tentar de novo.

## Quando a tela diz "enviado" e o cliente não recebeu

O servidor grava o pedido e só depois confere se dá para enviar
(`EnviarLinkAprovacaoWhatsappJob::diagnosticar`). O motivo aparece no aviso na hora do envio. A linha
repete só a falta de telefone; empresa sem número de saída e cliente que não aceita WhatsApp aparecem
só no aviso.

## Diferenças em relação ao protótipo

- **Registrar resposta** pelo cliente não existe: não há rota para isso.
- Sem número na aba: exigiria uma consulta em toda página do sistema, porque a aba vem do menu.
