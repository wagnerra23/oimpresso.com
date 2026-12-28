---
id: modules-associacoes-pages-associacoes-lembretes-casos
casos: Associações · Lembretes · /associacoes/mensalidades/lembretes
irmaos: Lembretes.charter.md (lei) · Lembretes.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: lembrete configurado como ligado sem canal enganaria a diretoria; config de outra empresa não pode vazar.
owner: wagner
last_run: "2026-12-25"
last_run_ci: "_pendente_ — nasce com o canvas aprovado (ADR 0470). O veredito entra quando a lane MySQL rodar AssociacoesGestaoTelasContratoTest."
related_us: [US-ASSOC-024, US-ASSOC-032]
---

# Casos de Uso & Aceite — Associações · Lembretes (`/associacoes/mensalidades/lembretes`)

> **Âncora:** ADR 0470 (D0: cada associação é uma empresa). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCL-00 | 4 lembretes padrão e aviso de envio | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCL-01 | salvar na empresa da sessão | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCL-02 | permissão | must | `AssociacoesGestaoTelasContratoTest` |
| UC-ASSOCL-03 | sem permissão: área da diretoria | must | `AssociacoesGestaoCompletaContratoTest` |

---

## UC-ASSOCL-00 · 4 lembretes padrão e aviso de envio · `must`
- **Aceite:** Dado empresa sem config · Quando abre · Então vê 3 dias antes, no dia, 7 dias depois e convocação, desligados, e o aviso de que o envio não está ligado.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCL-01 · salvar na empresa da sessão · `must`
- **Aceite:** Quando salva ligado, canal e texto · Então grava só na empresa da sessão; canal fora de whatsapp/email é recusado.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCL-02 · permissão · `must`
- **Aceite:** Quem só tem acesso abre a tela (que mostra "Esta área é da diretoria", UC-ASSOCL-03); salvar responde 403.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php`
- **Status: 🧪**

## UC-ASSOCL-03 · sem permissão: área da diretoria · `must`
- **Aceite:** Dado quem só tem `associacoes.access` · Quando abre os lembretes · Então vê "Esta área é da diretoria" e a quem pedir o acesso; quem edita vê os quatro lembretes.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` — `UC-ASSOCL-03` (US-ASSOC-032).
- **Status: 🧪**

## Histórico

- 2026-12-25 · Só textos: a tela diz "associado" em toda parte, como o menu. Testes PHP do módulo e de tela (vitest) rodados neste dia; os de navegador não foram rodados. Nenhum UC muda.
