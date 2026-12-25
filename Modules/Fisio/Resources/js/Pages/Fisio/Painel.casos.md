---
id: modules-fisio-pages-fisio-painel-casos
casos: Fisio · Painel · /fisio
irmaos: Painel.charter.md (lei) · Painel.tsx (tela)
tecnica: Caso de uso = narrativa do fisioterapeuta + critério de aceite verificável (Dado/Quando/Então)
por_que: o painel decide quem o fisioterapeuta chama hoje. Número errado de adesão esconde quem vai abandonar; fila de atenção que perde dor alta ou sinal de alerta é risco clínico; paciente de outra clínica no painel é vazamento Tier 0.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — US-FISIO-010 (2026-10-18) liga FisioPainelTest, FisioMultiTenantTest e FisioModuloVisibilidadeTest na lane Verticais · MySQL; o veredito é da lane. UC-FPN-05 depende do portal (F::portalPronto → PortalTokenService, US-FISIO-007) e UC-FPN-07 do job de WhatsApp (US-FISIO-009)."
related_us: [US-FISIO-009, US-FISIO-072]
---

# Casos de Uso & Aceite — Fisio · Painel (`/fisio`)

> **Âncora:** ADR 0437 (§4 a §8) e o handoff F1 "Constância" (T-02, T-09, T-10). Os UCs não derivam do `.tsx` (nasceram antes dele, com a suíte TDD).
>
> **Status:** ✅ passa (veredito no manifesto) · 🧪 teste cita o UC, sem veredito coletado · ⬜ não verificado · ❌ quebrou. **O veredito é da lane, nunca desta leitura** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FPN-01 | menu e rotas só com o pacote `fisio_module` | must | `FisioModuloVisibilidadeTest`, `FisioModuloContratoTest` |
| UC-FPN-02 | adesão 7d bate com os check-ins | must | `FisioPainelTest`, `AdesaoCalculatorTest` |
| UC-FPN-03 | dor subiu ≥2 e persiste, ou dor ≥ limiar → atenção | must | `FisioPainelTest`, `AtencaoDetectorTest` |
| UC-FPN-04 | sem registro ≥4 dias, ou sinal de alerta → atenção na hora | must | `FisioPainelTest`, `FisioCheckinTest`, `AtencaoDetectorTest` |
| UC-FPN-05 | tabela com nível e sequência derivados | should | `FisioPainelTest` |
| UC-FPN-06 | painel não mistura clínicas | must | `FisioMultiTenantTest` |
| UC-FPN-07 | lembrete diário: 1 por paciente por dia | must | `FisioWhatsappJobTest` |
| UC-FPN-08 | lembrete respeita silêncio, teto por hora e canal caído | must | `FisioWhatsappJobTest`, `AgendaDeEnvioTest` |
| UC-FPN-09 | envio de WhatsApp que não chegou vira link `wa.me` no painel | must | `FisioPainelEnviosFalhosTest` |
| UC-FPN-10 | "Prescrever" direto do Painel: escolhe o paciente e abre a aba Programa | should | `FisioPainelPrescreverTest` |
| UC-FPN-11 | layout do protótipo: KPIs mono 30px com destaque, fila única ao lado da agenda | could | `FisioPainelPrescreverTest` |
| UC-FPN-12 | tabela com filtros Todos · Em risco · Alta próxima e colunas Questionário · Financeiro · Próxima, montadas no servidor | should | `FisioPremiumVisualTest` |
| UC-FPN-13 | fila de atenção pelo teclado: J desce, K sobe, E abre | could | `FisioPremiumVisualTest` |
| UC-FPN-14 | variação e tendência de cada KPI calculadas no servidor | should | `FisioPremiumVisualTest` |
| UC-FPN-15 | abaixo de 768px cada paciente vira um cartão com os mesmos dados da linha | should | `fisio-usabilidade-onda3.test.tsx` |

---

## UC-FPN-01 · Só quem contratou vê o Fisio `[T0]` · `must`
- **Persona:** dono de uma clínica que não contratou o módulo.
- **Aceite:** Dado um business sem o pacote `fisio_module` · Quando o usuário abre a sidebar ou digita `/fisio` · Então o item "Fisio" não aparece e toda rota do módulo responde 403, sem gravar nada. Com o pacote e sem `fisio.access`, também 403. Desligar o pacote corta o acesso no request seguinte.
- **Regressão que defende:** menu de outro vertical aparecendo para cliente que não o contratou; liberação por `if ($business_id === N)`.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioModuloVisibilidadeTest.php` · `Modules/Fisio/Tests/Feature/FisioModuloContratoTest.php`
- **Status: 🧪**

## UC-FPN-02 · Adesão 7d honesta · `must`
- **Persona:** fisioterapeuta abrindo o painel de manhã.
- **Aceite:** Dado um paciente com meta de N sessões por semana · Quando o painel calcula a adesão · Então ela é o nº de dias, entre hoje-6 e hoje, com check-in que tem ≥1 exercício feito, dividido por N, arredondado, no máximo 100%. Check-in sem exercício não conta; sem programa ativo a adesão é vazia (não 0%) e não entra na média; meta 0 é proibida já no cadastro.
- **Regressão que defende:** adesão acima de 100% (painel que mente para cima); divisão por zero; paciente sem programa puxando a média para baixo.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPainelTest.php` · `Modules/Fisio/Tests/Unit/AdesaoCalculatorTest.php`
- **Status: 🧪**

