---
date: "2026-12-11"
topic: "Auditoria de usabilidade do Financeiro pelo ângulo 'o que gera pergunta ao suporte'"
authors: ["W", "C"]
outcomes:
  - "129 conversas reais de suporte sobre financeiro classificadas em 16 temas (12 meses, biz=1)"
  - "Telas e drawers do Financeiro auditados: 34 achados A, 46 M, 31 B, com arquivo:linha"
  - "Cruzamento chamado × tela: o ciclo boleto→remessa→retorno→baixa é o maior foco nos dois lados"
  - "2 riscos de VALOR achados (Tier 0) — não corrigidos, aguardam dupla prova + antes→depois"
---

# Auditoria de usabilidade do Financeiro — "não gerar pergunta ao suporte" — 2026-12-11

Pedido do [W]: *"estou olhando mais parte de usabilidade, ou seja não gerar pergunta para suporte"*
→ *"Sim, rode agora"*.

Código auditado: `origin/main` em `bb76769ab9`, só leitura. Nada foi editado.

## TL;DR

- As telas novas do Financeiro repetem as dúvidas que mais geram chamado hoje. O maior foco é o
  ciclo boleto → remessa → retorno → baixa (cerca de 50 das 129 conversas).
- 34 achados graves: Remessa/Retorno só visual, dados do banco em três lugares, sem "desfazer
  pagamento", fiado de meses anteriores escondido pelo período padrão, histórico inventado.
- 5 riscos de valor (Tier 0). O V1 (valor da Nova cobrança) foi corrigido no #12281.

## 1. Método

| Lado | Fonte | Como |
|---|---|---|
| Chamados | `messages` + `conversations` do WhatsApp de suporte (biz=1), inbound, 2025-12-01 → 2026-12-11 | filtro por palavra (boleto, remessa, retorno, baixa, receber, caixa, parcela, pix, DRE, conciliação…) → 1.206 mensagens / 240 conversas → classificação manual por conversa |
| Telas | `resources/js/Pages/Financeiro/**` + controllers/requests de `Modules/Financeiro` e `Modules/PaymentGateway` | 3 revisores em paralelo, rubrica de 11 categorias (jargão, estado vazio, erro sem instrução, ação sem retorno, selo sem legenda, ação escondida, número sem contexto, pré-requisito oculto, inglês, formato BR, funcionalidade só visual) |

Persona: Larissa (`memory/clientes/rota-livre/personas/larissa.yml`) — não técnica, pressa, 1280px,
"medo de quebrar o sistema", usa o Financeiro para ver quem deve e dar baixa no fiado.

**Limitação que muda a leitura:** nenhuma das 129 conversas cita o oimpresso web. Pelo vocabulário,
quase todas são do Delphi legado. Os chamados dizem **quais dúvidas as telas novas precisam evitar**,
não medem defeito das telas web. O dado bruto (com PII e 3 credenciais em texto aberto enviadas por
clientes) ficou só no scratchpad temporário da sessão, nunca no git; a deleção ficou com o [W]
(o hook `block-destructive` barra `rm` pelo agente).

## 2. O que gera chamado hoje (16 temas, 129 conversas)

| # | Tema | Conversas | Tela web correspondente |
|---|---|---|---|
| 1 | Remessa não gera / tirar ou reenviar boleto da remessa | 22 | Cobrança › Remessa/Retorno |
| 2 | Parcelas da venda: gerar, excluir, alterar | 18 | Títulos › novo/editar |
| 3 | Venda/NF/OS faturada não aparece no financeiro; recebida e segue "a receber" | 17 | Lista unificada |
| 4 | Conciliação, extrato e saldo do banco não batem | 17 | Conciliação · Extrato · Contas |
| 5 | Relatórios (devedores, atraso, DRE, Excel) | 17 | Relatórios · DRE |
| 6 | Plano de contas e categorias | 15 | Plano de contas · Categorias |
| 7 | Acesso/permissão ao financeiro | 15 | (permissões) |
| 8 | Baixa manual: como baixar, desfazer, data retroativa | 14 | Drawer de baixa |
| 9 | Configurar e emitir boleto/Pix | 14 | Contas › Configurar boleto · Nova cobrança |
| 10 | Caixa: saldo inicial, fechamento, Pix no fechamento | 12 | Caixa |
| 11 | Alterar boleto emitido (prorrogar, reimprimir, cancelar) | 11 | Cobrança › detalhe |
| 12 | Agrupar/reparcelar | 10 | Lista (agrupamento) |
| 13 | Forma de pagamento (Pix, depósito, cartão parcelado) | 10 | Novo título · baixa |
| 14 | Interface (letra pequena, aba não abre) | 8 | geral |
| 15 | Retorno não baixa títulos / pago e segue em aberto | 7 | Remessa/Retorno |
| 16 | Excluir lançamentos | 6 | Cancelar em lote |

