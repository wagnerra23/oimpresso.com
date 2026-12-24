---
id: modules-associacoes-pages-associacoes-associadas-casos
casos: Associações · Associadas · /associacoes/associadas
irmaos: Associadas.charter.md (lei) · Associadas.tsx (tela)
tecnica: Caso de uso = narrativa de quem cadastra + critério de aceite verificável (Dado/Quando/Então)
por_que: fibromialgia é dado de saúde (LGPD art. 11) — cadastrar sem aceite, mostrar celular inteiro ou vazar associada de uma associação para outra é dano real a quem a rede existe para proteger.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "run 46670807628 (lane verticais-pest, MySQL, 2026-12-01, PR #11711): AssociadasContratoTest passou, UC-ASSOCI-00..09."
related_us: [US-ASSOC-003, US-ASSOC-005, US-ASSOC-024, US-ASSOC-032, US-ASSOC-010]
---

# Casos de Uso & Aceite — Associações · Associadas (`/associacoes/associadas`)

> **Âncora:** ADR 0451 D3 (dados), D4 (quem acessa) e D5 (consentimento, sem CPF). Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCI-00 | item "Associadas" no menu, mesma regra da rota | must | `AssociadasContratoTest` |
| UC-ASSOCI-01 | cadastro com contato novo, aceites na versão da config, sem duplicar celular | must | `AssociadasContratoTest` |
| UC-ASSOCI-02 | empresa 99 não vê nem cadastra associada da 98 | must | `AssociadasContratoTest` |
| UC-ASSOCI-03 | representante só vê e cadastra na associação dele | must | `AssociadasContratoTest` |
| UC-ASSOCI-04 | celular mascarado; na empresa da plataforma só o representante vê a associada | must | `AssociadasContratoTest` |
| UC-ASSOCI-05 | sem o aceite obrigatório não há cadastro | must | `AssociadasContratoTest` |
| UC-ASSOCI-06 | desligar não apaga; consentimento só revoga | must | `AssociadasContratoTest` |
| UC-ASSOCI-07 | gravar exige `associacoes.editar` | must | `AssociadasContratoTest` |
| UC-ASSOCI-08 | autorizações por finalidade na lista; retirar opcional sem apagar | must | `AssociadasContratoTest` |
| UC-ASSOCI-10 | etapa da carteirinha: avançar grava a data, voltar limpa as seguintes | must | `PedidoDeCarteirinhaTest` |
| UC-ASSOCI-11 | valor e dia da mensalidade na ficha da associação | must | `AssociacoesMensalidadeContratoTest` |
| UC-ASSOCI-12 | gerar mensalidade: plano + assinatura na Cobrança Recorrente, título no Financeiro da própria empresa | must | `AssociacoesMensalidadeContratoTest` |
| UC-ASSOCI-13 | situação em dia / atrasada / sem mensalidade e filtro de inadimplentes | must | `AssociacoesMensalidadeContratoTest` |
| UC-ASSOCI-14 | recusas: sem valor na ficha, associada desligada | must | `AssociacoesMensalidadeContratoTest` |
| UC-ASSOCI-15 | associação 99 (outra empresa) não gera nem lê a mensalidade da 98 | must | `AssociacoesMensalidadeContratoTest` |
| UC-ASSOCI-16 | situação, histórico e link do Financeiro na ficha da associada | must | `AssociacoesMensalidadeContratoTest` |
| UC-ASSOCI-17 | a flag só abre para a mensalidade (opção a) | must | `AssociacoesMensalidadeContratoTest` |
| UC-ASSOCI-18 | aba Mensalidade na página da associada e contagem dos KPIs | must | `AssociacoesMensalidadeContratoTest` |
| UC-ASSOCI-19 | gerar para novas associadas | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCI-20 | lista vazia diz o próximo passo: primeira vez × filtro sem resultado; no celular, cartões com toque de 44 px (U1-07) | must | `AssociacoesGestaoCompletaContratoTest` · `EspacoDaAssociacaoU1ContratoTest` · `espaco-associacao.spec.ts` |
| UC-ASSOCI-22 | busca de contato só da própria associação `[T0]` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-ASSOCI-23 | "lançado no Argus" só na emissão, sem integração | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-ASSOCI-21 | cadastrar um associado à mão em até 3 telas e 60 s, no celular (U1-05) | must | `espaco-associacao.spec.ts` |