## UC-FPN-03 · Dor que piora chama atenção · `must`
- **Persona:** fisioterapeuta.
- **Aceite:** Dado os dois últimos registros com dor informada · Quando a dor subiu 2 pontos ou mais · Então o paciente entra em "precisa de atenção" com o motivo `dor_subiu`. Subir 1 não entra; se o último voltou a cair, não entra. Dor ≥ limiar do programa (padrão 7) no último registro → `dor_alta`.
- **Regressão que defende:** piora silenciosa entre consultas.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPainelTest.php` · `Modules/Fisio/Tests/Unit/AtencaoDetectorTest.php`
- **Status: 🧪**

## UC-FPN-04 · Quem sumiu ou deu sinal de alerta aparece já · `must`
- **Persona:** fisioterapeuta.
- **Aceite:** Dado um programa ativo · Quando passam 4 dias ou mais sem check-in (contando de `starts_at` se nunca registrou) · Então entra com `sem_registro`; 3 dias não; sem programa ativo, nunca. Quando o último check-in tem sinal de alerta · Então entra com `sinal_de_alerta` no mesmo instante, sem esperar job.
- **Regressão que defende:** abandono percebido só na consulta seguinte; sinal de alerta esperando o fim do dia.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPainelTest.php` · `Modules/Fisio/Tests/Feature/FisioCheckinTest.php` · `Modules/Fisio/Tests/Unit/AtencaoDetectorTest.php`
- **Status: 🧪**

## UC-FPN-05 · Nível e sequência na tabela · `should`
- **Persona:** fisioterapeuta.
- **Aceite:** Dado um paciente com check-ins · Quando o painel lista · Então nível e sequência são calculados do ledger e dos check-ins (os mesmos números do portal) e paciente bloqueado não aparece.
- **Regressão que defende:** coluna de nível editável que diverge do que o paciente vê.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPainelTest.php`
- **Status: 🧪**

## UC-FPN-06 · Painel de uma clínica não conta paciente de outra `[T0]` · `must`
- **Persona:** invariante multi-tenant (ADR 0093).
- **Aceite:** Dado pacientes e check-ins nas empresas 98 e 99 · Quando a 98 abre o painel · Então KPIs, fila e tabela contam só a 98.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioMultiTenantTest.php`
- **Status: 🧪**

## UC-FPN-07 · Um lembrete por dia, no máximo · `must`
- **Persona:** paciente com programa ativo que ainda não registrou o dia.
- **Aceite:** Dado consentimento de WhatsApp vigente · Quando o lembrete diário roda (inclusive mais de uma vez) · Então sai no máximo 1 mensagem por paciente por dia; quem já registrou o dia, quem não tem programa ativo, quem revogou o WhatsApp e business sem módulo não recebem.
- **Regressão que defende:** spam de lembrete por retry de fila; mensagem para quem revogou (LGPD).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioWhatsappJobTest.php`
- **Status: 🧪**

## UC-FPN-08 · O lembrete não acorda ninguém nem queima o número · `must`
- **Persona:** paciente (horário de silêncio) e clínica (número de WhatsApp sem banimento; ADR 0437 §13.1 (c) e (e)).
- **Aceite:** Dado o horário de silêncio de `config('fisio.whatsapp.silencio')` (padrão 21:00–07:00, fuso da clínica) · Quando o lembrete roda dentro dele · Então a mensagem é agendada para o fim do silêncio, não enviada na hora. No mesmo número, nunca mais que `teto_por_hora` envios numa janela de 60 min, com intervalo sorteado entre `intervalo_min_segundos` e `intervalo_max_segundos` entre mensagens. Canal desconectado ou banido no módulo `Whatsapp` → nenhum envio automático (o alerta de canal caído é do módulo Whatsapp).
- **Regressão que defende:** rajada de mensagens com cadência fixa (padrão de automação que leva a banimento); lembrete de madrugada.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioWhatsappJobTest.php` · `Modules/Fisio/Tests/Unit/AgendaDeEnvioTest.php`
- **Status: 🧪**

