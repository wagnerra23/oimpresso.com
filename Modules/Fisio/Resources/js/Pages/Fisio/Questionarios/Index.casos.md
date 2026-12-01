---
id: modules-fisio-pages-fisio-questionarios-index-casos
casos: Fisio · Questionários clínicos · /fisio/questionarios
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do fisioterapeuta + critério de aceite verificável (Dado/Quando/Então)
por_que: questionário validado só vale com o texto da versão brasileira sem alteração; um enunciado inventado ou incompleto chegando ao paciente invalida o número e expõe a clínica.
owner: wagner
last_run: "2026-12-01"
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
| UC-FQC-02 | texto da versão BR só entra conferido e completo; sem ele nada vai ao paciente | must | `QuestionariosReferenciaTest` |
| UC-FQC-03 | só leitura com `fisio.access` | must | `FisioQuestionarioPedidoTest` |

---

## UC-FQC-01 · O que a clínica vê no catálogo · `must`
- **Aceite:** Dado o catálogo do produto · Quando o fisioterapeuta abre `/fisio/questionarios` · Então vê EVA, Roland-Morris, PSFS, LEFS e SPADI em "Liberados", os de fibromialgia em "só em teste" (quando liberados na instalação) e ODI, NDI, KOOS, QuickDASH e WOMAC em "Bloqueados", cada um com a referência e a situação do texto.
- **Regressão que defende:** instrumento bloqueado por licença aparecendo como liberado; referência sumindo da tela.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php`
- **Status: 🧪**

## UC-FQC-02 · Texto só entra conferido `[T0]` · `must`
- **Aceite:** Dado `fisio.questionarios_textos` vazio (produção hoje) · Então nenhum instrumento pode ir pelo link. Dado o texto do Roland-Morris com as 24 frases e `conferido_por` · Então o RMDQ fica "conferido · vai pelo link" e os demais seguem pendentes. Texto sem `conferido_por`, com frase faltando, LEFS sem os 5 rótulos ou PSFS sem enunciado não entra pela metade.
- **Regressão que defende:** enunciado parcial ou não conferido chegando ao paciente.
- **Teste:** `Modules/Fisio/Tests/Unit/QuestionariosReferenciaTest.php`
- **Status: 🧪**

## UC-FQC-03 · Quem abre · `must`
- **Aceite:** Usuário com `fisio.access` abre a tela (200); sem acesso ao módulo, 403. A tela não tem ação de escrita.
- **Teste:** `Modules/Fisio/Tests/Feature/FisioQuestionarioPedidoTest.php`
- **Status: 🧪**

## Histórico

- 2026-12-01 · Onda 1, lote B — nasce a tela (protótipo `Questionarios.dc.html`), UC-FQC-01..03.