Descartes: 102 falso-positivo (remessa fiscal, "baixar" = download, "aguardo retorno"), 9 cobranças da
própria WR ao cliente.

## 3. Cruzamento chamado × tela — onde a tela nova repete a dúvida antiga

| Tema do suporte | O que a tela web faz hoje | Sev. |
|---|---|---|
| 1, 15 Remessa/retorno (29 conv.) | O drawer Remessa/Retorno é **só visual**: lista arquivos inventados e os 3 botões não fazem nada (`Cobranca/_components/SheetRemessaRetorno.tsx:22-69`). As rotas reais existem em `/settings/payment-gateways/...` e nada na Cobrança aponta para elas | A |
| 9 Configurar boleto (14) | Dados do boleto em **três lugares** (conta, "Configurar boleto", Gateways); a emissão só lê Gateways, e o selo da conta diz "Ativo" mesmo assim (`ContasBancarias/Index.tsx:76` × `CnabBoletoAdapter.php:325-345`). Erro na tela fala em `config_json` | A |
| 9 Emitir boleto | Boleto CNAB sai com **documento do pagador zerado** e endereço "Não informado"/São Paulo — a tela só envia o nome (`SheetNovaCobranca.tsx:72-81` × `CnabBoletoAdapter.php:394-400`) | A |
| 8 Baixa / desfazer (14) | **Não existe estorno** em lugar nenhum, mas a tela manda "Estorne o pagamento antes de cancelar" (`_lib/cancelar-lote.ts:5`). Barra de espaço dá baixa sem confirmar (`Unificado/Index.tsx:1533`); "Marcar pago (N)" em lote sem confirmar e sempre como "transferência" | A |
| 3 "Recebeu e segue a receber" (17) | Conciliar não dá baixa no título e não avisa (`ConciliacaoController.php:385-430`). Baixa parcial divide o título e o original não mostra o já recebido | A |
| 4, 10 Saldo não bate (29) | **Três "saldos" diferentes** para a mesma conta (Contas, Extrato, Fluxo); Fluxo trata saldo sem integração como zero; Caixa mostra "Saldo nos últimos 50 mostrados", que não é saldo de nada | A |
| 5 "Quem me deve" | Período padrão = mês atual; **quem deve desde meses anteriores some** da lista, de "Só atrasados", da busca e do "A receber" do topo (`UnificadoController.php:154,1533`) | A |
| 6 Plano de contas / DRE (15) | Plano vazio mostra **comando de SSH** para a usuária (`PlanoContas/Index.tsx:324`); a DRE manda "ajuste no plano de contas" numa tela que é só leitura; "Categorias" × "Categorias de despesa" sem explicar a diferença | A |
| 11 Alterar boleto (11) | Detalhe com erro do gateway não oferece próximo passo; "Copiar identificador" copia o nosso número, que não serve para pagar | M |
| 13 Forma de pagamento | Nova cobrança oferece "Cartão", que o servidor sempre recusa | A |

## 4. Riscos de VALOR (Tier 0 — regra mestre de cálculo)

Não corrigidos. Exigem dupla prova + tabela antes→depois + aprovação [W].

