---
date: "2026-12-04"
topic: "Usabilidade medida no navegador (360x740 e 390x844) do app do paciente (NucleoPaciente) e da área da associada (Associacoes/Public/Membro), com o check-in do Fisio como destino, pelos critérios de fibromialgia"
authors: ["C"]
outcomes:
  - "Harness que renderiza as páginas REAIS com props de exemplo e o CSS real (tokens + Tailwind 4) em Chrome headless: e2e/usabilidade-associado/"
  - "20 estados × 2 viewports medidos (alvo de toque, fonte computada, axe-core, rolagem, legibilidade, jargão) + 9 tarefas com toques contados"
  - "Nota por tela e por critério, top 10 problemas com arquivo:linha e correção proposta (nenhum .tsx alterado)"
related_adrs:
  - "0451-associacoes-rede-uniafibro-area-de-membros"
  - "0457-plataforma-dor-cronica-associacao-associado-integracoes"
  - "0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma"
  - "0485-mapa-dos-modulos-da-plataforma-de-saude-emenda-0457"
---

# Usabilidade do app do paciente e da área da associada (medido)

## TL;DR

Notas medidas no navegador (360/390 px): app do paciente 6,5 · área da associada 6,0 · check-in do Fisio 6,7. Principais causas: não há registro do dia na área da associada, o check-in perde tudo ao sair, a área da associada é uma página de 6,7 telas, e 77% do texto do app do paciente está abaixo de 16 px.

## Como foi medido

Sem banco nem servidor do app. O harness em `e2e/usabilidade-associado/` importa as páginas **reais**
(`NucleoPaciente/Public/App.tsx`, `Associacoes/Public/Membro.tsx`, `Fisio/Public/Portal.tsx`) e o
`resources/css/inertia.css` real; `@inertiajs/react` é trocado por um mock (`harness/inertia-mock.tsx`) em que
`router.reload()` avança para a próxima etapa, como o servidor faria. As respostas de PIN, consentimento e
check-in (200, 422, 500) vêm de `page.route` do Playwright. Chrome `/usr/bin/google-chrome` headless, touch,
DPR 2, `pt-BR`.

- Alvo de toque: `getBoundingClientRect` de todo elemento interativo visível; vão = distância ao vizinho mais perto.
- Fonte: `getComputedStyle(...).fontSize` de cada nó de texto visível, **ponderado por caractere**.
- Contraste e leitor de tela: axe-core 4.14 (wcag2a/aa, 21a/aa, 22aa, best-practice).
- Toques: `page.click` real, com registro de quanto precisou rolar antes de cada toque.
- Legibilidade: Flesch adaptado ao português (Martins et al. 1996) sobre o texto visível. ≥75 ≈ até o 5º ano.
- Tempo do check-in: **estimativa KLM**, não cronômetro com pessoas (ver "Não medido").

Reproduzir: `cd e2e/usabilidade-associado && (cd .deps && npm i) && node build.mjs && node medir.mjs`
(as deps ficam em `.deps/node_modules`, gitignored; `.deps/package.json` + lock dizem o que instalar).
Números brutos: `e2e/usabilidade-associado/resultados/medidas.json`.

**Fixtures usados:** associada "Maria", carteirinha na etapa 3 de 6, 2 de 3 documentos faltando, mensalidade
atrasada 1 mês, assembleia em 5 dias; paciente com 2 cartões (Fisio, TO), 2 consultas e 6 autorizações.

## 1. Notas por tela e por critério (número medido ao lado; 360x740, salvo indicado)

Telas: **A** = app do paciente `/paciente/{token}` · **B** = área da associada `/associacoes/m/{token}` ·
**C** = check-in do dia (`Fisio/Public/_components/Checkin.tsx`, aonde o cartão "Fisioterapia" de A leva; é a
única tela de registro do dia que existe hoje).

