---
id: resources-js-pages-configuracoes-empresa-index-casos
casos: Configuração da empresa · /business/settings
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: o salvar é substituição total e mexe em margem e pontos; a tela nova não pode mudar valor gravado nem expor segredo.
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Configuração da empresa

> Thread `sistema/playbook/08`, F3-1 (Negócio) e F3-2 (Impostos · Produtos · Contatos). Derivados do `BusinessController` e da Blade `business/settings`
> (RUNBOOK-empresa, `empresa-parity.md`) — não do `Index.tsx`.
> Teste: [`tests/Feature/Configuracoes/EmpresaContratoTest.php`](../../../../../tests/Feature/Configuracoes/EmpresaContratoTest.php),
> lane `acessos-pest.yml` (MySQL). A Blade está travada em `EmpresaBaselineTest`.
>
> **Status:** ✅ passa (prova no manifesto G-7) · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

---

## UC-EMP-01 · Com a flag ligada, a tela abre em React sem segredo de e-mail/SMS · `[T0]`
- **Aceite:** Dado `business_settings.access`, a flag `useV2ConfiguracoesEmpresa` ligada e uma senha em `email_settings` ·
  Quando faço `GET /business/settings` como o browser faz · Então renderiza `Configuracoes/Empresa/Index` · E a senha não
  aparece na resposta. (Até a F3-5a o corpo não trazia `email_settings`; desde 2026-10-13 traz, sem os segredos — UC-EMP-12.)
- **Status: 🧪**

## UC-EMP-02 · Flag desligada ou `?classico=1` seguem na Blade
- **Aceite:** Dado a flag ligada · Quando abro `/business/settings?classico=1` · Então vejo a Blade · E com a flag desligada
  `/business/settings` também é a Blade.
- **Status: 🧪**

## UC-EMP-03 · O corpo é do negócio da sessão · `[T0]`
- **Aceite:** Dado o meu negócio e outro · Quando a tela carrega · Então o corpo traz o nome do meu negócio, nunca o do outro.
- **Status: 🧪**

## UC-EMP-04 · Salvar sem mexer não muda nada · `[dado]` `[valor]`
- **Por quê:** o salvar zera checkbox, `common_settings`, `enabled_modules`, atalhos e números que faltam.
- **Aceite:** Dado margem, desconto, pontos, checkboxes, `pos_settings`, módulos, rótulos, atalhos e e-mail/SMS gravados ·
  Quando devolvo o corpo convertido como o browser converte (FormData) · Então nenhuma dessas colunas muda · E trocando só o
  nome, só o nome muda.
- **Status: 🧪**

## UC-EMP-05 · Número do corpo volta igual pelo `num_uf` · `[valor]`
- **Aceite:** Dado os valores 0 · 0,25 · 1 · 1,5 · 25,5 · 99,99 · 1234,5 · 2500 · 25000 · 123456,7891 com precisão de moeda 0 ·
  Quando o corpo os formata · Então `num_uf` devolve o mesmo número · E zero nunca sai como `"0"` (o salvar trocaria por 1).
- **Status: 🧪**

## UC-EMP-06 · Editar Impostos, Produtos e Contatos grava só o que mudou · `[dado]`
- **Por quê:** as três abas mexem em campos soltos e em chaves de `common_settings`; desmarcar não pode apagar as vizinhas.
- **Aceite:** Dado o corpo da tela · Quando troco o nome do imposto 1, o prefixo do SKU, ligo prateleira, desligo marca e
  ponho limite de crédito padrão "2.000,50" e garantia · Então só esses mudam · E o limite fica gravado como foi digitado
  (como na Blade: o cadastro de contato o lê como sugestão) · E e-mail, margem e pontos ficam iguais.
- **Status: 🧪**

## UC-EMP-07 · Chave secreta de pagamento não vai para a tela · `[T0]`
- **Por quê:** `pos_settings` guarda `stripe_secret_key` e `razor_pay_key_secret`, e props do Inertia ficam no HTML.
  O salvar sobrescreve `pos_settings` inteiro, então tirar as chaves do corpo as apagaria.
- **Aceite:** Dado as duas chaves gravadas · Quando a tela carrega · Então nenhuma aparece na resposta (a chave pública
  aparece) · E salvar pela tela mantém as duas · E um envio com a chave vazia, como a Blade faz, ainda limpa.
- **Status: 🧪**

