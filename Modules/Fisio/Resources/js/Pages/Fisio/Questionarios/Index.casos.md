---
id: modules-fisio-pages-fisio-questionarios-index-casos
casos: Fisio · Questionários clínicos · /fisio/questionarios
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do fisioterapeuta + critério de aceite verificável (Dado/Quando/Então)
por_que: questionário validado só vale com o texto da versão brasileira sem alteração; um enunciado inventado ou incompleto chegando ao paciente invalida o número e expõe a clínica.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — o veredito entra quando a lane Verticais rodar FisioQuestionarioPedidoTest."
related_us: [US-FISIO-011]
---

# Casos de Uso & Aceite — Fisio · Questionários (`/fisio/questionarios`)

> **Âncora:** SPEC US-FISIO-011 e ADR 0437 §8 (uso livre, texto literal da versão BR, bloqueados por licença). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-FQC-01 | catálogo com liberados, de teste e bloqueados, com referência e situação do texto | must | `FisioQuestionarioPedidoTest` |
| UC-FQC-02 | texto da versão BR só entra confirmado e completo, por clínica; sem ele nada vai ao paciente | must | `QuestionariosReferenciaTest` |
| UC-FQC-03 | abre com `fisio.access`; escolher e colar texto exigem `fisio.editar` | must | `FisioQuestionarioPedidoTest` |
| UC-FQC-04 | o profissional cola o texto da versão BR e confirma; fica quem e quando; incompleto não grava | must | `FisioQuestionarioPedidoTest` |
| UC-FQC-05 | a clínica escolhe quais questionários usa; desligado some da ficha e não vai pelo link | must | `FisioQuestionarioPedidoTest`, `QuestionariosReferenciaTest` |
| UC-FQC-06 | tirar o texto confirma; recusa do servidor e falta de conexão aparecem e não fecham o editor | should | `fisio-usabilidade-onda3.test.tsx` |

---

## UC-FQC-01 · O que a clínica vê no catálogo · `must`
- **Aceite:** Dado o catálogo do produto · Quando o fisioterapeuta abre `/fisio/questionarios` · Então vê EVA, Roland-Morris, PSFS, LEFS e SPADI em "Liberados", os de fibromialgia em "só em teste" (quando liberados na instalação) e ODI, NDI, KOOS, QuickDASH e WOMAC em "Bloqueados", cada um com a referência e a situação do texto.
- **Regressão que defende:** instrumento bloqueado por licença aparecendo como liberado; referência sumindo da tela.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php`
- **Status: 🧪**

## UC-FQC-02 · Texto só entra confirmado e completo `[T0]` · `must`
- **Aceite:** Clínica sem texto colado · Então nenhum instrumento pode ir pelo link. Dado o texto do Roland-Morris com as 24 frases, confirmado por um profissional da clínica · Então o RMDQ fica "vai pelo link" nessa clínica, e só nela; os demais seguem sem texto. Texto sem quem confirmou, com frase faltando, LEFS sem os 5 rótulos ou PSFS sem enunciado não entra pela metade, e a tela diz o que falta ("Faltam 2 de 24 frases (3, 9).").
- **Regressão que defende:** enunciado parcial ou não conferido chegando ao paciente.
- **Teste:** `Modules/Fisio/Tests/Unit/QuestionariosReferenciaTest.php`
- **Status: 🧪**

## UC-FQC-03 · Quem abre · `must`
- **Aceite:** Usuário com `fisio.access` abre a tela (200) e vê `pode_editar` falso; sem acesso ao módulo, 403. Ligar/desligar e colar texto exigem `fisio.editar` (403 sem ela).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php`
- **Status: 🧪**

## UC-FQC-04 · O profissional cola o texto e confirma [T0] · `must`
- **Aceite:** Em "Colar o texto para o paciente", o profissional cola o enunciado, as frases (uma por linha, na ordem do formulário), os rótulos da LEFS ou as âncoras, marca "Confirmo que é o texto da versão brasileira validada, sem alteração" e salva. Sem a confirmação: 422 em `confirmo`. Incompleto: 422 dizendo o que falta. Gravado: fica quem confirmou (id e nome), a data e uma impressão digital do texto, que vai junto de cada resposta pelo link. "Tirar o texto" faz o questionário deixar de ir pelo link (o que já foi respondido fica). Outra clínica não vê nem herda o texto.
- **Regressão que defende:** texto sem dono chegando ao paciente; texto de uma clínica vazando para outra; não saber com qual texto o paciente respondeu.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php`
- **Status: 🧪**

## UC-FQC-05 · A clínica escolhe quais usa · `must`
- **Aceite:** Cada questionário liberado tem um interruptor "usar na clínica". Desligado: some da ficha (registrar e pedir), o registro responde 422 "A clínica não usa este questionário" e o pedido pelo link 422. Ligar de novo devolve tudo. Sem escolha gravada, vale tudo o que o produto libera. Bloqueado por licença não entra na lista (422).
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php` · `Modules/Fisio/Tests/Unit/QuestionariosReferenciaTest.php`
- **Status: 🧪**

## UC-FQC-06 · O editor do texto diz o que aconteceu · `should`
- **Aceite:** "Tirar o texto" pede confirmação. Se o servidor recusa ou a conexão cai, ao tirar ou ao salvar, o editor fica aberto com o motivo, o que foi digitado continua lá e o botão volta a funcionar.
- **Regressão que defende:** o editor fechar como se o texto tivesse saído quando o servidor recusou; o botão ficar travado para sempre depois de uma queda de conexão.
- **Teste:** `tests/js/fisio-usabilidade-onda3.test.tsx`
- **Status: 🧪**

## Histórico

- 2026-12-24 · usabilidade, onda 3 — confirmação ao tirar o texto, erro e queda de conexão visíveis, e "Cancelar" no editor (UC-FQC-06). UC-FQC-01..05 inalterados.
- 2026-12-01 · Onda 1, lote B — nasce a tela (protótipo `Questionarios.dc.html`), UC-FQC-01..03.
- 2026-12-01 · A pedido do Wagner, o profissional escolhe os questionários e cola o texto da versão BR na própria clínica (UC-FQC-04..05); sai a config central `fisio.questionarios_textos`.
