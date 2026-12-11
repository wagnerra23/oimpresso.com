---
date: "2026-12-11"
topic: "Auditoria de usabilidade de Configurações pelo ângulo 'o que gera pergunta ao suporte'"
authors: ["W", "C"]
outcomes:
  - "209 conversas reais de suporte (biz=1, inbound, 12 meses) com as palavras de configuração; temas contados por regex + leitura de amostra"
  - "Configurações (Empresa, Locais, Impostos, Impressoras, Esquemas, etc.), Usuários/Funções/Perfil, Modelos de notificação e Fluxos auditados: 17 achados A com arquivo:linha"
  - "Permissões do Financeiro não montam o caso 'funcionário vê só contas a pagar' e 'ver dashboard' libera dar baixa (conferido)"
  - "CEP de 8 dígitos não cabe no Local (coluna char(7), conferido)"
---

# Auditoria de usabilidade de Configurações — "não gerar pergunta ao suporte" — 2026-12-11

## TL;DR

Configurações gera chamado por permissão (o caso "só contas a pagar" não fecha e "ver dashboard"
libera baixa), senha (regra 5×8, erro em inglês), impressora e formas de pagamento brasileiras
ausentes. 17 achados A, lente BR na §4 e 15 tarefas para o robô na §7.

## Contexto