| Critério | A · app do paciente | B · área da associada | C · check-in (destino de A) |
|---|---|---|---|
| Registro do dia em ≤30 s e ≤3 toques | **4** — 5 toques a partir do início de A (cartão → "Como foi hoje?" → Fiz tudo → Não, tudo igual → Enviar), 1 rolagem de 250 px antes de "Como foi hoje?"; o registro não fica no app, fica no Fisio | **0** — não existe registro do dia na área da associada (nem em módulo `Associado`: a pasta não existe) | **6** — 4 toques a partir do "Hoje" do Fisio (3 dentro do formulário); com dor e "fiz parte": 6 toques e 2 rolagens; KLM ≈ 15–20 s no caminho conhecido, até ~150 s se ler as 238 palavras do caminho |
| Letra grande (corpo ≥16 px) | **3** — 77% do texto do início abaixo de 16 px (mín. 14); PIN 55% (mín. 12); consentimento 83% (mín. 12) | **10** — 0% abaixo de 16 px em todos os 8 estados (mín. 16) | **5** — 40% abaixo de 16 px (mín. 12: "0 sem dor / 10 a pior possível") |
| Um assunto por tela | **6** — início = 1,67 telas, 3 assuntos (cuidados, consultas, 6 autorizações) | **3** — **uma página só** de 6,67 telas (5,45 em 390x844) com 10 títulos H2; seção "Minha conta" sozinha tem 1.277 px | **9** — um formulário, cabe em 1 tela |
| Nada de digitação longa | **10** — PIN por teclado de 103x56; nada a digitar | **10** — nada a digitar | **9** — recado é opcional e escondido (máx. 280) |
| Botões grandes e espaçados | **6** — teclas 103x56 e "Entrar" 328x56; mas 6 interruptores de 32x18 (o rótulo é clicável, área real 258x41–81) e a caixa "Lembrar" 16x16 (rótulo 274x53) | **8** — 0 alvos < 44 px; 9 < 48 (botões h-11 = 44); botão "Pagar ou ver a 2ª via" fica embaixo da barra fixa (vão 0 px) | **5** — escala de dor 50x48 com vão de 5–6 px (< 8); linha de exercício: caixa 16x16 e rótulo 274x**19**; "Esforço e recado" 280x**20** |
| Lembrete | **6** — "Lembretes no WhatsApp" existe, mas nasce **desligado** no consentimento e é opt-in | **5** — só "avisos pelo WhatsApp" da associação; nada que lembre de registrar o dia | — |
| Pausar e voltar | **8** — "Lembrar este aparelho por 30 dias" evita o PIN de novo | **5** — sem "lembrar aparelho": o PIN vale só na sessão do navegador (`PortalAssociadaController::pinAceito`, chave de sessão) | **2** — **medido:** marcar "Fiz parte" + dor 7, tocar "Voltar para hoje" e reabrir → tudo desmarcado; recarregar → idem |
| Linguagem simples (5º ano) | **6** — Flesch 67–74 (6º–9º ano); jargão: PIN, "Termo versão 2026.1", "Treino de IA" | **4** — Flesch 64,6 (6º–9º); 12 termos sem explicação: CID, CIPF, FCEE, QR, BPC, LOAS, biopsicossocial, assembleia ordinária, pauta, 2ª via, Defensoria, Situação; 1 frase de 28 palavras | **9** — Flesch 81 (≈5º ano); "opcional" |
| Sem cores agressivas | **8** — calmo; 1 texto âmbar #cd9130 em branco (contraste 2,73:1) | **8** — gradiente roxo no topo; vermelho só em "Em atraso" e erro | **8** — vermelho só no sinal de alerta marcado |
| Leitor de tela | **8** — axe: 1 violação séria (contraste do âmbar); PIN anuncia "N de 4 números digitados" | **7** — axe: `label-content-name-mismatch` (avatar "MA" com aria-label diferente), `landmark-unique` (2 regiões "Meus direitos") | **7** — axe 0 violações; mas "Enviar" fica desabilitado sem dizer o que falta |
| **Nota da tela** (média) | **6,5** | **6,0** (5,8 sem C4) | **6,7** |

Estados de erro/vazio (todos com screenshot):

| Estado | O que a tela diz | Diz o que fazer? |
|---|---|---|
| A · link inválido | "Este link expirou ou não é válido. Peça um novo link à sua clínica." | sim |
| B · link inválido | "Ele pode ter vencido ou sido trocado por um novo. Peça um link novo à sua associação." | sim |
| A · PIN errado | "PIN incorreto. Restam 3 tentativa(s)." — vermelho, **14 px** | não diz o que fazer se esqueceu (só no travado) |
| B · PIN errado | mesma frase, 16 px | idem |
| A/B · travado | "Acesso travado por 30 minutos… peça um novo PIN…" | sim; mas o teclado segue ativo |
| A · autorização não salvou | "Não deu para salvar agora. Confira a internet e tente de novo." | sim |
| B · retirar falhou | "Não foi possível retirar agora. Tente de novo." | parcial (não diz por quê) |
| C · envio falhou | "Não deu para enviar. Confira a internet e tente de novo — nada se perde…" | sim |
| A · sem cuidados/consultas | "Sua equipe ainda não liberou nenhum cuidado por aqui." / "Nenhuma consulta marcada." | não diz o que fazer |
| B · tudo vazio | cada bloco diz por que está vazio e o que acontece depois | sim (bom) |

Tarefas (toques contados; 360x740 e 390x844 deram os mesmos toques):

