---
id: modules-associacoes-pages-associacoes-assembleias-casos
casos: Associações · Assembleias · /associacoes/assembleias
irmaos: Assembleias.charter.md (lei) · Assembleias.tsx (tela)
tecnica: Caso de uso = narrativa de quem conduz a assembleia + critério de aceite verificável (Dado/Quando/Então)
por_que: ata sem lista de presença ou sem quórum não registra em cartório; e presença de associada de outra associação ou empresa é vazamento de dado de saúde (LGPD art. 11).
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — o trio nasce junto com o backend da ADR 0470. O veredito entra quando a lane MySQL rodar AssociacoesAssembleiasContratoTest."
related_us: [US-ASSOC-025, US-ASSOC-032]
---

<!-- REVALIDAÇÃO 2026-12-21 (G-6): a data sugerida saía do dia em UTC, que das 21h à meia-noite de Brasília já é o
seguinte. Agora sai de `hojeLocal` (`resources/js/Lib/datetime-br.ts`). Nasce UC-ASSOCG-14; os demais UCs não mudam. -->

<!-- REVALIDAÇÃO 2026-12-09 (G-6, só FORMA): cada assembleia da lista passa a ficar dentro de um
     <article> (o botão ganha w-full para manter a largura). A tela declara "PT-01 Lista com painel de
     detalhe" e o ds-pt-conformance não achava a assinatura de lista; agora acha. Nenhum handler, prop
     ou consulta mudou; nenhum UC reexecutado. -->

# Casos de Uso & Aceite — Associações · Assembleias (`/associacoes/assembleias`)

> **Âncora:** ADR 0470 (D0: cada associação é uma empresa), ADR 0451 D5 (nome visível, na empresa legada). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCG-00 | a ficha leva às assembleias, documentos e mensalidades; a lista da empresa abre sem id | must | `AssociacoesAssembleiasContratoTest` |
| UC-ASSOCG-01 | convocar pela lista da empresa grava na associação dela, como convocada | must | `AssociacoesAssembleiasContratoTest` |
| UC-ASSOCG-02 | presença só de associada ativa da associação; quórum presentes/ativas | must | `AssociacoesAssembleiasContratoTest` |
| UC-ASSOCG-03 | realizada → ata em PDF nos documentos; gerar de novo tira a anterior | must | `AssociacoesAssembleiasContratoTest` |
| UC-ASSOCG-04 | cancelada não vira realizada; realizada não se cancela | must | `AssociacoesAssembleiasContratoTest` |
| UC-ASSOCG-05 | associação 99 (outra empresa) não vê nem altera; cada lista mostra só a sua | must | `AssociacoesAssembleiasContratoTest` |
| UC-ASSOCG-06 | gravar exige `associacoes.editar` | must | `AssociacoesAssembleiasContratoTest` |
| UC-ASSOCG-07 | empresa da associação vê os nomes; empresa legada mascara para quem não representa | must | `AssociacoesAssembleiasContratoTest` |
| UC-ASSOCG-09 | deliberações por item salvas e na ata | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCG-10 | "Vou participar" no portal | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCG-11 | avisar por WhatsApp sem envio automático | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCG-12 | mostrar no portal [T0] | must | `AssociacoesGestaoCompletaContratoTest` |
| UC-ASSOCG-13 | vazio e sem quórum | must | `AssociacoesGestaoCompletaContratoTest` |

---

