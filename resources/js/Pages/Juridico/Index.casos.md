---
id: pages-juridico-index-casos
casos: Jurídico · /juridico
irmaos: Index.charter.md (lei) · Index.tsx (tela)
tecnica: Caso de uso = narrativa do advogado da associação + critério de aceite verificável (Dado/Quando/Então)
por_que: caso aparecendo para advogado que o associado não escolheu, ou depois de revogado, é quebra de consentimento (LGPD) e de sigilo profissional; menu sem pacote vende o que a empresa não comprou.
owner: wagner
last_run: "2026-12-02"
last_run_ci: "pendente — lane verticais-pest (MySQL) do PR do lote J1"
related_us: [US-JURIDICO-001, US-JURIDICO-002]
---

# Casos de Uso & Aceite — Jurídico (`/juridico`)

> **Âncora:** ADR 0461, ADR 0462 (grupo REDE), Lei 8.906/94 art. 1º II, Provimento 205/2021 e SPEC US-JURIDICO-001/002. Padrão de tela PT-01 Lista. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-JUR-00 | menu Jurídico no grupo REDE: advogado cai na caixa, equipe nas autorizações; sem permissão, sem o pacote do Juridico ou sem o do LinhaCuidado → 403 | must | `JuridicoConsentimentoContratoTest` |
| UC-JUR-01 | sem perfil OAB a caixa pede número e UF; o perfil é só cadastro | must | `JuridicoConsentimentoContratoTest` |
| UC-JUR-02 | só o advogado escolhido vê o caso; outro advogado, a equipe e a 99 não abrem | must | `JuridicoConsentimentoContratoTest` |
| UC-JUR-03 | abrir o caso grava quem viu e quais partes, sem conteúdo | must | `JuridicoConsentimentoContratoTest` |

---

## UC-JUR-00 · Menu e porta do módulo · `must`
- **Aceite:** Dado a empresa com `juridico_module` e `linhacuidado_module` · Quando a sidebar é montada para quem tem `juridico.access` · Então "Jurídico" aponta para `/juridico`; para quem só tem `juridico.autorizar`, para `/juridico/autorizacoes`. Sem permissão · Então sem menu e 403. Sem um dos pacotes · Então 403.
- **Teste:** `JuridicoConsentimentoContratoTest` — `UC-JUR-00`.
- **Status: 🧪**

## UC-JUR-01 · Perfil OAB · `must`
- **Aceite:** Dado o advogado sem perfil · Quando abre `/juridico` · Então vê o formulário de número e UF da OAB e nenhum caso. Número vazio · Então erro. Salvo · Então o perfil é só número e UF, sem nota nem preço.
- **Teste:** `JuridicoConsentimentoContratoTest` — `UC-JUR-01`.
- **Status: 🧪**

## UC-JUR-02 · Só o advogado escolhido · `must`
- **Aceite:** Dado o associado que autorizou o advogado A · Quando A, B (outro advogado da mesma associação), a equipe e um advogado da 99 abrem a caixa e o caso · Então só A vê o caso; B e a 99 recebem 404 e a equipe 403.
- **Teste:** `JuridicoConsentimentoContratoTest` — `UC-JUR-02`.
- **Status: 🧪**

## UC-JUR-03 · Registro de acesso · `must`
- **Aceite:** Dado o caso autorizado · Quando o advogado abre o caso · Então `jr_acessos` grava `caso_visto` e `dossie_visto` com as partes liberadas, sem conteúdo do dossiê.
- **Teste:** `JuridicoConsentimentoContratoTest` — `UC-JUR-03`.
- **Status: 🧪**

---

## Backlog de casos (sem id — entram quando tiverem teste que os defenda)

- **[BACKLOG]** Filtro por tipo de benefício e prazo (Premium da aba Juridico).

## Trilha do tempo
- 2026-12-02 · [CC] criado com a US-JURIDICO-001 (lote J1 da ADR 0461). Refs: UI-0013 · ADR 0264 G-1/G-2.
