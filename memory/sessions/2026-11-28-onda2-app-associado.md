---
date: "2026-11-28"
topic: "Onda 2 da ADR 0457 — app do associado (diário, histórico, documentos, relatório, carteirinha) sobre o portal existente: pesquisa de mercado, inventário do código, estrutura em PRs e teste se atende o pedido do [W]"
authors: ["C"]
outcomes:
  - "Pesquisa de 10 apps de doença crônica e licença de 5 questionários (FIQR, PSQI, PHQ-9, WPI/SSS, EVA)"
  - "Inventário do que reaproveitar com arquivo:linha e contagem de ocorrências"
  - "Proposta de módulo novo Modules/Associado, em 10 PRs de até 300 linhas, sem estender o Fisio"
  - "Tabela pedido do [W] → como atende → critério de aceite, com o que NÃO atende"
  - "Teste com usuárias reais: 8 associadas da AGFESC por 14 dias, métricas e limiares definidos antes"
related_adrs:
  - "0457-plataforma-dor-cronica-associacao-associado-integracoes"
  - "0451-associacoes-rede-uniafibro-area-de-membros"
  - "0437-modulo-fisio-vertical-fisioterapia"
  - "0450-fisio-notificar-componente-clinico-classe-ii-anvisa"
  - "0093-multi-tenant-isolation-tier-0"
---

# Onda 2 da ADR 0457 — app do associado

## TL;DR

- **O que funcionou no mundo** não foi ter muita função: foi **registrar em segundos num dia ruim**,
  **levar um relatório para a consulta** e **devolver algo ao paciente** (resumo, resultado agregado).
  A retenção média de app de saúde é baixa (15% em 30 dias, citado no estudo do Manage My Pain), e no
  ArthritisPower **73,9% respondeu no máximo uma vez**. Quem retém melhor é quem tem vínculo com a
  clínica ou com um estudo.
- **Estrutura proposta:** módulo novo `Modules/Associado` (peça "Associado" da ADR 0457 D2), dentro da
  empresa da rede, usando a **porta de entrada que já existe na Associações** (link + PIN em
  `uniafibro.com.br`). Do Fisio só se aproveitam **classes puras** (catálogo e pontuação de
  questionários) e **padrões**; nenhuma tabela, rota ou tela do Fisio é estendida (ADR 0451 recusou).
- **Veredito:** "funcionar no associado" **atende**; "integrar consultas e histórico" atende **só a
  parte que o próprio paciente traz** até a ADR da onda 1 existir; "todos que têm fibromialgia"
  **não atende** nesta onda (só quem a associação cadastra); "fazer pesquisas" atende **só enquete e
  questionário livre**, pesquisa científica é onda 4 (CEP).

## 1. O que deu certo no mundo e por quê

Pesquisa de 2026-11-28 (10 buscas). CareClinic e Kaia não foram pesquisados de novo nesta rodada;
Kaia está na ADR 0457.

