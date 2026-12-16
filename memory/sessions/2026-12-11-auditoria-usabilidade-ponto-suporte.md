---
date: "2026-12-11"
topic: "Auditoria de usabilidade do Ponto pelo ângulo 'o que gera pergunta ao suporte'"
authors: ["W", "C"]
outcomes:
  - "164 mensagens inbound (biz=1, 12 meses) casaram as palavras de ponto; só 5 conversas são de fato sobre ponto, todas do legado Delphi"
  - "Telas de bater ponto, espelho, tratamento (intercorrência/aprovação/banco de horas) e fechamento/AFD/AEJ auditadas: 13 achados A com arquivo:linha"
  - "Fechar competência fecha no primeiro clique e não reabre; AEJ declara assinatura .p7s que não existe (conferidos)"
  - "Append-only respeitado: zero UPDATE/DELETE em ponto_marcacoes fora de testes; ajuste vira anulação + lançamento novo"
---

# Auditoria de usabilidade do Ponto — "não gerar pergunta ao suporte" — 2026-12-11

Pedido do [W]: auditoria de usabilidade dos módulos do núcleo, uma sessão por módulo, foco em não gerar
pergunta ao suporte, com lente de particularidades brasileiras. Cliente externo relevante: WR2 Sistemas
(contato Eliana(WR2), ≠ Eliana[E] do time).

Código auditado: `origin/main` em 2026-12-11, só leitura. Nada foi editado.

## TL;DR

Chamados de ponto são poucos e todos do legado. Na web, 13 achados A: fechar o mês sem confirmação e sem
reabrir, AEJ declarando .p7s inexistente, débito do banco em verde, app mudo sem rede, acordo de banco de
horas global. DSR em feriado e domingo a 50% são cálculo de folha (regra mestre de valor). Append-only ok.

## 1. Método

| Lado | Fonte | Como |
|---|---|---|
| Chamados | `messages` + `conversations` do WhatsApp de suporte (biz=1), inbound, últimos 12 meses | regex (ponto, marcação, espelho, banco de horas, hora extra, AFD, AEJ, relógio, REP, falta, atraso) → 164 mensagens / 89 conversas → leitura de todas as que casaram os termos específicos |
| Telas | `resources/js/Pages/Ponto/**` + `Modules/Ponto/**` (Services, Controllers, Api) | 3 revisores em paralelo (bater ponto + espelho · tratamento + banco de horas · fechamento + AFD/AEJ/folha), rubrica: jargão, erro sem instrução, saldo sem explicação, ação sem confirmação, só visual, inventado, formato hora/data, append-only. Os A de maior impacto conferidos por mim no trecho |

**Limitações:**
- O volume de chamados de ponto é baixo e **100% legado** (Delphi: "ficha de ponto", ícone do relógio,
  "ponto já preenchido" — string que não existe no código web). "Falta" e "espelho" casaram quase só
  falso-positivo ("falta cadastrar", "espelho da NF"). Os chamados dizem que dúvida a tela nova deve
  evitar, não medem defeito da web.
- Handoff de 2026-11-15 registra **zero marcações em 365 dias no biz=1 (WR2)** — a tela web de ponto
  ainda não tem uso real que gere chamado.
- Datas das mensagens concentradas em 2026-05-15 (carga em lote), não são data real do chamado.
- Export bruto (com PII) só no scratchpad da sessão.

## 2. O que gera chamado hoje (legado)

| Tema | Conversas | Dúvida (parafraseada) | Tela web correspondente |
|---|---|---|---|
| Como o funcionário bate ponto / onde aparece o relógio | 3 | "como ele acessa para bater o ponto?", "no computador dela não aparece o relógio" | Ponto › Mobile (bater ponto) + permissão |
| Permissão para bater/acessar ficha de ponto | 2 | "não tenho permissão para acessar o formulário", "usuário recepção sem permissão do relógio" | Permissões Spatie do Ponto |
| Batida recusada sem explicação | 1 | "apareceu 'ponto já preenchido' e não contabilizou a entrada" | Mobile — mensagens de recusa |
| Espelho sem totais / colunas que não servem | 2 | "o espelho não deveria ter 'totais' no final?", "não temos marcação eletrônica, quero tirar a coluna marcações" | Espelho › Show |
| Importar ponto antigo sem perder o já importado | 1 | "puxar o ponto antigo sem perder os que já puxei" | Importações (AFD) |
| Treinamento | 2 | "precisamos de treinamento para usar o ponto" | (onboarding) |