## UC-EMP-08 · Editar Vendas e Pagamento grava só o que mudou · `[dado]` `[valor]`
- **Por quê:** os checkboxes de Vendas e Pagamento vivem em `pos_settings`; na Blade, desmarcar remove a chave.
- **Aceite:** Dado `allow_overselling` ligado, uma chave Stripe secreta e cédulas gravadas · Quando a tela carrega · Então
  ela sabe que a chave secreta existe (`segredos_gravados`) sem receber o valor · E quando ponho desconto padrão "7,5",
  preço sem imposto, desligo vender sem estoque, ligo preço mínimo, arredondamento 0,05 e contagem em dinheiro e cartão ·
  Então o desconto grava 7,5 · E `allow_overselling` some de `pos_settings` · E cédulas e a chave secreta ficam iguais ·
  E as outras colunas não mudam.
- **Status: 🧪**

## UC-EMP-09 · Venda no PDV: balança e atalhos voltam iguais · `[dado]` `[estoque]`
- **Por quê:** a balança decide a quantidade lida do código de barras. A Blade grava o **índice** do seletor (0 = "1"
  dígito) e o `SellPosController` lê `índice + 1`; um seletor que gravasse o rótulo mudaria a quantidade de toda venda
  por balança.
- **Aceite:** Dado balança, atalhos e opções do PDV gravados · Quando devolvo o corpo sem mexer · Então balança, atalhos e
  `pos_settings` ficam iguais · E quando escolho "6" dígitos de SKU · Então grava `5` · E desmarcar uma opção que tem
  padrão (esconder rascunho) volta `0`, como na Blade.
- **Status: 🧪**

## UC-EMP-10 · Compras: a taxa de câmbio volta igual e grava o digitado · `[valor]`
- **Por quê:** a taxa converte o preço da compra em outra moeda, e o salvar a grava **crua** (sem `num_uf`). O campo é
  `type=number`, como na Blade, para chegar com ponto decimal.
- **Aceite:** Dado compra em outra moeda com taxa 5,125 · Quando devolvo o corpo sem mexer · Então taxa, moeda e as
  outras colunas ficam iguais · E quando digito "5.25" · Então grava 5,25 · E quando desligo "comprar em outra moeda" ·
  Então a moeda fica vazia e a taxa volta a 1, como na Blade.
- **Status: 🧪**

## UC-EMP-11 · Painel, Sistema e Prefixos voltam iguais · `[dado]`
- **Por quê:** `ref_no_prefixes` é gravado inteiro pelo objeto que chega; um prefixo editado não pode apagar os outros.
- **Aceite:** Dado tema, alerta de validade, linhas por tabela e dois prefixos gravados · Quando devolvo o corpo sem mexer ·
  Então nada muda · E quando troco o prefixo de compra · Então ele grava e o de devolução de venda continua.
- **Status: 🧪**

## UC-EMP-12 · E-mail e SMS: segredo não vai para a tela e só troca se digitado · `[T0]`
- **Por quê:** `email_settings` e `sms_settings` são gravados inteiros pelo objeto que chega. A senha do e-mail, o segredo
  do Nexmo, o token do Twilio e os valores de cabeçalho/parâmetro do SMS próprio (onde costuma ir o token da API) não podem
  ir para o HTML, e tirá-los do corpo não pode apagá-los.
- **Aceite:** Dado senha de e-mail, cabeçalho `Authorization` com token e segredo Nexmo gravados · Quando a tela carrega ·
  Então nenhum aparece na resposta e `segredos_gravados` diz quais existem · E salvar sem mexer mantém todos · E trocar o
  servidor e digitar outra senha muda só esses dois · E um envio com a senha vazia, como a Blade faz, ainda limpa.
- **Status: 🧪**

## UC-EMP-13 · Pontos de fidelidade e Módulos voltam iguais · `[valor]` `[dado]`
- **Por quê:** quatro campos de pontos passam por `num_uf` e decidem quantos pontos a venda rende
  (`floor(total / valor_por_ponto)`, `TransactionUtil.php:4694`) e quanto vale o resgate; `enabled_modules` é gravado
  pela lista que chega.
- **Aceite:** Dado pontos ligados com os dez campos preenchidos e dois módulos · Quando devolvo o corpo sem mexer · Então
  nada muda · E quando digito "2,5" no valor da venda para 1 ponto, troco o nome e troco um módulo · Então grava 2,5, o
  nome novo e a lista nova · E os outros valores de pontos ficam iguais.
