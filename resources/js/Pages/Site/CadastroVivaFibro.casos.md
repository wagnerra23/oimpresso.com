---
id: resources-js-pages-site-cadastrovivafibro-casos
casos: Criar conta VivaFibro · /cadastro/vivafibro
irmaos: CadastroVivaFibro.charter.md (lei) · CadastroVivaFibro.tsx (tela)
tecnica: Caso de uso + critério de aceite verificável (Dado/Quando/Então)
por_que: a associação precisa comprar sem depender do administrador, e sem entregar dado de saúde refém.
owner: wagner
last_run: "2026-12-03"
last_run_ci: "_pendente_ — veredito quando a lane verticais-pest e o e2e-gate publicarem o manifesto."
related_us: [US-ASSOC-018, US-ASSOC-033]
---

# Casos de Uso & Aceite — Criar conta VivaFibro (`/cadastro/vivafibro`)

> **Status:** ✅ passa (manifesto) · 🧪 teste cita o UC, sem veredito · ⬜ não verificado · ❌ quebrou.

## Rastreabilidade

| UC | O que defende | Peso | Teste |
|---|---|---|---|
| UC-VFCAD-01 | o cadastro cria empresa, Admin, pacote do plano e teste grátis (prazo em config/vivafibro.php) (C1-01) | must | `VivaFibroVendaContratoTest` |
| UC-VFCAD-02 | cadastro repetido é recusado com mensagem clara (C1-02) | must | `VivaFibroVendaContratoTest` |
| UC-VFCAD-03 | sem os três aceites não há empresa; o aceite fica com versão e data (C1-08) | must | `VivaFibroVendaContratoTest` |
| UC-VFCAD-04 | preço só da tabela aprovada; anual com desconto (multiplicador em config/vivafibro.php) (C1-04) | must | `VivaFibroVendaContratoTest` |
| UC-VFCAD-05 | do site ao primeiro login com o teste ativo (C1-12) | must | `e2e/vivafibro-cadastro.spec.ts` |
| UC-VFCAD-06 | senha fácil de adivinhar é recusada com o motivo no campo | must | `VivaFibroVendaContratoTest` |

---

## UC-VFCAD-01 · A associação cria a conta sozinha · `must`
- **Aceite:** Dado um visitante · Quando preenche a associação, o administrador, escolhe o plano e aceita os documentos · Então nasce a empresa da associação (pelo mesmo serviço do superadmin), o dono com papel Admin, o pacote Associações e a assinatura em teste grátis (prazo em config/vivafibro.php), sem cartão.
- **Teste:** `VivaFibroVendaContratoTest` — `UC-VFCAD-01`.
- **Status: 🧪**

## UC-VFCAD-02 · Cadastro repetido é recusado · `must`
- **Aceite:** Dado um CNPJ ou e-mail já cadastrado · Quando alguém tenta de novo · Então a tela mostra o motivo no campo e nenhuma empresa nova nasce.
- **Teste:** `VivaFibroVendaContratoTest` — `UC-VFCAD-02`.
- **Status: 🧪**

## UC-VFCAD-03 · Sem aceite, sem conta · `must`
- **Aceite:** Dado o formulário sem um dos três aceites · Quando envia · Então nada é criado; com os três, cada aceite fica gravado com versão, data e o hash do texto.
- **Teste:** `VivaFibroVendaContratoTest` — `UC-VFCAD-03`.
- **Status: 🧪**

## UC-VFCAD-04 · Preço só da tabela aprovada · `must`
- **Aceite:** Dada a tabela em `config/vivafibro.php` · Quando a tela abre ou a assinatura cobra · Então os valores são os da tabela por faixa, o anual tem o desconto do multiplicador da config e nenhum serviço ou tela tem preço fixo.
- **Teste:** `VivaFibroVendaContratoTest` — `UC-VFCAD-04`.
- **Status: 🧪**

## UC-VFCAD-05 · Do site ao primeiro login · `must`
- **Aceite:** Dado o visitante na entrada VivaFibro · Quando clica em "Comece o teste grátis", cria a conta e entra · Então chega ao sistema da associação com o teste grátis ativo.
- **Teste:** `e2e/vivafibro-cadastro.spec.ts` — `UC-VFCAD-05`.
- **Status: 🧪**

## UC-VFCAD-06 · Senha fácil de adivinhar não entra · `must`
- **Aceite:** Dado `acesso.senha_em_todo_cadastro` ligado e o formulário com senha curta, óbvia ou igual ao usuário · Quando envia · Então o motivo aparece no campo e nenhuma empresa nasce. Vale também para a empresa criada pelo dossiê da associação. Desligado, vale só o mínimo de 8.
- **Teste:** `VivaFibroVendaContratoTest` — `UC-VFCAD-06`.
- **Status: 🧪**