Pedido do [W]: auditoria de usabilidade dos módulos do núcleo, uma sessão por módulo (segunda leva),
com foco em não gerar pergunta ao suporte e lente de particularidades brasileiras.
Modelos: relatórios do mesmo dia (PRs #12282–#12286).

Código auditado: `origin/main` em `bb76769ab9`, só leitura. Nada foi editado.

## 1. Método

| Lado | Fonte | Como |
|---|---|---|
| Chamados | `messages` + `conversations` do WhatsApp de suporte (biz=1), inbound, últimos 12 meses | regex (permissão, liberar acesso, usuário, senha, configuração, impressora, logo, módulo, perfil) → 452 mensagens / 209 conversas; temas por regex refinado + amostra de 8 mensagens por tema |
| Telas | `resources/js/Pages/Configuracoes/**`, `Usuarios/**`, `Funcoes/_components/FuncaoDrawer.tsx`, `User/Perfil.tsx`, `NotificationTemplate/**`, `Fluxos/**` + controllers (`BusinessController`, `BusinessLocationController`, `TaxRateController`, `ManageUserController`, `UserController`, `RoleController`, `NotificationTemplateController`, `FluxosController`, `Modules/Financeiro/.../DataController` e `UnificadoController`) | 3 revisores em paralelo (Configurações · Usuários/permissões/senha · Notificações/Fluxos), rubrica: rótulo ambíguo, erro sem instrução, efeito não dito, dois lugares, sem confirmação, só visual, inventado, inglês |

Os A foram conferidos por mim no código (marcados **conferido**); os demais vêm do revisor com o
trecho citado.

**Limitações:**
- A maioria dos chamados é do **Delphi legado**: só 50 conversas no período inteiro citam navegador,
  site ou sistema novo. Os temas dizem que dúvidas a tela nova precisa evitar, não medem defeito da web.
- Contagem por regex tem falso-positivo ("logo" advérbio, "configuração" de rede do PC). Números são
  ordem de grandeza.
- O export bruto ficou só no scratchpad da sessão. Nota: várias mensagens de "senha" são clientes
  **mandando a senha de usuário pelo WhatsApp** — um sinal de que trocar/redefinir senha sozinho não
  está ao alcance deles. Nenhuma senha foi copiada para cá.

## 2. O que gera chamado hoje (temas de configuração)

| Tema | Conversas | Tipo de dúvida (parafraseado) | Tela web correspondente |
|---|---|---|---|
| Senha (esqueci, qual é, trocar, a de outro funcionário) | 111 | "qual a senha da funcionária X?", "não aparece o campo de senha" | Perfil · drawer de Usuário |
| Certificado digital renovado | 93 | "renovamos o certificado, conseguem atualizar no sistema?" | NF-e (fora de Configurações) |
| Impressora / cupom | 91 | "a impressora sumiu", "só imprime pelo Windows" | Impressoras · Locais |
| "Configuração" (parcelas, NF, NFS-e) | 67 | "deixa configurado pra 12 parcelas", "a configuração da nota está errada" | Empresa · Pagamento · NF-e |
| Permissão / liberar acesso | 42 | "aparece sem permissão", "libera o acesso ao RH pra mim" | Funções · Usuários |
| Logo (trocar, colorida, aparece a de outra empresa) | ~10 (38 com falso-positivo) | "preciso mudar minha logo", "aparece a logo de outra empresa na OS" | Empresa › logo · Locais |
| Perfil / usuário novo / módulo | 6 / 6 / 3 | "cria um usuário novo" | Usuários · pacotes |

Leitura: o cliente pede ao suporte para **fazer por ele** (liberar, trocar senha, instalar
certificado). A tela precisa deixar o dono fazer sozinho e dizer, quando trava, **quem** libera.

## 3. Cruzamento chamado × tela — onde a tela nova repete a dúvida antiga

| Tema | O que a tela web faz hoje | Sev. |
|---|---|---|
| Permissão | "Ver dashboard unificado" (`financeiro.dashboard.view`) também libera **dar baixa/pagar qualquer título** (`Modules/Financeiro/Http/Controllers/UnificadoController.php:816-820`, `abort_unless(can('financeiro.dashboard.view') \|\| can(...baixar/pagar))`). O nome diz só "ver". **Conferido** | A |
| Permissão | Cobrança, Fluxo e Categorias exigem `dashboard.view` (`DataController.php:129,135,144`). Para o funcionário "só contas a pagar" trabalhar é preciso marcar `dashboard.view`, e ele ganha a baixa de tudo. O caso dos chamados do Financeiro **não tem como ser montado** | A |
| Permissão | `financeiro.caixa.view` ("ver caixa e fluxo") não é conferida em lugar nenhum: só aparece em `DataController.php:61` e num teste. Marcar não muda nada. **Conferido** (grep em Modules/app/routes/resources/js) | A |
| Permissão | Salvar função com nome repetido (ou qualquer erro) volta como redirect com `success:0`; o drawer roda `onSuccess: onClose` e **fecha, perdendo as caixas marcadas** (`RoleController.php:267-283` × `Funcoes/_components/FuncaoDrawer.tsx:48`). **Conferido** | A |
| Permissão | 403 de página é "403 Unauthorized action." do Laravel, em inglês e sem dizer o que fazer — 842 `abort(403, 'Unauthorized action.')` no código (ex.: `NotificationTemplateController.php:44-46`). Quem trava não sabe que é o administrador da empresa (Funções) ou o pacote | A |
| Senha | Trocar a própria senha exige `min:8` (`UserController.php:299`), mas `new_password` não tem tradução: a mensagem sai " new password deve conter pelo menos 8. caracteres." e a tela mostra só o toast genérico "Confira a senha atual e a confirmação" (`User/Perfil.tsx:269`). **Conferido** (regra) | A |
| Senha | O Perfil diz "**Recomendamos** ao menos 8" (`Perfil.tsx:524`) mas o servidor exige; o admin define senha de outro com só 5 (`ManageUserController.php:502,511`). A senha que o admin cria não serve quando o funcionário tenta trocar | A |
| Senha / usuário | Desligar "Entra no sistema" apaga usuário e senha sem avisar (`ManageUserController.php:308-314`); desativar só barra o **próximo** login — o middleware olha `allow_login`, não `status` (`CheckUserLogin.php:18`), e o drawer promete "Inativo não entra no sistema". "Desativei o demitido e ele continua lançando" | M |
| Impressora | "Perfil de capacidade" com opções em inglês e com erro ("Espon Tep") (`app/Printer.php:16-25`); a impressão direta depende de um agente local em `ws://127.0.0.1:6441` (`public/js/printer.js:2`) que a tela não menciona. "Cadastrei e não imprime" | M |
| Impressora | Qual impressora/recibo o local usa fica noutra tela, sem link a partir de Impressoras ou Locais | M |
| Logo | "Imagem até 5 MB", sem formato nem dimensão; arquivo acima do limite do PHP é ignorado e a tela diz "atualizado com sucesso" (lido no código, `Util.php:844-849`, não testado) | M |
| Configuração | Salvar Empresa sem validação: qualquer exceção vira "Algo deu errado…" e o `onSuccess` recarrega do banco, **perdendo o digitado** (`BusinessController.php:649-656`, `Empresa/Index.tsx:178-184`) | A |
| Configuração | Abas ainda não migradas são `<a href="/business/settings?classico=1">` comuns (`Empresa/Index.tsx:330`): quem mexeu em outras abas perde tudo sem aviso. **Conferido** | A |
| Configuração | Seis telas, seis flags: na mesma empresa umas abrem novas e outras antigas, e o escape muda de nome (`?classico=1` × `?legacy`). O suporte vê tela diferente da do cliente | M |
| Módulo | Sem o pacote Produção/Compras, as chaves de Fluxos somem e o PATCH dá 404 (`FluxosController.php:258,276,290`), sem dizer que a função existe e quem libera | M |
| Notificação | "Envio automático · WhatsApp" com a flag `WHATSAPP_AVISO_AUTOMATICO_ENABLED` em `false` (padrão, `Modules/Whatsapp/Config/config.php:178`) **não envia**: só gera link wa.me para alguém clicar (`NotificationUtil.php:91-103`). A tela não diz. **Conferido** | A |
| Notificação | Lembrete de pagamento sem tag de link do boleto/Pix/documento (`app/NotificationTemplate.php:68-75`): o cliente recebe a cobrança sem como pagar | A |
| Notificação | Nada na tela diz que só recebe quem autorizou no cadastro (o filtro existe, `NotificationUtil.php:100`). "Por que esse cliente não recebe?" | A |
| Notificação | Teste de envio só por e-mail; WhatsApp, o canal principal, não tem teste. Tags cruas (`{cumulative_due_amount}`, `{contact_custom_field_3}`) | M |
| Fluxos | IDs de desenvolvimento aparecem ao cliente: `UC-FLX-19` e lista "Casos de uso cobertos" (`Fluxos/_components/AbaEmpresa.tsx:85,154`, `DetalheModelo.tsx:118`). **Conferido** | A |
| Fluxos | Abas "Processos"/"Casos de uso" mostram pesquisa de concorrentes; trocar modelo não diz o que acontece com as vendas abertas além de "continuam na etapa"; chaves salvam sem "salvo" | M |

## 4. Lente de particularidades brasileiras

| Item | O que a tela faz hoje | O que o brasileiro espera ver | Sev. |
|---|---|---|---|
| **CEP** | Locais limita a 7 caracteres e a ajuda diz "o campo do banco é char(7)" (`Configuracoes/Locais/Index.tsx:52,249`; `create_business_locations_table.php:25`, nenhuma migration altera). **Conferido** | 8 dígitos com máscara 00000-000 e busca do endereço | A |
| **ICMS/ISS × "alíquota"** | Impostos manda cadastrar "ICMS, ISS, PIS, COFINS" e sugere "Ex.: ICMS 18%" (`Impostos/Index.tsx:228,257`); a alíquota do UltimatePOS **soma por fora** do preço, e o ICMS é por dentro. O desvio para a Tributação NF-e só aparece com `nfe_ativo`. **Conferido** (texto) | Imposto por NCM/CST na NF-e, sem somar ao preço | A |
| **Formas de pagamento** | Nativas: dinheiro, cartão, cheque, transferência, outro (`app/Utils/Util.php:216-218`); Pix/boleto/fiado só renomeando "Pagamento personalizado N" em Rótulos, e liga por local em Locais — 3 lugares. A ajuda diz "junto de dinheiro, cartão e Pix" como se Pix existisse. Cheque aparece como **"Check"** (`lang/pt/lang_v1.php:133`, conferido). Cartão parcelado não aparece | Pix, Boleto, A prazo/Fiado e Cartão parcelado de fábrica, numa tela só | A |
| **Fuso horário** | Lista crua de ~400 identificadores PHP em inglês, sem busca (`BusinessController.php:281`, conferido) | "Horário de Brasília" primeiro, depois Manaus, Rio Branco, Noronha. Horário de verão não existe desde 2019 — nada a configurar | A |
| **CNPJ / IE / IM** | Não estão na Empresa; só no Local, texto livre, sem máscara nem dígito verificador, IE sem "ISENTO" (`Locais/Index.tsx:48-49`, `BusinessLocationController.php:149-151`) | CNPJ com máscara e consulta à Receita na primeira tela; IE por UF ou ISENTO | M |
| **Regime tributário (CRT) / CNAE** | Ausentes das Configurações (há referências em NfeBrasil, não abertas) | "Sou Simples Nacional" e CNAE no cadastro da empresa | M |
| **Certificado A1** | Nenhuma tela de Configurações sobe certificado; há só o alerta de validade no menu (`NfeCertBadge`). 93 conversas são "renovei o certificado, instala pra mim" | Link "Certificado digital" em Configurações, com validade e "trocar arquivo" | M |
| **Feriados** | Não existe configuração | Feriados nacionais/municipais para prorrogar vencimento | B |
| **Impressora térmica** | Perfis em inglês (Default/Simple/Star/"Espon"); exemplos LPT1/COM1 em vez de compartilhamento Windows; agente local não mencionado. A dica "48 colunas na bobina de 80 mm, 32 na de 58 mm" está boa | "Elgin / Bematech / Epson (genérico)", caminho `\\PC\ELGIN`, status do agente | M |
| **"Esquema/Layout de fatura"** | Quatro campos obrigatórios com esse nome no Local; "numeração das notas" em Esquemas sugere número de NF-e, mas é numeração interna | "Numeração do cupom/pedido" e aviso "não é a série/número da NF-e" | M |
| **Link de pagamento / SMS** | Razorpay (indiano) e Stripe; SMS Nexmo/Twilio com campos HTTP crus (`Empresa/Index.tsx:462-467,600-641`) | Asaas/Inter, Pix copia-e-cola; esconder o resto em "Avançado" | M |
| **WhatsApp + LGPD** | Ver §3: envio automático que não é automático; opt-in do cliente não explicado; sem tag de boleto/Pix | WhatsApp é o canal principal: "enviado pela API" ou "link manual", "só recebe quem autorizou" | A |
| **LGPD no perfil do usuário** | Perfil diz "dados bancários visíveis apenas para você e o setor financeiro" — falso, quem tem `user.update` vê (`Perfil.tsx:515`); pede tipo sanguíneo, gênero, estado civil, redes sociais sem finalidade; não tem campo de CPF (só "Documento" livre) | Texto verdadeiro sobre quem vê; CPF com máscara; campos sensíveis com finalidade ou ocultos | M |
| **Custo e medidas** | "Método de custo" mostra FIFO/LIFO (fisco BR não aceita LIFO); etiquetas em polegadas; "Taxa de embalagem" para entrega/serviço | Custo médio padrão; milímetros; "Taxa de entrega/serviço" | B |

## 5. Outros achados (M/B, resumidos)

- 403/419 no drawer de Usuários viram "Não foi possível salvar (HTTP 403/419)" (`Usuarios/_components/pedirJson.ts`); exceção crua do update vai para a tela (`ManageUserController.php:410-417`).
- "Não é possível alterar a função" do único Admin, sem motivo; "Não foi possível cadastrar o usuário", sem causa (cota do plano?).
- Permissão só por função; o drawer de usuário não mostra o que a função libera e o link cai na lista geral.
- Salvar função não diz quantos usuários são afetados; desativar usuário sem confirmação/desfazer.
- "Lojas que ele acessa" não diz o efeito; não há limitação por caixa.
- Aviso "salva de uma vez em `POST /business/update`" na Empresa (jargão).
- Rótulos de permissão com "dashboard unificado", "(workflow)", "Portal Advisor"; "Nao e possivel excluir" sem acentos (`lang/pt/user.php:22`).
- Prévia de WhatsApp em texto puro; "Editor clássico" de notificação duplica a tela.

## 6. Informação inventada exibida como real

Nenhuma encontrada pelos revisores (ficha, atividade e listas vêm do backend). O mais próximo:
o texto LGPD do Perfil (§4) afirma uma restrição que não existe, e a ajuda de Pagamento cita Pix
como forma nativa.

## 7. Tarefas a medir no robô

Cada uma é uma tarefa do dono, com o que conta como "travou".

| # | Tarefa | Passa se | Achado que deve reprovar hoje |
|---|---|---|---|
| T1 | Criar função "Contas a pagar" que só vê e paga contas a pagar | funcionário vê/paga só a pagar e **não** dá baixa em receber | dashboard.view libera baixa |
| T2 | Salvar função com nome já existente | erro aparece com o drawer aberto e as caixas preservadas | drawer fecha e perde tudo |
| T3 | Funcionário sem permissão abre uma tela | mensagem em PT dizendo quem libera | "403 Unauthorized action." |
| T4 | Trocar a própria senha com 6 caracteres | mensagem "mínimo 8 caracteres" no campo | " new password deve conter…" |
| T5 | Admin cria usuário com senha de 6 e o usuário troca depois | regra única nas duas telas | 5 × 8 |
| T6 | Desativar usuário logado | ele perde o acesso | sessão continua |
| T7 | Cadastrar Local com CEP 88000-000 | CEP inteiro gravado | trava em 7 caracteres |
| T8 | Configurar Pix e fiado como forma de pagamento e vender com Pix | ≤3 cliques, numa tela | Rótulos + Locais + Pagamento |
| T9 | Escolher fuso de Brasília | achar em ≤10 s | lista de 400 em inglês |
| T10 | Mudar duas abas da Empresa e clicar numa aba antiga | aviso antes de sair | perde sem aviso |
| T11 | Trocar o logo por um PNG de 6 MB | erro dizendo o limite | "atualizado com sucesso" |
| T12 | Ligar WhatsApp automático e emitir venda | cliente recebe ou a tela diz por que não | só link, sem aviso |
| T13 | Lembrete de pagamento com boleto/Pix | tag de link disponível | não existe |
| T14 | Escolher modelo de fluxo | nenhum código UC-xxx visível | UC-FLX-19 na tela |
| T15 | Cadastrar alíquota ICMS 18% e vender | aviso de que não é assim no Brasil | preço +18% |

## 8. Fora do escopo, para outras sessões

- Certificado A1 (93 conversas) mora no NF-e — auditoria Fiscal (sessão em curso) deve olhar o upload.
- Os consertos de permissão do Financeiro (§3) tocam o módulo Financeiro; vão para o dono do módulo.
- Nenhum risco de VALOR encontrado nesta área; o ICMS somado ao preço é efeito de cadastro do usuário,
  e o conserto é de texto, não de cálculo.