- **Status: 🧪**

## UC-EMP-14 · Rótulos personalizados voltam iguais · `[dado]`
- **Por quê:** `custom_labels` é gravado inteiro e carrega, além dos nomes, o tipo e as opções de cada campo de produto
  (`product_cf_details`, opções separadas por quebra de linha — `product/create.blade.php` usa `explode(PHP_EOL, …)`) e as
  marcações "obrigatório" e "puxar do contato".
- **Aceite:** Dado nomes em vários grupos, um campo de produto do tipo lista com duas opções e duas marcações · Quando
  devolvo o corpo sem mexer · Então o objeto volta igual · E quando renomeio um campo, desmarco "obrigatório" e troco o tipo
  do campo de produto · Então só isso muda, e as opções e a outra marcação ficam.
- **Status: 🧪**

## UC-EMP-15 · Financeiro: ligar a régua de cobrança · `[dado]`
- **Por quê:** a régua D+1/D+5/D+15 (US-FIN-071, `ReguaCobrancaJob`) nasce desligada e só lia
  `common_settings['financeiro_regua_cobranca']`, sem tela para ligar. A chave mora no `common_settings`, que o salvar
  substitui inteiro — a aba tem de devolver as outras chaves como estão.
- **Aceite:** Dado a régua sem configuração · Então ela está desligada com 1, 5 e 15 · Quando ligo na aba Financeiro com
  "2, 7" e salvo · Então `ReguaCobrancaConfig::de()` (o que o job lê) diz ligada com 2 e 7, e as outras chaves de
  `common_settings` ficam · E na tela antiga a aba mostra "2, 7" e desmarcar desliga · E dia 0, acima de 365 ou repetido
  não vira etapa.
- **Aviso antes do vencimento (US-FIN-033, 2026-10-26):** "Dias antes do vencimento" nasce vazio (não avisa antes) ·
  Quando informo "3" e salvo · Então o job lê `dias_antes = [3]` · E a tela antiga mostra e regrava o campo, porque o
  salvar substitui o objeto da régua inteiro (sem o campo na Blade, salvar por ela apagaria o valor).
- **Também por WhatsApp (US-FIN-033 · US-RB-059, 2026-12-11):** "Também por WhatsApp" nasce desmarcado · Quando marco
  e salvo · Então o job lê `whatsapp = true` e avisa também pelo canal marcado "atende cobrança" · E a Blade mostra e
  regrava a opção, pelo mesmo motivo do `dias_antes`.
- **Enviar a cobrança ao emitir (US-RB-060, 2026-12-11):** "Enviar a cobrança ao emitir" nasce desmarcado · Quando marco
  e salvo · Então `ReguaCobrancaConfig::de()` diz `ao_emitir = true` e o boleto ou Pix emitido vai ao cliente
  (UC-COBENV) · Independe de ligar os lembretes · E a Blade mostra e regrava a opção.
- **Status: 🧪**

## UC-EMP-16 · Vendas: ligar a pesquisa depois da entrega e escolher a nota baixa · `[dado]`
- **Por quê:** a pesquisa de satisfação 2 dias depois da entrega (US-SELL-071) só roda para a empresa que ligou
  `common_settings.sells_pesquisa_entrega` (lido por `PesquisaEntregaConfig`), e até aqui nenhuma tela gravava a chave.
- **Aceite:** Dado a pesquisa desligada com nota padrão 2 · Quando marco o interruptor na aba Vendas e escolho 3 · Então a
  rotina lê ligada com nota 3, e as outras chaves de `common_settings` ficam · E quando desmarco · Então lê desligada e a
  nota 3 fica · E a Blade da aba Vendas desenha os mesmos dois campos.
- **Teste:** `tests/Feature/Configuracoes/EmpresaContratoTest.php` — `UC-EMP-16`.
- **Status: 🧪**