---

## UC-ASSOCI-00 · Chegar à tela pelo menu `[T0]` · `must`
- **Persona:** representante de uma associação abrindo o sistema.
- **Aceite:** Dado usuário com `associacoes.access` numa empresa com o pacote `associacoes_module` · Quando o menu é montado · Então o dropdown "Associações" tem o item que leva a `/associacoes/associadas`. Sem o pacote, o item não aparece.
- **Regressão que defende:** tela que responde 200 e ninguém alcança.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-01 · Cadastrar com contato novo e aceite `[T0]` · `must`
- **Persona:** representante cadastrando uma associada que chegou no encontro.
- **Aceite:** Dado nome, celular e cidade em "Novo contato" e os aceites marcados · Quando cadastra · Então nasce um contato `customer` da empresa pelo `ContactUtil`, a associada ligada a ele e à associação escolhida, e um consentimento por finalidade marcada, na versão da `config('associacoes.consentimento_versoes')` — nunca a versão vinda do request. Celular já usado na empresa (comparando só os dígitos) é recusado e nada nasce.
- **Regressão que defende:** contato duplicado parte o histórico da associada; versão de aceite forjada pelo cliente.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-02 · Isolamento entre empresas `[T0]` · `must`
- **Persona:** usuário de outra empresa com o mesmo módulo.
- **Aceite:** Dado uma associada da empresa 98 · Quando um usuário da 99 abre a lista, cadastra usando associação ou contato da 98, ou tenta desligá-la · Então ela não aparece, o cadastro é recusado na validação e o desligamento responde 404.
- **Regressão que defende:** vazamento Tier 0 (ADR 0093).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-03 · Representante vê só a associação dele `[T0]` · `must`
- **Persona:** representante da associação A, na empresa da plataforma (sem ser superadmin).
- **Aceite:** Dado associadas nas associações A e B · Quando o representante de A abre a lista · Então vê só as de A, o filtro de associação só oferece A, cadastrar em B responde 403 e desligar uma associada de B responde 404.
- **Regressão que defende:** uma associação enxergando os membros da outra (ADR 0451 D4).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-04 · Dado pessoal mascarado `[T0]` · `must`
- **Persona:** a plataforma e o representante olhando a lista.
- **Aceite:** Dado uma associada · Quando a lista é carregada · Então o celular vem do servidor mascarado (DDD, primeiro dígito e os 2 últimos) e o número inteiro não aparece em nenhuma prop. Na empresa da plataforma, quem não representa a associação (o superadmin, o Admin pelo `Gate::before`) não vê a linha — nem com um aceite `visivel_rede` gravado antes, que não tem mais efeito (ADR 0469); o representante da associação vê a dele, com nome; na empresa da própria associação a equipe vê os seus com nome. A lista não traz mais a autorização `visivel_rede`.
- **Regressão que defende:** lista exportável com celular de pessoas com doença crônica; nome exposto sem o aceite que o ADR 0451 D5 exige.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-05 · Sem aceite obrigatório não há cadastro · `must`
- **Persona:** representante; a pessoa não quis aceitar.
- **Aceite:** Dado o aceite "Fazer parte da associação" desmarcado · Quando tenta cadastrar · Então o servidor recusa com mensagem no campo e nenhuma associada nasce.
- **Regressão que defende:** dado de saúde guardado sem base legal.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-06 · Desligar e revogar, nunca apagar · `must`
- **Persona:** representante registrando a saída de uma associada.
- **Aceite:** Dado uma associada ativa · Quando desliga com uma data · Então a situação vira `desligada` com essa data; repetir não muda a data do primeiro desligamento. Revogar um aceite preenche `revoked_at` e ele deixa de valer; o consentimento não se apaga nem pelo Model nem por SQL direto (trigger).
- **Regressão que defende:** perder a prova de que houve consentimento.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-07 · Gravar exige permissão de edição · `must`
- **Persona:** membro da diretoria só com leitura.
- **Aceite:** Dado `associacoes.access` sem `associacoes.editar` · Quando abre a lista, tenta cadastrar, desligar ou buscar contato · Então vê a lista, e as três ações respondem 403.
- **Regressão que defende:** quem só consulta alterando cadastro.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-08 · Ver e retirar autorização por finalidade `[T0]` · `must`
- **Persona:** representante atendendo uma associada que pediu, por telefone, para não receber mais WhatsApp.
- **Aceite:** Dado uma associada com aceites `associada` e `whatsapp` vigentes · Quando a lista é carregada · Então cada linha traz `autorizacoes` com sim/não por finalidade da config (sem data nem canal). Quando quem edita retira `whatsapp` · Então o aceite ganha `revoked_at`, deixa de valer e a linha continua no banco. Retirar `associada` ou uma finalidade fora da config é recusado com mensagem no campo; associada de outra associação (representante) ou de outra empresa responde 404; sem `associacoes.editar`, 403.
- **Regressão que defende:** pedido de parar o WhatsApp sem caminho na tela (só no app); aceite apagado em vez de revogado; representante mexendo em associada de outra associação.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-09 · Gerar e revogar o link + PIN do app da associada `[T0]` · `must`
- **Persona:** representante entregando à associada o acesso à área dela no site da Uniafibro (US-ASSOC-005, ADR 0451 D6).
- **Aceite:** Dado uma associada ativa sem link · Quando a lista carrega · Então a linha traz `area_ate` nulo. Quando quem edita aperta "Área" → "Gerar link e PIN" · Então recebe uma vez o link do app do paciente (em `associacoes.portal.url_base`, `/paciente/…`; o link antigo da área saiu em 2026-12-05) e um PIN de 4 dígitos, e a lista passa a trazer só a data até quando vale — nem token, nem PIN, nem hash. Gerar de novo deixa um link vivo só. Representante de outra associação ou outra empresa: 404; sem `associacoes.editar`: 403. Revogar volta a lista para "sem link ativo" e a linha do link continua no banco (`fisio_portal_tokens`).
- **Regressão que defende:** link da área sem caminho na tela (só por API); PIN ou token vazando na lista; representante gerando acesso para associada de outra associação.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php` — `UC-ASSOCI-09`
- **Status: 🧪**

---

## UC-ASSOCI-11 · Mensalidade combinada na ficha da associação · `must`
- **Persona:** diretoria que combina com a associação o valor e o dia da mensalidade.
- **Aceite:** Dado a ficha da associação · Quando grava valor e dia · Então os dois ficam na associação. Dia fora de 1 a 28 e valor negativo são recusados.
- **Regressão que defende:** vencimento em dia que não existe em fevereiro; mensalidade negativa.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-12 · Gerar mensalidade no financeiro único `[T0]` · `must`
- **Persona:** representante da associação cobrando a associada.
- **Aceite:** Dado associação com valor e dia, e associada ativa · Quando clica "Gerar mensalidade" · Então nasce (ou é reaproveitado) o plano "Mensalidade <associação>" e a assinatura da associada na Cobrança Recorrente, e o título a receber no Financeiro da própria empresa (o caixa da associação — cada associação é uma empresa, ADR 0470 D0), vencendo no dia combinado, sem centro de custo por associação. Gerar de novo não duplica plano, assinatura nem título. Nenhuma tabela financeira nova.
- **Regressão que defende:** segundo razão financeiro paralelo; título em dobro para a mesma fatura.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-13 · Em dia, atrasada e inadimplentes · `must`
- **Persona:** tesouraria procurando quem está devendo.
- **Aceite:** Dado associadas com mensalidade paga em dia, vencida e sem mensalidade · Quando a lista carrega · Então cada linha traz a situação (em dia / atrasada com o número de meses / sem mensalidade), lida dos títulos abertos e vencidos das faturas da mensalidade; o filtro "Inadimplentes" deixa só as atrasadas.
- **Regressão que defende:** cobrar quem pagou; não ver quem deve.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-14 · Recusas da mensalidade · `must`
- **Persona:** quem tenta gerar sem as condições.
- **Aceite:** Dado associação sem valor na ficha, ou associada desligada · Quando gera · Então o servidor recusa com o motivo e nada nasce na Cobrança Recorrente nem no Financeiro.
- **Regressão que defende:** cobrança de associada desligada; mensalidade de valor zero.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-15 · Mensalidade só no alcance `[T0]` · `must`
- **Persona:** usuário de outra associação, que é outra empresa (ADR 0470 D0).
- **Aceite:** Dado associada da associação 98 com mensalidade gerada · Quando a associação 99 gera, lê ou lista · Então responde 404, a lista da 99 não a mostra e nada nasce na 99.
- **Regressão que defende:** cobrança cruzada entre associações (empresas).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-16 · Situação, histórico e "ver no Financeiro" · `must`
- **Persona:** representante olhando a ficha da associada.
- **Aceite:** Dado mensalidade gerada · Quando abre a ficha · Então vê a situação, as últimas mensalidades (vencimento, valor, aberta/paga/atrasada) e o link para a lista do Financeiro filtrada pela busca que ela já tem (o título leva o nome da associada).
- **Regressão que defende:** link para rota inventada; histórico que não bate com o Financeiro.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php`
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- _(a busca restrita à própria associação e o "lançado no Argus" saíram do backlog em 2026-12-04: UC-ASSOCI-22 e UC-ASSOCI-23.)_