| # | Onde | O que acontece | Conferido |
|---|---|---|---|
| V1 | `Cobranca/_components/SheetNovaCobranca.tsx:71` | `valor.replace(',', '.')` troca só a 1ª vírgula: "1.234,56" vira 1.234 → a cobrança sai ~1000× menor. O servidor aceita (mínimo de 1 real) | sim, no código |
| V2 | `Unificado/_components/TituloCreateSheet.tsx:191-196` (e `TituloEditSheet:183`, `FinEditPanel:122`) | `type="number"` + `parseFloat`: com ponto de milhar o valor cai (depende do idioma do navegador); a baixa usa máscara de centavos — os dois campos de valor se comportam diferente | pelo revisor |
| V3 | `AssinaturaAtualizar.tsx:227-234` | `type="number"`: valor com formato BR vira vazio e a tela trata como "manter atual" — a alteração some sem aviso | pelo revisor |
| V4 | `Unificado/_components/FinBaixaSheet.tsx:139-148` × `UnificadoController.php:849-850` | Baixa com valor 0 grava baixa de 1 centavo; valor maior que o devido é cortado sem avisar | pelo revisor |
| V5 | `Impostos/Index.tsx:185` × `ImpostosController.php:39,180` | "Lançar a pagar" cria o DAS com alíquota fixa de 6%, sem olhar regime e sem confirmar | pelo revisor |

## 5. Informação inventada exibida como real

Gera a pior pergunta ("quem mexeu na minha venda?"):

- `Unificado/_components/FinAuditTrail.tsx:55` — o "Histórico" do título é gerado a partir do id, com
  "edições de valor" que nunca aconteceram. Existe rota real `/unificado/{id}/audit`. (conferido)
- `FinCommentsThread.tsx` — comentários só no navegador, assinados com nome de outra pessoa.
- `Unificado/Index.tsx:2513-2596` — todo título pago aparece "Conciliado com extrato · 100% match"; quadro
  "Fiscal" com ISS/DAS fixos para qualquer negócio.
- `DrawerCobranca.tsx:266-351` — QR do Pix é desenhado, não codifica o BR Code.
- `Cobranca/Index.tsx:296` — "Próx. janela remessa · hoje 18:30 · C6" fixo para todas as empresas.
- `FinTroubleshooter.tsx:49,64` / `FinChecklistFechamento.tsx` — texto com marcador de valor redigido e
  nome interno do time aparecendo para o cliente.

## 6. Portal do contador

Não funciona de ponta a ponta: o cadastro promete e-mail que nunca é enviado, a senha fica nula e o
login sempre falha (`AdvisorAccessController.php:159`, `AdvisorAuthController.php:81-90`); os links do
painel do contador caem no login do ERP (`AdvisorViewScope` não registrado). CNPJ colado com pontuação é
cortado (`Configuracoes/Contador.tsx:129-138`).

## 7. O que já está bem (não mexer)

- Drawer de baixa: avisa baixa parcial, "Usar o valor em aberto", explica falta de conta, botão fixo.
- Cancelar em lote: mostra quantidade e total, explica por que pula títulos pagos.
- Estados vazios de Cobrança, Contas, Extrato, Caixa, Categorias e Relatórios oferecem a próxima ação.
- Contabilidade lista exatamente o que falta antes de gerar o arquivo.

## 8. Ordem proposta de conserto (por chamados evitados)

1. **Valor** (V1–V5) — Tier 0, um PR por campo, com dupla prova.
2. **Remessa/retorno real + boleto com dados do pagador + uma fonte só da configuração do banco** —
   temas 1, 9, 15 (~50 conversas).
3. **Baixa segura**: tirar baixa por espaço, confirmar lote, criar "Desfazer pagamento" — tema 8.
4. **Esconder o inventado** (§5) — barato e tira a pior classe de pergunta.
5. **"Quem me deve" sem período**: atrasados de meses anteriores sempre visíveis — tema 5 e o JTBD da Larissa.
6. **Um saldo com nome claro** por conta — temas 4 e 10.
7. Jargão, selos e mensagens (as ~45 M/B restantes), por tela.

Cada item fechado deve virar tarefa medida no robô de usabilidade
(`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md`) para a nota travar — hoje só a T2
(dar baixa) cobre o Financeiro.

Achados completos (com arquivo:linha de cada um) estão nos relatórios dos 3 revisores desta sessão;
os A estão todos acima, os M/B resumidos no item 7.
