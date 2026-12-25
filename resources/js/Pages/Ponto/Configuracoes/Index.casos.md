---
id: resources-js-pages-ponto-configuracoes-index-casos
casos: Painel de parâmetros do módulo de ponto · /ponto/configuracoes
irmaos: Index.charter.md (lei) · Reps.casos.md (a tela irmã) · RUNBOOK-configuracoes.md
tecnica: Caso de uso = narrativa do operador + critério de aceite verificável (Dado/Quando/Então)
por_que: é um painel de compliance — o que ele afirma sobre imutabilidade e hash é o que o RH vai repetir numa fiscalização; e é a única tela do módulo que despeja a configuração do servidor no browser.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "69 de 69 UC do Ponto com veredito pass no manifesto scripts/casos-test-results.json (fonte: test-results/pest-ponto-junit.xml). Lane PHP / Pest (Ponto - MySQL) run 34215745965 em main (sha dced5fd3d8, 2026-09-08T10:32Z): 302 passed - 1 skipped - 1009 assertions, coherent=true, provou_algo=true. Li ASSERTIONS, nao a conclusion: 1009 > 0 prova que a suite rodou e nao caiu no skip-as-pass da lane (LC-13). O unico skipped da run nao e UC (o coletor trata skip como nao-pass, e os 69 vieram pass). A lane e ADVISORY: reprova e visivel, nao bloqueia merge."
---

# Casos de Uso & Aceite — Painel de parâmetros do ponto

> **Âncora:** `Index.charter.md` §Mission/§Goals + [ADR 0093](../../../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)
> + [proibicoes.md](../../../../../memory/proibicoes.md) (segredo nunca em superfície que o cliente lê)
> + Portaria MTP 671/2021 (o que o painel afirma sobre imutabilidade é afirmação regulatória).
> Os UC derivam do **contrato**, nunca do `Index.tsx`.
>
> **Status:** ✅ verde na lane · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ vermelho.

## Rastreabilidade

| UC | Caso de uso | Prio | Âncora | Teste | Status |
|----|-------------|------|--------|-------|--------|
| UC-CFGIDX-01 | O painel não entrega ao browser a senha do certificado ICP | must `[T0]` | proibicoes (segredo) + charter §Mission (painel de leitura de *parâmetros*) | `ConfiguracaoContratoTest` | ✅ verde na lane |
| UC-CFGIDX-02 | Todo parâmetro que o painel exibe chega da configuração real | must | `Modules/Ponto/Config/config.php` (o que a apuração usa) + charter §Goals + [US-PONTO-012](../../../../../memory/requisitos/Ponto/SPEC.md) (5ª instância) | `ConfiguracaoContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-CFGIDX-03 | O painel não afirma que assina marcações enquanto a assinatura não existe | must | Portaria MTP 671/2021 + [US-PONTO-009](../../../../../memory/requisitos/Ponto/SPEC.md) (assinatura pendente) + `Modules/Ponto/Config/config.php` | `ConfiguracaoContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-CFGIDX-04 | Empresa que não ajustou nada segue exatamente o padrão do sistema | must | `D-CFG-POR-BUSINESS` ([W] 2026-12-15) + [US-PONTO-022](../../../../../memory/requisitos/Ponto/SPEC.md) + `Modules/Ponto/Config/config.php` | `ConfiguracaoPorEmpresaContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-CFGIDX-05 | O ajuste vale só para a empresa que gravou e volta ao padrão quando igualado | must `[T0]` | `D-CFG-POR-BUSINESS` + ADR 0093 + [US-PONTO-022](../../../../../memory/requisitos/Ponto/SPEC.md) | `ConfiguracaoPorEmpresaContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-CFGIDX-06 | Valor fora da faixa legal não grava nada | must | CLT Art. 58 §1º, 66, 71, 73 + [US-PONTO-022](../../../../../memory/requisitos/Ponto/SPEC.md) | `ConfiguracaoPorEmpresaContratoTest` | 🧪 teste cita o UC, sem veredito |
| UC-CFGIDX-07 | Sem a permissão de gerenciar, salvar é negado e nada grava | must | `ponto.configuracoes.manage` (`DataController`) + [US-PONTO-022](../../../../../memory/requisitos/Ponto/SPEC.md) | `ConfiguracaoPorEmpresaContratoTest` | 🧪 teste cita o UC, sem veredito |