## UC-ASSOCI-22 · A busca de contato fica na própria associação `[T0]` · `must`
- **Persona:** representante cadastrando uma associada numa empresa que guarda mais de uma associação.
- **Aceite:** Decisão de 2026-12-04: restringir. Dado contatos cadastrados por quem representa a associação A e por quem representa a B, na mesma empresa · Quando o representante de A busca · Então só vê os contatos de A; o de B só os de B; quem não representa nenhuma não vê nenhum. Na empresa de UMA associação, a empresa inteira é dela (a busca segue a da empresa). A 99 não acha contato da 98.
- **Regressão que defende:** uma associação enxergando os contatos de outra pela busca do cadastro.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-ASSOCI-22`.
- **Status: 🧪**

## UC-ASSOCI-23 · "Lançado no Argus" na emissão, sem integração · `must`
- **Persona:** a pessoa da associação que lança o pedido da carteirinha no Argus, o sistema do Estado.
- **Aceite:** Dado o pedido na etapa 6 (emissão) · Quando marca "lançado no Argus" · Então fica gravado quando e por quem, e a tela mostra "Lançado no Argus em dd/mm/aaaa"; em outra etapa, a marca é recusada com recado. O sistema não fala com o Argus. Sem `associacoes.editar` → 403; associada de outra empresa → 404.
- **US:** US-ASSOC-010.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-ASSOCI-23`.
- **Status: 🧪**

