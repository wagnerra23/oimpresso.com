---
date: "2026-11-28"
topic: "Plano da onda 3 da ADR 0457: fluxo da carteira CIPF na associação, sem Argus"
tipo: pesquisa-e-plano
modulo: Associacoes
related_adrs:
  - "0457-plataforma-dor-cronica-associacao-associado-integracoes"
  - "0451-associacoes-rede-uniafibro-area-de-membros"
  - "0454-uniafibro-estatuto-tipos-de-membro-projetos-e-dinheiro"
  - "0437-modulo-fisio-vertical-fisioterapia"
  - "0093-multi-tenant-isolation-tier-0"
pii: false
---

# Onda 3 da ADR 0457 — Associação: fluxo da carteira CIPF sem Argus

> Pesquisa e plano. Nada de código foi escrito. Sem commit. Medido em `origin/main` do checkout
> local em 2026-11-28.

## 1. Resumo em 5 linhas

1. A carteira de fibromialgia **não é nacional**: cada estado (e alguns municípios) tem a sua regra.
   Em SC é a CIPF, da FCEE, e exige **laudo biopsicossocial de equipe**, não só atestado.
2. O Argus é o sistema de gestão das APAEs que a FCEE paga; a FCEE está levando para ele a emissão
   das carteiras (Passe Livre, CIPTEA) feita por **instituições credenciadas**. A CIPF segue o mesmo
   caminho. Não há API pública; a D5 da 0457 proíbe extrair com login da associação.
3. O módulo `Associacoes` já tem quase tudo que o fluxo precisa como **peça**: arquivo pelo
   `Arquivos`, consentimento versionado, link + PIN, regra de acesso por associação, cálculo de
   prazo. Falta o **pedido de carteira** como entidade.
4. Há **dois bloqueios de decisão** antes de código: a ADR 0451 D5 proíbe laudo no módulo, e a
   ADR 0454 E2 diz que associado de filiada não fica na empresa da rede. Os dois pedem decisão [W].
5. O desenho genérico (etapas + modelo de carteira por estado) atende "cada associação no Brasil";
   o modelo SC/CIPF é só o primeiro preset. "Dados do Argus" **não é atendido** nesta onda, por D5.

## 2. Pesquisa

### 2.1 Santa Catarina (CIPF)

| Fato | Fonte |
|---|---|
| Lei estadual 18.928/2024 pôs a fibromialgia na Lei 17.292/2017 (PcD) e deixou ao Executivo criar a CIPF | https://portalelegis.alesc.sc.gov.br/documentos/K9XMa |
| TJSC, 10/06/2026 (ADI 5033647-81.2025.8.24.0000): lei vale, mas **sem reconhecimento automático pelo CID**; carteira exige avaliação biopsicossocial | https://www.tjsc.jus.br/web/imprensa/-/tj-valida-lei-sobre-fibromialgia-e-autoriza-criacao-de-carteira-de-identificacao-em-sc |
| FCEE pede, em original: **CPF, documento com foto e Laudo de Avaliação Biopsicossocial** (Nota Técnica Conjunta 001/2026 SES/FCEE), com local, data e assinatura de equipe multiprofissional e interdisciplinar. Pedido pelo FCEE Digital, até 30 dias. Validade **não informada**. Renovação e 2ª via pelo FCEE Digital | https://www.fcee.sc.gov.br/informacoes/beneficios-para-pessoas-com-deficiencia/carteira-de-identificacao-da-pessoa-com-fibromialgia |
| A mesma página lista a **AGFESC só como contato** para dúvidas de critério. Ela **não diz** que a AGFESC avalia, nem cita Argus ou "parecer de elegibilidade" | idem (lida em 2026-11-28) |
| Argus = "Software de Sistema de Gestão das APAEs, custeado pela FCEE"; cada instituição parceira cadastra seus educandos nele | https://portalelegis.alesc.sc.gov.br/documentos/9jYb0 |
| FCEE desenvolve **na plataforma Argus** o sistema de emissão do Passe Livre e da CIPTEA; **97 instituições credenciadas** emitem esses documentos; até lá, PDF pelo SITRAP (ofício de 15/07/2024) | https://portalelegis.alesc.sc.gov.br/documentos/Kv4BZ |
| O modelo de laudo da SES-SC usa a matriz IFBr-M (8 domínios); já está no código do Fisio (US-FISIO-060) | `memory/requisitos/Fisio/SPEC.md:361-368` |

