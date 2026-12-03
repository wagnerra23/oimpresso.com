---
slug: 0475-espaco-por-tipo-de-empresa-associacao
number: 475
title: "Espaço por tipo de empresa: a empresa de associação vê só o espaço da associação"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
module: null
quarter: 2026-Q4
tags: [associacoes, vivafibro, usabilidade, menu, sidebar, multi-tenant, fibromialgia]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "um segundo tipo de empresa (ex.: clínica do profissional, C4) pedir o próprio espaço — entra como outra chave em config/espacos.php, sem código novo"
  - "uma associação precisar de uma área hoje fora do espaço (ex.: emitir nota) — vira item do espaço por decisão [W], não por exceção de empresa"
---

# ADR 0475 — Espaço por tipo de empresa (a associação vê só o que é dela)

## Contexto

Avaliação de 02/12/2026 com o olhar da diretoria de uma associação de fibromialgia: a empresa da associação via
Vendas, Fiscal, Estoque e a Visão geral de vendas — um ERP. Nota 6/10 para "se apaixonar". O PR U1 (aba
"Comercialização" do plano) pede que a empresa com o pacote de associação veja só Início, Associados, Saúde,
Direitos, Jurídico, Captação, Documentos e Financeiro simples, **por configuração do tipo de empresa, sem `if`
de empresa no código** (memory/proibicoes.md).

## Decisão

1. **Espaço = recorte declarado em `config/espacos.php`.** Cada espaço tem: a flag do pacote que o liga
   (`pacote`), um detector opcional do módulo dono (`detector`), a tela de início (`inicio`), o menu na ordem
   (`menu`, cada item com os `prefixos` que provam que o módulo dono o libera) e os trechos de endereço que
   ficam fora (`fora`: vendas, fiscal, estoque, produção).
2. **Quem liga é a configuração.** O administrador da plataforma marca a flag `espaco_associacao` no pacote
   (declarada pelo Modules/Associacoes em `superadmin_package`); a assinatura ativa da empresa carrega a flag
   em `package_details`. A empresa de associação filiada (ADR 0464) também entra, pelo detector do módulo
   dono (`AssociacoesAcesso::ehEmpresaDeAssociacao`). Nenhum id de empresa no código.
3. **Uma regra para menu, rota e tela** (`App\Services\Espaco\EspacoDaEmpresa`): o `ShellMenuBuilder` entrega
   só o menu do espaço (item que o módulo dono não libera não aparece); o middleware
   `RespeitaEspacoDaEmpresa` (grupo `web`) devolve ao início quem abre uma área de fora pelo endereço (JSON
   recebe 404) e leva `/home` ao início; o shell recebe `shell.espaco` e esconde os atalhos de ERP.
4. **Nada se apaga e nada muda fora do espaço.** Empresa sem a flag segue com o sistema inteiro. Área fora do
   espaço só não aparece; os dados continuam onde estão.
5. **O espaço da associação** tem Início (`/associacoes/inicio`), Associados, Saúde (LinhaCuidado), Direitos,
   Jurídico, Captação, Documentos e Financeiro (mensalidades) — no grupo ASSOCIAÇÃO do sidebar (key `espaco`).
   As abas das telas da associação continuam vindo do item do módulo, levado ao shell no grupo `oculto`.

## Consequências

- Novo tipo de empresa (clínica do profissional, C4) = nova chave em `config/espacos.php`.
- Testes que trocam o `ModuleUtil` por um falso não mudam de espaço: a flag é lida da assinatura.
- O espaço é recorte de **experiência**; a segurança de cada área continua no pacote + permissão do módulo
  dono e no escopo de empresa (ADR 0093). O espaço nunca abre nada que o módulo não abriria.

## Verificação

`Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php` (U1-01: menu e endereço, com
controle negativo da empresa sem a flag) · `tests/js/u1-espaco-associacao.test.tsx` (sidebar) ·
`e2e/associacao/espaco-associacao.spec.ts` (navegador).