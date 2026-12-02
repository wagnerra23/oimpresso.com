---
slug: 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
number: 464
title: "Associações: cada associação é uma empresa; a rede vê só o agregado, e nome só com aceite visivel_rede"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: null
quarter: 2026-Q4
tags: [associacoes, linha-de-cuidado, lgpd, multi-tenant, privacidade, rede, fibromialgia, vivafibro]
supersedes: []
supersedes_partially:
  - 0451-associacoes-rede-uniafibro-area-de-membros
superseded_by: []
related:
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos
  - 0093-multi-tenant-isolation-tier-0
  - 0453-escopo-de-empresa-fecha-sem-contexto
pii: false
review_triggers:
  - "um profissional atender pacientes de mais de duas associações e o login em cada empresa virar atrito real"
  - "uma rede pedir número que exija ler tabela clínica de outra empresa"
  - "a ANPD ou o contrato de operador exigirem que o agregado seja publicado pela associação, e não lido pela rede"
---

# ADR 0464 · Cada associação é uma empresa; a rede vê agregado

> **Status `aceito`.** Decisão de [W] em 2026-12-02 (lote T1 da plataforma VivaFibro, linha de cuidado da
> fibromialgia). O merge é o ato. Emenda as ADRs 0451 e 0461 e detalha, para o código, as D1 e D2 da 0463.
> Construída sobre o #11766 (dossiê privado da rede, biblioteca de leis, mapeamento e preços do VivaFibro),
> que já tinha criado o vínculo `empresa_id` e o serviço `EmpresaDaAssociacao`: esta ADR usa os dois, não
> cria um segundo vínculo nem um segundo caminho de criação.

## Contexto

A 0463 (2026-12-01) já disse que cada associação é uma empresa (D1) e que a rede só vê número agregado
de quem aderiu (D2). O código ainda estava no desenho da 0451 D1: as associações-membro (`assoc_associacoes`)
e as associadas (`assoc_associadas`) moravam todas na empresa da federação, o recorte entre associações era
feito por `AssociacoesAcesso` (representante), e `associacoes.rede` (inclusive o Admin, pelo `Gate::before`)
abria todas. Os módulos clínicos da 0461 (LinhaCuidado, Medicina, Psicologia, Nutricao, ServicoSocial,
EducacaoFisica, TerapiaOcupacional), mais Direitos, Juridico e NucleoPaciente, só conhecem empresa: se
duas associações dividissem uma empresa, o prontuário de uma apareceria para a outra.

Conferido em produção em 2026-12-02 (só leitura): nenhuma linha em `assoc_*`, um plano de cuidado de
teste. Não há dado real a migrar.

## Decisão

1. **D1 — Cada associação é uma empresa (business).** O isolamento entre associações é o Tier 0 que já
   existe (`business_id` + `HasBusinessScope` em todo Model, ADR 0093). A associação é a controladora LGPD
   dos dados dos seus associados: vê só os seus associados, planos, prontuários, dossiês (Direitos) e casos
   (Juridico), com a sua equipe.
2. **D2 — A rede é uma empresa própria.** A federação (Uniafibro-SC) guarda a ficha de cada
   associação-membro (`assoc_associacoes`), os documentos e a diretoria dela. A ficha aponta a empresa
   da associação em `empresa_id` — a coluna que o #11766 criou pela 0463 D1. Esta ADR a torna ÚNICA (uma
   empresa adere a uma rede só) e acrescenta `vinculada_em` e o código de adesão. Nulo enquanto a
   associação não aderiu. Gravar `empresa_id` é papel de um serviço só, `VinculoDaAssociacao`.
3. **D3 — Adesão pela própria associação.** A rede gera um código de adesão (vale 7 dias, guardado só
   em hash); quem administra a empresa da associação digita o código e a ficha passa a apontar para a
   empresa dela. É o "só por adesão" da 0463 D2. O superadmin pode vincular direto, para suporte.
   Criar a empresa de uma associação tem um caminho só: `EmpresaDaAssociacao::criar` (do #11766, botão no
   dossiê, `DossieController::criarEmpresa`; também usado pela demonstração `associacoes:demo-rede`), que
   termina no mesmo `VinculoDaAssociacao` da adesão.
4. **D4 — A rede lê agregado, por um serviço só.** `AgregadoDaRede` é o único ponto que lê outra
   empresa. Somente leitura; só lê as empresas que aderiram à federação da sessão; só lê
   `assoc_associacoes`, `assoc_associadas`, `assoc_consentimentos`, `contacts` (nome e celular) e a
   CONTAGEM de `lc_planos`. Devolve números (associadas ativas, planos ativos) e, para nomes, só associadas
   com o consentimento `visivel_rede` vigente, com celular mascarado. Dado clínico, nunca: nenhuma tabela
   ou Model clínico entra no alcance do serviço, e um teste lê o código do serviço para provar. A faixa
   de preço do VivaFibro (`CobrancaVivaFibro::ativos`, do #11766) conta associadas por este serviço.
5. **D5 — `associacoes.rede` só vale na empresa da federação.** Numa empresa de associação (a que é
   `empresa_id` de alguma ficha), a permissão não abre nada além da própria empresa, e a equipe
   da associação vê os seus associados com nome. Na federação, quem tem `associacoes.rede` (o Admin
   inclusive) não vê mais associada sem aceite `visivel_rede` da associação de que não é representante:
   o atalho do Admin deixa de expor dado pessoal.
6. **D6 — Superadmin continua entrando em qualquer empresa para suporte** (Modo Suporte, ADR 0305).

## Trade-off aceito

Profissional que atende duas associações precisa de usuário (ou acesso) nas duas empresas e troca de
empresa para atender. O seletor de empresa fica para depois (roadmap do plano VivaFibro, lote T1).

## Alternativa recusada

- **Coluna `associacao_id` em cada registro, numa empresa só.** O isolamento dependeria de um filtro
  escrito à mão em dezenas de telas e consultas clínicas; um esquecimento vaza prontuário. Recusada.

## Transição

`empresa_id` é nulo até a associação aderir (ou o administrador criar a empresa dela). Enquanto isso, a ficha continua na federação e as
associadas antigas dela (se houver) contam no agregado pela empresa da federação. Associação que aderiu
cadastra os seus na empresa dela: a federação não cadastra associada em ficha vinculada.

## Consequências

- Os testes de isolamento de cada módulo da linha provam que a empresa A não vê nada da empresa B.
- `PendenciasDaRede` e `ProntidaoDaRede` seguem lendo a empresa da federação (documentos e diretoria
  ficam lá); o número de associadas e de planos vem do `AgregadoDaRede`.
- O dossiê privado da rede (#11766) respeita a D4: mostra dado da associação (ficha, leis, MROSC,
  documentos, projetos e emendas, plano, notas internas e mapa), nunca associada, contato de associada ou
  tabela clínica. Um teste lê o código do dossiê para provar (UC-ASSOCE-07).
- Emenda a 0451 D1 e D4 (a D4 passa a valer dentro de cada empresa) e a 0461 (a linha de cuidado roda na
  empresa da associação).