## UC-ASSOCG-00 · Chegar pela ficha · `must`
- **Aceite:** Dado a ficha da associação · Quando abre · Então ela traz os caminhos de Assembleias (`/associacoes/assembleias`), Documentos e Mensalidades (associadas inadimplentes), e a lista da empresa abre com a associação dela, sem escolher.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-01 · Convocar · `must`
- **Persona:** presidente da associação marcando a assembleia.
- **Aceite:** Dado tipo, data, local, pauta e data do edital · Quando convoca pela lista da empresa · Então a assembleia nasce na empresa da sessão e na associação dela (empresa e associação vindas do request são ignoradas), como `convocada`. Tipo fora de ordinária/extraordinária é recusado.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-02 · Presença e quórum `[T0]` · `must`
- **Aceite:** Dado 3 associadas ativas, 1 desligada e 1 da associação 99 · Quando marca presença de 2 ativas + a desligada + a de fora · Então só as 2 ativas ficam; quórum 2 de 3 (66%). A lista enviada substitui a anterior.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-03 · Ata em PDF · `must`
- **Aceite:** Dado assembleia convocada · Quando pede a ata · Então recusa (precisa estar realizada). Depois de realizada · Então a ata (DomPDF, com pauta, quórum e lista de presença) vira documento `ata_assembleia` da associação e abre pela rota de documentos. Gerar de novo tira a anterior da lista, com motivo, e guarda a nova.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-04 · Situação · `must`
- **Aceite:** Cancelada não vira realizada nem recebe presença; realizada não se cancela. Recusa vira erro de formulário, não 500.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-05 · Alcance `[T0]` · `must`
- **Aceite:** Dado assembleias nas associações 98 e 99 · Quando cada uma abre a lista · Então vê só a sua; a 99 abrir ou alterar a da 98 responde 404 (ou `aberta` vazia) e nada muda.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-06 · Permissão de edição · `must`
- **Aceite:** Dado usuário sem `associacoes.editar` · Quando abre · Então vê, com `pode_editar` falso; convocar e marcar presença respondem 403.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-07 · Nome visível (D5) · `must`
- **Aceite:** Dado a empresa da associação (uma ficha) · Quando abre a presença · Então vê os nomes. Na empresa da plataforma (legado com várias fichas, até a migração), quem não representa a associação vê a linha sem o nome ("nome reservado"); o representante vê. O aceite `visivel_rede` não abre mais nada (ADR 0469).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-08 · Empresa legada e empresa sem ficha · `must`
- **Aceite:** Dado uma empresa com duas fichas (legado) · Quando convoca sem dizer a associação, ou com a de outra empresa · Então recusa no campo `associacao_id`; com a dela, grava. Empresa sem ficha nenhuma é recusada ("cadastre a associação").
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php`
- **Status: 🧪**
## Trilha do tempo
- 2026-12-02 · [CC] [W] cada associação é uma empresa: lista e convocar da empresa, sem id; UC-ASSOCG-08.
- 2026-12-02 · [CC] trio criado com o backend da ADR 0470. Layout da tela aguarda o protótipo aprovado por [W].

## UC-ASSOCG-09 · Deliberações · `must`
- **Aceite:** Dado assembleia com pauta · Quando grava os votos por item (a favor, contra, abstenções, resultado) · Então ficam na assembleia e entram na ata, com presidente e secretária da diretoria.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-10 · Confirmação no portal [T0] · `must`
- **Aceite:** Dado o link do portal da associada · Quando diz "Vou participar" · Então a confirmação grava uma vez, na empresa dela; assembleia de outra empresa responde 404.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCG-11 · avisar por WhatsApp sem envio automático · `must`
- **Aceite:** Dado a chave "Avisar por WhatsApp" ligada na convocação · Então a assembleia mostra a mensagem pronta (data, local, pauta) e o link wa.me para copiar ou abrir, e diz que o envio automático ainda não existe; desligada, nada de mensagem.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCG-11` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCG-12 · mostrar no portal [T0] · `must`
- **Aceite:** Dado "Mostrar no portal do associado" desligado · Então a assembleia não aparece no portal e o "Vou participar" dela responde 404; ligada (padrão), aparece.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCG-12` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCG-13 · vazio e sem quórum · `must`
- **Aceite:** Sem assembleia · Então a lista oferece Convocar a primeira; com presença salva abaixo do mínimo da 1ª chamada, aviso "Quórum não atingido" com a regra da 2ª chamada.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCG-13` (US-ASSOC-032).
- **Status: 🧪**

## UC-ASSOCG-14 · Depois das 21h, o edital sai com a data de hoje `[must]`
- **Persona:** a diretoria que convoca à noite.
- **Aceite:** Dado 20/12 às 22h de Brasília (21/12 em UTC) · Quando convoco a assembleia · Então a publicação do edital sugerida é 20/12.
- **Teste:** `tests/js/associacoes-hoje-no-fuso-do-brasil.test.tsx` — `UC-ASSOCG-14` (Vitest do `Frontend / Vite build`, relógio e fuso fixos).
- **Status: ⬜** — contrato nasce neste PR; veredito pendente da lane.
