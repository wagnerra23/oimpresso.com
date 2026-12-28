---
id: resources-js-pages-oficina-auto-service-orders-board-casos
casos: Quadro de OS da Oficina · /oficina-auto/ordens-servico/board
irmaos: Board.charter.md (lei)
tecnica: Caso de uso = narrativa do cliente + critério de aceite verificável (Dado/Quando/Então)
por_que: comportamento é durável — não muda no refactor; é teste E explicação de uso E material de treino.
owner: wagner
last_run: "2026-12-25"
related_us: [US-OFICINA-004, US-AUTO-005]
related_cu: [CU-OFI-14, CU-OFI-07]
---

# Casos de Uso & Aceite — Quadro de OS da Oficina

> **Reescrita 2026-12-22 (Pátio, forma aprovada).** UC-01 a 04 mudaram junto com a tela e o UC-12 é novo.

> **Revalidação 2026-12-23 (`last_run`).** O merge da tela Ordens de serviço (PR #13282) tirou do Pátio a
> visão Lista, que virou aba própria, e trocou o texto da busca vazia. Lido o diff do `Board.tsx`: etapas,
> arraste, conferência, busca e gaveta não mudaram. Vitest `tests/js/oficina-*`: 50 passaram.

> **Revalidação 2026-11-06 (barra de abas do módulo, `last_run`).** A tela ganhou a barra de abas do
> módulo no topo (`ModuleTabs`, a mesma lista do sidebar — pedido [W] 2026-11-06, PR #10561). Nada do
> comportamento coberto pelos UCs mudou. Lane `E2E Playwright · UCs críticos` disparada no branch, run
> [42228134306](https://github.com/wagnerra23/oimpresso.com/actions/runs/42228134306): `e2e/oficina-uc06-gate-etapa.spec.ts` em chromium-1280: os 8 UCs da tela (UC-01 a 07 e UC-09) passaram (verde, 33 passed no total da lane).

> **Re-ancorado no Board canônico (Onda Q2, 2026-06-11).** Nasceu como `ProducaoOficina/Index.casos.md`
> (handoff Cowork 2026-06-04); o workspace unificado (#2551) substituiu aquela tela pelo
> `ServiceOrders/Board.tsx` e `/producao-oficina` virou redirect permanente. Os UCs abaixo são o
> contrato VIVO do Board — cada `Status: ✅` é derivado do veredito real (manifesto G-7,
> `scripts/casos-test-results.json`), nunca declarado de cabeça.
>
> **Status:** ✅ passa (com prova no manifesto) · 🧪 em teste/prova parcial · ⬜ não verificado · ❌ quebrou (regressão → vira lição).
>
> **Revalidado 2026-07-16** (`last_run` bumpado) — a tela migrou pros tokens semânticos do DS
> (14 `bg-white` → `bg-card` etc, PR #4367): mudança de **cor**, não de comportamento. O G-6/G-7
> acusou `stale`/`stale-results` corretamente (o `.tsx` ficou mais novo que o teste), então os UCs
> foram **re-provados**, não re-declarados: o E2E Playwright rodou contra este código no CI
> (`E2E Playwright · UCs críticos` verde) e o veredito real foi coletado do JUnit pro manifesto
> — **9/9 UCs do Board `pass`, `ran_at: 2026-07-16`**. Nenhum `last_run` bumpado no escuro.

> 🔎 **Nota do chip SDD (2026-07-27) — dívida de id, reportada e NÃO consertada.**
> Os 9 UC abaixo usam ids **sem prefixo de tela** (`UC-01`…`UC-09`). Consequências **medidas**:
> o `casos-coverage-guard` (**required**) aceita o formato e os 9 estão provados pelo Playwright;
> mas a porta `requisitos-status.mjs` exige um segmento no meio do id e por isso imprime
> *"`Board.casos.md` existe mas não declara nenhum UC"* — **falso-negativo da porta**, não
> ausência de contrato. Ids curtos também **colidem entre módulos** (já causaram um caso de UC de
> outra tela contando como coberto por um e2e desta).
> **Por que não renomeei:** `UC-OBD-NN` exigiria editar `e2e/oficina-uc06-gate-etapa.spec.ts`,
> **fora da área deste chip**; renomear só aqui deixaria os 9 órfãos e **quebraria o `casos-gate`
> required**. Registrado como **D-5** no
> [SDD §8.2](../../../../memory/requisitos/OficinaAuto/SDD-tela-ordem-servico-v1.0.md) — decisão [W].
> Enquanto isso, o `related_us`/`related_cu` do frontmatter ancora esta tela ao `CU-OFI-14`.

---

## UC-01 · Ver o pátio num relance
- **Persona:** Larissa (balcão, 1280px), 8h da manhã.
- **Como usa:** abre a Oficina e vê todas as OS organizadas por etapa, sem rolar a página, pra saber o que está pegando.
- **Aceite:** Dado a tela carregada · Quando colunas por Etapa · Então **6 colunas** (Recepção → Diagnóstico → Aguardando aprovação → Aguardando peças → Em execução → Pronto p/ retirar), cada uma com a contagem de OS.
- **Teste:** `e2e/oficina-uc06-gate-etapa.spec.ts`
- **Status: 🧪**

## UC-02 · O que pede ação agora
- **Persona:** Larissa / Wagner.
- **Aceite:** Então a faixa mostra o número de OS **atrasadas**, **esperando o cliente** e **prontas a receber** · Quando clica num número · Então o quadro mostra só essas OS, na mesma quantidade · E o que está em zero não é clicável.
- **Teste:** `e2e/oficina-uc06-gate-etapa.spec.ts` + `tests/js/oficina-patio.test.tsx`
- **Status: 🧪**

## UC-03 · Achar uma OS na hora
- **Persona:** Larissa (cliente ligou citando a placa ou o serviço).
- **Aceite:** Quando digita placa, cliente, serviço ou número (com ou sem #) · Então o quadro mostra só as OS que casam (busca no servidor, só da própria empresa) · E sem resultado a tela diz "Nenhuma OS encontrada" e oferece limpar.
- **Teste:** `e2e/oficina-uc06-gate-etapa.spec.ts` + `Modules/OficinaAuto/Tests/Feature/ServiceOrderBoardTest.php` (caso 13)
- **Status: 🧪**

## UC-04 · Reorganizar por box ou mecânico
- **Persona:** gestor de oficina.
- **Aceite:** Quando abre **Colunas por** · Então oferece Etapa/Box/Mecânico; Box/Mecânico ficam **desabilitados quando não há box/mecânico cadastrado** e, com mecânicos, as colunas viram os mecânicos (+ "Sem mecânico"), sem perder nenhuma OS.
- **Teste:** `e2e/oficina-uc06-gate-etapa.spec.ts` (prova o mecanismo + estado desabilitado; as colunas com mecânicos reais dependem de seed com mecânico).
- **Status: 🧪**

## UC-05 · Abrir a OS como documento vivo
- **Persona:** Larissa / mecânico (tablet).
- **Aceite:** Quando clica no card · Então abre a **gaveta** com o próximo passo e as abas Serviço, Vistoria e fotos, Aprovação e Histórico. Fecha no fundo ou no ✕.
- **Teste:** `e2e/oficina-uc06-gate-etapa.spec.ts`
- **Status: ✅**

## UC-06 · Avançar de etapa sem furar a regra (D-01)
- **Persona:** mecânico.
- **Como usa:** arrasta o card pra outra coluna (ou usa o botão de ação da etapa); durante o arraste só a coluna que pode receber se destaca, e o gate opina **no drop**: transição não-listada/backward = toast "Transição não permitida" · OS fora do pipeline = toast "OS sem pipeline iniciado" · transição crítica = diálogo de confirmação.
- **Aceite:** Dado drop num alvo inválido · Então o gate dá veredito visível e o card NÃO avança.
- **Teste:** `e2e/oficina-uc06-gate-etapa.spec.ts`
- **Status: 🧪** a tela mudou em 25/12; volta a ✅ com o próximo veredito do navegador no manifesto.

## UC-07 · Cadastrar um carro que chegou
- **Persona:** Larissa (veículo no balcão).
- **Aceite:** Quando clica "Nova OS" no quadro · Então abre a criação de OS (`/oficina-auto/ordens-servico/create`) com o seletor de veículo; o caminho completo criar→card em Recepção é coberto pelo UC-11.
- **Teste:** `e2e/oficina-uc06-gate-etapa.spec.ts` (CTA) + `e2e/oficina-os-funcional-fluxo.spec.ts` (fluxo completo)
- **Status: ✅**

## UC-09 · Ritmo de balcão sem pensar em imposto
- **Persona:** Larissa (1280px, fila no balcão).
- **Aceite:** Dado viewport 1280px · Então a página **não tem scroll horizontal**; o quadro rola por dentro (chrome fixo, #2551).
- **Teste:** `e2e/oficina-uc06-gate-etapa.spec.ts`
- **Status: ✅**

## UC-12 · Só destaca o que já pode avançar
- **Persona:** mecânico / Larissa.
- **Como usa:** bate o olho no quadro e vê, pelo botão roxo, quais OS já podem ir pra próxima etapa.
- **Aceite:** Dado uma OS com item da conferência em aberto · Então o botão fica discreto, o cartão diz o que falta e o clique abre a OS em vez de pedir confirmação · E com tudo conferido o botão fica em destaque e o clique pede a confirmação da mudança.
- **Teste:** `tests/js/oficina-patio.test.tsx` + `Modules/OficinaAuto/Tests/Feature/ServiceOrderBoardTest.php` (caso 10: mesma regra do servidor)
- **Status: 🧪**

## UC-11 · OS funcional fim-a-fim (caminho da Larissa)
- **Persona:** Larissa (balcão, 1280px) — o dia inteiro dela numa OS só.
- **Como usa:** cadastra o carro que chegou → cria a OS (cliente+veículo) → vistoria com semáforo DVI → foto no laudo → lança a mão de obra → pede aprovação do cliente (WhatsApp) → avança a etapa pelo gate → imprime a folha A4.
- **Aceite:** Dado veículo+cliente cadastrados · Quando percorre criar OS → DVI (item com severidade) → foto enviada no laudo → item de mão de obra → "Pedir aprovação" → avançar etapa (checklist ou override de responsável, registrado) → "Imprimir OS" · Então cada passo dá feedback visível (card em Recepção, item na lista, foto no grid, situação do link de aprovação, "Etapa avançada", iframe de impressão) **sem erro**.
- **Nota:** a aprovação do cliente em si é fora da tela (link público + PIN — `/aprovar-os/{token}`); o lado Larissa é o coberto aqui.
- **Teste:** `e2e/oficina-os-funcional-fluxo.spec.ts` (Playwright, harness G-3).
- **Status: 🧪** a tela mudou em 25/12; volta a ✅ com o próximo veredito do navegador no manifesto.

## UC-OBD-13 · Da agenda ao recebimento, numa OS só
- **Persona:** atendente, mecânico e caixa, cada um com as permissões do seu papel (nenhum é admin).
- **Como usa:** cadastra cliente e veículo → marca a entrada → "Chegou" abre a OS com o check-in → vistoria com foto → orçamento com o item da vistoria, peça e mão de obra → pede aprovação → o cliente aprova pelo link com o PIN, sem login → o quadro anda até a entrega → o caixa recebe.
- **Aceite:** Dado peça 2 × 150,00, mão de obra 1,5 × 120,00 e item da vistoria de 80,00 · Quando a vistoria, a foto ou o orçamento faltam · Então a etapa não anda · E sem a aprovação do cliente nenhuma das duas saídas de "Aguardando aprovação" anda · Quando conclui (mesmo com segundo clique) · Então nasce uma venda de 560,00 em nome do cliente e o saldo da peça vai de 10 para 8, uma vez só · E, com a assinatura ligada, a entrega pede a foto do serviço e a assinatura · E o mecânico não consegue dar baixa; o caixa recebe 560,00, o título fica quitado e a venda, paga · E o veículo aparece como revisão devida na simulação do lembrete · E nenhuma mensagem sai de verdade.
- **Teste:** `tests/Feature/Sells/JornadaOficinaTest.php`
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-OBD-14 · A empresa vizinha não vê a OS, e o link vale uma vez
- **Persona:** usuário de outra empresa, com todas as permissões da Oficina na dele; e o cliente com o link.
- **Aceite:** Quando o vizinho abre a OS ou o veículo, tenta cancelar, lançar item ou pedir aprovação · Então recebe 404 e nada muda · E Pátio, Ordens de serviço e Veículos dele não mostram a placa nem o cliente · Quando o cliente aprova · Então o mesmo link não abre de novo nem aceita recusa depois.
- **Teste:** `tests/Feature/Sells/JornadaOficinaTest.php`
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

---

## UC-OBD-15 · OS concluída não aceita item novo `[V0]` `[must]`
- **Fonte:** defeito achado pela jornada de demonstração de 24/12/2026, a pedido de [W].
- **Aceite:** Dado uma OS concluída, com a venda de 560,00 feita e a peça baixada · Quando alguém inclui, muda ou apaga item · Então é recusado e nada muda na OS, na venda ou no estoque. A venda fica no nome de quem concluiu.
- **Teste:** `tests/Feature/Sells/JornadaOficinaTest.php` — `UC-OBD-15`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-OBD-16 · Peça dividida em dois depósitos sai dos dois `[V0]` `[must]`
- **Fonte:** defeito achado pela jornada de demonstração de 24/12/2026, a pedido de [W].
- **Aceite:** Dado 1 peça em cada um de dois depósitos e uma OS com 2 · Quando concluo · Então os dois ficam com 0. Se faltar peça, o saldo para em zero e a falta fica registrada.
- **Teste:** `tests/Feature/Sells/JornadaOficinaTest.php` — `UC-OBD-16`.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## UC-OBD-17 · Item incluído depois da aprovação pede outro sim `[V0]` `[must]`
- **Fonte:** decisão de [W] em 24/12/2026, textual: *"Fazer as quatro"*.
- **Aceite:** Dado uma OS que o cliente aprovou por 560,00 · Quando alguém inclui um item, troca a peça ou sobe um preço · Então a aprovação cai, a OS não conclui (o gerente pode liberar, como nas outras travas) e nenhuma mensagem sai sozinha: quem envia o orçamento de novo é a pessoa, pelo botão. Baixar preço ou tirar item não pede nada, e tirar o que entrou a mais devolve a aprovação.
- **Teste:** `tests/Feature/Sells/JornadaOficinaTest.php` e `tests/js/oficina-novo-sim.test.tsx` (o aviso na tela) — `UC-OBD-17`.
- **Regressão que defende:** cobrar do cliente o que ele não autorizou.
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane `sells-pest`.

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

> Regra G-2: UC declarado sem teste citando o id = órfão. Estes dois ficam SEM token de UC
> de propósito até existir teste real — visíveis, não esquecidos, sem virar dívida no baseline.

- **[BACKLOG] Ver o que vira nota quando o carro fica pronto** — Dado stage=pronto + venda derivada · drawer mostra card Vendas×Oficina com Total · Peças(NF-e) · MO(NFS-e). Depende de venda derivada no harness (ex-caso 08, D-09).
- **[BACKLOG] Trabalhar do jeito que prefere (Pressão calmo/pico)** — Pressão ficou **FORA** do Board por decisão [W] (comentários no Board.tsx); contrato era do protótipo ProducaoOficina (ex-caso 10). Reentra se o modo voltar ao escopo.

## Como rodar a suíte
1. **E2E:** `npm run e2e:check` no harness do CI (e2e-gate, gate de PR desde Onda Q1) — vereditos viram manifesto via `npm run casos:results`.
2. **Cadência:** rodar ao fim de toda mexida na Oficina. UC que vira ❌ = regressão → lição + conserto antes de seguir.

## Trilha do tempo
- 2026-12-22 · [W+C] Pátio na forma aprovada: UC-01 passa a 6 etapas (o teste e o texto diziam 5, faltava Aguardando aprovação); UC-02 troca os 6 números pela faixa "Agora"; UC-03 cobre serviço, #número e o vazio; UC-04 usa "Colunas por"; UC-12 novo. Os reescritos ficam 🧪 até a lane E2E passar no branch.
- 2026-06-02 · [CC] criou a suíte (10 UCs) a partir do inventário aprovado do charter (design).
- 2026-06-04 · [CC] importado pro repo via handoff. Pointers `Index.*`; nota de mapeamento design→produção adicionada.
- 2026-06-10 · [CL] UC-11 adicionado (PACOTE QUALIDADE-9 PR-1 — caminho fim-a-fim da Larissa) + spec Playwright `oficina-os-funcional-fluxo.spec.ts`.
- 2026-06-11 · [CL] **Re-ancorado no Board canônico** (Onda Q2): movido de `ProducaoOficina/Index.casos.md` (tela substituída pelo workspace #2551, rota virou redirect). UC-04/05/07/09 ganharam teste e2e real; UC-06 re-contratado pro veredito no drop; ex-casos 08/10 → Backlog sem token (zero órfão novo); `Status: ✅` só com veredito `pass` no manifesto G-7.

## UC-OBD-18 · Oficina nova já tem as etapas `[V0]` `[must]`
- **Aceite:** Dado uma empresa que acabou de receber o módulo · Quando abre o Pátio, abre a primeira OS ou tem uma função ligada na tela Funções · Então as etapas da oficina são criadas e a OS nasce na Recepção · E OS aberta antes disso entra pelo botão "Iniciar o fluxo" · E quem já tem etapas, ajustadas ou desligadas, fica exatamente como está.
- **Teste:** `Modules/OficinaAuto/Tests/Feature/Casos/PercursoDaDemonstracaoTest.php`
- **Status: 🧪**