| Tarefa | A | B |
|---|---|---|
| Entrar com PIN | 6 (4 dígitos + Entrar + "Concordo e começar" na 1ª vez) | 5 |
| Registrar check-in do dia | 5 (via cartão Fisio) | **não existe** |
| Ver agenda | 0 — "Minhas consultas" no topo a 406 px, visível | 0 toques + **108 px de rolagem** (só a próxima assembleia; não há agenda de consultas) |
| Abrir documento | não existe em A | 1 toque ("Documentos") leva a uma lista **só de status** — 0 links para abrir ou enviar |
| Revogar consentimento | 1 toque, após **429 px** de rolagem; sem aviso de sucesso (recarrega em silêncio) | 2 toques (avatar → "Retirar autorização"), 511 px de rolagem; mensagem "Autorização retirada." e "Autorizar" para desfazer |
| Desligar "Meu tratamento" | **1 toque, sem confirmação, fecha o app** | — |

## 2. Top 10 problemas, por impacto no fibromiálgico

1. **A associada não tem onde registrar o dia.** B não tem diário/check-in; o paciente de A só registra no Fisio, e só se tiver ficha lá (UC-NPA-05: sem ficha, nem o cartão aparece). Medido: 0 caminhos em B, 5 toques em A. — `Membro.tsx:487-497` (seção "Hoje" sem registro) e `App.tsx:197-200`. **Correção:** pôr no topo do "Hoje" de B, e no início de A, um bloco "Como você está hoje?" com 3 toques — escala de dor em 5 rostos grandes (não 11 números), "Igual / Pior / Melhor", Enviar — gravando no núcleo do paciente (não no Fisio). É a peça "Associado" da ADR 0457 D2, ainda não construída.
2. **O check-in perde tudo se a pessoa sair.** Medido: "Fiz parte" + dor 7 → "Voltar para hoje" → reabrir = nada marcado; recarregar = idem. Num dia de névoa mental, sair no meio é o normal. — `Checkin.tsx:54-63` (estado só em `useState`). **Correção:** guardar o rascunho em `sessionStorage` por token+dia a cada toque e restaurar ao abrir (o módulo já tem fila offline em `portal.ts`, que pode guardar o rascunho com outra chave).
3. **Área da associada é uma página só de 6,7 telas.** 10 títulos, "Minha conta" com 1.277 px; a barra só rola a página. Para quem tem fadiga, rolar é custo e perder-se é fácil. — `Membro.tsx:137-143` (`Secao` como âncora) e `:487-525`. **Correção:** cada item da barra mostra **só a sua seção** (estado `ativo` decide o que renderiza; `#hash` continua funcionando), e "Hoje" fica com no máximo 2 cartões (o que fazer agora + o próximo compromisso).
4. **Letra pequena no app do paciente.** 77% do texto do início, 83% do consentimento e 55% do PIN abaixo de 16 px; mínimo 12 px. — `App.tsx:68,85,91,136,199`; `AppPacienteEntrada.tsx:114,118,121,194`; `AppPacienteCartoes.tsx:33`. **Correção:** trocar `text-sm`/`text-xs` por `text-base` nessas linhas (B já faz isso e mede 0% abaixo de 16 px — é o padrão a copiar).
5. **Um toque desliga "Meu tratamento" e fecha o app, sem confirmação.** Medido: 1 toque, 0 diálogos; o interruptor é o primeiro da lista. — `App.tsx:138-144` + `mudar` em `:110-122`. **Correção:** para `teleatendimento`, abrir confirmação ("Desligar fecha o app. Você vai precisar autorizar de novo para ver seus exercícios. Desligar / Manter") e mostrar aviso de sucesso depois de qualquer mudança (hoje recarrega calado).
6. **Siglas e palavras difíceis sem explicação em B.** 12 termos (CID, CIPF, FCEE, BPC/LOAS, biopsicossocial, assembleia ordinária, pauta, 2ª via, Defensoria…), Flesch 64,6. — `Membro.tsx:52` (frase de 28 palavras com CID), `AreaDoAssociado.tsx:60` (CIPF/FCEE), `:118` (Defensoria), `Membro.tsx:428` (2ª via), `:450` (ordinária). **Correção:** escrever por extenso na 1ª vez ("CID, o código da sua doença"; "CIPF, a carteira oficial do estado"), "boleto" em vez de "2ª via", "Reunião da associação" em vez de "Assembleia ordinária"; quebrar a frase do `dossie_saude` em duas.
7. **Alvos pequenos e colados no check-in.** Linha de exercício clicável só em 274x19 (caixa 16x16); "Esforço e recado" 280x20; botões de dor com vão de 5–6 px. — `Checkin.tsx:155` (Checkbox + Label), `:215`, `:176-182` (grid de 6 colunas `gap-1.5`). **Correção:** a linha inteira vira o alvo (`<label>` envolvendo a `li` com `min-h-12`); o botão de opcionais com `min-h-11`; dor em 2 linhas de `gap-2.5` ou em 5 rostos (ver item 1).
8. **"Ver agenda" e "Pagar" escondidos atrás da dobra/da barra em B.** Assembleia começa a 728 px (precisa rolar 108 px); o botão "Pagar ou ver a 2ª via" fica embaixo da barra fixa no primeiro quadro (vão 0 px). — `Membro.tsx:77` (`pb-28`) e ordem em `:488-491`. **Correção:** no "Hoje", o próximo compromisso (assembleia/consulta) vem antes da mensalidade; a mensalidade em dia some do "Hoje" e só aparece se atrasada.
9. **Sem "lembrar este aparelho" em B: PIN de novo a cada sessão.** O app do paciente lembra por 30 dias; a associada não (`Membro.tsx:217` manda só `{ pin }`; o servidor guarda na sessão, `PortalAssociadaController.php:294-297`). **Correção:** reusar o `EtapaPin` compartilhado (`AppPacienteEntrada.tsx`) com a opção "lembrar", que já existe para A e para o Fisio.
10. **"Abrir documento" não existe; e o lembrete nasce desligado.** "Documentos" em B é só status ("Entregue / Falta entregar"), 0 links; não dá para ver nem mandar foto do documento que falta. E em A o "Lembretes no WhatsApp" do consentimento começa desligado (`AppPacienteEntrada.tsx:150`, `extras` começa `{}`). **Correção:** em cada documento que falta, botão "Mandar foto" (o Fisio já tem `TelaEnviarDocumento` para copiar o padrão); e mostrar o lembrete como escolha explícita "Quer um lembrete por dia? Sim / Agora não" em vez de interruptor desligado.

