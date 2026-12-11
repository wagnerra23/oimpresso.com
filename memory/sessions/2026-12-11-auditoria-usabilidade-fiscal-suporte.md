---
date: "2026-12-11"
topic: "Auditoria de usabilidade de Fiscal e NF-e/NFC-e/NFS-e pelo ângulo 'o que gera pergunta ao suporte'"
authors: ["W", "C"]
outcomes:
  - "2.526 mensagens inbound com termos fiscais em 295 de 631 conversas de suporte (12 meses, biz=1) classificadas por tema"
  - "Telas Fiscal/*, NfeBrasil/*, Nfse/* e o modal de NFS-e da venda auditados: 18 achados A, 32 M, 12 B, com arquivo:linha"
  - "Achados A conferidos no código: CC-e sempre com sequência 1, cancelamento por atalho falso no Cockpit, SEFAZ 'operacional' fixa, envio ao contador com dados inventados, ICMS 18% fixo, contingência de NFS-e anunciada sem existir, alíquota ISS 0 virando 5%, DANFSE sem PDF"
  - "Não existe tabela que traduza cStat da SEFAZ ou código da Sefin para leigo: só a receita parcial em Fiscal/_lib/sefaz-actions.ts"
  - "Riscos de VALOR (Tier 0) em seção própria; lente de particularidades brasileiras a pedido do [W]; nada corrigido"
---

# Auditoria de usabilidade de Fiscal e NF-e — "não gerar pergunta ao suporte" — 2026-12-11

## TL;DR

Nota fiscal é o maior assunto do suporte: **47% das conversas** dos últimos 12 meses citam nota, SEFAZ, certificado ou XML. A maior parte do que dá para identificar vem do OfficeImpresso (Delphi), mas a tela web repete as mesmas armadilhas: erro da SEFAZ ou da prefeitura chega cru ou como "tente de novo", ações que dizem ter feito algo sem fazer (cancelar pelo atalho, contingência de NFS-e), e telas com número inventado (SEFAZ "operacional", envio ao contador com 184 notas fictícias). A segunda carta de correção de uma mesma nota não passa nunca.

Só leitura, `origin/main` de 2026-12-11. Nada foi corrigido.

## 1. Método

