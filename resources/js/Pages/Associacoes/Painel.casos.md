---
casos: Associacoes/Painel — carimbado do Padrão de Tela
irmaos: Painel.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-25"
---

# Casos de Uso & Aceite — Associacoes/Painel

> Nascido de `criar-tela.mjs`. **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Regra G-2: UC declarado sem teste citando o id = órfão. Os UCs são citados pelo Pest de contrato (lane `verticais-pest`, MySQL).

---

## UC-PAINEL-00 · Chego na tela pelo menu, sem digitar URL
- **Persona:** equipe da associação, representante, ou a plataforma (superadmin, item "Painel da plataforma") — abre o sistema e acha o painel no menu.
- **Aceite:** Dado usuário com `associacoes.access` e empresa com o pacote · Quando abre o sistema ·
  Então o dropdown "Associações" tem o item "Painel", que leva a `/associacoes` (rota `associacoes.painel`).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` — `UC-PAINEL-00` (lê o código do menu, não o menu renderizado; o resto é smoke).
- **Regressão que defende:** a tela responder 200 e ninguém alcançar — `modifyAdminMenu()` no-op.
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 43764702981, 2026-11-15 (revalidado depois da troca de layout por Grid e Inline).

---

## UC-PAINEL-01 · A equipe da associação vê os números da empresa dela, nunca os de outra empresa
- **Persona:** quem tem `associacoes.access` na empresa de uma associação (ADR 0464 D1 · ADR 0469 D4).
- **Aceite:** Dado associações e associadas na empresa 98 e na 99 · Quando o usuário da 98 abre o painel ·
  Então vê as associações da 98 com o total de associadas ativas certo, e nenhum número ou nome da 99;
  as linhas por associação só carregam id, nome, cidade, plano, vínculo, totais, módulos e pendências
  (nenhum dado pessoal, D5); não há lista de nomes "da rede".
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` — `UC-PAINEL-01` (lê as props deferidas pelo partial reload).
- **Regressão que defende:** contagem sem escopo de empresa vazando a rede de outro cliente (ADR 0093).
- **Status: 🧪** — reescrito no lote T2 (ADR 0469); veredito vem da lane `verticais-pest` do PR.

---

## UC-PAINEL-02 · O representante vê só os números da associação dele
- **Persona:** representante de uma associação na empresa da plataforma (`associacoes.access`, sem ser superadmin, D4 · ADR 0469).
- **Aceite:** Dado duas associações na mesma empresa e o usuário representante só de uma ·
  Quando abre o painel · Então associações = 1, cidades = 1, associadas ativas = só as ativas da dele
  (desligada não conta), e as pendências são todas da associação dele.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` — `UC-PAINEL-02`.
- **Regressão que defende:** consulta do painel sem `AssociacoesAcesso::restringir()`.
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 43764702981, 2026-11-15 (revalidado depois da troca de layout por Grid e Inline).

---

## UC-PAINEL-03 · Diretoria mudou: no prazo, e atrasada depois de 30 dias
- **Persona:** a associação (ou a plataforma) acompanhando a ata nova (ADR 0451 D7).
- **Aceite:** Dado mudança de diretoria avisada sem ata nova · Quando passaram até 30 dias
  (`associacoes.prazo_ata_diretoria_dias`) · Então a pendência está **no prazo**; com 31 dias, **atrasada**.
  Ata da diretoria enviada depois da mudança resolve a pendência. Atrasada avisa, não bloqueia.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` — `UC-PAINEL-03` (data fixa, 10 · 30 · 31 · 40 dias).
- **Regressão que defende:** prazo contado errado (fora de um) ou ata nova ignorada.
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 43764702981, 2026-11-15 (revalidado depois da troca de layout por Grid e Inline).

---

## UC-PAINEL-04 · Pendências de documento: estatuto, ata e certidão vencida
- **Persona:** a associação (ou a plataforma).
- **Aceite:** Dado associação sem estatuto (o único foi removido), sem ata e com certidão vencida ontem ·
  Então aparecem as três pendências; associação com estatuto, ata e certidão válida não aparece;
  associação desligada não aparece; alcance vazio não devolve nada; pedir pela outra empresa não devolve nada.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` — `UC-PAINEL-04`.
- **Regressão que defende:** documento removido (`removido_em`, D3) contando como presente.
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 43764702981, 2026-11-15 (revalidado depois da troca de layout por Grid e Inline).

---

## UC-PAINEL-05 · Prontidão: o que cada associação já pode pedir e o que falta
- **Persona:** diretoria da rede e representante, preparando pedidos de recurso ([W] 2026-11-30).
- **Aceite:** Dado o catálogo `resources/uniafibro/oportunidades.php` (a mesma fonte da página pública /oportunidades) ·
  Quando a associação tem CNPJ e estatuto · Então pode pedir acordo de cooperação (Lei 13.019/2014, art. 33, § 1º).
  Parceria com a prefeitura exige 1 ano de CNPJ e os documentos do art. 34; o painel diz o que falta e
  **a partir de quando** cumpre o tempo (fundada em 2026-06-01 → 2027-06-01). Estado e União, 3 anos.
  Sem data de fundação, o tempo entra como falta. Certidão vencida e documento removido (D3) não contam.
  Alcance vazio e outra empresa não devolvem nada. Fica só no painel; nunca vai para o site público.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` — `UC-PAINEL-05`.
