---
id: resources-js-pages-seguranca-index-casos
casos: Segurança da empresa · /seguranca
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é onde a empresa decide quem entra; uma regra errada tranca a equipe ou deixa entrar quem não devia.
owner: wagner
last_run: "2026-12-28"
---

# Casos de Uso & Aceite — Segurança

> Testes: [`SegurancaDaEmpresaTest.php`](../../../../tests/Feature/Users/SegurancaDaEmpresaTest.php), [`RegrasPorEmpresaTest.php`](../../../../tests/Feature/Users/RegrasPorEmpresaTest.php), [`GovernancaDeAcessoTest.php`](../../../../tests/Feature/Users/GovernancaDeAcessoTest.php) e [`LojaELeituraContratoTest.php`](../../../../tests/Feature/Users/LojaELeituraContratoTest.php), lane `acessos-pest.yml` (MySQL).
> **Status:** ✅ passa · 🧪 teste cita o UC (veredito do CI) · ⬜ não verificado · ❌ quebrou.

## UC-SEGU-01 · Só o administrador abre, e as regras são da empresa dele · `[T0]`
- **Aceite:** Dado quem não é administrador · Quando abre ou grava em `/seguranca` · Então recebe 403 · E a regra salva numa empresa não muda a outra.
- **Status: 🧪**

## UC-SEGU-02 · Exigir o segundo fator de todos ou de algumas funções
- **Aceite:** Dado a regra ligada para uma função · Quando alguém dela entra · Então configura ou digita o código antes de usar o sistema · E quem é de outra função entra como sempre.
- **Status: 🧪**

## UC-SEGU-03 · Horário e rede valem para a equipe, nunca para o administrador
- **Aceite:** Dado segunda a sexta, das 8h às 18h, só na rede da empresa · Quando alguém da equipe está fora disso · Então não entra e quem estava dentro sai · E o administrador entra de qualquer lugar.
- **Status: 🧪**

## UC-SEGU-04 · A prévia mostra quem ficaria de fora antes de ligar
- **Aceite:** Dado alguém que entrou de outra rede nos últimos 30 dias · Quando confiro a regra · Então o nome aparece com quantas entradas.
- **Status: 🧪**

## UC-SEGU-05 · Acesso com data para acabar
- **Aceite:** Dado uma data · Quando ela passa · Então a pessoa não entra e a sessão aberta sai · E a única conta de administrador não recebe data.
- **Status: 🧪**

## UC-SEGU-06 · Ver quem está conectado e encerrar · `[T0]`
- **Aceite:** Dado uma conexão da empresa · Quando encerro · Então ela pede para entrar de novo no clique seguinte · E conexão de outra empresa responde 404.
- **Status: 🧪**

## UC-SEGU-07 · Histórico de entradas e recusas
- **Aceite:** Dado uma senha errada e uma entrada · Quando filtro ou baixo a planilha · Então vejo as duas, sem a senha digitada · E a exportação fica registrada.
- **Status: 🧪**

## UC-SEGU-08 · Avisar o que é fora do comum
- **Aceite:** Dado cinco recusas, uma entrada de madrugada e uma rede nova · Quando abro Entradas · Então vejo os três avisos.
- **Status: 🧪**

## UC-SEGU-09 · Nota de segurança
- **Aceite:** Dado o administrador sem segundo fator · Quando ele liga · Então a nota sobe.
- **Status: 🧪**

## UC-SEGU-10 · Regra de senha da empresa
- **Aceite:** Dado mínimo de 12, sem repetir as 3 últimas e validade de 90 dias · Quando alguém troca a senha · Então curta e repetida são recusadas · E depois de 90 dias o sistema pede outra.
- **Status: 🧪**

## UC-SEGU-11 · Quem pode o quê · `[T0]`
- **Aceite:** Dado uma pessoa · Quando pergunto o que ela pode · Então vejo as funções, as lojas e as permissões com o nome do formulário · E ao perguntar por uma permissão vejo quem tem e por qual função · E a planilha fica registrada · E pessoa de outra empresa responde 404.
- **Status: 🧪**

