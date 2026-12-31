---
casos: Superadmin · Site/Pricing — vitrine pública de planos (`/pricing`)
irmaos: Pricing.charter.md (lei) · Pricing.tsx (código) · Modules/Superadmin/Tests/Feature/SitePricingContratoTest.php (defesa)
tecnica: Caso de uso = o que o prospect sem conta precisa ver + critério de aceite verificável (Dado/Quando/Então)
por_que: é a vitrine pública e lê o mesmo catálogo da tela de Pacotes; pacote privado ou desativado não pode vazar para o site
owner: wagner
last_run: "2026-12-31"
---

# Casos de Uso & Aceite — Site/Pricing (`/pricing`)

> **Fonte dos UC:** SPEC Cms **US-CMS-001** (acceptance: "Pricing público `/pricing` renderiza
> `Site/Pricing` com `packages` + `permissions`") + SPEC Superadmin **US-SUPER-009** + [charter](Pricing.charter.md)
> (Non-Goal: não exige login; Automation hook: `Package::listPackages(true)`) +
> [RUNBOOK-pacotes](../../../../../../memory/requisitos/Superadmin/RUNBOOK-pacotes.md) ("Pacote privado não
> vaza" — R7 do F1). **Não** o `.tsx`.
> **Status:** ✅ passa · 🧪 teste cita o UC, veredito pendente da lane · ⬜ não verificado · ❌ quebrou.
> Teste: `Modules/Superadmin/Tests/Feature/SitePricingContratoTest.php`, lane `verticais-pest` (MySQL).
>
> **Revalidação 2026-12-31 (G-6).** Em #13246 mudaram o texto do topo, a linha de confiança (atendimento, proposta detalhada, implantação acompanhada) e o segundo botão do fim, que virou "Ver recursos" (`/#recursos`). Os planos seguem vindo de `packages`. UC-SPRIC-01 a 03 reconferidos contra a tela, `PricingTiers` e os testes: seguem valendo, e os três têm veredito pass no manifesto de 2026-12-31.

## UC-SPRIC-01 · Abre sem login · `must`
- **Fonte:** US-CMS-001 · US-SUPER-009 · charter Non-Goal "não exige login".
- **Aceite:** Dado um visitante sem sessão · Quando abre `/pricing` · Então recebe 200 com a tela `Site/Pricing`, a lista de planos e o rótulo das permissões.
- **Status:** 🧪

## UC-SPRIC-02 · Privado e desativado não vazam · `must`
- **Fonte:** RUNBOOK-pacotes ("Pacote privado não vaza … a de lá exclui privados") · charter (`listPackages(true)`).
- **Aceite:** Dado um pacote ativo e público, um ativo e privado, e um desativado · Quando o visitante abre `/pricing` · Então vê só o ativo e público.
- **Status:** 🧪

## UC-SPRIC-03 · Sem pacote público, "Sob consulta" · `must`
- **Fonte:** tabela comercial aprovada por [W] em 2026-12-21 · charter (o valor nunca fica no código).
- **Aceite:** Dado que não há pacote público · Quando o visitante abre `/pricing` · Então vê Essencial e Profissional com "Sob consulta", sem valor redigido, teste grátis nem "sem fidelidade".
- **Teste:** `Modules/Cms/Tests/Feature/CmsSiteSemTextoDeExemploTest.php`. Prova a ausência dos textos proibidos nos componentes; a exibição dos dois cards sem pacote foi conferida por leitura de `PricingTiers.tsx` (`FALLBACK_TIERS`) e não tem teste de tela.
- **Status:** 🧪
