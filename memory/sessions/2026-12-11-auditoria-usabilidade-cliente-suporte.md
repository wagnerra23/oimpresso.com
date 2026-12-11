---
date: "2026-12-11"
topic: "Auditoria de usabilidade do Cliente pelo ângulo 'o que gera pergunta ao suporte'"
authors: ["W", "C"]
outcomes:
  - "306 conversas reais de suporte (biz=1, inbound, 12 meses) filtradas pelas palavras do cadastro; temas contados por regex + leitura de amostra"
  - "Telas de Cliente (lista + drawer 760px, Create/Edit/Import/Grupos, Show/Ledger/Map) e autosave do Crm auditados: 17 achados A, com arquivo:linha"
  - "Limite de crédito do drawer nunca é gravado, mas a tela diz 'Salvo' (conferido)"
  - "5 riscos de VALOR (Tier 0) — não corrigidos, aguardam dupla prova + antes→depois"
---

# Auditoria de usabilidade do Cliente — "não gerar pergunta ao suporte" — 2026-12-11

Pedido do [W]: auditoria de usabilidade dos módulos do núcleo, uma sessão por módulo, com o foco em
não gerar pergunta ao suporte. Modelo: auditoria do Financeiro do mesmo dia.

Código auditado: `origin/main` em `bb76769ab9`, só leitura. Nada foi editado.

## TL;DR

- Limite de crédito do drawer nunca grava, mas a tela diz "Salvo"; `bloqueado` não barra venda; extrato da tela antiga do cliente nunca carrega; CPF inválido é gravado pelo autosave.
- Particularidades BR: drawer sem IE/contribuinte/consumidor final e sem código IBGE do município (NF-e rejeita).
- 5 riscos de valor (Tier 0) não corrigidos; o parse do limite vira 100× quando a gravação for consertada.

## 1. Método

| Lado | Fonte | Como |
|---|---|---|
| Chamados | `messages` + `conversations` do WhatsApp de suporte (biz=1), inbound, últimos 12 meses | regex (cliente, cadastr, CPF, CNPJ, endereço, CEP, duplicado, limite, crédito, fornecedor) → 1.304 mensagens / 306 conversas → temas por regex refinado + leitura de amostra por tema |
| Telas | `resources/js/Pages/Cliente/**` + `Modules/Crm/Http/Controllers/Cliente*Controller.php` + `ContactController`, `StoreContactRequest`, `TransactionUtil` (limite na venda) | 3 revisores em paralelo (drawer+autosave · Create/Edit/Import · Show/Ledger/Map/crédito), rubrica: jargão, erro sem instrução, autosave mudo, formato BR, aba que some, só visual, inventado, valor |

Persona: Larissa (`memory/clientes/rota-livre/personas/larissa.yml`) — cadastra cliente com CPF em
≤30s, busca cliente recorrente 5×/dia, quer ver saldo em 1 clique.

**Limitações:**
- Os chamados são quase todos do **Delphi legado** (só 6 das 306 conversas citam navegador/site/sistema
  novo). Dizem quais dúvidas a tela nova precisa evitar, não medem defeito da web.
- A contagem por tema é por regex sobre o texto da conversa, com falso-positivo ("crédito" de cartão,
  "duplicada" de nota). Os números abaixo são de regex **refinado** e conferido por amostra — ordem
  de grandeza, não censo.
- O export bruto (com PII) ficou só no scratchpad temporário da sessão, nunca no git.

## 2. O que gera chamado hoje (temas do cadastro)

| Tema | Conversas | Exemplo do tipo de dúvida (parafraseado) | Tela web correspondente |
|---|---|---|---|
| Cliente/cadastro "não aparece", não acho | 13 | "cadastrei e não aparece pra mim na venda" | Lista · busca · aba Clientes |
| Permissão para cadastrar/editar cliente | 12 | "o usuário do faturamento não consegue cadastrar cliente" | (permissões) |
| Fornecedor (cadastro) | 9 | cadastro de fornecedor para compra/devolução | Create com tipo Fornecedor |
| CEP não puxa / endereço errado | 8 | "no programa antigo eu puxava o CEP" | drawer › Endereço · Create |
| IE / isento / contribuinte trava a NF | 8 | "deu erro de IE do cliente, fiz no CPF" | Dados fiscais |
| Limite / bloqueio de crédito | 5 | "preciso liberar um cliente" | Comercial (limite, bloqueado) |
| Duplicado | 4 | "ficou como duplicada" | (não existe mescla) |
| Crédito/saldo do cliente | 4 | "lançava crédito pro cliente e não aparece mais" | Show › Extrato |
| Dados da Receita / consulta CNPJ | 3 | "o cadastro só trouxe o que tem no cartão CNPJ" | Lookup CNPJ |
| Exportar / listar clientes | 3 | "exportar a base de clientes para o Excel" | Lista |