**Resolvido em 2026-09-28 — o painel lia 13 chaves que não existem** (fato datado; o registro de 2026-09-08 está no histórico do git deste arquivo)

- Em 2026-09-08 a contagem **medida em runtime** era: das 15 chaves que o `Index.tsx` lia no formato
  `config.<bloco>?.<chave>`, **2 existiam e 13 não**. Boa parte era nome trocado
  (`tolerancia_marcacao_minutos` × `tolerancia_minutos_por_marcacao`) e duas tinham outra unidade
  (horas × minutos). O efeito não era cosmético: o painel dizia **"desligada"** para a imutabilidade
  dos REPs e **"Não"** para NSR sequencial e validação de hash, numa tela que sustenta conversa com
  fiscalização (Portaria MTP 671/2021).
- **O conserto (decisão [W] 2026-09-28, "conserta a leitura das chaves de config"):** a tela passou
  a ler as chaves reais, com o conjunto de parâmetros do protótipo (que já usava os nomes do config).
  O controller passou a enviar `marcacao` (imutabilidade e hash moram lá, não em `rep`) e `esocial`
  (por allowlist), e do certificado ICP sai só o booleano `certificado_icp_configurado`. As chaves sem
  nenhum equivalente no config (`noturno_inicio/fim`, `versao_portaria`) saíram da tela, em vez de
  virarem chave inventada.
- **Defesa:** `UC-CFGIDX-02`, abaixo. É a 5ª instância da [US-PONTO-012](../../../../../memory/requisitos/Ponto/SPEC.md).

Outros `[BACKLOG]` desta tela:

- ~~`[BACKLOG]` Parâmetros editáveis por business~~ — **respondido em 2026-12-15:** [W] liberou a
  edição (*"Ponto pode editar sim e turno"*), escopo CLT + Banco de Horas. Contrato em `UC-CFGIDX-04..07`.
- `[BACKLOG]` A tela não tem teste que prove que os parâmetros CLT exibidos são os **vigentes** (Art.
  58/59/66/71/73). O `UC-CFGIDX-01` afirma que o bloco `clt` chega, mas não que cada número bate com
  a apuração — quem apura é o `ApuracaoService`, e amarrar os dois é trabalho próprio.

---

## UC-CFGIDX-01 · O painel não entrega ao browser a senha do certificado ICP · `must` `[T0]`