## UC-FPN-09 · O WhatsApp que não chegou vira envio à mão `[T0]` · `must`
- **Persona:** recepção da clínica abrindo o painel; paciente que ficaria sem lembrete.
- **Aceite:** Dado um lembrete ou envio de programa reservado hoje · Quando o módulo `Whatsapp` gravou só tentativas `failed` da mensagem (ou ela ficou na fila mais de 30 min depois do horário previsto), ou o número da clínica está desconectado/banido depois do horário do lembrete · Então o painel lista o paciente, o tipo e o motivo, com link `wa.me` pré-preenchido com o mesmo texto. Mensagem que chegou (`sent`/`delivered`/`read` em alguma tentativa) não aparece. Paciente de outra clínica não aparece. Dois pacientes com o mesmo celular (responsável comum): a falha de um não aparece no outro, porque o texto é casado com o nome do paciente. Paciente sem consentimento de WhatsApp vigente aparece sem link. Quem não tem `fisio.editar` vê a lista sem link (o programa leva o código do portal).
- **Regressão que defende:** paciente sem lembrete em silêncio quando o canal falha; envio à mão para quem revogou o WhatsApp (LGPD); falha de outra clínica no painel (Tier 0).
- **Fora:** lembrete que não saiu porque o canal caiu e voltou antes da consulta ao painel (não há registro sem gravar linha nova); programa com canal caído já recebe o `wa.me` no clique.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPainelEnviosFalhosTest.php`
- **Status: 🧪**

---

## UC-FPN-10 · Prescrever sem passar pela lista · `should`
- **Persona:** fisioterapeuta que abre o sistema para montar o programa de alguém.
- **Aceite:** Dado o Painel · Quando clica "Prescrever" (ou aperta P fora de um campo de texto) · Então abre a busca de pacientes ativos; ao escolher um · Então vai para `/fisio/pacientes/{id}/programa`. Antes da lista chegar, a busca diz "Carregando pacientes…", nunca "nenhum paciente".
- **Regressão que defende:** prescrever exigir três cliques (Pacientes → ficha → aba Programa); atalho P disparando enquanto se digita.
- **Fonte:** `prototipo-ui/cowork/Wagner/prototipos/fisio/Main.dc.html` (botão primário do cabeçalho).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPainelPrescreverTest.php`
- **Status: 🧪**

## UC-FPN-11 · O Painel do protótipo · `could`
- **Persona:** fisioterapeuta.
- **Aceite:** Os 4 KPIs saem em mono 30px e o primeiro (adesão) em destaque. Alerta clínico (barra vermelha) e risco de abandono (barra âmbar) ficam numa só "Fila de atenção · N", ao lado da "Agenda de hoje"; quem tem os dois aparece uma vez, no alerta. Os contratos `fisio-painel-fila-clinico`, `-fila-abandono`, `-agenda-hoje`, `-tabela` e `-envios-falhos` continuam.
- **Regressão que defende:** voltar ao painel de cartões soltos que o [W] reprovou; perder um contrato que o teste de navegador usa.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPainelPrescreverTest.php`
- **Status: 🧪**
## UC-FPN-12 · Quem está em risco e quem está perto da alta · `should`
- **Persona:** fisioterapeuta olhando a tabela de pacientes ativos.
- **Aceite:** Dado pacientes com e sem questionário, pacote e sessão marcada · Quando o Painel abre · Então cada linha traz a última resposta de questionário (sigla, escore e a diferença para a resposta anterior do mesmo instrumento, sem dizer se melhorou), o pacote ativo (usadas/total, esgotado ou vencido — nunca valor) e a próxima sessão agendada ou confirmada. Os filtros Todos · Em risco · Alta próxima mostram a contagem; "Em risco" = está na fila de atenção; "Alta próxima" = pacote ativo com até 2 sessões restantes. Sem dado, a coluna mostra "—" ou "Avulso".
- **Regressão que defende:** a tela calcular status por conta própria e discordar da fila; mostrar valor em dinheiro no Painel; interpretar a pontuação do questionário (ADR 0437 §5).
- **Fonte:** `prototipo-ui/cowork/Wagner/prototipos/fisio/Main.dc.html` (tabela "Pacientes ativos").
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPremiumVisualTest.php`
- **Status: 🧪**