## 3. Cruzamento chamado × tela — onde a tela nova repete a dúvida antiga

| Tema | O que a tela web faz hoje | Sev. |
|---|---|---|
| Limite/bloqueio | O limite digitado no drawer **nunca é gravado**: a tela manda `limite_credito`/`prazo_padrao_dias`, o `comercial()` valida `credit_limit`/`pay_term_number` direto de `$request->all()` sem traduzir; o campo é descartado, `update([])` responde 200 e aparece "Salvo" (`_drawer/ComercialTab.tsx:320` × `ClienteAutosaveController.php:452-485`). **Conferido** | A |
| Limite/bloqueio | O `bloqueado` é só cadastro: **nenhuma venda checa** (zero ocorrência em `SellPosController`/`TransactionUtil`). "Bloqueei e o caixa vendeu". **Conferido** | A |
| Limite/bloqueio | A checagem de limite na venda soma só vendas finais e ignora saldo de abertura (`TransactionUtil.php:4220-4231`) — quem deve "de antes do sistema" passa do limite | A (revisor) |
| Saldo do cliente | Na Show (flag `cliente_index` desligada), a aba padrão **Extrato fica em esqueleto para sempre**: o `Show` não passa `ledger` e o `LedgerTab` não busca sozinho (`Show.tsx:261-266`, `LedgerTab.tsx:322`). **Conferido** | A |
| Saldo do cliente | Três "saldos": card "A receber" (`total_invoice - invoice_paid`, sem abertura/devolução, `ContactController.php:2350-2356`), "Saldo abertura" bruto, e o saldo do extrato. Sinal sem rótulo (deve × crédito) | A (revisor) |
| Duplicado | Não existe mesclar. No cadastro clássico (Create) o CPF/CNPJ duplicado **entra calado** (`StoreContactRequest.php:58` só valida dígito). No drawer há aviso bom, mas compara o texto mascarado: cadastro antigo só com dígitos não é detectado (`ClienteAutosaveController.php:268-271`) | A |
| CPF inválido / IE trava NF | No drawer o autosave do documento sai em 800ms sem olhar o erro local, e a checagem mod 11 do servidor lê `$request->input('tax_number')` enquanto a tradução `doc→tax_number` foi feita numa cópia (`$input`) — **CPF inválido é gravado** e a NF é recusada depois (`IdentificacaoTab.tsx:739` × `ClienteAutosaveController.php:218-248`). **Conferido** | A |
| CEP não puxa | Drawer busca CEP. No Create clássico só o CNPJ traz endereço; PF não tem busca por CEP (`_form/ClienteForm.tsx:203-210`) — estoura os 30s | M |
| "Cadastrei e não aparece" | Rascunho do drawer já nasce com o papel (UC-CIDX-36 corrigido). Mas a importação redireciona pela tipo do **último** contato importado e pode cair na lista de fornecedores (`ContactController.php:3330`) | M |
| Exportar/importar | Import: o primeiro erro cancela o lote inteiro e cita uma linha só, em inglês (`ContactController.php:3128-3133, 3203-3283`); modelo sem coluna de CPF/CNPJ/IE | A |

## 4. Riscos de VALOR (Tier 0 — regra mestre de cálculo)

Não corrigidos. Exigem dupla prova + tabela antes→depois + aprovação [W].