## UC-ASSOCI-10 · Marcar a etapa da carteirinha · `must`
- **Aceite:** Dado uma associada ativa · Quando a associação marca a etapa 3 · Então a etapa 3 ganha a data de hoje e as anteriores ficam; voltar para a 2 limpa a data da 3. Só etapa, datas e recado; nada clínico.
- **Teste:** `PedidoDeCarteirinhaTest` — `UC-ASSOCI-10`.
- **Status: 🧪**

## UC-ASSOCI-17 · A flag só abre para a mensalidade (opção a) `[T0]` · `must`
- **Persona:** tesouraria que não quer título em dobro nem título de plano que ninguém pediu.
- **Aceite:** Dado `recurringbilling.titulo_no_financeiro` desligada · Quando uma assinatura comum fatura · Então nenhum título nasce; e a mensalidade da associada, com a mesma flag, lança o título ([W] 2026-12-02, opção (a) da ADR 0470).
- **Regressão que defende:** liberar a flag para todos os planos sem decisão.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php`
- **Status: 🧪**
## Trilha do tempo
- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": bloco que não carrega mostra aviso com "Tentar de novo"; recusa do lançamento no Argus aparece; KPIs de filtro no `KpiCard` do DS. Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-04 · [CC] backlog das funções ainda não construídas (sem id, fora do gate), a partir das US planned do SPEC.
- 2026-12-02 · [CC] lote T2 (ADR 0469): sem papel de rede — UC-ASSOCI-04 reescrito (a plataforma não vê a linha; `visivel_rede` sem efeito), UC-ASSOCI-07/08 ajustados (leitor representante; autorizações só `associada` e `whatsapp`).
- 2026-12-02 · [CC] ADR 0470: mensalidade das associadas no financeiro único — UC-ASSOCI-11..17 (cada associação é uma empresa).
- 2026-12-01 · [CC] UC-ASSOCI-09 (botão "Área": gerar e revogar link + PIN da área da associada) — lote A2, US-ASSOC-005 fechada.
- 2026-12-01 · [CC] UC-ASSOCI-08 (autorizações por finalidade e retirar pela tela) — lote A1, US-ASSOC-003 fechada.
- 2026-11-13 · [CC] trio carimbado por `criar-tela.mjs` e preenchido com a onda 4 da ADR 0451 (US-ASSOC-003).
- 2026-12-04 · [CC] onda D: busca de contato restrita à própria associação (UC-ASSOCI-22, decisão padrão: restringir) e "lançado no Argus" na emissão (UC-ASSOCI-23).

## UC-ASSOCI-18 · Página da associada e KPIs · `must`
- **Aceite:** A página da associada (dossiê do paciente) traz a aba Mensalidade com situação e histórico; a lista traz a contagem em dia, atrasada e sem mensalidade.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php`
- **Status: 🧪**

