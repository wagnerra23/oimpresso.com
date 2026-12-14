---
id: pages-juridico-escritorioplano-casos
casos: Jurídico · /juridico/escritorio/plano
irmaos: EscritorioPlano.charter.md (lei) · EscritorioPlano.tsx (tela)
tecnica: Caso de uso = narrativa do escritório + critério de aceite verificável (Dado/Quando/Então)
por_que: dado de saúde do cliente de um escritório aparecendo para outro, ou rascunho de IA saindo numa peça, quebra sigilo profissional e LGPD.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "pendente — lane do Juridico (MySQL) do PR do lote J2"
related_us: [US-JURIDICO-020]
---

# Casos de Uso & Aceite — Jurídico · /juridico/escritorio/plano

> **Âncora:** ADR 0468, SPEC US-JURIDICO-020, LOTE-J2.md. Os UCs não derivam do `.tsx`.
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## UC-ESCPLA-00 · Plano da empresa da sessão · `must`
- **Aceite:** Dado um pacote com o AdvPerícia, outro sem, e assinaturas vigentes da 98 e da 99 · Quando quem tem a permissão da assinatura abre o plano na 98 · Então vê só o pacote com o AdvPerícia, marcado como o seu, com o link de pagar do Superadmin, a assinatura ativa e o limite de usuários, e o histórico tem a assinatura da 98 e não a da 99.
- **Teste:** `GestaoContratoTest` — `UC-ESCPLA-00`.
- **Status: 🧪**

## UC-ESCPLA-01 · Sem permissão ou sem pacote, 403 · `must`
- **Aceite:** Dado o advogado sem a permissão da assinatura · Quando abre o plano · Então 403. Dado a empresa sem o pacote do escritório · Então plano, equipe e auditoria dão 403.
- **Teste:** `GestaoContratoTest` — `UC-ESCPLA-01`.
- **Status: 🧪**

## UC-ESCPLA-02 · Menu de gestão por permissão · `must`
- **Aceite:** Dado quem tem a permissão de cada tela · Quando o menu é montado · Então Plano e cobrança, Equipe e acessos e Auditoria aparecem no grupo Sistema; o advogado sem essas permissões não vê nenhum dos três.
- **Teste:** `GestaoContratoTest` — `UC-ESCPLA-02`.
- **Status: 🧪**

## UC-ESCPLA-03 · Fim da assinatura do escritório: só leitura, nada apagado · `must`
- **Aceite:** Dado a 98 com uma assinatura do AdvPerícia que acabou ontem e nenhum pacote do Jurídico ativo · Quando o advogado abre os casos · Então a tela abre; quando tenta gravar (abrir caso), recebe 403 com o aviso de somente leitura (na visita Inertia, volta à tela com o aviso) e nada é gravado. A 99, que nunca teve o AdvPerícia, recebe 403 até para ler. Com o pacote da associação ativo, a empresa mudou de modo e o escritório não volta a abrir.
- **Teste:** `GestaoContratoTest` — `UC-ESCPLA-03`.
- **Status: 🧪**
