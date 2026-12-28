---
id: modules-associacoes-pages-associacoes-processos-casos
casos: Associações · Processos · /associacoes/processos
irmaos: Processos.charter.md (lei) · Processos.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: pedido parado sem ninguém ver vira prazo perdido; processo de outra empresa à vista é vazamento.
owner: wagner
last_run: "2026-12-24"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest rodar AssociacoesMotorDocumentosProcessosContratoTest."
related_us: [US-ASSOC-008, US-ASSOC-009, US-ASSOC-012]
---

# Casos de Uso & Aceite — Associações · Processos (`/associacoes/processos`)

> **Âncora:** US-ASSOC-008 (SPEC) e ADR 0463 D4. Os UCs não derivam do `.tsx`. O cadastro por tela e a linha do tempo também são defendidos por UC-INICIO-10/11 (`Inicio.casos.md`).
>
> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou. **O veredito é da lane** (G-7).

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-ASSOCP-01 | cadastro, abertura, linha do tempo; só a empresa da sessão e só quem edita grava `[T0]` | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCP-02 | atraso é aviso: a etapa anda mesmo atrasada | must | `AssociacoesMotorDocumentosProcessosContratoTest` |
| UC-ASSOCP-03 | falha visível e sem clique duplo | must | `tests/js/associacoes-falhas-visiveis.test.tsx` |

---

## UC-ASSOCP-01 · Cadastro e linha do tempo, isolados `[T0]` · `must`
- **Aceite:** Dado um processo cadastrado pela tela · Quando a associação abre um pedido, anota e conclui etapas · Então o detalhe mostra a etapa atual, o checklist e a linha do tempo na ordem; a 99 não lista, não abre e não anota nos processos da 98; quem só lê não cadastra (403).
- **Prioridade:** must · **US:** US-ASSOC-008
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCP-01`.
- **Status: 🧪**

## UC-ASSOCP-02 · Atraso avisa e não trava · `must`
- **Aceite:** Dado uma etapa com prazo vencido · Quando a associação conclui a etapa · Então a etapa anda normalmente e o aviso de atraso some.
- **Prioridade:** must · **US:** US-ASSOC-008
- **Teste:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` — `UC-ASSOCP-02`.
- **Status: 🧪**

## UC-ASSOCP-03 · falha visível e sem clique duplo · `must`
- **Aceite:** Dado um pedido aberto · Quando a pessoa clica duas vezes em "Concluir esta etapa" · Então só um pedido vai ao servidor, o botão trava até a resposta e a recusa aparece na tela. Se a lista não carregar, a tela avisa e oferece "Tentar de novo".
- **Prioridade:** must · **US:** US-ASSOC-008
- **Teste:** `tests/js/associacoes-falhas-visiveis.test.tsx` — `UC-ASSOCP-03`.
- **Status: 🧪**

## Histórico

- 2026-12-24 · [CC] lote de usabilidade "falhas visíveis": UC-ASSOCP-03 novo (recusa visível, sem clique duplo, lista que falha). Só forma e avisos: o aceite dos demais UCs não foi alterado (sem nova execução dos testes PHP).
- 2026-12-04 · [CC] nasce com a onda C (motor de processos · ADR 0463 D4).