| Item | Como |
|---|---|
| Código | `origin/main` fresco, dois revisores em paralelo (Fiscal+NfeBrasil · NFS-e+mensagens), rubrica arquivo:linha, severidade A/M/B |
| Conferência | os A marcados **Conferido** foram lidos por mim no arquivo; os demais vêm dos revisores com linha citada |
| Chamados | MySQL de produção só leitura via CT 100, `messages`/`conversations`, biz=1, inbound, 12 meses, regex nas palavras do pedido; export com PII só no scratchpad |
| Não repetido | achados dos relatórios de Vendas ([#12283](https://github.com/wagnerra23/oimpresso.com/pull/12283)), Cliente ([#12282](https://github.com/wagnerra23/oimpresso.com/pull/12282)), Produto/Estoque ([#12285](https://github.com/wagnerra23/oimpresso.com/pull/12285)) e Compras ([#12286](https://github.com/wagnerra23/oimpresso.com/pull/12286)) são citados, não recontados |

Severidade: **A** trava a tarefa, mostra informação errada ou arrisca dado fiscal · **M** provável ligação · **B** acabamento.

## 2. O que o suporte ouve (chamados reais)

55.661 mensagens inbound em 631 conversas; 2.526 mensagens fiscais em 295 conversas. Uma mensagem conta num tema só.

| Tema | Msgs | Conversas | Pergunta típica (parafraseada) |
|---|---|---|---|
| Emissão genérica ("não emite") | 1.009 | 215 | "a tela da nota não abre"; "preciso emitir urgente e não consigo" |
| "Nota" sem tema claro | 751 | 202 | "o cliente pediu pra destacar isso na nota"; "preciso estornar uma nota" |
| Cadastro fiscal (CFOP/NCM/CST/ICMS) | 195 | 75 | "o produto não tinha NCM, coloquei à mão, está certo?"; "vendo como Lucro Real para CPF, preencho ICMS?" |
| Certificado digital | 161 | 93 | "me ajuda a instalar o certificado?"; "esse é o arquivo certo?" |
| XML / contador | 145 | 75 | "me envia os XMLs do mês"; "a contabilidade pediu pra inutilizar essas notas" |
| Rejeição SEFAZ | 80 | 56 | "não autorizada"; "total da BC do ICMS difere da soma dos itens"; "perdi o prazo de cancelar, faço nota de entrada?" |
| Cancelamento | 71 | 49 | "cancelar e emitir outra"; "nota de muito tempo atrás" |
| NFS-e / prefeitura | 48 | 22 | "toda NFS-e que tento não sai"; "estão saindo sem número" |
| CC-e | 34 | 22 | "não acho onde emitir a carta de correção"; "fiz e não acho pra salvar" |
| NFC-e | 32 | 18 | "para pessoa física é NFC-e?"; "devolução é na NFC-e?" |
| Contingência | ~0 | — | caiu nos outros temas pela ordem de classificação |

**Web × Delphi (por conversa, olhando também a resposta da equipe):** Delphi 135 · indeterminado 115 · ambos 33 · web 12. Por mensagem, ~98% é indeterminado: o cliente quase nunca diz qual sistema usa. O lado Delphi pode estar inflado (pistas fracas como "servidor"). Limites: regex com "nota"/"nf" soltos tem ruído; anexos e imagens fora.

**Leitura:** os temas que mais doem (emissão, cadastro fiscal, certificado, XML ao contador) são exatamente onde a tela web hoje fala em jargão ou mostra dado fictício (§3).

## 3. Achados

### 3.1 Severidade A

| # | Onde | Problema | Pergunta provável | Sugestão | BR |
|---|---|---|---|---|---|
| A1 | `resources/js/Pages/Fiscal/_components/NotaDrawer.tsx:214` | `const proximaSequenciaCCe = useMemo(() => 1, [nota?.id]);` — toda CC-e sai com sequência 1; a 2ª carta da mesma nota é recusada pela SEFAZ (duplicidade) e volta como erro genérico (A2). **Conferido** | "Por que a segunda carta de correção não passa?" | Sequência `max+1` calculada no servidor a partir dos eventos da nota | Sim |
| A2 | `Modules/Fiscal/Http/Controllers/AcoesController.php:144` (e `:501` CC-e); `throw` em `NfeService::cancelar()` | Recusa da SEFAZ no cancelamento/CC-e vira "Não foi possível cancelar a NF-e… tente de novo ou fale com o suporte". Prazo vencido (501) ou já cancelada (580) não se resolvem tentando de novo. **Conferido** | "Tentei 3 vezes cancelar, o que está errado?" | Exceção própria para recusa SEFAZ e frase "o que fazer" por cStat (501 → nota de devolução/entrada) | Sim |
| A3 | `resources/js/Pages/Fiscal/_components/InutilizacaoModal.tsx:117-120, 208-210` | Inutilizar (irreversível) sai num clique, sem confirmação, sem dizer quantos números serão queimados, sem conferir se a faixa inclui nota autorizada. Texto com "cstat=102 · CONFAZ SINIEF 07/2005". **Conferido** (nenhum confirm/AlertDialog no arquivo) | "Inutilizei o número errado, como desfaço?" | Resumo "vai inutilizar N números da série X — não tem volta" + 2ª confirmação + validar faixa | Sim |
| A4 | `resources/js/Pages/Fiscal/_components/NotaDrawerV2.tsx:188-191` | No Cockpit, o atalho X mostra "Cancelamento solicitado · janela 24h" e não faz nada (C idem "Iniciando CC-e"). A nota segue autorizada e o prazo corre. **Conferido** | "Cancelei pelo atalho, por que ainda está autorizada?" | Remover atalho ou abrir o modal real do `NotaDrawer` | Sim |
| A5 | `Modules/Fiscal/Http/Controllers/CockpitController.php:252-254` → `Fiscal/Cockpit.tsx:390` | `mockSefazStatus()` devolve sempre `'SEFAZ-SP operacional'`. Diz "no ar" quando caiu e "SP" para outro estado — o usuário não entra em contingência. **Conferido** | "Diz operacional, mas a nota não sai" | Usar o status real (mesmo serviço do "Testar SEFAZ") ou esconder | Sim |
| A6 | `CockpitController.php:214-246` → `Fiscal/Cockpit.tsx:425-428` | "Enviar p/ contabilidade" abre com dado inventado: "184 NF-e autorizadas", certificado "vence em 47d", destinatário `contador@example.com.br`, histórico de envios que nunca existiram; links "Ver rejeitadas"/"Renovar" sem destino (`SendToContabilDrawer.tsx:136`). **Conferido** | "Meu contador recebeu esses envios?" | Desabilitar com "em construção" até o serviço real existir | Não |
| A7 | `resources/js/Pages/NfeBrasil/Tributacao/ConfigDefault.tsx:32-33, 49-50` | Default de Presumido/Real com `icms: 0.18` fixo (alíquota interna de SP) para qualquer UF. **Conferido** — Tier 0 (§4) | "Meu estado é 20%, por que veio 18?" | Alíquota interna da UF do business, ou campo vazio obrigatório | Sim |
| A8 | `resources/js/Pages/Sells/_components/VdNfseEmitModal.tsx:301-305` | Falha de rede mostra "Modo contingência ativado — RPS armazenado pra transmissão posterior". Nada é armazenado. **Conferido** | "Vai sair sozinha depois?" | "Não enviada. Tente de novo." | Sim |
| A9 | `VdNfseEmitModal.tsx:67-111` | "Preview RPS" é XML ABRASF falso com `<Cnpj>00000000000000</Cnpj>` e IM 123456; o envio real é DPS do Sistema Nacional. **Conferido** | "Meu CNPJ está zerado?!" | Remover a etapa ou trocar por resumo vindo do servidor | Sim |
| A10 | `Sells/Show.tsx:682-683` + `VdNfseEmitModal.tsx:64, 143` | Prévia mostra código 1.01 e ISS 5% fixos, mas o envio manda corpo vazio e o servidor usa a config: confere uma coisa, emite outra. Tier 0 (§4) | "Conferi 5% e saiu 2%?" | Carregar da `NfseProviderConfig` e enviar o que foi exibido | Sim |
| A11 | `Modules/NFSe/Http/Controllers/NfseController.php:222` | `($request->input('aliquota_iss') ?: ($config->aliquota_iss ?? 0.05))` — alíquota 0 (isento/imune) vira 5%; a rota não passa pelo `StoreNfseRequest`. **Conferido** — Tier 0 (§4) | "Sou isento, por que cobrou ISS?" | `??` e reaproveitar as regras do request | Sim |
| A12 | `Modules/NFSe/Adapters/SnNfseAdapter.php:99` | `pdfUrl: null` em toda emissão; `Nfse/Show.tsx:208` só mostra "Baixar DANFSE" com `pdf_url` — o botão praticamente nunca aparece. **Conferido** | "Como mando o PDF pro cliente?" | Gravar a URL do DANFSE (ou gerar o PDF) na emissão | Sim |
| A13 | `SnNfseAdapter.php:530-531` | Erro classificado por palavra: qualquer mensagem com "CNPJ" vira "CNPJ do tomador inválido" (inclusive erro do prestador); com "serviço" vira "código LC 116 '<frase inteira>' não habilitado" | "Revisei o cliente e está certo" | Mapear pelo código oficial da Sefin; mensagem original em "detalhes" | Sim |
| A14 | `SnNfseAdapter.php:533` + `NfeService.php:1639` + `Sells/_components/FiscalSection.tsx:395` | Mensagem da Sefin / `xMotivo` da SEFAZ vai crua para a tela. **Não há tabela cStat → leigo** (lang `nfebrasil.php` tem 21 linhas, só menu/permissão); na NFS-e só E501/E17/L1 são tratados | "O que é 'Rejeição 539: Duplicidade com diferença na chave'?" | Mapa código → {o que houve, como resolver, onde clicar}, começando pelos ~30 mais frequentes; reaproveitar `Fiscal/_lib/sefaz-actions.ts` | Sim |
| A15 | `Nfse/Show.tsx:138-154` + `NfseEmissaoService.php:362-365` | DPS duplicada ou timeout deixam a nota em `processando` com mensagem gravada, mas a tela só mostra mensagem em `erro`: "atualize em instantes" para sempre, sem "consultar de novo" | "Está processando há 3 dias" | Mostrar a mensagem em `processando` + botão "Consultar na prefeitura" | Sim |
| A16 | `resources/js/Pages/Fiscal/_lib/fiscal-helpers.ts:61` × `NotaDrawerV2.tsx:190` × `Fiscal/Cockpit.tsx:169,530` | Prazo de cancelamento da NF-e 55 calculado em 168h, mas a tela fala "janela 24h" e o chip "Janela 24h" lista modelo 55. Informação contraditória sobre prazo legal | "Tenho só 24h para cancelar a NF-e?" | Uma fonte única de prazo por modelo/UF, texto vindo dela ("Ainda cancelável · faltam Xh") | Sim |
| A17 | `NfseController.php:221` | Venda não separada manda `final_total` inteiro como serviço: ISS sobre mercadoria. Tier 0 (§4) | "Por que o ISS saiu sobre o papel?" | Avisar/bloquear quando a venda tem produto sem separação | Sim |
| A18 | `Nfse/Emitir.tsx:103-106` | "Valor líquido" na tela desconta só ISS retido; PIS/COFINS/CSLL retidos só no servidor (`NfseEmissaoService.php:83-89`). Tier 0 (§4) | "Por que o cliente me pagou menos?" | Prévia de retenções calculada no servidor | Sim |

Já registrados e não recontados: lote de NF-e/NFS-e simulado (`VdBulkEmitModal`) e NFC-e rejeitada mostrada como emitida (`FiscalSection.tsx:113-117`), no relatório de Vendas #12283; "NFS-e autorizada" para resposta 202 (`VdNfseEmitModal.tsx:147-151`) também está lá — aqui só acrescento que o mesmo painel diz "Título lançado no contas a receber", sem fonte.

### 3.2 Severidade M

| # | Onde | Problema | Sugestão | BR |
|---|---|---|---|---|
| M1 | `NfeBrasil/Tributacao/RegraForm.tsx:418-423` | Alíquota em fração (`max={1}`, "0.18 = 18%"); digitar 18 dá bloqueio do navegador. Tier 0 | Campo em %, aceitando vírgula | Sim |
| M2 | `Nfse/Emitir.tsx:384-398` | Mesma coisa para ISS ("5" recusado). Tier 0 | Idem | Sim |
| M3 | `AcoesController.php:550-552` | Inutilização rejeitada: "rejeitada · cstat X", sem motivo nem passo | xMotivo traduzido + o que fazer | Sim |
| M4 | `AcoesController.php:621-625` | Retransmissão rejeitada mostra cStat/motivo crus, sem a receita de `sefaz-actions.ts` | `getRecipe(cstat)` na mensagem | Sim |
| M5 | `Fiscal/Config.tsx:442, 510-519` | "Testar SEFAZ" mostra "cstat N: xMotivo" sem orientar (certificado, UF, ambiente) | Tabela curta cStat → ação | Sim |
| M6 | `AcoesController.php:126, 490` | Sucesso em jargão: "cancelada · cstat 135", "CCe aplicada · seq 1 · cstat 135" | "Nota cancelada na SEFAZ"; cStat no detalhe | Sim |
| M7 | `Fiscal/Config.tsx:251, 577-579` | Certificado com `diasRestantes` 0 ou nulo aparece "EXPIRADO" (vence hoje ou validade não lida) | Separar "vence hoje" e "validade desconhecida" | Sim |
| M8 | `Fiscal/Config.tsx:608, 651` | A3 descrito como opção e logo depois "A3 não é suportado" | "Só A1 (.pfx). Peça um A1 à certificadora" | Sim |
| M9 | `Fiscal/Config.tsx:710-711` | Rótulo "CFOP / CSOSN" também para Presumido/Real (que usam CST); nada explica CFOP/NCM/CSOSN | Rótulo por regime + tooltip de uma linha | Sim |
| M10 | `Fiscal/Config.tsx:719-722` | "Tributação default" exibida como JSON cru cortado em 120 caracteres | Lista legível de CST/CSOSN e alíquotas | Não |
| M11 | `NfeBrasil/Tributacao/ConfigDefault.tsx:31, 47-48` | MEI e Simples com o mesmo CSOSN 102 sem dizer quando usar 101/500 | Uma frase por regime + "confirme com seu contador" | Sim |
| M12 | `Fiscal/_components/NotaDrawer.tsx:516-532` | Contador "/255" no motivo de cancelamento sem `maxLength`; acima disso, erro genérico | `maxLength={255}` | Sim |
| M13 | `Fiscal/_components/NotaDrawer.tsx:483-484` | Modal de cancelamento não mostra o prazo restante (só no rodapé do drawer) | Repetir o tempo restante no modal | Sim |
| M14 | `Fiscal/_components/NotaDrawer.tsx` (~455-462) | Retransmissão explicada com cNF, "sequência monotônica", "FSM" | "Uma nova nota com novo número substitui esta" | Sim |
| M15 | `Fiscal/_components/NotaDrawerV2.tsx:126-133, 263-269` | No Cockpit, Baixar XML, DANFE, Cancelar, Retransmitir e a receita da SEFAZ "Em breve" | Levar ao `/fiscal/nfe`, onde o drawer funciona | Não |
| M16 | `Fiscal/_components/NFSeDrawer.tsx:74-83` | Reconsultar, XML, DANFSe, Cancelar "Em breve"; "Município" mostra só a UF; ISS 0% quando falta dado | Ligar às rotas reais ou esconder | Não |
| M17 | `NfeBrasil/Transactions/NfceStatus.tsx:112, 140-143` | "Código de status (cStat)" cru; reemitir por `window.confirm` sem avisar que gasta novo número | cStat no detalhe; confirmação explicando | Sim |
| M18 | `Fiscal/_lib/sefaz-actions.ts:86-92` | Receita do 778 manda o lojista "validar XML com xsdValidator" e "abrir issue" | Passos de usuário + botão "chamar suporte" | Sim |
| M19 | `Fiscal/Das.tsx:54-56` | Vencimento do DAS fixo no dia 20, sem ajuste a dia útil | Próximo dia útil ou aviso | Sim |
| M20 | `Fiscal/Sped.tsx:259, 740` | "Gerar" desabilitado com motivo só no `title` | Motivo visível ao lado | Não |
| M21 | `Nfse/Show.tsx:243-247` + `CancelarNfseRequest.php:132` | Cancelar NFS-e sem prazo, regra do município ou efeito no Financeiro; "Motivo ABRASF exige…" | Prazo do Sistema Nacional + consequências em português simples | Sim |
| M22 | `Modules/NFSe/Exceptions/{Certificado,Iss,CodigoServico}InvalidoException.php:10`, `NfseEmissaoService.php:485` | Mensagens mandam a "Configurações → NFSe", menu que não existe (tela real `/fiscal/config`) | Corrigir caminho + link | Não |
| M23 | `NfseServiceProvider.php:36`, `NfseEmissaoService.php:114`, `Config/config.php:45` | Só há adaptador do Sistema Nacional; município não aderente não é avisado; município padrão inventado `'4218707'` | Checar adesão na config e bloquear com explicação | Sim |
| M24 | `Nfse/Emitir.tsx:252-273` + `StoreNfseRequest.php:34-35` | CNPJ/CPF sem máscara nem dígito verificador, os dois aceitos juntos; erro só volta da Sefin | Campo único CPF/CNPJ com máscara e DV | Sim |
| M25 | `Nfse/Emitir.tsx:369-377` | Valor `type="number"` com placeholder "0,00": colar "1.234,56" falha | Campo monetário pt-BR | Sim |
| M26 | `Nfse/Emitir.tsx:91, 93, 316-332` | Sem config, preenche código `1.05` (software) e ISS 5%; código LC 116 em texto livre sem busca | Vazio obrigatório + autocompletar na `ListaServicoNacional` | Sim |
| M27 | `NfseController.php:154-158` | Após emitir só "enviada para processamento"; falha posterior não avisa | Atualizar status na tela da nota / notificar | Não |
| M28 | `SnNfseAdapter.php:452-458` | Regime tributário ausente só aparece depois do envio | Pré-checar no formulário | Sim |
| M29 | `Nfse/Show.tsx:206-226`, `Nfse/Index.tsx:228` | Rota `/nfse/{id}/xml` existe mas sem botão em Show/Index; nenhum envio por e-mail ao cliente/contador | Botões XML e "Enviar por e-mail" | Sim |
| M30 | `Nfse/Index.tsx:259-266` | "Emitir rascunho" só abre o detalhe, que não tem ação de emitir | Levar ao Emitir com dados preenchidos | Não |
| M31 | `VdNfseEmitModal.tsx:154-157, 294-299` | Erro real só no toast; painel diz "Revise código LC 116 ou alíquota" mesmo quando é certificado | `json.message` no painel + próximo passo | Não |
| M32 | `validacoesFiscaisBr.ts:190-191` | Faixa 2%–5% de ISS bloqueia casos legais (0% exportação, ISS fixo) | Liberar com aviso para exceção legal | Sim |

### 3.3 Severidade B

| # | Onde | Problema |
|---|---|---|
| B1 | `Fiscal/Nfe.tsx:179` | "Importar XML" desabilitado com tooltip "PR seguinte" |
| B2 | `Fiscal/Cockpit.tsx:431` | Tooltip "Backend stub — TODO[CL]" visível |
| B3 | `CockpitController.php:184-203` | Contador da aba Eventos usa eventos fictícios com nomes da equipe |
| B4 | `Fiscal/Config.tsx:727` | Link exibe caminho cru "/nfe-brasil/tributacao" |
| B5 | `NfeBrasil/Manifestacao/_components/LinkedHistorico.tsx:64` | "cStat N" cru no histórico |
| B6 | `Fiscal/_components/InutilizacaoModal.tsx:143-149` | Série sem pré-preenchimento nem dica |
| B7 | `TomadorInvalidoException.php:10` | Mensagem fixa, descarta o detalhe recebido |
| B8 | `NfseEmissaoService.php:459-467` | Senha errada do certificado vira mensagem genérica de certificado |
| B9 | `Nfse/Show.tsx:180-189` | "Ambiente do provedor (configurado hoje)" — não diz se aquela nota tem valor fiscal |
| B10 | `Nfse/Emitir.tsx:161-162` | "Contate o administrador" sem dizer onde configurar |
| B11 | `CancelarNfseRequest.php:131-133` | Mensagens citam "ABRASF" |
| B12 | `SendToContabilDrawer.tsx:136` | Links com `preventDefault` + TODO |

Não auditado a fundo: `Fiscal/Dfe.tsx`, `Fiscal/Eventos.tsx`, `Fiscal/Nfse.tsx`, `Tributacao/ImportCsv.tsx` e Naturezas (só greps de padrão; falta conferir máscara de CNPJ e vírgula decimal na importação CSV).

## 4. VALOR e ESTOQUE (Tier 0)

Nenhum conserto aqui sem a regra mestre (dupla prova + antes→depois + aprovação [W]).

| # | Risco | Onde |
|---|---|---|
| V1 | ICMS 18% fixo no default de Presumido/Real para qualquer UF (A7) | `ConfigDefault.tsx:32-33` |
| V2 | ISS 0 (isento/imune) vira 5% no caminho de emissão pela venda (A11) | `NfseController.php:222` |
| V3 | Prévia de ISS/código fixos difere do que é emitido (A10) | `Sells/Show.tsx:682-683`, `VdNfseEmitModal.tsx:143` |
| V4 | ISS sobre o total da venda, mercadoria incluída (A17) | `NfseController.php:221` |
| V5 | Valor líquido sem retenções federais na tela (A18) | `Nfse/Emitir.tsx:103-106` |
| V6 | Alíquotas em fração (M1, M2): erro de digitação ×100 barrado só pelo navegador | `RegraForm.tsx:418`, `Emitir.tsx:384` |
| V7 | Cancelar "com a venda": se a SEFAZ aceitar e a cascata falhar, só log — nota cancelada, venda (estoque e títulos) de pé. A checagem prévia parece correta; o caminho de falha pós-SEFAZ precisa de conferência | `AcoesController.php:110-111, 153-165` |
| V8 | CC-e sempre sequência 1 (A1): não é valor, mas é evento fiscal perdido | `NotaDrawer.tsx:214` |

## 5. Particularidades brasileiras (lente pedida pelo [W])

| Tema | Como está | O que o usuário brasileiro espera ver | Achados |
|---|---|---|---|
| **Códigos de rejeição** | cStat/xMotivo cru ou "tente de novo"; nenhuma tabela traduzida; receita parcial só no drawer do `/fiscal/nfe` | "Rejeição 539 — esta nota já foi enviada com outro número. O que fazer: consulte a nota anterior antes de reenviar." Uma frase do que houve + um botão para resolver | A2, A13, A14, M3–M6, M17, M18, B5 |
| **CFOP / NCM / CST / CSOSN / CEST** | rótulos crus, JSON, "CFOP/CSOSN" até para Presumido; 195 chamados de cadastro fiscal | tooltip de uma linha por código ("CFOP diz o tipo da operação: 5102 = venda dentro do estado") e o campo certo para o regime | M9, M10, M11 |
| **Simples × Presumido × MEI** | MEI = Simples (CSOSN 102), ICMS 18% fixo no Presumido | diferença dita em uma frase, alíquota da UF da empresa, "confirme com seu contador" | A7, M11 |
| **Certificado A1/A3 e validade** | A3 "opção" e "não suportado" na mesma tela; vence hoje = "EXPIRADO"; aviso de vencimento no Cockpit é inventado (47d); 161 chamados | "Só aceitamos A1 (.pfx)"; "vence em 12 dias — renove com sua certificadora" vindo da data real; senha errada dita como senha errada | A6, M7, M8, B8 |
| **Prazo de cancelamento e CC-e** | "24h" para NF-e cujo cálculo é 168h; modal sem prazo; atalho falso; 2ª CC-e impossível; prazo vencido sem orientação | "Ainda dá para cancelar: faltam 31h" no modal; prazo vencido → "emita uma nota de devolução/entrada"; CC-e numerada sozinha | A1, A2, A4, A16, M13 |
| **Inutilização** | um clique, irreversível, jargão SINIEF | "Vai inutilizar os números 120 a 125 da série 1 — não tem volta. Confirmar?" | A3, M3, B6 |
| **Contingência offline** | SEFAZ sempre "operacional"; NFS-e anuncia contingência que não existe | status real da SEFAZ da UF e, se cair, "emitir em contingência" com o que acontece depois | A5, A8 |
| **DANFE/XML para o contador** | envio ao contador fictício; DANFSE sem PDF; XML de NFS-e sem botão; Cockpit "Em breve"; 145 chamados de XML | "Enviar XMLs do mês ao contador" com e-mail cadastrado e histórico real; PDF e XML em toda nota | A6, A12, M15, M16, M29 |
| **NFS-e por município** | só Sistema Nacional, sem aviso de adesão; município padrão inventado; código LC 116 livre com default de software; ISS 0 vira 5% | "Sua cidade emite pelo Emissor Nacional" ou "ainda não atendemos sua prefeitura"; busca de serviço por descrição; ISS da cidade | A9–A11, A15, A17, M21–M28, M32 |
| **Formato BR** | CNPJ/CPF sem máscara/DV; valor `type=number` recusa "1.234,56"; alíquota em fração | máscara, vírgula decimal, percentual | M1, M2, M24, M25 |

## 6. Tarefas a medir no robô

Para `memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` (tenant fictício 98, homologação SEFAZ, nunca biz=4). Cada uma termina com a confirmação lida da tela.

| # | Persona | Tarefa | Fonte | O que deve medir / travar |
|---|---|---|---|---|
| TF1 | Balcão | emitir NF-e de uma venda e baixar DANFE e XML | `Fiscal/Nfe.casos.md` | rejeição não pode aparecer como emitida |
| TF2 | Balcão | cancelar uma NF-e dentro do prazo, lendo o prazo restante no modal | A2, A16, M13 | prazo visível no modal; sucesso sem cStat |
| TF3 | Balcão | emitir duas cartas de correção na mesma nota | A1 | a 2ª conclui (hoje trava) |
| TF4 | Fiscal | inutilizar uma faixa de 2 números com confirmação | A3 | existência da 2ª confirmação com a contagem |
| TF5 | Gráfica | emitir NFS-e de serviço gráfico com o ISS do município e baixar o PDF | A10–A12, M26 | prévia = emitido; DANFSE disponível |
| TF6 | Dono | conferir validade do certificado e enviar XMLs do mês ao contador | A6, M7 | sem número fictício; e-mail do contador real |
| TF7 | Balcão | entender uma rejeição forçada (ex.: 539) e corrigir sem chamar suporte | A14 | a tela diz o que fazer |

## 7. Ordem sugerida

1. Esconder o que mente: atalhos X/C do Cockpit (A4), SEFAZ fixa (A5), envio ao contador fictício (A6), contingência e RPS falsos da NFS-e (A8, A9). Pequeno, sem valor.
2. CC-e com sequência real (A1) e confirmação da inutilização (A3).
3. Tabela cStat/Sefin → leigo (A2, A13, A14), reaproveitando `sefaz-actions.ts`.
4. DANFSE com PDF e XML em toda nota (A12, M29) — 145 chamados de XML.
5. Tier 0 (§4): só com dupla prova e antes→depois para o [W].
