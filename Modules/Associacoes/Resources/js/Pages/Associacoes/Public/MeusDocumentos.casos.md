---
id: modules-associacoes-pages-associacoes-public-meusdocumentos-casos
casos: Meus documentos e pedidos · /associacoes/m/{token}/documentos
irmaos: MeusDocumentos.charter.md (lei) · MeusDocumentos.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a rota é pública na internet e a associada tem fibromialgia (dado sensível); documento de outra pessoa à vista ou negativa publicada é vazamento.
owner: wagner
last_run: "2026-12-04"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest rodar AssociacoesMotorDocumentosProcessosContratoTest."
related_us: [US-ASSOC-007, US-ASSOC-013, US-ASSOC-014]
---

# Casos de Uso & Aceite — Meus documentos e pedidos

> **Âncora:** ADR 0463 D3, D6 e D7 (link + PIN). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-AMDOC-01 | sem PIN nada sai; ações dão 403 | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-AMDOC-02 | envia e vê a situação; recusa com motivo | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-AMDOC-03 | o que ela registra é só dela `[T0]` | must | `AssociacoesMotorDocumentosProcessosContratoTest` |

---

## UC-AMDOC-01 · Sem PIN, nada · `must`
- **Aceite:** Dado o link sem o PIN aceito · Quando abre a tela ou envia · Então volta para o PIN ou recebe 403, e nada é gravado.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-AMDOC-01`.
- **Status: 🧪**

## UC-AMDOC-02 · Envio e situação · `must`
- **Aceite:** Dado a associada com o PIN · Quando envia foto ou PDF de um tipo dela · Então o documento entra como recebido, para a associação conferir; recusado, ela vê "precisa enviar de novo" e o motivo. Laudo, exame e receita são recusados com o recado de que vão para o app de saúde.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-AMDOC-02` (e `UC-ASSOCD-10`).
- **Status: 🧪**

## UC-AMDOC-03 · Só dela `[T0]` · `must`
- **Aceite:** Dado a negativa registrada por uma associada · Então ela vê o registro na área dela; outra associada, de outra empresa, não vê; sem PIN não se registra.
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-AMDOC-03`.
- **Status: 🧪**

## Histórico

- 2026-12-04 · [CC] nasce com a onda C (motor de documentos · ADR 0463 D3).
