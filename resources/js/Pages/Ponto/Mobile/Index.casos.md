---
casos: Ponto/Mobile/Index — REP-P no celular
irmaos: Index.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — o contrato de teste nasce junto com a tela, não depois.
owner: wagner
last_run: "2026-12-28"
---

# Casos de Uso & Aceite — Ponto/Mobile/Index

<!-- REVALIDAÇÃO 2026-12-23 (G-6): a tela mudou em 23/12 (#13280) só na montagem do menu, que passou para o layout persistente. Reli os casos contra a tela de hoje e nenhum muda. Sem rodar teste novo. -->

> **Cobre:** US-PONTO-001 (UC-REPP-01..05) · US-PONTO-020 (UC-REPP-17..23).

> **Fonte dos UC:** tabela EARS §C da thread 06 do playbook do Ponto
> (`prototipo-ui/cowork/Wagner/cowork-inbox/ponto/playbook/06-rep-p.md`) + ADR 0383 + W5. **Não** o `.tsx`.
> **Status:** ✅ passa · 🧪 teste cita o UC e passa · ⬜ não verificado · ❌ quebrou.
> Testes: `Modules/Ponto/Tests/Feature/RepPMobileContratoTest.php` (tela) e
> `Modules/Ponto/Tests/Feature/Wave28MobileMarcacaoTest.php` (API).

---

## UC-REPP-00 · Chego na tela pela aba do Ponto, sem digitar URL
- **Persona:** colaborador (ou RH) no Ponto.
- **Aceite:** Dado o header de módulo do Ponto · Quando abro as abas · Então existe "REP-P (celular)",
  10ª, entre Colaboradores e Importações, levando a `/ponto/mobile` (200).
- **Regressão que defende:** tela no ar sem caminho de chegada.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-01 · Bato o ponto e a marcação nasce no MEU cadastro, com NSR do servidor
- **Persona:** Técnico Repair, no celular, em obra.
- **Aceite:** Dado colaborador com `controla_ponto` e GPS dentro do limite · Quando bato "Entrada" ·
  Então grava `REP_P` no meu `colaborador_config_id`, com NSR e hash, `dispositivo_id = mobile:{uuid}`;
  e a marcação aparece em "Hoje" quando recarrego a tela.
- **Regressão que defende:** marcação gravada em outro colaborador/empregador; NSR gerado no cliente.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-02 · GPS fraco não bate — sem "mesmo assim"
- **Aceite:** Dado precisão acima de 500 m · Quando tento bater · Então 422 com a mensagem do
  serviço e nada é gravado; a tela não tem caminho para forçar (W5).
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-03 · Fora da área da empresa grava e vai para revisão
- **Aceite:** Dado geofence configurado e eu fora dele · Quando bato · Então grava **e** volta
  `revisar = true` ("fora da área").
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-04 · Sem cadastro de ponto, a tela diz isso e não deixa bater
- **Aceite:** Dado usuário sem `ponto_colaborador_config` (ex.: o gestor abrindo a aba) · Quando
  abro `/ponto/mobile` · Então `colaborador` é nulo (estado vazio) e `POST /ponto/mobile/marcar` → 403.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-24 · Sem cadastro, a tela explica e mostra o próximo passo (não parece quebrada)
- **Contrato:** [W] 2026-12-06 — usabilidade ≥ 9,75; o smoke de produção lia o estado vazio do
  UC-REPP-04 como tela quebrada. A regra do UC-REPP-04 não muda (sem cadastro não bate).
- **Aceite:** Dado usuário sem cadastro de ponto · Quando abro `/ponto/mobile` · Então vejo o motivo,
  o que a tela faz quando há cadastro e o próximo passo: com `ponto.access`, atalhos para
  Colaboradores e para o Painel; sem, pedir ao RH e recarregar. Nenhum botão de bater ponto.
- **Teste:** `tests/js/ponto-mobile-layout.test.tsx` — *"UC-REPP-24"*.
- **Status: 🧪** — teste cita o UC e passou local (vitest, 2026-12-06); veredito da lane JS no CI.

## UC-REPP-08 · Colaborador sem `ponto.access` também bate o ponto
- **Contrato:** [W] 2026-09-29 — *"colaborador sem ponto.access também acessa /ponto/mobile"*.
- **Aceite:** Dado colaborador com cadastro de ponto e **sem** `ponto.access` · Quando abro `/ponto/mobile` ·
  Então a tela abre (sem o cabeçalho do módulo — as abas seriam 403 pra ele), a batida grava, e o resto
  do módulo (`/ponto/espelho`) segue 403.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-09 · O colaborador acha "Bater ponto" no menu
- **Contrato:** [W] 2026-09-29 — *"põe item de menu 'Bater ponto' para o colaborador"*.
- **Aceite:** Dado usuário com cadastro de ponto ativo no empregador da sessão · Quando o menu é montado ·
  Então há o item "Bater ponto" levando a `/ponto/mobile` (inclusive sem `ponto.access`); sem cadastro, o item não aparece.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-10 · O gestor vê o header do módulo completo; o colaborador não recebe número da empresa
- **Contrato:** header de módulo do Ponto com contagens nas abas e linha de contexto (W9, ADR 0418) +
  charter §Non-Goals (*"o cabeçalho de abas só aparece pra quem tem o módulo"*) + [W] 2026-09-29
  (*"faz o PR dos 3 pontos do REP-P"*, após o smoke em produção mostrar o header da tela sem contagens).
- **Aceite:** Dado usuário com `ponto.access` · Quando abro `/ponto/mobile` · Então a resposta traz
  `ponto_abas` e `ponto_contexto` como props diferidas, como toda tela do Ponto. Dado colaborador **sem**
  `ponto.access` · Quando abro a mesma tela · Então nenhuma das duas vem — nem diferida.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-05 · GUARD — a tela não coleta imagem (ADR 0383)
- **Aceite:** o fonte da tela não usa câmera nem captura (`getUserMedia`, `capture=`, `selfie`),
  nem oferece "mesmo assim".
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-06 · Meu espelho mostra o MEU mês
- **Aceite:** Dado apuração do dia para mim e para um colega · Quando abro "Meu espelho" · Então os
  totais e o dia a dia são os meus (mesmos builders do Espelho/Show), nunca os do colega.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

## UC-REPP-07 · Justificar envia para a fila do gestor
- **Aceite:** Dado o motivo, o dia e a justificativa · Quando envio · Então nasce intercorrência
  `PENDENTE` no meu cadastro e no meu empregador — a marcação original não muda.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest`.

---

## UC-REPP-11 · No app, meu celular passa a receber o lembrete de bater ponto
- **Persona:** colaborador com o app da loja instalado (telas próprias, token Passport — ADR 0424).
  Quem chama é o app, em `/ponto/api/push/dispositivo`; a porta web `/ponto/mobile/push/dispositivo`
  tem o mesmo contrato e hoje não tem chamador.
- **Aceite:** Dado colaborador com `controla_ponto` · Quando a tela envia o token do aparelho ·
  Então o aparelho fica ativo no MEU usuário e no MEU business, mesmo que o corpo traga outro
  `business_id`/`user_id`; sem cadastro de ponto → 403 e nada gravado.
- **Fonte:** ADR 0423 §3. **Regressão que defende:** lembrete indo para outra empresa ou pessoa.
- **Status: ⬜** — cita o UC; veredito vem da lane `ponto-pest` (`PushDispositivoContratoTest`).

## UC-REPP-12 · Celular da loja compartilhado: o lembrete é de quem logou por último
- **Aceite:** Dado um token já registrado por outro usuário (de qualquer business) · Quando eu
  registro o mesmo token · Então existe UMA linha, agora minha e ativa.
- **Fonte:** ADR 0423 §3. **Status: ⬜**

## UC-REPP-13 · Paro os lembretes, e só os MEUS
- **Aceite:** Dado meu aparelho ativo · Quando peço para parar · Então ele fica `ativo=false`;
  outro usuário (de outro business) pedindo o mesmo token não desativa nada.
- **Fonte:** ADR 0423 §4. **Status: ⬜**

## UC-REPP-14 · O lembrete chega uma vez, alguns minutos antes do meu horário
- **Aceite:** Dado meu turno de hoje com entrada às 08:00 e aparelho ativo · Quando o relógio passa
  das 07:55 · Então sai UM lembrete "Entrada às 08:00" no meu business; o tick seguinte não repete.
  Fora da janela, com `PONTO_PUSH_ENABLED=false` ou com o aparelho desativado, nada sai.
- **Fonte:** ADR 0423 §5-§6. **Status: ⬜** (`LembretesPushContratoTest`)

## UC-REPP-15 · Já bati, não sou lembrado
- **Aceite:** Dado que já registrei a entrada hoje · Quando chega a janela dela · Então não sai lembrete.
- **Fonte:** ADR 0423 §5. **Status: ⬜**

## UC-REPP-16 · O lembrete vai só aos MEUS aparelhos do MEU business; app desinstalado sai da lista
- **Aceite:** Dado aparelhos ativos meus e uma linha com meu usuário em outro business · Quando o lembrete
  é enviado · Então só os do meu business recebem; o token que o FCM responde UNREGISTERED fica inativo.
- **Fonte:** ADR 0423 §3, §5. **Status: ⬜** (`EnviarLembretePontoJobTest`)

## UC-REPP-17 · Mês ainda aberto não aceita ciência
- **Origem:** US-PONTO-020 · Portaria MTP 671/2021 art. 84 · ADR 0413 (competência fechada não reabre).
- **Aceite:** Dado competência ainda não fechada pela empresa · Quando dou ciência · Então recebo "o espelho deste mês ainda não foi fechado" e nada é gravado.
- **Teste:** `EspelhoCienciaContratoTest.php` — *"UC-REPP-17"*.
- **Status: 🧪**


## UC-REPP-18 · Dou ciência do espelho de um mês fechado
- **Origem:** US-PONTO-020 · Portaria MTP 671/2021 art. 84 · ADR 0413 (competência fechada não reabre).
- **Aceite:** Dado competência fechada · Quando dou ciência · Então ela fica registrada com data, e o meu espelho daquele mês passa a mostrá-la conferindo.
- **Teste:** `EspelhoCienciaContratoTest.php` — *"UC-REPP-18"*.
- **Status: 🧪**


## UC-REPP-19 · Uma ciência por mês
- **Origem:** US-PONTO-020 · Portaria MTP 671/2021 art. 84 · ADR 0413 (competência fechada não reabre).
- **Aceite:** Dado que já dei ciência · Quando tento de novo · Então sou avisado que já dei e nada novo é gravado.
- **Teste:** `EspelhoCienciaContratoTest.php` — *"UC-REPP-19"*.
- **Status: 🧪**


## UC-REPP-20 · A ciência não muda nem some
- **Origem:** US-PONTO-020 · Portaria MTP 671/2021 art. 84 · ADR 0413 (competência fechada não reabre).
- **Aceite:** Dado uma ciência registrada · Quando alguém tenta alterá-la ou apagá-la, pelo sistema ou direto no banco · Então é recusado.
- **Teste:** `EspelhoCienciaContratoTest.php` — *"UC-REPP-20"*.
- **Status: 🧪**


## UC-REPP-21 · Fechamento de outra empresa não vale para a minha
- **Origem:** US-PONTO-020 · Portaria MTP 671/2021 art. 84 · ADR 0413 (competência fechada não reabre).
- **Aceite:** Dado o mesmo mês fechado só noutro empregador · Quando dou ciência · Então é recusada como mês aberto (ADR 0093).
- **Teste:** `EspelhoCienciaContratoTest.php` — *"UC-REPP-21"*.
- **Status: 🧪**


## UC-REPP-22 · Espelho que mudou depois da ciência aparece como não conferindo
- **Origem:** US-PONTO-020 · Portaria MTP 671/2021 art. 84 · ADR 0413 (competência fechada não reabre).
- **Aceite:** Dado que dei ciência e depois a apuração daquele mês mudou · Quando abro o espelho · Então a ciência continua lá, marcada como não conferindo com o que vi.
- **Teste:** `EspelhoCienciaContratoTest.php` — *"UC-REPP-22"*.
- **Status: 🧪**

## UC-REPP-23 · "Meu espelho" pede a ciência do último mês fechado
- **Origem:** US-PONTO-020.
- **Aceite:** Dado um mês fechado pela empresa e sem minha ciência · Quando abro "Meu espelho" · Então vejo "O espelho de <mês> foi fechado pela empresa" com o botão "Dou ciência"; ao tocar, a tela passa a mostrar a data da ciência (e avisa se o espelho mudou depois).
- **Teste:** `EspelhoCienciaContratoTest.php` — *"UC-REPP-23"*.
- **Status: 🧪**

## UC-REPP-26 · Duplo toque ou retry não grava marcação duplicada
- **Origem:** auditoria do Ponto 2026-12-22 (lote 1.4) · Portaria MTP 671/2021 (marcação append-only).
- **Aceite:** Dado que bati ENTRADA · Quando o mesmo pedido chega de novo em menos de 1 minuto (retry de rede, duplo toque) · Então recebo a mesma marcação (mesmo id e NSR), com `repetida: true`, e nada novo é gravado. Tipo diferente na mesma janela grava; passada a janela, o mesmo tipo grava.
- **Teste:** `RepPMobileContratoTest.php` — *"UC-REPP-26"*.
- **Status: 🧪**

## UC-REPP-27 · As rotas do celular e da API do app têm limite de taxa
- **Origem:** auditoria do Ponto 2026-12-22 (lote 1.4).
- **Aceite:** Dado um usuário logado · Quando faz mais de 60 requisições por minuto em `/ponto/mobile/*` · Então recebe **429**. As rotas `/ponto/api/*` têm o mesmo limite.
- **Teste:** `RepPMobileContratoTest.php` — *"UC-REPP-27"*.
- **Status: 🧪**

## UC-REPP-25 · Sem internet, a batida fica no aparelho, sobe uma vez só e vai para o gestor conferir
- **Origem:** US-PONTO-024.
- **Aceite:** Dado a empresa que aceita ponto sem internet · Quando a rede falha ao marcar · Então a batida fica guardada com a hora do aparelho e sobe sozinha na próxima conexão, na ordem; o reenvio não duplica, a batida entra na fila do gestor, e hora no futuro ou com mais de 72 horas é recusada. Na empresa que não aceita (padrão), a tela avisa que não registrou.
- **Teste:** `RepPMobileContratoTest.php` — *"UC-REPP-25"* e `tests/ponto-offline.test.tsx`.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Fila do gestor com filtro de origem mobile em Aprovações (passo 3 da thread).

## Trilha do tempo
- 2026-12-28 · [W+C] revalidação depois do #13429 (batida sem internet mudou a tela): `RepPMobileContratoTest` e `ponto-offline.test.tsx` rodam no CI do #13267; os casos seguem 🧪 até o manifesto.
- 2026-12-22 · [W+C] UC-REPP-26/27 — janela de idempotência na marcação e limite de taxa nas rotas do celular e da API (auditoria do Ponto, lote 1.4).
- 2026-10-26 · UC-REPP-17..22 — ciência do espelho de competência fechada, pela API do app (US-PONTO-020). O botão na tela entrou como UC-REPP-23.
- 2026-09-29 · [CL] carimbado por criar-tela.mjs e preenchido na thread 06 (PR 2a); UC-REPP-06/07 no PR 2b. Refs: UI-0013 · ADR 0264 G-1/G-2.
- 2026-10-01 · [CL] UC-REPP-11/12/13 — registro do aparelho para o lembrete (ADR 0423, PR 1).
- 2026-10-01 · [CL] UC-REPP-16 — envio do lembrete pelo FCM (ADR 0423, PR 2a).
- 2026-10-01 · [CL] UC-REPP-14/15 — agendamento do lembrete (ADR 0423, PR 2b).
- 2026-10-01 · [CL] UC-REPP-11/13 também pela API (`auth:api`) — o app das lojas tem telas próprias e não abre o site.
- 2026-10-01 · [CL] UC-REPP-11: quem registra é o app de telas próprias pela API (ADR 0424, [W] no #8472); a página web não tem botão de lembrete (#8441 fechado).