**O que o Argus recebe (o que se sabe, sem inventar):** os documentos que a FCEE lista (CPF, foto,
laudo) e o resultado da análise. Os campos exatos do Argus para a CIPF **não são públicos** e não
foram confirmados. O ACT 10.542/2026 citado na ADR 0457 **não está no repositório nem na web**: o
papel "parecer de elegibilidade" vem da ADR 0457 e da memória do [W] (abaixo), não de fonte
pública. **Pedido a [W]: anexar o texto do ACT** — ele decide quem assina o parecer, o que se guarda e
por quanto tempo.

### 2.2 Outros estados (a carteira varia)

| UF | Situação (o que se confirmou) | Exige | Fonte |
|---|---|---|---|
| RJ | Lei estadual 11.283/2026, Cipfibro | relatório médico; revalida **sem** novo relatório | https://diariodorio.com/nova-lei-garante-carteira-e-atendimento-preferencial-a-pacientes-com-fibromialgia-no-rj/ |
| ES | Lei 12.961, de 16/10/2026, CEIPF (fonte secundária) | não confirmado | https://atlaspublico.com.br/estados/es/noticias/lei-cria-a-carteira-estadual-de-identificacao-da-pessoa-com-92971 |
| MT | Lei 12.599/2024; órgão estadual confere documentação e expede | não detalhado | https://www.al.mt.gov.br/norma-juridica/urn:lex:br;mato.grosso:estadual:lei.ordinaria:2024-07-05;12599/gerar-pdf-redacao |
| CE | Lei 18.787/2024: **atestado basta**; carteira facultativa, emitida "em entidades ou…" | atestado | https://belt.al.ce.gov.br/index.php/legislacao-do-ceara/organizacao-tematica/seguridade-social-e-saude/item/download/9888_1c6fe8c43f4da65b47c3653ad5b7517e |
| TO | SES-TO emite a CIPF por sistema próprio | não detalhado | https://www.conass.org.br/?p=52001 |
| SP | **só projeto** (PL 55/2024; PL 684/2025 de política estadual) — sem lei estadual confirmada | — | https://www.al.sp.gov.br/spl/2024/02/Propositura/1000542151_1000682151_Propositura.pdf |
| PR | **só projeto** (PL 126/2025: laudo médico, emissão pelo SUS) | — | https://www.unimed.coop.br/site/web/nerig-parana/monitor-legislativo/-/asset_publisher/dioh/content/projeto-cria-cord%C3%A3o-de-identifica%C3%A7%C3%A3o-para-pessoas-com-fibromialgia-no-paran%C3%A1 |
| MG | **não confirmado** em nível estadual; BH discute em 2026 (Nota Técnica 12/2026 da Câmara) | — | https://www.cmbh.mg.gov.br/sites/default/files/publicacoes/2026/05/ar_nt_12_2026.pdf |

Leitura: há três famílias de regra — (a) **atestado/relatório médico** (CE, RJ, projetos de SP/PR),
(b) **laudo biopsicossocial de equipe** (SC, depois do TJSC) e (c) **sem regra** (sem lei). Depois
da Lei 15.176/2025, a família (b) tende a crescer onde a carteira for usada para direito de PcD.

### 2.3 Federal