| # | Onde | O que acontece | Conferido |
|---|---|---|---|
| V1 | `_drawer/ComercialTab.tsx:90,318` (`toNumberOrNull`) | `parseInt(v.replace(/\D/g,''))`: "1.500,50" vira 150050 — 100× o valor. Hoje escondido pelo bug de gravação acima; **consertar o nome do campo sem consertar o parse passa a gravar limites 100× maiores**. Os dois vão no mesmo PR | sim |
| V2 | `ContactController.php:3224,3232,3306` (import) | Saldo inicial e limite da planilha vão crus; `createOpeningBalanceTransaction(..., false)` pula o `num_uf` — "1.234,56" entra errado | pelo revisor (trecho citado) |
| V3 | `TransactionUtil.php:4220-4231` | Limite de crédito na venda ignora saldo de abertura | pelo revisor |
| V4 | `_show/AddDiscountModal.tsx:46-50,162` | `type="number"` + `Number()`: "1.234,56" vira vazio e o erro diz "maior que zero" | pelo revisor |
| V5 | `ComercialTab.tsx:95-99` (`toPctOrNull`) | troca só a 1ª vírgula; "1.000,5" vira NaN e some sem aviso (percentual, risco baixo) | sim |

## 5. Informação inventada exibida como real

- `Modules/Crm/Http/Controllers/ClienteIaController.php:166-171,233` — se a resposta da IA vem mal
  formada, a aba IA mostra em produção um resultado fixo (`fixtureSegmento`: tags "novo, potencial",
  segmento "varejo") como se fosse análise. **Conferido.** O resumo fixo também diz "Sem saldo em
  aberto" (`:575-583`, hoje só em modo mock).
- `_show/RiscoClienteCard.tsx:63-64,77-122` — o payload da Show não envia `last_purchase_at` nem
  `created_at`; 3 dos 8 sinais nunca disparam e cliente parada há um ano aparece "Saudável" (revisor).

## 6. Achados A (consolidado)

| # | Onde | Pergunta provável ao suporte | Sugestão |
|---|---|---|---|
| A1 | Limite não grava (§3) | "Pus limite de 2 mil, apareceu Salvo e na venda está sem limite" | traduzir os nomes no `comercial()` como em `identificacao()`, junto com V1 |
| A2 | `bloqueado` sem efeito na venda | "Bloqueei a cliente e o caixa vendeu pra ela" | barrar/avisar no `SellPosController` com o motivo |
| A3 | Show não tem ação Bloquear/Limite nem mostra limite (`Show.tsx:181-207`) | "Como bloqueio a cliente? Onde vejo o limite?" | card "Limite · Disponível" + ação no header |
| A4 | Extrato eterno na Show | "O extrato fica carregando e nunca aparece" | buscar via defer/AJAX como o `PaymentsTab` |
| A5 | Três saldos | "No card deve X, no extrato deve Y" | uma fonte de saldo, com rótulo deve/crédito |
| A6 | Limite na venda ignora abertura (V3) | "Pus limite e ela comprou devendo" | incluir abertura e devoluções |
| A7 | CPF inválido gravado pelo autosave | "Salvou CPF errado e a nota foi recusada" | validar `$input` no `after()`; não disparar autosave com erro local |
| A8 | Duplicado calado no Create | "Tem a mesma cliente duas vezes" | aviso com link para a ficha existente, normalizando dígitos |
| A9 | Não há mesclar | "Onde junto cadastro repetido?" | criar a função (ou, no mínimo, A8) |
| A10 | Create com erro de servidor não mostra nada (`ContactController.php:2234` devolve `errors.msg`, `ClienteForm` só exibe erro por campo) | "Cliquei em Salvar e nada aconteceu" | alerta no topo com o que fazer |
| A11 | Import cancela tudo no 1º erro | "Importei 300 e não entrou nenhum" | relatório por linha, importar as boas |
| A12 | Import de saldo sem conversão (V2) | "Entrou outro valor de saldo" | `num_uf` nos dois campos |
| A13 | Parse do limite 100× (V1) | (aparece quando A1 for corrigido) | parser BR 2 casas |
| A14 | IA mostra resultado fixo como real | "A IA disse 'novo' para cliente de 5 anos" | "A IA não conseguiu analisar agora" |
| A15 | Card de risco com sinais faltando | "Diz saudável mas não compra há um ano" | enviar os campos ou ocultar o card |
| A16 | Duplicado no drawer não pega cadastro antigo sem máscara | "Não avisou que já existia" | comparar por dígitos |
| A17 | Desconto recusa "1.234,56" (V4) | "Digitei o valor e diz que é zero" | parser pt-BR |

## 7. Achados M/B (resumo)