## 3. Achados A (travam ou geram chamado certo)

| # | Onde | O que acontece | Pergunta provável | Sugestão | Conf. |
|---|---|---|---|---|---|
| A1 | `Pages/Ponto/Fechamento/Index.tsx:83` × `Services/FechamentoService.php:79` | "Fechar competência" chama `fechar(false)` sem diálogo; o mês **não reabre** ("reabrir não existe na v1"). O aviso de irreversível só aparece depois de fechado | "fechei sem querer, como reabro?" | mesmo AlertDialog do caminho "aceitando bloqueios", dizendo que correção vira anulação + nova marcação | eu |
| A2 | `Services/AejService.php:202-203`, `RelatorioController.php:60` | AEJ termina com `ASSINATURA_DIGITAL_EM_ARQUIVO_P7S`, mas nenhum .p7s é gerado (`Config/config.php:59-67` admite; `PONTO_CERT_ICP_PATH` sem leitor). Card do AEJ não avisa, o do AFD avisa | "o contador pediu o .p7s do AEJ" | avisar "sem assinatura" no card ou gerar PKCS#7 destacado com o certificado ICP-Brasil | eu |
| A3 | `Pages/Ponto/Relatorios/Index.tsx:224` × `RelatorioController.php:217-218` | Gerar AEJ é `<a href>`; erro de negócio vira `abort(422)` → página crua do Laravel, sem link para corrigir | "deu erro 422 no AEJ" | checar antes (fetch) e mostrar toast com link para a tela que corrige | revisor |
| A4 | `Pages/Ponto/Mobile/Index.tsx:131-138` | Colaborador não recebe **comprovante** da marcação: só toast com NSR/hash que some | "como provo que bati às 08:02?" | comprovante por marcação (NSR, data/hora, CNPJ, nome) em "Hoje" + PDF | revisor |
| A5 | `Services/MobileMarcacaoService.php:94,105` (+ `:213,224,234`, controller `:134,458,459,494`) | Recusas em jargão e sem acento: "GPS accuracy 812.0m…", "Timestamp device fora de sincronia (drift 45s > 30s). Ajustar relogio." | "o que é drift?" | PT-BR com passo: "ative data e hora automáticas do celular" | revisor |
| A6 | `Pages/Ponto/Mobile/Index.tsx:118-141` | `try/finally` sem `catch`: sem internet o botão só volta, nenhuma mensagem | "bati ou não bati?" | `catch` → "Sem conexão, nada foi registrado" | eu |
| A7 | `Pages/Ponto/Espelho/Show.tsx:252` | "Banco hrs (−)" em `tone="success"` (verde), igual ao crédito | "estou devendo ou tenho a receber?" | tom de alerta no débito + saldo líquido | eu |
| A8 | `EspelhoController.php:193,202`, `Espelho/Show.tsx:610-618` | Estado mostra só "divergencia"; o motivo gerado pelo `ApuracaoService` ("Atraso de 23min…", "Art. 71", "Art. 66") não chega à tela | "divergência de quê?" | mandar `divergencias[]` e mostrar em tooltip/linha expandida | revisor |
| A9 | `Espelho/Show.tsx:358-366`, controller `:189` | `falta` calculada por dia mas sem coluna; total "Falta" do topo não bate com nenhum dia visível | "de onde vieram 16h de falta?" | coluna Falta por dia | revisor |
| A10 | `BancoHorasController.php:109-112`, `BancoHoras/Show.tsx:214-215` | Teto/piso/prazo do acordo vêm de config **global** (200h/−40h/6 meses); "acordo individual" fixo no texto | "nosso acordo é coletivo de 12 meses, por que diz 6?" | acordo por empresa (tipo, prazo, teto) e rótulo derivado | eu |
| A11 | `BancoHoras/Show.tsx:232-262`, `BancoHorasService.php:92-121` | Expiração FIFO existe, mas o extrato não mostra vencimento por crédito nem o que vai vencer | "sumiram horas, quem apagou?" | coluna "vence em" + aviso "N h vencem até dd/mm" | revisor |
| A12 | `Services/ApuracaoService.php:345-352` | Comentário diz "domingos e feriados não geram DSR", código só testa `isSunday()`. Falta provar se a reclassificação de feriado (`:561`) zera antes | (valor de folha errado) | teste de feriado em dia útil; corrigir código ou comentário | eu (trecho) |
| A13 | `ApuracaoService.php:509-571` | Domingo trabalhado sem folga compensatória fica HE 50%; só feriado vai a 100% | "o domingo saiu a 50%" | repouso semanal não compensado = 100% | revisor |