- **Lei 15.176/2025** acrescentou à Lei 14.705/2023 o art. 1º-C: equiparação à PcD **condicionada**
  a avaliação biopsicossocial por equipe multiprofissional e interdisciplinar; art. 1º-B: cadastro
  único é **faculdade**, não obrigação. Texto conferido no guia do repositório
  (`resources/uniafibro/direitos/lei-federal.md`, link https://www.planalto.gov.br/ccivil_03/_ato2023-2026/2025/lei/L15176.htm)
  e na notícia do TJSC acima. **Não é "a fibromialgia é deficiência"**: é "pode ser, depois da
  avaliação". O enunciado da tarefa ("trata como deficiência para fins legais") está forte demais.
- **Avaliação biopsicossocial**: Lei 13.146/2015, art. 2º, § 1º (4 pontos). O IFBr-M é o instrumento
  usado pela rede federal (HU Brasil aplica com 2 profissionais de cargos distintos):
  https://www.gov.br/hubrasil/pt-br/acesso-a-informacao/agentes-publicos/legislacao-e-normas-de-gestao-de-pessoas/saude-ocupacional/pop-dgp.106/@@download/file

### 2.4 O modelo que deu certo: CIPTEA (autismo)

- Lei 13.977/2020 (Romeo Mion): emitida pelo órgão estadual/municipal da política do TEA, com
  requerimento + **relatório médico com CID**; **validade de 5 anos**, revalidada **com o mesmo número**
  para permitir a contagem; gratuita. https://www.planalto.gov.br/ccivil_03/_ato2019-2022/2020/lei/l13977.htm
- Em SC, quem emite na prática são **instituições credenciadas** pela FCEE (97 em 2024), e o sistema
  vai para o Argus (fonte 2.1). É exatamente o papel que a ADR 0457 descreve para a AGFESC na CIPF.
- O que copiar: número único que se mantém na renovação; validade explícita; rede de instituições
  credenciadas por região. O que não copiar: a CIPTEA aceita só relatório médico, a CIPF não.

### 2.5 Como associações/APAEs organizam o atendimento para o laudo

Pelo que se confirmou: a APAE cadastra e acompanha o educando no Argus e emite o documento como
credenciada (2.1). Para a fibromialgia, a regra de SC exige **equipe** (no modelo SES-SC, mínimo de
dois profissionais de áreas distintas, um médico — DoD da US-FISIO-060). Uma associação sem equipe
própria **não produz o laudo**: ela **orienta, junta documentos, confere e encaminha**, e o laudo vem
de serviço de saúde (UBS, serviço de referência, clínica). Não achei fonte pública de como cada
associação de fibromialgia organiza isso; o fluxo da seção 4 é proposta, não retrato.

**Da memória do [W] (fonte: memória do usuário, não pública):** em 10/11/2026 a AGFESC entrou como
entidade parceira no site da carteirinha da FCEE; [W] descreve que a AGFESC valida laudos e aprova os
pedidos no site do governo para o estado inteiro. Também da memória: em 16/11/2026 [W] decidiu que a
Uniafibro nasce **sem vínculo com a AGFESC** — o que **contradiz a ADR 0454 E1/Art. 88** (AGFESC como
unidade própria da Uniafibro). Isso muda em qual empresa o fluxo mora (seção 5, bloqueio B2).

## 3. Inventário do código para reaproveitar

Contagem: `Modules/Associacoes` tem **49 arquivos**; Services + Entities + Controllers = **2.188
linhas**.

| Peça | Onde | Serve para |
|---|---|---|
| Regra de acesso por associação | `Modules/Associacoes/Services/AssociacoesAcesso.php:31` (`liberado`), `:60` (`associacoesVisiveis`), `:78` (`restringir`) | fila de pedidos vista por associação (D4) |
| Permissões do módulo (3) | `Modules/Associacoes/Http/Controllers/DataController.php:34-36` | acrescentar `associacoes.carteira` (avaliar) |
| Arquivo pelo `Arquivos` | `Modules/Associacoes/Services/DocumentosDaAssociacao.php:66` (`anexar`), `:78` (`attachNoNegocio`); `Modules/Arquivos/Services/ArquivosService.php:72` | anexar documento ao **pedido** (hoje só anexa à associação) |
| "Tirar da lista com motivo, nunca apagar" | `DocumentosDaAssociacao.php:90` (`tirar`) | mesmo padrão nos documentos do pedido |
| Consentimento versionado, sem DELETE | `Modules/Associacoes/Services/Consentimentos.php:34,68,92,118`; trigger em `Database/Migrations/2026_11_13_000001_create_assoc_tables.php:119-123`; textos em `Config/config.php:18-42` | finalidade `carteira` — **mas** a tabela tem FK para `assoc_associadas` (`:114`), e o requerente pode não ser associado |
| Link + PIN com trava | `Modules/Associacoes/Services/PortalAssociadaService.php:48` (`emitir`), `:86` (`resolver`), `:124` (`conferirPin`); `Config/config.php:46-55` | requerente envia documentos e acompanha o pedido |
| Prazo e pendência | `Modules/Associacoes/Services/PendenciaDiretoria.php:37`, `PendenciasDaRede.php:42` | prazo do pedido (30 dias da FCEE) e lembrete de renovação |
| Envio pelo portal com "pendente de conferência" | `Modules/Fisio/Services/DocumentosDoPaciente.php:87` (`anexar` com origem), `:130` (`aceitar`), `:152` (`recusar`) | padrão a copiar (é outra empresa: copiar o desenho, não chamar) |
| Laudo biopsicossocial SES-SC (outra empresa: a clínica) | `Modules/Fisio/Http/Controllers/PortalLaudoController.php:36` (paciente baixa o PDF finalizado), `Modules/Fisio/Services/Laudo/MatrizIfbrm.php:65,78,106` | o requerente **baixa** o laudo no portal do Fisio e **envia** pelo link da associação — transferência pelo titular (D3, manual até a ADR da onda 1) |
| Guias públicos SC já escritos e com fonte | `resources/uniafibro/direitos/carteira-cipf.md`, `laudo-medico.md`, `lei-estadual-sc.md` | texto de orientação do checklist; não duplicar |

**O que não existe (medido):** nenhuma tabela, entidade ou rota de pedido de carteira (`grep -rn
"carteira\|CIPF" Modules/Associacoes` = 0 no código PHP/TSX); a coluna `tipo` de membro da ADR 0454 E1
**ainda não existe** em `assoc_associacoes` (migration `:28-44` não tem `tipo`) — a guarda "associada só
em unidade própria" (E2) também não.

## 4. Fluxo proposto

### 4.1 Etapas (lista fechada, transição só para a frente ou para "devolvido")

```
triagem → coleta_documentos → avaliacao → parecer → lancado_no_orgao → entregue → acompanhamento
                 ↑__________ devolvido (com motivo) ______|
                                         ↘ indeferido (com motivo)   ↘ desistiu
```

| Etapa | Quem | O que acontece | Fica na associação | Vai ao órgão (FCEE) |
|---|---|---|---|---|
| Triagem | atendente / assistente social | conversa, orienta (guia `carteira-cipf.md`), consentimento `carteira`, cria o pedido | nome, celular, cidade, consentimento | nada |
| Coleta | requerente (pelo link + PIN) e atendente | checklist do **modelo de carteira** do estado; envio de arquivos; "CPF e foto conferidos: sim/não" **sem guardar o número** | arquivos com prazo de guarda; marcas do checklist | nada |
| Avaliação | equipe de saúde (fora do sistema, ou na clínica Fisio) | laudo biopsicossocial feito por equipe; a associação **não** faz o laudo | o PDF recebido do titular | nada |
| Parecer | avaliador designado pela associação (conforme o ACT) | confere o laudo contra o checklist do modelo; escreve o **rascunho** do parecer (texto, sem IA, sem sugestão de conduta) | rascunho e quem conferiu | — |
| Lançado no órgão | atendente | **digita à mão** no Argus/FCEE Digital; registra data e número de protocolo | data, protocolo | tudo, pela pessoa, no sistema da FCEE |
| Entregue | atendente | registra resultado e validade (se o órgão informar) | resultado, validade | — |
| Acompanhamento | sistema | lembrete de renovação X dias antes da validade; número do pedido mantido (modelo CIPTEA) | data do lembrete | — |

Regras: o sistema **avisa e não bloqueia** (padrão da D7 da 0451). Nenhuma automação toca o Argus
(D5 da 0457). Diagnóstico e CID **não viram campo**: só existem dentro do PDF do laudo, que o titular
trouxe. Nenhuma IA lê o laudo nesta onda (ADR 0450/0437 §5).

### 4.2 Genérico × específico

| Genérico (qualquer associação, qualquer UF) | Específico do preset SC/CIPF |
|---|---|
| Etapas, fila, prazos, consentimento, link + PIN, histórico append-only, lembrete de renovação | órgão = FCEE; canal = FCEE Digital/Argus |
| **Modelo de carteira** por empresa: nome, órgão, link, lista de documentos, exige laudo de equipe ou só relatório, validade, prazo de análise | documentos = CPF, documento com foto, laudo NT Conjunta 001/2026 assinado por equipe; prazo 30 dias; validade "não informada" |
| Checklist montado a partir do modelo | item "laudo no modelo SES-SC, com local/data e equipe com médico" |
| Painel com números agregados por etapa | — |

Os modelos são **dados da empresa** (seed/config de presets), não constante no código — o mesmo
princípio da ADR 0454 E5. Presets candidatos depois do SC: RJ (relatório médico, revalida sem novo
relatório), CE (atestado). Criar só com sinal de cliente (ADR 0105 vale para o agente).

## 5. Bloqueios de decisão (antes do primeiro PR de código)

- **B1 — ADR 0451 D5 proíbe "diagnóstico, laudo e CID" no módulo.** A ADR 0457 D5 manda o módulo
  fazer "conferência de documentos, checklist, rascunho do parecer", mas a D3 dela só emenda o "Fora
  desta decisão" da 0451 e a §7 da 0437 — **não emenda a D5 da 0451**. Precisa de emenda explícita:
  laudo entra só como **arquivo trazido pelo titular**, ligado ao pedido, com consentimento próprio,
  acesso só com `associacoes.carteira`, prazo de guarda definido. Alternativa sem emenda: só o
  checklist (sim/não) e nenhum arquivo — atende pouco.
- **B2 — Em qual empresa o fluxo mora.** A ADR 0454 E2 diz que dado pessoal de associado de
  **filiada** fica com a filiada, não com a Uniafibro. O ACT é da **AGFESC**. Se a AGFESC for unidade
  própria (ADR 0454 E1), o fluxo mora na empresa Uniafibro; se a AGFESC for entidade separada (decisão
  de 16/11 na memória do [W]), ela é **empresa própria** no oimpresso e o fluxo mora lá. O desenho
  funciona nos dois casos; a escolha é de [W].
- **B3 — O requerente não é necessariamente associado.** Se a AGFESC analisa pedidos do estado
  inteiro, o pedido precisa de `contact_id` próprio e consentimento próprio, fora de
  `assoc_consentimentos` (FK para associada, migration `:114`).
- **B4 — Texto do ACT 10.542/2026.** Define quem assina o parecer, o que a associação pode guardar e
  por quanto tempo. Sem ele, "parecer" fica como rascunho interno.
- **B5 — CPF.** A FCEE exige CPF; a 0451 D5 diz sem CPF. Proposta: conferir o documento físico/foto e
  guardar só "conferido em, por quem" — sem número. Se o ACT exigir guardar, é emenda.

## 6. Quebra em PRs (≤300 linhas cada)

| # | PR | Conteúdo | Linhas est. | Depende de |
|---|---|---|---|---|
| 0 | ADR (emenda 0451 D5 + B2/B3/B5) | doc só | ~120 | [W] decide B1–B5 |
| 1 | Esquema | `assoc_carteira_modelos`, `assoc_carteira_pedidos` (business_id, associacao_id, contact_id, modelo_id, etapa, protocolo_orgao, validade_ate, numero_interno), `assoc_carteira_eventos` (append-only, trigger sem UPDATE/DELETE), consentimento do pedido com `revoked_at` e trigger; entities com escopo global; teste 98×99 e entre associações | ~280 | PR 0 |
| 2 | Regra do fluxo | Service `PedidosDeCarteira` (abrir, mover etapa só nas transições válidas, devolver/indeferir com motivo), preset SC em seed, permissão `associacoes.carteira` no DataController, testes de transição | ~260 | 1 |
| 3 | Fila | tela PT-01 `/associacoes/carteiras` (por etapa e associação, celular mascarado, sem dado de saúde na lista), charter + casos, `Inertia::defer` | ~280 | 2 |
| 4 | Ficha do pedido | checklist do modelo, anexar/tirar documento pelo `ArquivosService` (padrão `DocumentosDaAssociacao`), rascunho do parecer (texto), "lançado no órgão em / protocolo nº" manual, histórico | ~290 | 3 |
| 5 | Portal do requerente | link + PIN do **pedido** (padrão `PortalAssociadaService`), envio de arquivo como "pendente de conferência" (padrão Fisio `DocumentosDoPaciente`), ver a etapa | ~280 | 4 |
| 6 | Renovação e painel | lembrete antes de `validade_ate`; números por etapa no painel da rede (sem nome) via `PendenciasDaRede` | ~200 | 4 |

Fora desta onda: integração com Argus (onda 5, depende de termo), leitura do laudo por IA (ADR 0450),
puxar o laudo direto do Fisio (depende da ADR técnica da onda 1).

## 7. Teste: o pedido do [W] é atendido?

| Pedido do [W] | Como atende | Critério de aceite verificável | Atende? |
|---|---|---|---|
| "cada associação no Brasil deve usar" | fluxo e checklist dependem de **modelo de carteira** por empresa; SC é preset, não código | criar um 2º modelo (ex.: RJ, relatório médico, sem laudo de equipe) **só por seed**, sem mudar PHP, e o checklist do pedido mudar; teste Pest com dois modelos na mesma empresa | **Parcial.** O motor é genérico; só o preset SC terá conteúdo conferido. Estados sem lei (SP, PR, MG hoje) não têm o que configurar. Exige pacote `associacoes_module` ligado por empresa. |
| "dados do Argus" | **não lê** o Argus (D5). A associação registra à mão o protocolo e o resultado | nenhum código faz requisição a domínio da FCEE (teste de arquitetura: `grep` por `fcee.sc.gov.br` em `Modules/Associacoes` só em texto de link); campo `protocolo_orgao` preenchido manualmente | **Não atende**, por decisão (D5). Só depois de termo assinado com a FCEE (onda 5). Dizer isso ao [W] sem amaciar. |
| "funcionar na associação" | fila, ficha, checklist, prazo e lembrete dentro do módulo, com acesso por associação (D4) | representante da associação A não vê pedido da B; empresa 99 não vê 98; pedido percorre triagem → entregue em teste de contrato; documento não se apaga (tirar exige motivo) | **Atende**, depois de B1–B3 decididos. Sem B1, só checklist sem arquivo. |
| (implícito) "funcionar no associado" | requerente envia e acompanha pelo link + PIN | PIN errado 5× trava; link de outra empresa = mesmo estado vazio; envio entra "pendente de conferência" | Atende no PR 5. Laudo vindo do Fisio é **manual** (o titular baixa e envia) até a ADR da onda 1. |
| (implícito) "integrar tudo / histórico" | só o histórico do **pedido** (eventos append-only) | — | **Não atende** nesta onda; é das ondas 1 e 2. |

## 8. Riscos e honestidade

- O papel exato da AGFESC no ACT **não foi confirmado em fonte pública**; a página da FCEE só a cita
  como contato. Todo o "parecer" depende do texto do ACT (B4).
- Guardar laudo é guardar dado de saúde (LGPD art. 11). Sem emenda (B1), a onda não deve guardar.
- Conflito de interesse (D9 da 0457): se recurso público pagar o módulo, vale a regra dos três
  orçamentos.
- A lista de estados é de 2026-11-28 e muda rápido (ES e RJ aprovaram leis em 2026). Não fixar a
  lista em código — os modelos são dados.