- **Jargão/inglês:** "mod 11 falhou" (`ClienteAutosaveController.php:248`, `StoreContactRequest.php:115`);
  `:attribute` em inglês e sem acento (`:815-831`); "Tax number (legado UPOS)" (`ClienteForm.tsx:129-135`);
  tipo "customer/supplier/both" cru na Show (`Show.tsx:161-163`); "Saldo abertura" sem dica; "Flags",
  "Indicador IE (NFe)" (`DadosFiscaisBRSection.tsx:423,515,562`); SEFAZ/certificado A1/homologação no
  lookup de IE (`ClienteLookupController.php:128,157-160`); mensagens do import em inglês.
- **Erro sem instrução:** autosave mostra "Erro 422 ao salvar" porque procura a chave PT e o servidor
  devolve a canônica (`IdentificacaoTab.tsx:199` e demais abas); `alert()` "contate suporte"
  (`Index.tsx:718,769`); CEP não encontrado sem "preencha à mão" (`ClienteLookupController.php:66,86`);
  BrasilAPI 404 cru (`DadosFiscaisBRSection.tsx:395-410`).
- **Formato BR / rótulo:** placeholder "0" com dica "vazio = sem limite" (`ComercialTab.tsx:313`);
  celular/telefone/CEP sem máscara no Create; endereço num campo só; limite exibido "1000.0000" no Edit
  (`Edit.tsx:102`); PF nasce "Contribuinte ICMS" (`Create.tsx:85`); título "Novo cliente" fixo ao
  escolher Fornecedor (`Create.tsx:50-57`); seção Financeiro some para fornecedor.
- **Aba/estado:** abas "Assinaturas" e "Pontos" sempre visíveis (`Show.tsx:132-133`); estados vazios sem
  próxima ação (lista com filtro, Pagamentos, Mapa pedindo latitude/longitude).

## 8. O que já está bem (não mexer)

- Drawer: autosave por campo com "Salvando…/Salvo/erro" e reversão; CPF/CNPJ duplicado com mensagem
  clara inclusive para arquivado ("Restaure o cadastro existente…").
- Validação local de CPF/CNPJ com texto humano; CEP aceita hífen; número aceita "s/n".
- Excluir/desativar na lista com toast e Desfazer; filtro "Em débito" e KPI "com saldo" vêm de dado real.
- Create: máscara de CPF/CNPJ, busca CNPJ preenche endereço; `num_uf` entende "1.234,56" no cadastro.
- Limite de crédito na venda (quando gravado) bloqueia preservando o carrinho e mostra o limite.

## 9-A. Lente própria: particularidades brasileiras

Pedido do [W] ("Brasil tem particularidades"), avaliado à parte. Coluna "BR?" = o problema só existe
por regra/costume brasileiro. Conferido por grep no `origin/main`, exceto onde marcado.