## UC-SEGU-12 · Ver quando o suporte entrou e autorizar cada entrada · `[T0]`
- **Aceite:** Dado uma entrada do suporte com motivo · Quando abro a aba Suporte · Então vejo quem, quando, como quem e por quê, só da minha empresa · E com "só depois que eu autorizar" ligado, o suporte recebe recusa até eu liberar por um prazo, e quem está dentro sai quando encerro · E quem entrou pelo suporte não libera a si mesmo · E, com a regra desligada, tudo segue como antes.
- **Status: 🧪**

## UC-SEGU-13 · Pedir e baixar todos os dados da empresa · `[T0]`
- **Aceite:** Dado a função ligada na plataforma · Quando peço a cópia com a minha senha · Então ela é feita em segundo plano, aparece pronta, baixa só para administrador da mesma empresa, some quando vence, e pedido e download ficam na auditoria · E senha errada, quarta cópia no dia, outra empresa e quem entrou pelo suporte são recusados · E desligada, a rota responde 404 e a aba não aparece.
- **Status: 🧪**

## UC-SEGU-14 · Bloquear conta sem uso
- **Aceite:** Dado o limite de 30 dias · Quando alguém tenta entrar 40 dias depois do último uso · Então é barrado com o motivo · E o administrador vê a conta marcada, libera e a pessoa entra · E administrador, conta sem histórico e limite zero seguem entrando.
- **Status: 🧪**

## UC-SEGU-15 · Ligar uma conferência vendo antes quem muda · `[T0]`
- **Aceite:** Dado as conferências desligadas · Quando abro Regras e peço "Conferir quem mudaria" · Então vejo cada pessoa e o que ela deixa de ver ou de dar · E ao ligar, a regra vale só na minha empresa, na tela e na API, e fica na auditoria.
- **Status: 🧪**

## UC-SEGU-16 · Aviso de entrada de lugar novo
- **Aceite:** Dado a regra ligada · Quando alguém entra de um aparelho e uma rede que a conta não conhece · Então a própria pessoa recebe um e-mail com o aparelho, a hora e a rede · E a primeira entrada da conta e lugar conhecido não avisam · E desligada, ninguém recebe.
- **Status: 🧪**

## UC-SEGU-17 · Senha errada conta por conta, não por endereço · `[T0]`
- **Aceite:** Dado várias senhas erradas na mesma conta, pela tela e pelo aplicativo · Quando passa do limite · Então a conta espera, em qualquer grafia do usuário · E as outras contas da mesma rede seguem entrando.
- **Status: 🧪**

## UC-SEGU-18 · Substituto temporário nas férias · `[T0]`
- **Aceite:** Dado uma pessoa de férias · Quando defino quem cobre e até quando · Então o substituto pode também o que ela pode, nas lojas dela, até a data, sem mudar a função de ninguém · E administrador não é substituído, o prazo vai até 90 dias e pessoa de outra empresa responde 404 · E começo e fim ficam na auditoria.
- **Status: 🧪**

## UC-SEGU-19 · Revisar os acessos e assinar · `[T0]`
- **Aceite:** Dado uma revisão aberta · Quando decido sobre cada pessoa e fecho · Então fica guardado quem fechou e quando, a planilha sai com as decisões, e mudança feita depois aparece como "Mudou depois de fechada" · E com gente sem decisão ela não fecha · E outra empresa não vê nem baixa.
- **Status: 🧪**

## UC-SEGU-20 · Tarefas que convém separar
- **Aceite:** Dado alguém que cadastra fornecedor e paga conta · Quando abro Revisão ou salvo uma função assim · Então vejo o aviso com o risco · E nada é bloqueado.
- **Status: 🧪**