## UC-EMP-17 · App das lojas: ligar e desligar os ajustes do app · `[dado]` `[T0]`
- **Por quê:** os ajustes `pos_settings.app_*` (P2–P9 do app das lojas) só tinham tela na Blade
  (`settings_app_lojas.blade.php`, #9442). Chave, rótulo, ajuda e padrão moram em `AjustesDaEmpresa::CHAVES`; a aba mostra
  as de `na_tela` e tipo `bool`. Há ajuste com padrão ligado, então desmarcar tem de gravar desligado (a Blade manda
  hidden `0`), e o salvar substitui `pos_settings` inteiro — as outras chaves, inclusive os segredos, ficam.
- **Aceite:** Dado nenhum ajuste do app gravado · Quando a tela carrega · Então `app_lojas` traz as chaves `bool` de
  `na_tela` com o rótulo do serviço e o padrão (biometria ligada, assinatura desligada) · Quando desmarco a biometria e marco
  a assinatura e salvo · Então `AjustesDaEmpresa::paraEmpresa` lê biometria desligada e assinatura ligada · E a chave
  secreta do Stripe e as outras chaves de `pos_settings` ficam · E o `pos_settings` do cliente 99 não muda.
- **Teste:** `tests/Feature/Configuracoes/EmpresaContratoTest.php` — `UC-EMP-17`.
- **Status: 🧪**

## UC-EMP-18 · Ligada para todas as empresas; `?classico=1` segue na Blade
- **Por quê:** o cutover ([W] 2026-10-27) liga a tela pelo `$fallbackDefaults`, sem GrowthBook por empresa. Sem
  override nenhum a rota tem de abrir a tela React, e a Blade continua alcançável para rollback de uso.
  O link `/business/settings#pos` da barra lateral abre a aba Venda no PDV (a Blade chamava a aba de `pos`).
- **Aceite:** Dado `feature-flags.forced_on` vazio e GrowthBook fora · Quando abro `/business/settings` · Então o
  componente é `Configuracoes/Empresa/Index` · E `/business/settings?classico=1` é a Blade.
- **Teste:** `tests/Feature/Configuracoes/EmpresaContratoTest.php` — `UC-EMP-18`.
- **Status: 🧪**

## UC-EMP-19 · Venda: casas decimais do preço unitário · `[dado]`
- **Por quê:** nota de importação e item vendido por fração pedem unitário com mais de 2 casas ([W] 2026-12-14, "isso deve ser configurável por empresa"). O leiaute da NF-e aceita vUnCom de 0 a 10 casas; os totais ficam com 2.
- **Aceite:** Dado a aba Venda · Quando escolho "Casas decimais do preço unitário" entre 2 e 10 e salvo · Então `business.unit_price_precision` grava o número · E escolher "Como o valor (padrão)" grava vazio, e a empresa fica como antes. A Venda V3 e a nota seguem esse ajuste (UC-V425 em `Sells/CreateV3.casos.md`).
- **Teste:** `tests/Feature/Sells/CasasDecimaisPorEmpresaTest.php` — `UC-EMP-19`.
- **Status: 🧪**

## UC-EMP-20 · Vendas: rascunho baixa o insumo do adicional pelo cadastro atual · `[dado]` `[estoque]`
- **Por quê:** cada empresa escolhe quanto do insumo sai quando um rascunho antigo vira venda (decisão do dono, 2026-12-28). O efeito no estoque é o UC-MODIF-17.
- **Aceite:** Dado a chave ausente (a quantidade do dia, padrão) · Quando ligo e salvo · Então `pos_settings.insumo_adicional_pelo_cadastro` grava `1` e as outras chaves ficam · E desligar remove só ela · E a Blade também a desenha. Na tela React ela só aparece com o módulo Modificadores ligado.
- **Teste:** `tests/Feature/Configuracoes/EmpresaContratoTest.php` — `UC-EMP-20`.
- **Status: 🧪**

## UC-EMP-29 · Vender ou não a peça reservada
- **Persona:** dono da empresa
- **Por quê:** [W] 2026-12-28, "mostrar e avisar no PDV, sem bloquear. Isso deve ser configurado o default deve deixar passar".
- **Aceite:** Dado a aba Venda, ao lado de "Vender sem estoque" · Quando nada foi escolhido · Então "Vender peça reservada" aparece ligado e a venda só avisa · E desligar e salvar grava `pos_settings.bloquear_peca_reservada` e a venda passa a ser recusada (UC-SRES-02) · E salvar sem mexer deixa a chave e o resto da linha iguais, sem criar a chave onde não havia.
- **Teste:** `tests/Feature/Configuracoes/EmpresaContratoTest.php` — `UC-EMP-29`.
- **Status: 🧪**

## UC-EMP-30 · Depois de salvar, a sessão segue com os tipos do banco · `[dado]`
- **Por quê:** o formulário manda número como texto, e o salvar guardava esse texto na sessão. O Carbon 3 recusa texto em `addDays()`: quem salvava as configurações recebia erro 500 ao editar uma venda, até entrar de novo (visto em 2026-12-29, na empresa fictícia 98).
- **Aceite:** Dado uma venda no prazo · Quando salvo as configurações e, na mesma sessão, abro a edição dela · Então abre (200) · E a empresa da sessão é igual à linha do banco, valor e tipo, em todas as colunas. Dado uma sessão antiga com o prazo em texto · Então a venda no prazo abre, a vencida é recusada (422), a lista de transferências mostra "excluir" só dentro do prazo, e a validade dos pontos e a do lote (UC-EST-60) respondem como em número.
- **Teste:** `tests/Feature/Configuracoes/SessaoDaEmpresaAposSalvarTest.php` — `UC-EMP-30`.
- **Status: 🧪**

## Trilha do tempo
- 2026-12-29 · [W+C] UC-EMP-30 (a sessão depois de salvar). Só servidor: este PR não muda o `Index.tsx`. `last_run` 2026-12-28 → 2026-12-29 por run novo no CT 100: `EmpresaContratoTest`, `EmpresaBaselineTest` e `SessaoDaEmpresaAposSalvarTest` verdes, com o `Index.tsx` do `main` já sem "Imposto por item" e "Imposto padrão da venda" (#13545) e com "Vender peça reservada" (UC-EMP-29). O UC-EMP-19 (`CasasDecimaisPorEmpresaTest`) não entrou nesse run: conferido pelo diff, que não toca o campo dele.
- 2026-12-28 · [W+C] UC-EMP-20 (insumo do adicional no rascunho, aba Vendas). `last_run` 2026-12-14 → 2026-12-28 por conferência do diff, não por run: o `Index.tsx` só ganhou esse interruptor em "Regras da venda"; UC-EMP-01..19 não tocam nele.
- 2026-10-21 · [CL] UC-EMP-16 (pesquisa depois da entrega na aba Vendas). `last_run` 2026-10-13 → 2026-10-21 por conferência, não por run novo: o `Index.tsx` só ganhou o bloco da pesquisa dentro da aba Vendas; UC-EMP-01..14 seguem batendo com a tela.
- 2026-10-26 · [C] UC-EMP-17 (aba App das lojas, 18 de 18 abas da Blade). UC-EMP-01..16 sem mudança.
- 2026-10-27 · [C] UC-EMP-18 (cutover para todas as empresas, [W]). UC-EMP-02 passa a medir a Blade com a flag OFF explícita.
- 2026-12-03 · [W+C] `last_run` 2026-11-04 → 2026-12-03 por conferência do diff, não por run novo. O único commit na tela depois do `last_run` é o #10342 (merge em 05/11): troca o `PageHeader` + `ConfiguracoesSubNav` pelo `ConfiguracoesCabecalho` comum das 8 telas. Nenhum UC-EMP-01..18 descreve o cabeçalho; as "abas" dos UCs são as do corpo (rail), que não mudaram. A revalidação já tinha sido feita no PR, com a data da véspera do merge.
- 2026-12-11 · [W+C] `last_run` 2026-12-03 → 2026-12-11 por run novo: a aba Financeiro ganhou "Também por WhatsApp" (lote 1, #12253) e "Enviar a cobrança ao emitir" (lote 2, #12255) na régua de cobrança (UC-EMP-15). UC-EMP-15 e UC-EMP-01 verdes no CT 100 em 2026-12-11 (2 passed, 24 assertions); os demais UCs não tocam essa aba.
- 2026-12-14 · [W+C] UC-EMP-19 (casas decimais do preço unitário na aba Venda, PR #12342). `last_run` 2026-12-11 → 2026-12-14 por conferência do diff: o `Index.tsx` só ganhou esse campo, logo depois de "Casas decimais da quantidade"; UC-EMP-01..18 não tocam nele.
- 2026-12-28 · [W+C] saem "Imposto por item" e "Imposto padrão da venda"; a aba Impostos leva a Fiscal › Tributação (ADR ARQ-0008).
- 2026-12-28 · [W+C] UC-EMP-29 (vender ou não a peça reservada). `last_run` 2026-12-14 → 2026-12-28 por conferência do diff, não por run novo: neste PR o `Index.tsx` só ganhou esse interruptor, logo depois de "Vender sem estoque".
