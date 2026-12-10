---
id: modules-associacoes-pages-associacoes-public-daassociacao-casos
casos: Associações · O que a associação oferece no app · /associacoes/m/{token}/descontos|pesquisas|aulas
irmaos: DaAssociacao.charter.md (lei) · DaAssociacao.tsx (tela) · Membro.casos.md (UC-AMB-60..64)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a rota é pública na internet e a pessoa tem fibromialgia (dado sensível, LGPD art. 11); sem PIN e sem token assinado é vazamento entre empresas.
owner: wagner
last_run: "2026-12-10"
last_run_ci: "_pendente_ — o trio nasce com a onda D. O veredito entra quando a lane verticais-pest rodar AssociadoExtrasDoAppContratoTest."
related_us: [US-ASSOC-044, US-ASSOC-045, US-ASSOC-046, US-ASSOC-048]
---

# Casos de Uso & Aceite — O que a associação oferece no app

> **Âncora:** ADR 0488 (um link só) e as US-ASSOC-044/045/046. O que cada tela mostra está em `Membro.casos.md` (UC-AMB-60..64); aqui ficam a porta e o isolamento. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMEXT-01 | sem PIN, as telas voltam ao PIN e as ações dão 403 | must | `AssociadoExtrasDoAppContratoTest` |
| UC-AMEXT-02 | o associado da 99 não responde a pesquisa nem entra na aula da 98 `[T0]` | must | `AssociadoExtrasDoAppContratoTest` |
| UC-AMEXT-03 | o associado da 99 não pede nem abre voucher da 98; sem PIN, 403 `[T0]` | must | `AssociadoVoucherContratoTest` |
| UC-AMEXT-04 | o código de uso de um voucher da 99 não marca o da 98; marcar na 98 não toca a 99 `[T0]` | must | `AssociadoVoucherUsoContratoTest` |

---

## UC-AMEXT-01 · Sem PIN, nada · `must`
- **Aceite:** Dado o link sem o PIN aceito · Quando abre descontos, pesquisas ou aulas · Então volta para a tela do PIN; responder a pesquisa e entrar na aula respondem 403 e nada é gravado.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` — `UC-AMEXT-01`.
- **Status: 🧪**

## UC-AMEXT-02 · Isolamento entre empresas `[T0]` · `must`
- **Aceite:** Dado uma pesquisa e uma aula da 98 · Quando o associado da 99, com o PIN dele, tenta responder ou entrar · Então 404, nada é gravado e a lista dele não mostra a pesquisa da 98.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` — `UC-AMEXT-02`.
- **Status: 🧪**

## UC-AMEXT-03 · Voucher sem atravessar empresa `[T0]` · `must`
- **Aceite:** Dado um parceiro e um voucher da 98 · Quando o associado da 99, com o PIN dele, pede o voucher desse parceiro ou abre o voucher pelo id · Então 404 e nada é gravado. Sem o PIN aceito, pedir responde 403.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherContratoTest.php` — `UC-AMEXT-03`.
- **Status: 🧪**

## UC-AMEXT-04 · Código de uso sem atravessar empresa `[T0]` · `must`
- **Aceite:** Dado um voucher liberado da 98 e outro da 99 · Quando alguém digita na página do voucher da 98 o código de uso do voucher da 99 · Então 422 e o voucher da 98 segue liberado. Com o código certo, o da 98 fica usado e o da 99 não muda (nem ganha tentativa).
- **US:** US-ASSOC-049.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherUsoContratoTest.php` — `UC-AMEXT-04`.
- **Status: 🧪**

## Histórico

- 2026-12-04 · [CC] trio nasce com a onda D.
- 2026-12-08 · [CC] voucher dos parceiros (US-ASSOC-048): UC-AMEXT-03.
- 2026-12-08 · [CC] uso do voucher (US-ASSOC-049): UC-AMEXT-04.
- 2026-12-10 · [CC] busca na lista de descontos (US-ASSOC-051): casos revalidados; o UC da busca no app é o UC-AMB-78 em Membro.casos.md.
