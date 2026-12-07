---
id: modules-associacoes-pages-associacoes-contratooperador-casos
casos: Associações · Termo de operador · /associacoes/contrato-operador
irmaos: ContratoOperador.charter.md (lei) · ContratoOperador.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação é a controladora dos dados dos associados e a plataforma a operadora; o aceite precisa provar qual texto foi aceito, por quem e quando.
owner: wagner
last_run: "2026-12-06"
last_run_ci: "_pendente_ — o trio nasce com a onda D. O veredito entra quando a lane verticais-pest rodar AssociacoesGestaoParceriasExtrasContratoTest."
related_us: [US-ASSOC-006]
---

# Casos de Uso & Aceite — Associações · Termo de operador (`/associacoes/contrato-operador`)

> **Âncora:** US-ASSOC-006 (SPEC), ADR 0463 D1 e ADR 0469 D1/D6. A situação vista pela plataforma está em `Empresas.casos.md` (UC-ASSOCE-08). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-CONTOP-01 | o aceite guarda quem, quando, versão e hash; aceitar de novo não duplica | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-CONTOP-02 | sem `associacoes.editar` não aceita; versão diferente da atual é recusada | must | `AssociacoesGestaoParceriasExtrasContratoTest` |
| UC-CONTOP-03 | o aceite da 98 não aparece para a 99 `[T0]` | must | `AssociacoesGestaoParceriasExtrasContratoTest` |

---

## UC-CONTOP-01 · Aceitar o termo · `must`
- **Aceite:** Dado o termo marcado "MINUTA — revisão jurídica pendente" · Quando quem edita aceita · Então fica uma linha com a associação, quem aceitou, quando, a versão e o hash do texto; aceitar de novo a mesma versão não cria outra linha.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-CONTOP-01`.
- **Status: 🧪**

## UC-CONTOP-02 · Quem pode aceitar · `must`
- **Aceite:** Dado quem só tem `associacoes.access` · Então lê o termo, e aceitar responde 403. Uma versão diferente da atual (tela aberta antes da troca) é recusada com recado e nada é gravado. O superadmin não aceita em nome da associação (UC-ASSOCE-08).
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-CONTOP-02`.
- **Status: 🧪**

## UC-CONTOP-03 · Isolamento `[T0]` · `must`
- **Aceite:** Dado o aceite da 98 · Quando a 99 abre a tela · Então vê "ainda não aceitou", sem nome de quem aceitou na 98.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` — `UC-CONTOP-03`.
- **Status: 🧪**

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Texto definitivo depois da revisão jurídica, com nova versão e novo aceite.

## Histórico

- 2026-12-04 · [CC] trio nasce com a onda D (US-ASSOC-006, termo de operador).