Problemas menores medidos (fora do top 10): contraste do âmbar 2,73:1 em `AppPacienteCartoes.tsx:33`; aria-label do avatar diferente do texto "MA" (`Membro.tsx:481`); duas regiões com nome "Meus direitos" (`Membro.tsx:139` + `AreaDoAssociado.tsx:95`); teclado do PIN segue ativo depois de travado; "Enviar" do check-in desabilitado sem dizer o que falta; PIN errado não diz o que fazer se a pessoa esqueceu.

## 3. Screenshots

`e2e/usabilidade-associado/screenshots/360x740/` e `.../390x844/` — 20 estados cada, em dois formatos
(`<estado>.png` = primeiro quadro, `<estado>--inteira.png` = página inteira):
`np-01-link-invalido` · `np-02-pin` · `np-03-pin-errado` · `np-04-pin-travado` · `np-05-consentimento` ·
`np-06-inicio` · `np-07-autorizacao-erro` · `np-08-inicio-vazio` · `assoc-01-link-invalido` · `assoc-02-pin` ·
`assoc-03-pin-errado` · `assoc-04-pin-travado` · `assoc-05-hoje` · `assoc-06-revogado` · `assoc-07-revogar-erro` ·
`assoc-08-tudo-vazio` · `fisio-01-hoje` · `fisio-02-checkin` · `fisio-03-checkin-enviado` · `fisio-04-checkin-erro`.

## 4. O que NÃO foi medido

- **Tempo real do check-in com pessoas.** Os ≈15–20 s são estimativa KLM (1,5 s por toque, 1 s por rolagem); o teto de ~150 s supõe ler as 238 palavras do caminho a 100 palavras/min. Só teste com associadas (a onda 2 já propôs 8 da AGFESC por 14 dias) dá o número real.
- **Leitor de tela de verdade** (TalkBack/VoiceOver). Só o axe-core, que pega regra, não experiência (ordem de leitura, anúncio do "Pin incorreto", foco depois do `scrollIntoView` da barra).
- **Back-end**: travamento real após 5 tentativas, expiração do link, sessão do PIN da associada — as respostas vieram do Playwright. Os textos de erro são os reais; o comportamento do servidor não foi exercido.
- **Telas que abrem fora destas páginas:** `/associacoes/m/{token}/profissionais`, cartão "Terapia Ocupacional", "Pagar ou ver a 2ª via" (link do Financeiro), conferência do QR. Não renderizadas.
- **Abas do Fisio** além de Hoje/Check-in (Progresso, Jornada, Consultas, Configurações) — fora do escopo; "Consultas" busca dados por `fetch` e não foi avaliada.
- **Zoom de texto do sistema** (fonte grande do Android em 130–200%) e **modo escuro**: não rodados.
- **Celular real** (toque com tremor, sol, rede lenta): só emulação do Chrome com touch.
- **Nível de escolaridade** é aproximado: o Flesch-PT mede tamanho de frase e de palavra, não se a palavra é conhecida — por isso o jargão foi listado à parte.