| App (doença) | O que faz | Número que importa | Por que deu certo / o que copiar |
|---|---|---|---|
| **You + ME** (fadiga crônica, ONG Solve M.E.) | registro de pacientes + app de sintomas diário + relatório para o médico; paciente dono do dado, escolhe compartilhar com pesquisa | mais de 4.200 participantes em set/2021, ~72 novos por semana, NPS "great" | dono = entidade sem fins lucrativos; app é ferramenta do registro; relatório para o médico. [JMIR 2022](https://www.researchprotocols.org/2022/8/e36798) · [Solve Together](https://solvecfs.org/research/solve-together/) |
| **Manage My Pain** (dor crônica) | diário de dor, função e remédio; questionários validados; resumo para o paciente e portal da clínica | estudo em 3 clínicas, 246 pacientes; cita retenção média de 15% em 30 dias nos melhores apps; base de mais de 50 mil (2021) e 86.429 que consentiram pesquisa (2026) | **o vínculo com a clínica** (e-mail no prazo do questionário) segura o uso; quem fica mais tempo tem mais condições e remédios. [JMIR 2021](https://mhealth.jmir.org/2021/3/e26528) · [JMIR 2017](https://mhealth.jmir.org/2017/7/e96/PDF) · [preprint 2026](https://preprints.jmir.org/preprint/111709) |
| **Bearable** (qualquer crônica) | humor, energia, sono, sintomas e remédio "em segundos"; sugere o que registrar a seguir; relatório para o médico | mais de 900 mil usuários; declara texto grande, modo escuro e menos movimento | **feito para dias de fadiga e névoa mental**: começa com 1 pergunta e cresce. [App Store](https://apps.apple.com/app/id1482581097) · [site](https://bearable.app/) |
| **Visible** (fadiga, Covid longa, fibromialgia) | "pacing": equilibrar atividade e descanso, não exercício | mais de 250 mil usuários; sem ensaio clínico em 2022 | falar a língua do paciente (descanso, não treino). [App Store](https://apps.apple.com/app/id1624474919) · [Wikipedia](https://www.wikipedia.org/wiki/Visible_(mobile_app)) |
| **ArthritisPower** (reumatologia, inclui fibromialgia) | registro de pesquisa com o paciente escolhendo de 3 a 10 medidas | de 1.946 inscritos: 20,6% nunca respondeu, 53,3% uma vez, 26,1% duas ou mais; no estudo DIGITAL, 278 de 470 (59,1%) passaram o período de teste com lembrete automático + contato humano | **retenção é o problema central**; o paciente escolhe o que medir (fadiga, função, dor, rigidez). [ACR](https://acrabstracts.org/?p=15440) · [JMIR 2023](https://humanfactors.jmir.org/2023/1/e44034/PDF) · [AR&T 2021](https://doaj.org/article/a86df5e27f6d492a9d47ad6e0ad2db1b) |
| **Phendo** (endometriose, Columbia) | "como foi seu dia?" de ótimo a insuportável; o que foi difícil hoje | mais de 4 mil participantes por mais de 2 anos | **desenho participativo** e perguntas simples; recrutamento pelas associações de pacientes. [PMC](https://pmc.ncbi.nlm.nih.gov/articles/PMC7314826) · [arXiv](https://arxiv.org/pdf/1811.03431) |
| **Fox Insight** (Parkinson, fundação) | questionários a cada 90 dias, 15–60 min; ferramenta "Discover" devolve o agregado da comunidade | meta de 125 mil participantes | **pouco e espaçado** para o questionário pesado; devolver o resultado agregado. [About](https://foxinsight.michaeljfox.org/about) · [MJFF](https://www.michaeljfox.org/news/fox-insight-fuels-parkinsons-research) |
| **Fibro Social** (Brasil, concorrente) | fóruns, grupos, oficinas, cursos | — | espaço de comunidade; a ADR 0457 já deixou fora. [Viva](https://viva.com.br/saude-e-bem-estar/fibromialgia-enfrenta-desafios-de-diagnostico-e-tratamento-mesmo-apos-lei.html) |
| **FCEE Digital** (governo de SC) | emite a **carteira digital** da fibromialgia (CIPF) | 1.500 carteiras emitidas até a época da matéria | **não duplicar a CIPF**: nosso app mostra a carteirinha da associação e aponta para o FCEE Digital. [NSC](https://www.nsctotal.com.br/?p=7369962) |

**Lições que viram regra desta onda**

1. **Registro diário em até 30 segundos**, uma pergunta obrigatória (dor 0–10) e o resto opcional.
   Dia de crise = um toque só.
2. **Lembrete puxa o dia, não a retenção** (já medido na etapa 02 do Fisio, §2.1). Retenção vem do
   **relatório útil na consulta** e do **vínculo com a associação**.
3. **Questionário pesado é espaçado** (mensal ou por estudo), nunca diário.
4. **Devolver valor**: o relatório é do paciente; o agregado da rede volta para as associadas.
5. **Sem jogo que culpa**: em fibromialgia o sintoma oscila; sequência perdida não pode punir.

### Licença dos questionários (verificada em 2026-11-28)

| Instrumento | Licença | Decisão para esta onda |
|---|---|---|
| **EVA / escala numérica de dor 0–10** | livre (já liberada na ADR 0437 §8) | **usar** no diário |
| **FIQR** (FIQR-Br) | grátis para uso acadêmico e clínico; **uso comercial exige licença da Mapi Research Trust** ([SRALab](https://www.sralab.org/rehabilitation-measures/revised-fibromyalgia-impact-questionnaire)) | **bloqueado** no app até a Mapi responder (mesma regra do Fisio, `CatalogoQuestionarios.php:41-42`) |
| **WPI + SSS (critérios ACR 2016)** / FSQ-Brasil | licença para software **a conferir** (etapa 07 do Fisio, P-01) | **bloqueado**; e WPI/SSS é instrumento de diagnóstico, cabe à clínica, não ao app |
| **PSQI** (sono) | da Universidade de Pittsburgh; grátis só para pesquisa não comercial; estudo comercial pago por estudo ([Pitt](https://www.sleep.pitt.edu/psqi)) | **bloqueado** |
| **PHQ-9** (depressão) | Pfizer: "não precisa de permissão para reproduzir, traduzir, mostrar ou distribuir" ([Salford](https://hub.salford.ac.uk/psytech/?p=2446)) | **livre, mas NÃO no app sozinho**: o item 9 pergunta sobre pensamento de morte; sem profissional do outro lado não há quem responda. Só dentro de clínica (Fisio) ou estudo com protocolo de segurança. PHQ-8 (sem o item 9) como alternativa: licença **a conferir** |

O diário usa **itens próprios, em texto simples**, apresentados como registro pessoal e não como
escala validada (fadiga, sono, névoa, humor, 0–3). Isso evita licença e não finge validação.

## 2. O que já existe para reaproveitar (medido em 2026-11-28 nesta árvore)

Contagens com `rg` em `Modules app routes resources tests` (ocorrências / arquivos).

| Peça | Onde | Ocorrências | Como usar na onda 2 |
|---|---|---|---|
| **Porta da associada (link + PIN, trava de 5 erros)** | `Modules/Associacoes/Services/PortalAssociadaService.php:48` (emitir), `:86` (resolver), `:124` (conferirPin); controller `Modules/Associacoes/Http/Controllers/PortalAssociadaController.php:43` (show), `:86` (pin), sessão por token em `:104-105` | `PortalAssociadaService` 10 / 5 | **é a entrada do app**. As rotas novas do Associado ficam atrás deste token e desta sessão |
| Rotas no domínio `uniafibro.com.br` | `routes/web.php:470-485` (`uniafibro.membro.show/pin/consentimentos`) e `Modules/Associacoes/Routes/web.php:76` (`associacoes/m/{token}`) | `assoc_portal_tokens` 6 / 3 | estender o mesmo grupo |
| Tela "Meus dados" | `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx` (219 linhas) | — | vira a aba **Carteirinha** |
| Consentimentos da associada (sem DELETE, `revoked_at`) | `Modules/Associacoes/Services/Consentimentos.php:92` (conceder), `:118` (revogar); versões em `Modules/Associacoes/Config/config.php:18-22` | — | acrescentar finalidades `diario` e `documentos_saude` |
| Portal do Fisio (padrão de referência) | rotas `Modules/Fisio/Routes/web.php:225-249`; `PortalController.php:71` (show), `:200` (manifest), `:248` (pin), `:397` (checkin) | `PortalTokenService` 44 / 22 | **só padrão**, não estender |
| "Lembrar este aparelho por 30 dias" | `Modules/Fisio/Services/AparelhosDoPortal.php:33` (lembrar), `:50` (reconhece); tabela `fisio_portal_devices` | `AparelhosDoPortal` 5 / 4; `fisio_portal_devices` 24 / 7 | **falta na porta da associada** (SPEC Associações US-ASSOC-005: "ainda não existe"). Ver PR-2 |
| Check-in diário do Fisio | `Modules/Fisio/Services/CheckinDoPortal.php:72-81` | `CheckinDoPortal` 13 / 4; `fisio_checkins` 57 / 21 | **não serve**: exige programa ativo da clínica (`:75-77`). O diário do associado é tabela própria |
| Catálogo e pontuação de questionários | `Modules/Fisio/Services/Questionarios/CatalogoQuestionarios.php:33` (livres), `:44` (fibromialgia), 315 linhas; `PontuacaoQuestionario.php`, 258 linhas | `CatalogoQuestionarios` 30 / 11; `PontuacaoQuestionario` 16 / 5 | **classes puras** (sem banco): dá para importar ou mover para lugar neutro (PR-8) |
| Documentos do paciente (foto/PDF, nunca apaga, sai com motivo) | `Modules/Fisio/Services/DocumentosDoPaciente.php`, envio no portal `Modules/Fisio/Http/Controllers/PortalDocumentosController.php`, tela `.../Public/_components/EnviarDocumento.tsx` | `DocumentosDoPaciente` 16 / 7 | **padrão** para os documentos do associado, guardados pelo `Modules/Arquivos` |
| PDF | `Modules/Fisio/Services/ImpressoPdf.php` (50 linhas) | `ImpressoPdf` 14 / 9 | padrão para o relatório da consulta |
| Instalar na tela inicial / service worker | `Modules/Fisio/Resources/js/Pages/Fisio/Public/_components/Instalar.tsx:36`; `public/sw-fisio-portal.js` (escopo `/fisio/p/`) | — | copiar o padrão para o escopo da associada |
| App da Play (TWA) | repositório `oimpresso-app`, pasta `fisio-twa` (fora desta árvore) | — | hoje só abre `/fisio/p/` (SPEC Associações US-ASSOC-005); **precisa de nova versão** para abrir a área da associada dentro do app |
| WhatsApp | `Modules/Whatsapp` pelo `ChannelDriverFactory` (como a US-FISIO-009) | — | lembrete do diário |

**Não existe hoje** (varredura nesta árvore): módulo `Associado`, `Paciente` ou "núcleo do
paciente" (`ls Modules`: nenhum); diário ligado à associada; a ADR técnica da onda 1 (transferência
por consentimento e FHIR) — a última ADR em `memory/decisions/` é a 0457.

**Dívida que esta onda não pode piorar:** o par token + PIN já está duplicado em dois módulos
(`PortalTokenService` no Fisio e `PortalAssociadaService` na Associações). A onda 2 **não cria uma
terceira cópia**: usa a da Associações.

## 3. Estrutura da onda

### 3.1 Onde mora

- **Módulo novo `Modules/Associado`**, pacote `associado_module`, permissão de gestão
  `associado.indicadores` (só a diretoria, para números agregados). Depende de `Modules/Associacoes`.
- **Na empresa da rede** (a Uniafibro), como as associadas (ADR 0451 D1). Toda tabela com
  `business_id` indexado + FK e escopo global (ADR 0093). Nada consulta outra empresa.
- **Por que não na Associações:** a ADR 0451 D5 tira dado clínico daquele módulo. Diário de dor é
  dado de saúde (LGPD art. 11) e precisa de pacote próprio, para a rede ligar ou não.
- **Por que não no Fisio:** o Fisio é por clínica e o diário dele depende de programa da clínica
  (`CheckinDoPortal.php:75-77`); a ADR 0451 recusou estender o Fisio.
- **Quem vê o quê:** só a própria associada vê o diário, a linha do tempo e os documentos dela. A
  diretoria vê **só contagens** (quantas usam, quantos dias registrados), com a regra "<5" do
  relatório do Fisio (US-FISIO-062). Nenhuma tela da diretoria lista diário de alguém.

### 3.2 Telas mínimas (celular, dentro da área da associada)

Regras de acessibilidade para fadiga e névoa mental, em todas: alvo de toque grande (≥ 44 px), uma
pergunta por vez, o que foi marcado fica salvo mesmo se fechar, texto curto em linguagem simples,
contraste WCAG AA, respeita fonte grande do celular, sem animação desnecessária, nada some sozinho.

| Tela | O que tem | Fora desta onda |
|---|---|---|
| **Hoje (diário)** | dor 0–10 (obrigatória); fadiga, sono, névoa e humor 0–3 (opcionais, em palavras); botão "hoje é dia de crise" que grava só isso; observação até 280 caracteres (o teclado do celular já dita por voz). Pode corrigir no mesmo dia | gráfico de tendência para o paciente (ver risco Anvisa em 3.5) |
| **Linha do tempo** | dias registrados (resumo por semana em números), consultas que ela mesma lançou (data, especialidade, observação), documentos enviados | itens vindos de clínica (depende da onda 1) |
| **Documentos** | enviar foto ou PDF (exame, receita, laudo, CIPF), com tipo e data; tirar da lista exige motivo, nada se apaga | transcrição por IA (é do Fisio e passa pela ADR 0450) |
| **Relatório para a consulta (PDF)** | período de 30 ou 90 dias: tabela de dias, contagem de dias com dor ≥ 7, dias de crise, consultas e documentos do período, sem frase de "melhorou/piorou" | qualquer interpretação |
| **Carteirinha** | nome, associação, situação, data de entrada (a tela `Membro.tsx` de hoje) e o link para o **FCEE Digital** para a CIPF | emitir CIPF (é do Estado) |
| **Pesquisas** | enquetes da associação (ex.: acesso a serviço, satisfação) e, quando liberados, questionários livres de licença | questionários bloqueados (FIQR, PSQI, WPI/SSS); estudo científico (onda 4) |

### 3.3 Dados (todos com `business_id` + FK + escopo global)

| Tabela | Campos principais | Regra |
|---|---|---|
| `associado_diarios` | associada, data, dor 0–10, fadiga/sono/névoa/humor 0–3, crise, observação, `client_key` | uma linha por associada e dia (UNIQUE); corrige só no mesmo dia |
| `associado_eventos` | associada, tipo (consulta, exame, receita, internação, outro), data, especialidade, observação, documento opcional, origem (`proprio`; `transferido` fica para a onda 1) | não apaga; corrige com nova linha |
| `associado_documentos` | associada, arquivo no `Modules/Arquivos`, tipo, data, retirado_em, motivo | não apaga; sai da lista com motivo |
| `associado_respostas` | associada, instrumento ou enquete, versão, respostas, pontuação | só instrumento com licença confirmada |

Consentimentos: novas finalidades `diario` e `documentos_saude` na tabela que já existe
(`associada_consentimentos`), pelas versões de `Modules/Associacoes/Config/config.php`. O lembrete
usa o `whatsapp` que já existe. Nada de dado pessoal em log; o `activity_log` guarda só ids.

### 3.4 Quebra em PRs (até 300 linhas cada)

| PR | Conteúdo | Depende de |
|---|---|---|
| **PR-1** | esqueleto `Modules/Associado` (8 peças do RUNBOOK de módulo), pacote, permissão, migrations das 4 tabelas, models com escopo, teste de isolamento 98×99 e entre associadas; SCOPE, SPEC, BRIEFING | — |
| **PR-2** | "lembrar este aparelho" na porta da associada. **Extrair** o padrão de `AparelhosDoPortal` para um lugar comum usado pelos dois portais (o Fisio tem `FisioPortalAparelhoTest` cobrindo), em vez de copiar pela terceira vez; mais as finalidades `diario` e `documentos_saude` | PR-1 |
| **PR-3** | tela Hoje + serviço do diário + rota atrás do token da associada; idempotente por `client_key`; casos de uso e teste | PR-2 |
| **PR-4** | linha do tempo + lançar consulta | PR-3 |
| **PR-5** | documentos (envio, lista, retirada com motivo, download só pela rota que confere empresa e associada) | PR-2 |
| **PR-6** | relatório PDF da consulta, sem interpretação; geração grava `activity_log` só com ids | PR-3, PR-4, PR-5 |
| **PR-7** | lembrete pelo WhatsApp: horário escolhido, janela 07–21h, pula quem já registrou, frequência que diminui quando o hábito firma (regra da etapa 02 do Fisio §3.3), "PARAR" revoga | PR-3 |
| **PR-8** | pesquisas: enquete da associação + motor de questionário. Mover `CatalogoQuestionarios` e `PontuacaoQuestionario` (puras) para lugar neutro com o Fisio passando a importar de lá, ou importar direto; decidir pela menor mudança no Fisio | PR-1 |
| **PR-9** | carteirinha + link FCEE Digital + manifest e service worker no escopo da associada (instalar na tela inicial) | PR-2 |
| **PR-10** | indicadores para a diretoria: associadas com diário, dias registrados, retenção D7/D14/D30, com "<5" | PR-3 |
| externo | nova versão do TWA no repositório `oimpresso-app` aceitando o caminho da associada; tela inicial do app mostrando a entrada certa | decisão de [W] (ADR 0451 "Fora": mexer no app da Play) |

**Bloqueado pela onda 1** (ADR técnica de transferência por consentimento e FHIR): trazer consulta,
evolução e laudo de uma clínica do Fisio para a linha do tempo do associado. Até lá, o laudo
biopsicossocial chega como **documento enviado pela própria associada** (ela já baixa o PDF no
portal do Fisio, UC-FBP-16).

### 3.5 Riscos

- **Anvisa:** a ADR 0437 §13 item 5 diz que gráfico de dor na tela do paciente vira SaMD. A ADR 0457
  D7 deixa "diário sem interpretação" fora do escopo regulado. Por isso o relatório sai em tabela e
  contagens, sem tendência. Gráfico para o paciente só depois da resposta da consulta da ADR 0450.
- **LGPD:** dado de saúde na empresa da rede. A controladora é a associação (ADR 0457 D4); o
  oimpresso é operador e precisa do contrato de operador antes de ligar o pacote.
- **Item 9 do PHQ-9** e qualquer pergunta de risco: fora do app sozinho.
- **Retenção:** o número do mundo é ruim (15% em 30 dias). Por isso o teste da seção 5 vem antes de
  investir em mais telas.

## 4. Teste se atende

| Pedido do [W] | Como atende nesta onda | Atende? | Critério de aceite verificável |
|---|---|---|---|
| **"todos que têm fibromialgia devem usar"** | grátis, sem senha, abre no navegador e instala na tela inicial. Mas só entra quem a associação cadastra e manda o link | **Não atende** | nesta onda: link gerado para 100% das associadas ativas da rede piloto (contagem no PR-10). O "todos" exige auto-cadastro pelo site com aprovação da associação e outras redes usando: fica para depois, com pedido próprio |
| **"integrar consultas e histórico de atendimento"** | a associada lança consultas e envia documentos; o laudo do Fisio entra como PDF enviado por ela | **Parcial** | (a) lançar consulta e enviar documento aparecem na linha do tempo e no relatório (teste do PR-4/PR-5/PR-6); (b) **depois da onda 1**: com autorização, uma consulta assinada no Fisio da empresa 98 aparece na linha do tempo da associada na empresa 99, e sem autorização não aparece (teste 98×99) |
| **"funcionar no associado"** | área da associada em `uniafibro.com.br` com Hoje, Linha do tempo, Documentos, Relatório e Carteirinha; instala no celular | **Atende** (no navegador); **dentro do app da Play só com nova versão do TWA** | registrar o dia em até 30 s (mediana medida no teste da seção 5); abrir sem pedir PIN de novo no aparelho lembrado; isolamento 98×99 e entre associadas verde |
| **"fazer pesquisas"** | enquete da associação e questionário livre de licença; resultado só agregado com "<5" | **Parcial** | a associação publica uma enquete, as associadas respondem pelo app, a diretoria vê só contagens. Pesquisa científica (FIQR, PSQI, estudo com universidade) **não atende**: depende de licença Mapi, de CEP aprovado e da onda 4 |

## 5. Teste com usuárias reais (antes de PR-7 em diante)

**Objetivo:** saber se as associadas **registram de verdade** e se o relatório serve na consulta.
É avaliação de produto, não pesquisa científica: não se publica o resultado; se um dia for publicar,
precisa de CEP.

- **Quem:** 8 associadas da AGFESC (5 é pouco quando alguém desiste), com pelo menos 2 com mais de
  60 anos e 2 que dizem ter muita névoa mental. Convite pela associação, termo simples assinado.
- **Quanto tempo:** 14 dias, com PR-1 a PR-6 prontos (lembrete pode ser manual pela associação no
  WhatsApp, para não depender do PR-7).
- **Como medir (do banco, só contagens, sem ler o conteúdo):**

| Métrica | Como mede | Meta definida antes |
|---|---|---|
| Dias com registro | linhas em `associado_diarios` por associada ÷ 14 | mediana ≥ 9 de 14 (≈ 64%) |
| Ainda usando no fim | registrou no dia 12, 13 ou 14 | ≥ 6 de 8 |
| Tempo para registrar | início da tela até gravar, medido no front | mediana ≤ 30 s |
| Relatório usado | gerou o PDF e levou a uma consulta (pergunta na entrevista) | ≥ 3 de 8 |
| Facilidade (SUS, questionário de usabilidade de 10 itens) | aplicado no dia 14 | média ≥ 70 |
| Por que faltou | lista de motivos no app quando volta depois de 2 dias sem registro (esqueci, dor, sem tempo, não vi utilidade) | só descreve |

- **Entrevista de 15 minutos no dia 14** com cada uma: o que ajudou, o que atrapalhou, se levaria o
  relatório ao médico.
- **Leitura do resultado:** passou nas metas de dias e de tempo → seguir para PR-7 a PR-10. Ficou
  abaixo → mexer na tela Hoje e no lembrete antes de qualquer tela nova. Ninguém usou o relatório →
  rever o relatório com 2 médicos ou fisioterapeutas da rede.

## 6. Decisões que ficam com o [W]

1. Criar o módulo `Associado` como pacote próprio (recomendado, pela D2 da ADR 0457).
2. Nova versão do app da Play para abrir a área da associada (a ADR 0451 deixou fora mexer no app).
3. Pedir à Mapi a licença do FIQR para uso em software.
4. Quem assina o contrato de operador com a associação antes de ligar o pacote.