## UC-FPN-13 · A fila anda pelo teclado · `could`
- **Persona:** fisioterapeuta resolvendo a fila de manhã.
- **Aceite:** Com a fila aberta e o foco fora de campo de texto · J marca o próximo item, K o anterior, E abre a ação do item marcado (a ficha do paciente). O item marcado recebe o foco do teclado, e o leitor de tela anuncia o paciente. Dentro de campo de texto as teclas digitam normalmente. A dica "J K navegar · E resolver" aparece no cabeçalho da fila.
- **Regressão que defende:** atalho disparando enquanto se digita; fila que só anda com o mouse.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPremiumVisualTest.php`
- **Status: 🧪**

## UC-FPN-14 · Cada número diz para onde está indo · `should`
- **Persona:** fisioterapeuta.
- **Aceite:** Cada KPI traz a variação calculada no servidor — adesão em pontos e dor média contra 30 dias atrás, pacientes novos em 30 dias, registros contra os 7 dias anteriores — e a linha de 5 semanas. Sem valor nos dois pontos, a variação é nula e a tela mostra a explicação do número, nunca um valor inventado.
- **Regressão que defende:** variação feita no navegador com dado parcial; seta "melhorou" sem base.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioPremiumVisualTest.php`
- **Status: 🧪**

## UC-FPN-15 · Pacientes ativos na tela estreita · `should`
- **Aceite:** Abaixo de 768px a tabela dá lugar a um cartão por paciente com adesão, última dor, questionário, próxima sessão e pacote, os mesmos valores e filtros da tabela. De 768px para cima, a tabela do protótipo não muda.
- **Regressão que defende:** tabela de 860px que obrigava a rolar para o lado no celular e escondia a próxima sessão.
- **Teste:** `tests/js/fisio-usabilidade-onda3.test.tsx`
- **Status: 🧪**

## Backlog (prosa honesta — vira UC quando ganhar teste que o cite)

- `[BACKLOG]` Navegação por teclado na tabela (J/K) — a fila já anda (UC-FPN-13); a tabela não.
- `[BACKLOG]` Bloco "Câmera · semana" do protótipo — o Fisio ainda não registra séries da câmera.
- `[BACKLOG]` Painel responde em ≤ 800 ms p50 com 300 pacientes — sem medição no CI.

## Trilha do tempo
- 2026-12-25 · volta na clínica de demonstração — a hora da sessão passa a ser a da clínica (UC-FAG-10 da Agenda). Casos revalidados com a suíte da Fisio verde: nenhum UC muda.
- 2026-12-24 · usabilidade, onda 3 — cartões na tela estreita (UC-FPN-15), foco de teclado de verdade em J/K (UC-FPN-13) e aviso com "Tentar de novo" quando uma parte do Painel não carrega. Os demais UCs inalterados: os números continuam vindo do servidor.
- 2026-12-01 · US-FISIO-072 — padrão premium do protótipo: variação e linha nos KPIs (UC-FPN-14), filtros e colunas Questionário · Financeiro · Próxima (UC-FPN-12), fila por teclado (UC-FPN-13). UC-FPN-05 revalidado: nível e sequência seguem na linha do paciente. UC-FPN-01..11 inalterados.
- 2026-11-30 · US-FISIO-071 / US-FISIO-025 — Painel no padrão do protótipo com "Prescrever" (UC-FPN-10/11), plano grátis (UC-FPI-22) e NFS-e de fisioterapia (UC-FFI-07). UCs antigos inalterados.
- 2026-11-30 · US-FISIO-070 — tela no padrão de navegação do Fisio (cabeçalho com as abas do módulo ou da ficha, ADR 0418). Casos revalidados: nenhum UC muda de comportamento.
- 2026-10-19 · etapa 02 T-09e — fallback humano no painel, lido de `activity_log` (reserva do Fisio) e `whatsapp_messages` (módulo Whatsapp), sem tabela própria; UC-FPN-09 nasce com o teste.
- 2026-10-19 · US-FISIO-009 — lembrete diário pelo módulo `Whatsapp` existente; UC-FPN-08 (silêncio, teto por hora, intervalo aleatório, canal caído) nasce com o teste.
- 2026-10-17 · suíte TDD da F1 — casos nascem antes da tela e do código, junto com os testes que os citam.
- 2026-10-18 · US-FISIO-010 — tela `Painel.tsx`, rota `GET /fisio` (`fisio.painel`) e charter. Fila separada em Alerta (`dor_subiu`, `dor_alta`, `sinal_de_alerta`) e Risco de abandono (`sem_registro`), via `AtencaoDetector::separar`. Status dos UCs segue 🧪 até o veredito da lane.
- 2026-11-04 · Lote 1 (canvas Prescreve Pro, ADR 0438) — ajuste só de forma na tela: números em mono, barra de adesão, pílula colorida e avatar nas filas, título. UCs inalterados; comportamento e dados iguais.