## UC-SEGU-21 · Função mais enxuta pelo uso
- **Aceite:** Dado a regra `contar_uso` ligada e 30 dias de uso contado · Quando abro Revisão · Então vejo as áreas liberadas em cada função que ninguém dela usou em 60 dias · E antes de 30 dias a tela diz que ainda está contando · E desligada, nada é gravado.
- **Status: 🧪**

## UC-SEGU-22 · Passar a empresa para outro dono · `[T0]`
- **Aceite:** Dado o dono da conta · Quando escolhe um administrador ativo e digita a senha · Então ele vira o dono, com registro na auditoria · E quem não é dono, senha errada, pessoa sem função de administrador e quem entrou pelo suporte são recusados.
- **Status: 🧪**

## UC-SEGU-23 · Levar as funções para outra empresa · `[T0]`
- **Aceite:** Dado o arquivo baixado numa empresa · Quando o administrador da outra envia · Então vê o que seria criado e só cria ao confirmar · E função com o mesmo nome fica como está, loja e tabela de preço não vão, e permissão que a empresa não oferece não entra.
- **Status: 🧪**

## UC-SEGU-24 · Trazer de volta o que foi excluído · `[T0]`
- **Aceite:** Dado um cadastro excluído há menos de 90 dias · Quando aperto "Trazer de volta" · Então ele volta, com registro · E usuário volta sem entrar no sistema · E o de outra empresa responde 404.
- **Status: 🧪**

## UC-SEGU-25 · Pedir a senha de novo nas telas sensíveis
- **Aceite:** Dado a regra ligada · Quando abro usuários, funções, segurança ou credenciais · Então o sistema pede a senha e volta para onde eu ia, e não pede de novo por 15 minutos · E desligada, nada muda.
- **Status: 🧪**

## UC-SEGU-26 · Registrar quem abriu cadastro · `[T0]`
- **Aceite:** Dado a regra ligada · Quando alguém abre um cliente · Então a aba Cadastros mostra quem, qual e quando, uma vez a cada 5 minutos · E desligada, nada é gravado.
- **Status: 🧪**

## UC-SEGU-27 · Auditoria que não se mexe sem aparecer
- **Aceite:** Dado as linhas seladas toda noite · Quando alguém muda ou apaga uma direto no banco · Então `auditoria conferir` aponta o trecho e a diferença, e todo domingo a conferência roda sozinha e avisa a plataforma · E marcar que algo foi desfeito, que é do sistema, não conta como mudança · E apagar os dados de uma pessoa a pedido tira o conteúdo da linha, deixa quem mexeu e quando, e a conferência segue fechando; trecho que já não fechava continua acusando, e trecho que falta no meio também · E a lista dos selos fica também fora do banco e na cópia de segurança: trecho que sai do banco inteiro, com o selo, aparece por ela, e também o que cobre outra quantidade de linhas ou se diz refeito sem o sistema ter refeito · E se o arquivo some, a conferência avisa · E depois de restaurar uma cópia do banco, `auditoria banco-voltou --motivo="…"` registra o ocorrido e a conferência volta a valer.
- **Status: 🧪**

## UC-SEGU-28 · Auditoria antiga em arquivo
- **Aceite:** Dado um prazo definido na plataforma · Quando ele passa · Então o trecho vai para um arquivo compactado fora da pasta pública, relido e contado antes de sair do banco · E a conferência refaz a conta dele pelo arquivo: trecho marcado como arquivado sem o arquivo aparece · E sem prazo definido nada sai.
- **Status: 🧪**

## UC-SEGU-29 · Cada um só na sua loja · `[T0]`
- **Aceite:** Dado a regra ligada e alguém de uma loja só · Quando abre, grava ou apaga venda, compra, despesa, ajuste, devolução ou pagamento de outra loja, pela tela ou pelo endereço · Então é recusado, e na loja dele tudo segue · E transferência entre a loja dele e outra abre · E antes de ligar vejo quem lançou em outra loja nos últimos 30 dias · E desligada, nada muda.
- **Status: 🧪**

