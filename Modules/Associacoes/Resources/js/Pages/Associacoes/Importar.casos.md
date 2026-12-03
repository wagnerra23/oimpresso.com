---
id: modules-associacoes-pages-associacoes-importar-casos
casos: Associação · Importar associados · /associacoes/associados/importar
irmaos: Importar.charter.md (lei) · Importar.tsx (tela)
tecnica: Caso de uso = narrativa de quem usa + critério de aceite verificável (Dado/Quando/Então)
por_que: digitar 200 associados um a um afasta a diretoria; importar sem conferir duplica gente e presume aceite.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane MySQL (verticais-pest) e o e2e-gate rodarem no PR U1."
related_us: [US-ASSOC-028]
---

# Casos de Uso & Aceite — Associação · Importar associados (`/associacoes/associados/importar`)

> **Âncora:** U1-04 (lista fechada do PR U1) · ADR 0451 D5 (aceite é da pessoa). Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | U1 | O que defende | Peso | Teste |
|---|---|---|---|---|
| UC-IMPORT-01 | U1-04 | 200 associados de planilha em < 1 min, duplicados apontados antes de gravar, aceite pendente | must | `EspacoDaAssociacaoU1ContratoTest` · `espaco-associacao.spec.ts` |
| UC-IMPORT-02 | U1-04 | lista do WhatsApp, modelo .xlsx/.csv e permissão | must | `EspacoDaAssociacaoU1ContratoTest` |

---

## UC-IMPORT-01 · 200 de planilha em menos de 1 minuto · `must`
- **Aceite:** Dado uma planilha com 200 linhas, um contato que já existe, um associado que já existe, um celular repetido e uma linha sem celular · Quando confere · Então a prévia mostra 197 que entram, 1 já associado, 1 repetido e 1 com problema, e nada foi gravado; Quando importa · Então 197 associados nascem (o contato existente não duplica), todos com o aceite pendente, e tudo levou menos de 60 s.
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php` · `e2e/associacao/espaco-associacao.spec.ts`
- **Status: 🧪**

## UC-IMPORT-02 · WhatsApp, modelo e permissão · `must`
- **Aceite:** Lista colada ("Maria - +55 48 …", "+55 … ~João", "Ana: (48) …") vira nome e celular; o modelo baixa em .xlsx e .csv; sem `associacoes.editar`, conferir e importar respondem 403.
- **Teste:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php`
- **Status: 🧪**