- **Regressão que defende:** prontidão dizendo "pode pedir" a quem não tem o tempo ou a certidão em dia.
- **Status: 🧪** — passou na lane `verticais-pest` (MySQL), run 46670807628, 2026-12-01 (PR #11711).

---

## UC-PAINEL-06 · Só o superadmin vê o agregado por associação, sem nome de pessoa
- **Persona:** a plataforma (superadmin fora da empresa de uma associação), operadora LGPD de cada associação (ADR 0469 D2).
- **Aceite:** Dado uma associação vinculada, com associadas e planos de cuidado na empresa dela · Quando o
  superadmin abre `/associacoes` · Então é levado ao `/associacoes/plataforma`, e a linha da associação traz
  associadas ativas, planos ativos (plano concluído não conta), plano associacao/premium, módulos ligados na
  assinatura e pendências; o serviço devolve só as chaves `id, nome, cidade, plano, vinculada, ativas,
  planosAtivos, modulos`; nenhum nome, celular ou título de plano, e não existe a prop `associadasVisiveis`.
- **Teste:** `Modules/Associacoes/Tests/Feature/AgregadoDaPlataformaContratoTest.php` — `UC-PAINEL-06`.
- **Regressão que defende:** a plataforma lendo linha (pessoa ou plano) de outra empresa.
- **Status: 🧪**

---

## UC-PAINEL-07 · Usuário de associação, mesmo o Admin dela, não vê o painel da plataforma nem outra associação
- **Persona:** Admin da empresa de uma associação (o `Gate::before` dá tudo, menos `superadmin`).
- **Aceite:** Dado a empresa 99 vinculada a uma ficha da plataforma (98) · Quando o Admin da 99 abre
  `/associacoes/plataforma` ou `/associacoes/empresas` · Então 403; o painel dele (`/associacoes`) traz só a
  ficha da própria empresa, nunca as fichas da plataforma.
- **Teste:** `Modules/Associacoes/Tests/Feature/AgregadoDaPlataformaContratoTest.php` — `UC-PAINEL-07`.
- **Regressão que defende:** um papel de "rede" voltando por permissão de empresa (ADR 0469 D1/D4).
- **Status: 🧪**

---

## UC-PAINEL-08 · O agregado nunca alcança dado clínico nem nome de pessoa
- **Aceite:** O `AgregadoDaPlataforma` (único leitor entre empresas) só lê as tabelas da lista dele
  (`assoc_associacoes`, `assoc_associadas`, `lc_planos`) — `contacts` e `assoc_consentimentos` saíram —,
  não importa Model de módulo clínico, de Direitos, do Juridico nem do NucleoPaciente, e do plano só conta.
- **Teste:** `Modules/Associacoes/Tests/Feature/AgregadoDaPlataformaContratoTest.php` — `UC-PAINEL-08` (lê o código do serviço).
- **Regressão que defende:** alguém "só acrescentar um número" lendo prontuário ou nome de outra empresa.
- **Status: 🧪**

---

## UC-PAINEL-09 · A plataforma abrindo dado clínico dentro da associação fica marcada no registro
- **Aceite:** Dado o superadmin (cadastrado na empresa da plataforma) em suporte dentro da empresa de uma
  associação · Quando um registro de acesso clínico é gravado (LinhaCuidado, Medicina, Psicologia) · Então a
  linha leva `suporte_plataforma: true`; para a equipe da própria associação, nada muda (ADR 0469 D3).
- **Teste:** `Modules/Associacoes/Tests/Feature/AgregadoDaPlataformaContratoTest.php` — `UC-PAINEL-09`.
- **Regressão que defende:** acesso de suporte indistinguível do acesso da equipe no registro.
- **Status: 🧪**

---

## UC-PAINEL-10 · O bloco da ficha no Painel só traz a associação da própria empresa
- **Persona:** equipe ou representante da associação, que desde a ADR 0470 vê no Painel os dados, a diretoria, a regra da mensalidade, as contas que recebem e os atalhos.
- **Aceite:** Dado uma associação com diretoria, conta e assembleia na empresa 98 e outra na 99 · Quando cada usuário abre o Painel ·
  Então a ficha é de uma associação da empresa dele, nunca a da outra; a diretoria da outra não aparece; as contas
  do Financeiro são todas da empresa da sessão; e nenhuma assembleia da outra empresa entra nos atalhos (ADR 0093 · US-ASSOC-004 "nada vaza entre empresas").
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` — `UC-PAINEL-10` (lê a prop deferida `ficha` pelo partial reload, nos dois sentidos 98→99 e 99→98).
- **Regressão que defende:** `fichaDoPainel` sem o `business_id` da sessão, ou contas e assembleias lidas sem escopo de empresa.
- **Status: 🧪** — escrito no item 4 do go-live VivaFibro; veredito vem da lane `verticais-pest` do PR.

---

## UC-PAINEL-11 · Tudo que consulta chega deferido
- **Persona:** quem abre o Painel num celular ou numa conexão lenta: a tela aparece antes dos números.
- **Aceite:** Dado o Painel da associação · Quando a 1ª resposta chega · Então ela não carrega `kpis`,
  `associadasPorAssociacao`, `pendencias`, `prontidao` nem `ficha`; os cinco estão listados em `deferredProps` e chegam
  no partial reload (DoD da US-ASSOC-004: "Props com `Inertia::defer`").
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php` — `UC-PAINEL-11`.
- **Regressão que defende:** uma consulta nova entrar eager no `render` e pesar a 1ª carga de todas as associações.
- **Status: 🧪** — escrito no item 4 do go-live VivaFibro; veredito vem da lane `verticais-pest` do PR.

## UC-PAINEL-12 · A prontidão fala o nome do documento
- **Persona:** quem cuida dos papéis da associação e quer saber o que falta para pedir um recurso.
- **Aceite:** Dado uma oportunidade com documento faltando · Quando a associação abre o Painel · Então lê "Falta: Ata da diretoria", com o nome do documento, e "Falta 1" ou "Faltam 2".
- **Regressão que defende:** o nome interno do documento (`ata_diretoria`) aparecer na tela.
- **Teste:** `tests/js/associacoes-usabilidade-lote.test.tsx` — `UC-PAINEL-12`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** E2E no browser do painel (Pest 4 Browser) com o representante.
- **[BACKLOG]** Unificar a regra de pendência com o Service da onda 3 (tela de associações).

## Trilha do tempo
- 2026-12-25 · UC-PAINEL-12 novo, com teste escrito junto. A tela passa a dizer "associado" em toda parte, como o menu. Nenhum outro UC muda.
- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": bloco que não carrega mostra aviso com "Tentar de novo" na plataforma e na associação. Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-06 · [CC] go-live VivaFibro item 4: UC-PAINEL-10 (isolamento 98×99 do bloco da ficha, ADR 0470) e UC-PAINEL-11 (props deferidas, DoD da US-ASSOC-004). Os UC-PAINEL-00..09 já existiam e estavam cobertos; o que faltava era o bloco da ficha e o defer.
- 2026-12-03 · [CC] avaliação pós-deploy do #11864: coluna Plano ganha pl-4 — o traço de Planos ativos (à direita) encostava no de Plano. Nenhum UC muda.
- 2026-12-03 · [CC] avaliação pós-deploy: coluna Plano com respiro (pr-4) e traço dos vazios sempre em cinza, igual a Módulos ligados. Nenhum UC muda.
- 2026-12-02 · [CC] lote T2 (ADR 0469, sem papel de rede): UC-PAINEL-06..08 reescritos para a plataforma (só superadmin, sem nome); UC-PAINEL-07 passa a ser o Admin da associação sem acesso; UC-PAINEL-09 novo (marca no registro de acesso); teste renomeado para `AgregadoDaPlataformaContratoTest`.
- 2026-12-02 · [CC] lote T1 (ADR 0464): associadas e planos vêm do `AgregadoDaRede`; UC-PAINEL-06..08; UC-PAINEL-01 passa a conferir as chaves novas da linha.
- 2026-12-01 · [CC] lote A2: US-ASSOC-004 fechada; UC-PAINEL-05 revalidado na lane `verticais-pest`.
- 2026-11-13 · [CC] UCs 00–04 escritos da ADR 0451 (D4, D5, D7) e da US-ASSOC-004; teste de contrato 98×99.
- 2026-11-13 · [CC] carimbado por criar-tela.mjs — trio nascido junto (charter + casos + teste). Refs: UI-0013 · ADR 0264 G-1/G-2.