## UC-ASSOCI-19 · gerar para novas associadas · `must`
- **Aceite:** Dado a chave "Gerar para novas associadas" ligada · Quando cadastra uma associada · Então ela já sai com a assinatura da mensalidade; desligada, só o cadastro. Se o Financeiro recusar, o cadastro fica e a tela avisa o motivo.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCI-19` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCI-20 · Lista vazia com próximo passo · `must`
- **Aceite:** Dado nenhum associado · Então a tela diz "Nenhum associado ainda" e traz Importar associados e Cadastrar um associado; com filtro e sem resultado, "Ver todos os associados". No celular, cada pessoa é um cartão com Abrir ficha, Portal, Carteirinha e Desligar (44 px). O nome abre a ficha única (UC-PAC-05). A tela usa os vazios da gestão (`VazioPrimeiraVez` e `VazioSemResultado`, US-ASSOC-032).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCI-20` (US-ASSOC-032) · `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php` · `e2e/associacao/espaco-associacao.spec.ts`
- **Status: 🧪**

## UC-ASSOCI-21 · Cadastro à mão em até 3 telas e 60 segundos · `must`
- **Aceite:** Dado a lista de associados no celular (390 px) · Quando a diretoria toca em Cadastrar, preenche nome, celular e cidade, marca o aceite e salva · Então a pessoa aparece na lista em menos de 60 s, passando por no máximo 3 telas (lista → formulário → lista). Com uma associação só, a escolha da associação nem aparece; o padrão é "Pessoa nova" (PR U1).
- **Teste:** `e2e/associacao/espaco-associacao.spec.ts`
- **Status: 🧪**

- **Status: 🧪**
- 2026-12-24 · [CC] acima de 500 a tela diz quantos são e leva à lista por página (UC-ASSOCV-16 e 36). Casos em `resources/js/Pages/Gestao/Painel.casos.md`.