**A12 e A13 tocam cálculo de HE/DSR que vai para a folha** — regra mestre de valor: não corrigir sem dupla
prova e tabela antes→depois para o [W].

## 4. Achados M e B (resumo)

- **M** Mensagens genéricas "Falha ao aprovar/rejeitar/no lote/ajustar", "Verifique os campos" (`Aprovacoes/Index.tsx:201,225,248`, `BancoHoras/Show.tsx:163`, `Intercorrencias/Show.tsx:57,65`, `Escalas/Form.tsx:65`, `Colaboradores/Edit.tsx:63`) — o backend tem texto bom em PT que não chega à tela.
- **M** Aviso do lote conta `selectedIds.length`, não o `$count` aprovado pelo servidor (`Aprovacoes/Index.tsx:244`).
- **M** Intercorrência aceita "Impacta apuração (abona)" e "Descontar do banco" juntos (`Intercorrencias/Create.tsx:378-396`) — trocar por rádio Abonar/Descontar/Só registrar.
- **M** Ajuste manual de banco grava sem confirmação, entrada em minutos e saldo em HH:MM (`BancoHoras/Show.tsx:150-163`).
- **M** Selo "Em breve" em AFD/AEJ significa "falta configuração do fornecedor" (`Relatorios/Index.tsx:205`, `AejService.php:42`).
- **M** AFD sai por colaborador, não um arquivo da empresa (`RelatorioController.php:56`).
- **M** Configurações só leitura, sem dizer onde mudar tolerância/feriado/certificado (`Configuracoes/Index.tsx:122-123`).
- **M** Jargão na tela do colaborador: REP-P, NSR, hash, geofence (`Mobile/Index.tsx:258-265`); tipo sugerido preso em "Saída" após 4 batidas (`:79,137`); erro de validação sem `mensagem` cai no genérico (`MobileMarcacaoController.php:96-103`).
- **M** Tooltip com enum cru `ALMOCO_INICIO · rep_p` (`Espelho/Show.tsx:379,530`); "folga" deduzida de fim de semana, não da escala (`:612`); saída antecipada calculada e não exibida (`ApuracaoService.php:201-216`).
- **M** Importação AFD aceita CRC-16 errado como aviso (decisão [W] 2026-09-28); falta confirmar se o aviso aparece em `Importacoes/Show.tsx`.
- **B** Exportação para folha em CSV `;` UTF-8 BOM HH:MM — abre no Excel, sem layout de importação de folha (`ExportacaoFolhaService.php:22`). `confirm()` nativo em `Intercorrencias/Show.tsx:54,62`. Lista de saldos sem origem (`BancoHoras/Index.tsx:138-141`).

**Append-only (Portaria 671/2021):** respeitado. Zero UPDATE/DELETE em `ponto_marcacoes` fora de testes;
`Marcacao::update/delete` lançam exceção, há trigger; aprovação da fila mobile grava anulação
(`AprovacaoController.php:176,200`); ajuste de banco é lançamento novo.

**Inventado / só visual:** nada encontrado nas telas lidas.

## 5. Lente brasileira