## UC-SEGU-30 · Saber se o endereço de rede chega certo
- **Aceite:** Dado o histórico de entradas · Quando o dono da plataforma roda `php artisan acesso:conferir` · Então lê se os endereços são de cada pessoa ou do intermediário da hospedagem, antes de ligar rede permitida · E nada é gravado.
- **Status: 🧪**

## UC-SEGU-34 · A loja da pessoa nas listas, nas somas e na API · `[T0]`
- **Aceite:** Dado a regra "Cada um só na sua loja" ligada e alguém de uma loja só · Quando abre a lista de vendas, a ficha do cliente, o histórico da venda, os pagamentos, os totais do início ou o relatório do vendedor · Então vê e soma só a loja dele · E mudar a situação da compra de outra loja é recusado, mesmo com o número no corpo do pedido · E na API a venda, a despesa, o caixa e o lucro seguem a mesma loja · E o balanço, o caixa do dia, o saldo dos contatos e todo endereço que leva o número de uma venda, compra ou ordem seguem também, inclusive a ordem da oficina e a da gráfica, a nota, a cotação e o turno do caixa, na tela e no aplicativo · E as listas e os totais do Fiscal, o caixa do turno, o quadro da oficina, as listas, a agenda, o dia da equipe, a atenção do dia e o painel da gráfica, o quadro e a fila da produção e o painel do aplicativo mostram só a loja dele · E a visita, o chamado, o serviço de terceiro e a etapa de produção seguem a ordem deles, também quando o número vem no corpo do pedido · E o próximo número da nota continua contando a empresa toda · E o SPED, o DAS e o pacote do contador, que são da empresa inteira, não abrem para ele, e antes de ligar vejo quem perde · E desligada, ou com acesso a todas as lojas, nada muda, menos na venda e na despesa abertas pela API, que seguem a loja da pessoa com a regra ligada ou não (UC-CONN-48).
- **Status: 🧪**

## UC-SEGU-35 · Liberar loja para outra pessoa · `[T0]`
- **Aceite:** Dado a regra ligada · Quando alguém libera para um colega uma loja que ele mesmo não acessa, na tela ou no cadastro pela API · Então é recusado com o motivo · E a loja que o colega já tinha pode voltar igual no formulário · E o administrador libera qualquer uma.
- **Status: 🧪**

## UC-SEGU-36 · Não juntar na mesma função tarefas que convém separar
- **Aceite:** Dado a regra ligada · Quando alguém cria ou altera uma função que passaria a cadastrar fornecedor e pagar, vender e apagar a venda ou outro par da lista · Então a função não é gravada e a mensagem diz qual par · E a função que já juntava antes continua podendo ser salva · E o mesmo vale para a função trazida em arquivo e para o substituto, que somaria o que o titular pode, também quando a função de um dos dois muda no meio do período: a parte que juntaria não é emprestada, e a tela diz qual · E o quadro mostra quem acumula por estar no lugar de outro · E desligada, só avisa, como antes.
- **Status: 🧪**

## UC-SEGU-37 · Venda, compra e despesa apagadas voltam sem estragar nada · `must` `[T0]`

**Dado** uma venda, um pedido, uma compra ou uma despesa apagada há até 90 dias **Quando** o administrador toca em "Trazer de volta"
**Então** a venda volta como rascunho, a compra como pendente e a despesa a pagar, com os mesmos itens e valores, e nada muda em estoque, caixa
ou nota; a observação diz qual era e quanto tinha de pagamento. Volta uma vez só. Pessoa, loja ou produto que não existe mais impede, com o motivo.
Compra e despesa voltam com a conta a pagar no Financeiro, e com data em mês fechado não voltam: a mensagem diz qual mês.
Outra empresa não alcança. O que foi importado por planilha não entra, e o cliente que pediu para apagar os dados sai daqui também.

Status: 🧪