- **Persona:** qualquer usuário com `ponto.access` — inclusive um que só deveria consultar tolerâncias.
  A senha do certificado ICP-Brasil assina marcação de ponto (PKCS#7 A1); quem a tem pode assinar
  registro de jornada em nome do empregador.
- **Aceite:** Dado que o certificado ICP está configurado (caminho e senha definidos) · Quando abro
  `/ponto/configuracoes` · Então **nem a senha nem o caminho** do certificado aparecem no que é
  entregue à tela — e, ao mesmo tempo, os parâmetros que o painel existe para mostrar (as tolerâncias
  CLT) **continuam chegando**.
- **Teste:** `Modules/Ponto/Tests/Feature/ConfiguracaoContratoTest.php` — `UC-CFGIDX-01`.
- **Contrato:** charter §Mission (*"painel de leitura… tolerâncias e limites CLT"* — parâmetros, não
  credenciais) · [proibicoes.md](../../../../../memory/proibicoes.md) (segredo não vive em superfície
  que o cliente lê; a fonte canônica é o Vaultwarden) · LGPD/segurança básica.
- **Regressão que defende:** a que **já tinha acontecido** — este UC nasce de um achado, não de uma
  hipótese. `ConfiguracaoController@index` fazia `Inertia::render(…, ['config' => config('pontowr2')])`,
  e prop Inertia viaja inteira no HTML. A sonda com sentinela confirmou: a senha saía no corpo da
  resposta. Reintroduzir "manda o config inteiro, a tela filtra" traz o vazamento de volta — filtro em
  TypeScript não filtra nada, porque o dado já viajou.
- **As duas metades do assert, e por que as duas:** só *"o segredo não aparece"* passaria também num
  cenário em que a tela parou de receber configuração nenhuma (verde por vácuo — LC-13). Por isso o
  caso afirma **junto** que o bloco `clt` continua chegando com as tolerâncias.
- **Como o assert é escrito:** ele procura o **valor** da sentinela e o **nome da chave**, não a forma
  do filtro. Existe mais de uma correção legítima (allowlist de blocos, `Arr::except`, um Resource) e
  um assert sobre a forma reprovaria as outras.
- **Status: 🧪 verde no CT 100, sem veredito de lane.**

---

## UC-CFGIDX-02 · Todo parâmetro que o painel exibe chega da configuração real · `must`

- **Persona:** o gestor de RH que consulta o painel para responder a uma fiscalização (tolerâncias do
  Art. 58, interjornada do Art. 66, imutabilidade das marcações).
- **Aceite:** Dado o config do módulo (`Modules/Ponto/Config/config.php`) · Quando abro
  `/ponto/configuracoes` · Então **toda** leitura `config.<bloco>?.<chave>` que a tela faz encontra a
  chave no payload do controller. Nenhum parâmetro exibido cai no "—"/"Não" por falta de chave.
- **Teste:** `Modules/Ponto/Tests/Feature/ConfiguracaoContratoTest.php` — `UC-CFGIDX-02`.
- **Contrato:** o config do módulo, que é o que a apuração usa; a tela é o lado que pode mentir.
  Por isso o teste extrai as leituras do próprio `.tsx` e confere contra o payload, em vez de listar
  chaves à mão (lista à mão envelhece junto com a tela).
- **Anti-vácuo:** o teste exige ao menos 20 leituras extraídas. Se o `.tsx` mudar a forma de leitura,
  a regex casaria zero e o caso passaria sem verificar nada (LC-13).
- **Mordida medida (2026-09-28, por texto, dois lados):** contra o `.tsx` anterior ao conserto a
  extração acha 15 leituras e **13 sem chave no config**, as mesmas 13 do registro de 2026-09-08;
  contra o `.tsx` corrigido, 30 leituras e 0. O veredito da lane ainda não existe.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

---

## UC-CFGIDX-03 · O painel não afirma que assina marcações enquanto a assinatura não existe · `must`

- **Persona:** o gestor de RH que mostra o painel a um fiscal como prova de conformidade.
- **Aceite:** Dado o config do módulo · Quando abro
  `/ponto/configuracoes` · Então a linha "Assinar marcações (ICP-Brasil)" diz **"Não"**.
- **Teste:** `Modules/Ponto/Tests/Feature/ConfiguracaoContratoTest.php` — `UC-CFGIDX-03`.
- **Contrato:** Portaria MTP 671/2021 (o painel é afirmação regulatória) + o estado real do sistema:
  a assinatura ICP **não está implementada** ([US-PONTO-009](../../../../../memory/requisitos/Ponto/SPEC.md)
  / GAP-PONTO-001).
- **Regressão que defende (medida em 2026-09-28):** o config trazia `'assinar_marcacoes' => true`
  fixo, e o smoke em produção (biz=1) mostrou "Assinar marcações: Sim" ao lado de "Certificado ICP
  configurado: Não". Varredura em `origin/main`: nenhum código lê a flag nem
  `certificado_icp_path`/`certificado_icp_pass`, e nada grava `ponto_marcacoes.assinatura_digital`.
  O valor passou a ser `false` literal (não `env()`: ligar exige implementar a assinatura).
- **Quando a assinatura existir:** quem implementar troca a flag no config no mesmo PR e revisa
  este caso.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

- 2026-12-14 · revalidado na onda F de usabilidade do Ponto (PR claude/admiring-brahmagupta-n35u12-ponto): só apresentação — sumário com âncoras, pares como lista de definição, "Não definido" no lugar de "— min", microcopy sem jargão. Nenhuma regra de marcação, banco de horas, apuração ou fechamento mudou; nenhum UC antigo muda de aceite nem de status.

---

## UC-CFGIDX-04 · Empresa que não ajustou nada segue exatamente o padrão do sistema · `must`

- **Persona:** o gestor de RH de uma empresa que nunca abriu o diálogo de edição.
- **Aceite:** Dado a empresa 98 sem linha em `ponto_configuracoes` · Quando a apuração lê qualquer
  parâmetro editável e quando abro `/ponto/configuracoes` · Então o valor é o de
  `Modules/Ponto/Config/config.php`, chave por chave, e nenhum parâmetro aparece como "ajustado".
- **Por que importa:** é a prova de que ligar a edição não muda nada para quem não editou (regra
  mestre de valor: dois caminhos independentes, o valor da apuração e o bloco da tela).
- **Teste:** `Modules/Ponto/Tests/Feature/ConfiguracaoPorEmpresaContratoTest.php` — `UC-CFGIDX-04`.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

---

## UC-CFGIDX-05 · O ajuste vale só para a empresa que gravou e volta ao padrão quando igualado · `must` `[T0]`

- **Aceite:** Dado a empresa 98 grava tolerância por marcação e prazo do banco · Então a apuração da
  98 lê os valores novos, a tela marca "ajustado pela empresa", e a empresa 99 segue o padrão, sem
  linha gravada · Quando a 98 grava de novo o valor do padrão · Então o ajuste é apagado.
- **Teste:** `Modules/Ponto/Tests/Feature/ConfiguracaoPorEmpresaContratoTest.php` — `UC-CFGIDX-05`.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

---

## UC-CFGIDX-06 · Valor fora da faixa legal não grava nada · `must`

- **Aceite:** tolerância acima de 5 min (Art. 58 §1º), interjornada abaixo de 11 h (Art. 66),
  intervalo abaixo de 30 min (Art. 71), adicional noturno abaixo de 20% (Art. 73), HE abaixo de
  50%, prazo do banco acima de 12 meses e texto no lugar de número voltam com erro, e a contagem de
  linhas da empresa não muda.
- **Teste:** `Modules/Ponto/Tests/Feature/ConfiguracaoPorEmpresaContratoTest.php` — `UC-CFGIDX-06`.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

---

## UC-CFGIDX-07 · Sem a permissão de gerenciar, salvar é negado e nada grava · `must`

- **Aceite:** usuário só com `ponto.access` abre a tela (controle positivo, 200) sem o botão
  "Editar" (`pode_editar` falso), e o `PUT /ponto/configuracoes` dele dá 403 sem gravar nada.
- **Teste:** `Modules/Ponto/Tests/Feature/ConfiguracaoPorEmpresaContratoTest.php` — `UC-CFGIDX-07`.
- **Status: 🧪 teste cita o UC, sem veredito de lane.**

---

## UC-APUR-29 · A loja com acordo próprio usa a regra dela, e o que ela não mudou segue a empresa · `must`

- **Aceite:** Dado uma loja com tolerância diferente · Quando o dia é calculado · Então quem trabalha
  nela usa a regra da loja e quem trabalha em outra usa a da empresa. Mudar a regra da empresa depois
  muda só o que a loja não ajustou. Limites da CLT valem para as duas.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-29`.
- **Status: 🧪**

---

## UC-APUR-30 · Sem ligar a conta nova, o dia sai igual ao de antes de publicar · `must`

- **Aceite:** Dado uma empresa que não ligou "Conta nova do dia" · Quando um dia é calculado, ou recalculado por um ajuste aprovado · Então atraso, falta, extra, noturno e banco saem iguais aos de antes, em todos os cenários do teste.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-30`.
- **Status: 🧪**

---

## UC-APUR-31 · Voltar tarde do almoço é atraso, e consulta no horário do atraso abona · `must`

- **Aceite:** Dado escala com almoço das 12h às 13h · Quando a pessoa volta às 14h · Então o dia tem 60 minutos de atraso; se ela compensa no mesmo dia, o atraso não vai para a folha e o dia mostra o aviso.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-31`.
- **Status: 🧪**

---

## UC-APUR-32 · Folga descontada do banco de horas debita as horas do dia uma vez só e não é falta · `must`

- **Aceite:** Dado jornada de 8 horas · Quando a folga é "descontar do banco" · Então o saldo cai 8 horas, uma vez.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-32`.
- **Status: 🧪**

---

## UC-APUR-33 · Crédito do banco que passa do prazo sai do saldo e vai para a folha, em todas as pessoas · `must`

- **Aceite:** Dado "Crédito vence no prazo" ligado · Quando passa o prazo · Então o crédito não compensado sai do saldo de cada pessoa e aparece no resumo do contador como hora a pagar (CLT art. 59, §§ 2º e 5º).
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-33`.
- **Status: 🧪**

---

## UC-APUR-34 · Quem trabalhou a noite toda e continuou de manhã recebe o adicional até sair, menos na 12x36 · `must`

- **Aceite:** Dado jornada das 22h às 9h · Quando o dia é calculado · Então o adicional vai até as 9h (CLT art. 73, § 5º); na 12x36 para às 5h (art. 59-A, parágrafo único).
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-34`.
- **Status: 🧪**

---

## UC-APUR-35 · Ninguém decide o próprio ajuste quando a empresa liga a regra · `must`

- **Aceite:** Dado "Ajuste de ponto só por outra pessoa" ligado · Quando a pessoa tenta aprovar ou recusar o dela, um por um ou em lote · Então o pedido continua esperando outra pessoa.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-35`.
- **Status: 🧪**

---

## UC-APUR-36 · Calcular sozinho e lançar no saldo só ligam junto com a conta nova · `must`

- **Aceite:** Dado a conta nova desligada · Quando a empresa tenta ligar uma das duas · Então a tela recusa e explica.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-36`.
- **Status: 🧪**

---

## UC-APUR-37 · Quem trabalha direto pelo almoço e sai no horário recebe a hora a mais · `must`

- **Aceite:** Dado escala das 8h às 17h com almoço das 12h às 13h e a conta nova ligada · Quando a pessoa bate 8h e 17h, sem intervalo · Então o dia tem 60 minutos de extra e o aviso de intervalo; quem sai ao meio-dia não ganha extra.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-37`.
- **Status: 🧪**

---

## UC-APUR-39 · Mês fechado resiste ao comando, à corrida e ao lote · `must`

- **Aceite:** Dado um mês fechado · Quando rodo `ponto:apurar-dias` à mão, com a conta nova ou a de antes · Então o dia fica como estava e o comando diz quantos pulou · E fechar o mês no meio de um cálculo espera o cálculo terminar · E o lote de aprovações pula o pedido de mês fechado e aprova os outros.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-39`.
- **Status: 🧪**

---

## UC-APUR-38 · Licença ou feriado lançado depois não muda dia já gravado · `must`

- **Aceite:** Dado a conta nova desligada, ou ligada com o mês já fechado · Quando alguém aprova licença ou cadastra feriado numa data já apurada · Então o dia gravado fica como estava.
- **Teste:** `Modules/Ponto/Tests/Feature/ApuracaoJornadaContratoTest.php` — `UC-APUR-38`.
- **Status: 🧪**