| Item | Lei | Estado no código | O que o usuário BR espera ver |
|---|---|---|---|
| Comprovante de marcação | Portaria MTP 671/2021 (REP-P) | ausente (A4) | comprovante por batida, consultável e em PDF |
| AFD/AEJ assinados | Portaria 671/2021, assinatura ICP-Brasil (.p7s destacado) | nenhum assinado; AEJ declara assinatura (A2) | .p7s junto do arquivo, ou aviso claro de que não há |
| AFD/AEJ layout | Portaria 671/2021 Anexos | AFD/AEJ em ISO-8859-1 + CRLF, CRC-16 conferido na importação; AEJ omite registro 06 (contado 0) — conferir se é exigido com ausência/banco | arquivo único da empresa, aceito pelo fiscal |
| Tolerância 5/10 min | CLT Art. 58 §1º | 5 min só na entrada e saída final; teto de 10 min/dia não soma as batidas; nada na tela diz "abonado pela tolerância" (`ApuracaoService.php:186-216`) | "Atraso 4 min — dentro da tolerância CLT" |
| Intrajornada / interjornada | CLT Arts. 71 e 66 | calculadas, viram só "divergencia" (A8) | selo "Intervalo 40 min, mínimo 60 (Art. 71)" |
| Adicional noturno | CLT Art. 73 (22h–5h, hora de 52'30") | minutos de relógio, sem hora reduzida; total não aparece no espelho (`:314-336`, controller `:122`) | coluna "Noturno" em hora reduzida |
| HE 50%/100% | CLT Art. 59 §1º; CF Art. 7º XVI; Súmula 146 TST | feriado a 100%, domingo não (A13) | 50% útil, 100% domingo/feriado, percentual da convenção editável |
| DSR reflexo | Lei 605/1949 | componente diário só; feriado de dia útil possivelmente gera DSR (A12); não exibido | DSR reflexo no espelho e no fechamento |
| Banco de horas | CLT Art. 59 §2º (coletivo 12m), §5º (individual 6m), §6º (tácito mensal) | config global fixa em "individual 6 meses" (A10); sem vencimento visível (A11) | tipo de acordo da empresa, vencimento por crédito, alerta |
| Feriados nacionais/municipais | Lei 662/1949; leis municipais | aplicados na apuração por `location_id`, não sinalizados no espelho; sem tela de cadastro encontrada | dia marcado "Feriado municipal" no espelho; cadastro visível |
| eSocial | S-1200 / S-2230 | só config de ambiente (`Config/config.php:101-107`) | se não gera, dizer que não gera |
| Exportação folha | prática de mercado (Domínio, Fortes, Questor) | CSV genérico | "arquivo para importar no Domínio" |

Todos os itens da tabela acima são particularidade brasileira; os achados de jargão, erro sem `catch` e
cor do débito (A5–A7) não são.

## 6. Tarefas a medir no robô

| # | Tarefa | Mede | Passa quando |
|---|---|---|---|
| T1 | Colaborador bate entrada no celular sem internet | A6 | aparece mensagem "nada foi registrado" |
| T2 | Bate com relógio do aparelho 45s fora | A5 | mensagem em PT-BR diz o que fazer, sem "drift" |
| T3 | Após bater, achar o comprovante da batida | A4 | comprovante com NSR/hora/CNPJ acessível depois do toast |
| T4 | Gestor abre espelho de um dia com atraso de 23 min e explica a divergência | A8 | motivo visível sem abrir suporte |
| T5 | Somar as faltas do mês e bater com o total do topo | A9 | soma dos dias = total |
| T6 | Dizer se o colaborador deve ou tem crédito no banco | A7 | débito em cor de alerta, saldo líquido |
| T7 | Dizer quantas horas vencem no próximo mês | A11 | vencimento visível |
| T8 | Empresa com acordo coletivo de 12 meses confere o prazo exibido | A10 | prazo = acordo da empresa |
| T9 | Clicar "Fechar competência" com mês sem bloqueios | A1 | pede confirmação antes |
| T10 | Gerar AEJ com dado legal faltando | A3 | aviso na própria tela com link |
| T11 | Procurar a assinatura do AEJ | A2 | .p7s existe ou a tela diz que não há |
| T12 | Lançar atestado que abona | M | uma escolha só, sem contradição |

## 7. Próximos passos sugeridos (não executados)

1. A1, A6, A7, A5 são correções pequenas de tela/texto — um PR cada.
2. A2: decidir com o [W] entre gerar o .p7s ou só avisar.
3. A10/A11: acordo de banco de horas por empresa — exige modelo de dado (ADR).
4. A12/A13: cálculo de folha — regra mestre de valor (dupla prova + antes→depois + aprovação [W]).