## UC-SEGU-38 · Esconder documento, limite de crédito ou salário de uma função · `must` `[T0]`

**Dado** que marquei uma função em Regras › Campos escondidos **Quando** alguém só com essa função abre o cadastro, a lista, a planilha ou a API
**Então** o CPF, o CNPJ, o RG, o limite ou o salário não vem no lugar nenhum da resposta, e a tela diz que está escondido. Ao salvar o cadastro, o valor
gravado fica como estava; campo ainda vazio aceita o que a pessoa digitar. O documento da própria empresa, a nota e o recibo seguem completos.
Administrador e quem tem outra função que vê o campo veem normalmente. A cópia dos dados do cliente, que sai com o documento inteiro, só baixa quem vê o
documento. A consulta de clientes da venda nova também não traz nem
procura o documento. O salário é o do cadastro; a folha de pagamento segue a permissão de folha. Função de outra empresa é recusada. Sem marcar nada, nada muda.

Status: 🧪

## UC-SEGU-39 · Ver as vendas da equipe e só as contas do próprio centro de custo · `[T0]`

**Dado** um líder que só vê as próprias vendas **Quando** marco em Pessoas › O que vê quem é da equipe dele **Então** a lista, a ficha, a devolução, a API e o
aplicativo mostram também as vendas dessas pessoas, e de mais ninguém. **Dado** uma pessoa com centros de custo marcados **Quando** abre o Financeiro **Então**
vê e soma só as contas divididas para eles e as que ela lançou, e as telas que somam a empresa inteira recusam com o motivo. Sem nada marcado, vale só a
função. Administrador vê tudo, e pessoa ou centro de outra empresa é recusado.

Status: 🧪

## UC-SEGU-40 · O suporte que abriu cadastro aparece como suporte · `[T0]`
- **Aceite:** Dado "Registrar quem abriu cadastro" ligada · Quando o suporte abre um cliente pela conta de alguém da empresa · Então a aba Cadastros mostra "Suporte · nome, na conta de Fulano", em linha própria, mesmo se a pessoa abriu o mesmo cliente nos mesmos 5 minutos · E a leitura da própria pessoa segue no nome dela · E as linhas de antes ficam como estavam.
- **Status: 🧪**

## UC-SEGU-41 · Rascunho, orçamento, papel da venda e saldo do cliente só para quem tem a tela · `[T0]`
- **Aceite:** Dado a regra "Valores só para quem tem a permissão" ligada e alguém sem nenhuma permissão de venda, como o papel de atendimento · Quando abre pelo endereço a lista de rascunhos ou de orçamentos, a impressão, o link público, o PDF ou o carnê de uma venda, o recibo da devolução ou quanto o cliente deve · Então é recusado · E quem só vê o cadastro abre a lista e a ficha do cliente e a conversa do WhatsApp sem saldo, sem total comprado, sem as abas Extrato, Vendas, Pagamentos, Assinaturas e Pontos e sem o resumo por IA · E quem tem a tela correspondente segue abrindo · E desligada, nada muda.
- **Status: 🧪**

## UC-SEGU-31 · Limite de desconto e comissão com o administrador · `[T0]`
- **Aceite:** Dado a regra ligada · Quando quem edita usuários aumenta o próprio limite de desconto ou a própria comissão · Então é recusado e pede um administrador · E diminuir segue livre · E desligada, nada muda.
- **Status: 🧪**

## UC-SEGU-32 · Menu só com o que a pessoa abre
- **Aceite:** Dado a regra ligada · Quando alguém sem permissão olha o menu de RH e de mensagens · Então não há link que recuse a entrada · E desligada, o menu é o de sempre.
- **Status: 🧪**

## UC-SEGU-33 · Senha difícil também para pessoa de contato
- **Aceite:** Dado a regra ligada · Quando cadastro uma pessoa de contato com acesso ao portal · Então a senha segue a mesma regra de senha nova · E desligada, o cadastro é o de sempre.
- **Status: 🧪**