| Tema | O que a tela faz | BR? | Sev. | O que o usuário brasileiro esperaria |
|---|---|---|---|---|
| CPF × CNPJ, dígito | Máscara e validação local boas nos dois caminhos. No drawer o autosave grava CPF inválido (A7) e grava **com máscara**, então duplicado de cadastro antigo sem máscara passa (A16) | sim | A | colar com ou sem pontos e dar no mesmo; inválido nunca grava; "CPF já cadastrado em Fulano" com link |
| PF × PJ | Drawer novo abre em Pessoa jurídica (T5); balcão de varejo é quase sempre CPF | sim | M | abrir em PF, ou decidir pelo nº de dígitos digitados (11 = PF, 14 = PJ) |
| IE / isento / contribuinte / consumidor final | Existem **só no Create/Edit clássico** (`Create.tsx:82-85`); o drawer 760px — o caminho do dia a dia — não tem `indicador_ie`, `contribuinte` nem `consumidor_final` (zero ocorrência em `_drawer/`). E o clássico nasce PF **contribuinte ICMS = sim** (`Create.tsx:85`) | sim | A | escolher "Consumidor final / Contribuinte / Isento" em linguagem simples, padrão consumidor final para PF; é exatamente o tema "erro de IE trava a nota" do suporte (8 conversas) |
| CEP → endereço, município IBGE | Drawer busca CEP e separa logradouro/número/bairro/cidade/UF. Mas o servidor aceita `city_code` (IBGE, `ClienteAutosaveController.php:356-386`) e a aba Endereço **nunca envia** (zero `city_code` em `EnderecoTab.tsx`), nem o lookup de CEP devolve o código | sim | A | a NF-e exige o código do município; deveria vir do CEP sem a pessoa ver. Sem ele a nota cai em rejeição e vira chamado "erro de município". Create clássico: endereço num campo só e sem busca por CEP para PF (M) |
| Telefone com DDD / WhatsApp | Drawer usa `maskTel` "(00) 0 0000-0000" e tem canal preferido WhatsApp. Create clássico sem máscara (M) | sim | M | um campo "WhatsApp" com DDD, botão para abrir a conversa; mesmo formato nos dois caminhos |
| Crediário / fiado e limite | Limite não grava (A1), parse 100× (V1), bloqueio sem efeito na venda (A2), saldo com 3 números e sem "deve/crédito" (A5). "Crediário" só aparece como rótulo de forma de pagamento personalizada (`PaymentsTab.tsx:63`) | sim (fiado/caderneta é costume do varejo BR) | A | "Fiado: deve R$ X · limite R$ Y · disponível R$ Z" no cliente e na venda; venda acima do limite pede senha do dono, não some |
| LGPD — consentimento | O modelo tem `whatsapp_consent`/`email_consent` (`Contact.php:245-258`) e os envios respeitam, mas **nenhuma tela de Cliente mostra ou edita** o consentimento (zero ocorrência de `consent` em `Pages/Cliente`). CPF/CNPJ chega mascarado na Show (bom) | sim (LGPD Art. 7º, I e Art. 8º) | M | "Aceita receber WhatsApp/e-mail? Sim/Não" no contato, com data; quando o cliente pede para sair, um clique |
| LGPD — quem vê o quê | Auditoria do cadastro existe (aba Auditoria); visibilidade por permissão segue a Camada 3. Não auditei perfis | sim | — | (não medido) |
| Nome fantasia × razão social | Drawer: "Razão social" quando PJ e campo fantasia; lookup CNPJ preenche os dois. No Create clássico convivem `supplier_business_name` e `nome_fantasia` (`Create.tsx:65,83`) — dois campos para a mesma ideia | sim | M | mostrar o fantasia na lista e na venda (é como o lojista conhece), a razão social só na nota |

**Leitura:** as particularidades BR mais caras não são de máscara (essa parte está boa no drawer) — são as
**fiscais escondidas** (IE/consumidor final ausentes no drawer, município IBGE nunca preenchido) e o **fiado**
(limite que não grava nem bloqueia). As duas fiscais entram na ordem de conserto logo depois do valor.

## 9. Ordem proposta de conserto (por chamados evitados)

1. **Valor + limite que não grava** (A1 com V1 no mesmo PR; depois V2, V3, V4) — Tier 0, dupla prova.
2. **Bloqueio de verdade**: venda respeita `bloqueado`, ação Bloquear/Limite e card Limite·Disponível (A2, A3) — tema "liberar cliente".
3. **Saldo em 1 clique**: extrato carrega, um saldo só, rótulo deve/crédito (A4, A5).
4. **Fiscal BR no drawer**: IE/contribuinte/consumidor final na Identificação e `city_code` IBGE vindo do CEP (§9-A).
5. **Documento certo**: CPF inválido não grava, duplicado avisa por dígitos nos dois caminhos (A7, A8, A16) — tema IE/CPF que trava NF.
6. **Esconder o inventado** (A14, A15) — barato.
7. **Import honesto** (A11, modelo com CPF/IE, mensagens PT) e mesclar (A9).
8. Jargão e mensagens (§7), por tela.

## 10. Tarefas a medir no robô de usabilidade

`memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md` — a T5 já mede cadastro com CPF+CEP.
Propostas (tenant 98, nunca biz=4):

| Tarefa | Passos | Prova de conclusão |
|---|---|---|
| T5 (estender) | digitar CPF com pontos **inválido** → corrigir → salvar | servidor recusa o inválido; grava só o válido |
| T7 limite e bloqueio | abrir cliente → limite "1.500,50" → bloquear → tentar vender | `credit_limit` = 1500.50 no banco; venda barrada com motivo |
| T8 quanto deve | achar cliente recorrente pela busca → ver saldo em 1 clique | o número visto = saldo do extrato |
| T9 duplicado | cadastrar CPF já existente (gravado sem máscara) | aviso com link para a ficha |
