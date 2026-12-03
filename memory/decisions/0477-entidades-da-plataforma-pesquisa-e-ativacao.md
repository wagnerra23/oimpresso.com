---
slug: 0477-entidades-da-plataforma-pesquisa-e-ativacao
number: 477
title: "Plataforma · Entidades: prioridade de contato das 221 entidades mapeadas, ficha, pesquisa de nível com MROSC e ativação como cliente"
type: adr
status: aceito
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-03"
module: null
quarter: 2026-Q4
tags: [associacoes, plataforma, mapeamento, prioridade, mrosc, pesquisa-de-nivel, ativacao, superadmin]
supersedes: []
supersedes_partially: []
superseded_by: []
related:
  - 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
  - 0470-gestao-da-rede-financeiro-unico-mrosc-assembleias-projetos
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos
  - 0451-associacoes-rede-uniafibro-area-de-membros
  - 0093-multi-tenant-isolation-tier-0
  - 0358-doutrina-de-teste-tenant-98-supersede-0101
pii: false
review_triggers:
  - "o [W] pedir pesos da prioridade editáveis pela tela (hoje fixos nesta ADR)"
  - "a pesquisa SC trazer critério que não cabe no checklist de 9 itens do nível 1"
  - "um ente reduzir por ato próprio o prazo do art. 33, V, a da Lei 13.019 (o cálculo usa o prazo da lei)"
  - "documento de entidade precisar de upload (hoje é link) — aí entra o Modules/Arquivos com dono próprio"
---

# ADR 0477 — Plataforma · Entidades: prioridade, ficha, pesquisa de nível e ativação

> **Status `aceito`.** Pedido de [W] em 2026-12-02/03 (Lote 2, parte A), com as telas aprovadas no canvas
> (PlatEntidades, PlatEntidadeFicha, PlatEntidadePesquisa, PlatEntidadeAtivar). O merge é o ato.

## Contexto

O #11766 trouxe para o sistema o mapeamento nacional que vivia no artifact "Gerente de Associações": 221
entidades em `assoc_mapa`, na empresa da plataforma (business 1), com `publico` e `interno` em JSON. A tela
`/associacoes/mapa` só listava. O [W] precisa registrar a pesquisa que está fazendo (por telefone,
WhatsApp, Receita) e decidir **quem contatar primeiro**; quando uma entidade aceita, ela vira cliente — a
empresa dela no oimpresso (ADR 0463 D1 / 0464), criada pelo caminho único `EmpresaDaAssociacao`.

## Decisão

1. **D1 — Mesma tela, evoluída; dados no `interno`.** `/associacoes/mapa` vira "Plataforma · Entidades" (sem
   tela paralela; o item do menu passa a se chamar Entidades) e ganha a ficha `/associacoes/mapa/{id}` com
   abas em rotas próprias (`/pesquisa`, `/documentos`, `/contatos`, `/ativar`; o Dossiê é tela própria). O
   que a plataforma escreve mora no JSON `interno` de `assoc_mapa`, no formato que o Dossiê da entidade
   também lê: `lider`, `proxPasso`, `contatos: [{data, canal, texto, resultado}]`,
   `oportunidades: [{titulo, detalhe, situacao}]`, `documentos: [{tipo, nome, em, validade, url}]`,
   `pesquisa: {data, nivel, itens: {chave: bool}, …}` e `cliente`. O import do Gerente (`ImportarGerente`)
   **preserva** essas chaves (`EntidadesDaPlataforma::CHAVES_DA_PLATAFORMA`) — reimportar não apaga o
   trabalho. Migration aditiva só com `decisao`, `associacao_id` e `ativada_em`.
2. **D2 — Prioridade (serviço puro `PrioridadeDaEntidade`).** SC +4, PR/RS +2; CNPJ (14 dígitos) +2; CNPJ com
   1 ano ou mais +1, com 3 anos ou mais +1; liderança identificada +1; respondeu +4 ou só mensagem enviada
   +1 ("não respondeu" conta como enviada); tem grupo de homens +1; dados verificados +1. Os pesos são fixos
   aqui (o botão "Pesos da prioridade" mostra a conta; editar fica para quando pedirem).
   **Fora da fila** (sem posição, no fim): não-associação (tipo preenchido sem "associação"), núcleo,
   federação, já na plataforma (ficha em `assoc_associacoes` da mesma empresa com o mesmo CNPJ ou nome),
   cliente ativado, CNPJ baixado/inativo e quem o administrador marcou como descartada ou "não contatar".
   Empate: nome. A situação do contato vem do melhor resultado registrado; sem registro, do texto do
   levantamento.
3. **D3 — Pesquisa de nível (`PesquisaDeNivel`).** Nível 1 · apoio (MROSC) com 9 itens — estatuto, ata,
   cnpj_ativo, certidoes, balanco, experiencia, cadastro_estadual, conselho_saude, conta_bancaria; nível 2 ·
   SUS (CNES) com 5; nível 3 · CEBAS com 2. O nível só sobe com o anterior completo; o resultado é "Nível N ·
   X de 9". As chaves são estáveis (o import e o Dossiê usam as mesmas).
4. **D4 — Alcance pelo MROSC (`AlcanceMrosc`).** Lei 13.019/2014, art. 33, V, a: 1 ano de CNPJ para
   Municípios, 2 para o Distrito Federal, 3 para Estados e União. A ficha diz "pode pedir a partir de
   dd/mm/aaaa". Abertura só com mês (ou ano) conta do **último** dia do período e aparece como aproximada,
   para nunca prometer antes da hora. O DF só aparece para entidade do DF.
5. **D5 — Ativar como cliente (`AtivarEntidade`).** Com confirmação na tela: acha (por `associacao_id`, CNPJ
   ou nome) ou cria a ficha da associação na empresa da plataforma com nome, CNPJ, cidade, UF, abertura
   exata, plano, diretoria conhecida e, nas notas internas, contatos, próximo passo, oportunidades e
   documentos; chama `EmpresaDaAssociacao::criar` (ADR 0464, que assina o pacote e grava o vínculo) com
   senha aleatória — a presidente cria a dela pelo "Esqueci minha senha"; marca `ativada_em`. É idempotente:
   entidade já ativada não cria nada; ficha de tentativa anterior é reaproveitada; ficha que já tem empresa
   só marca. A pesquisa fica na plataforma; com "compartilhar o diagnóstico", o resumo (nível e o que falta)
   vai para as notas da ficha própria da associação.
6. **D6 — Import da pesquisa (`associacoes:importar-pesquisa-sc {arquivo.csv} {--dry-run}`).** Cabeçalho livre
   (`;` ou `,`), casa por CNPJ e, sem CNPJ, por nome sem acento; célula vazia nunca apaga; o nome de quem já
   existe não muda; sem casar e com nome, cria (UF padrão SC). **Dry-run por padrão**: grava só com
   `--aplicar`; em produção pede confirmação. `--business` é a empresa da plataforma (padrão 1).
7. **D7 — Acesso.** Só superadmin (`RedePrivadaController::exigirRede`), sempre na empresa da sessão; toda
   consulta filtra `business_id` explícito (ADR 0093); entidade de outra empresa responde 404. Nenhum
   `withoutGlobalScopes` novo além da fixture de teste e da leitura restrita da D8.
8. **D8 — Migração do Gerente para os dossiês (lote 2, parte D).** Pedido de [W] em 2026-12-03: "importe o
   gerente de associações e as leis e todos os dados para o dossiê das associações". O comando
   `associacoes:completar-dossies {--business=1} {--aplicar}` (serviço puro `CompletarDossies`; simulação por
   padrão, transação com `--aplicar`, confirmação em produção, idempotente) (a) normaliza o `interno` legado
   das 221 linhas para o formato da D1 **sem apagar as chaves legadas**: `dataContato`/`canal`/`obsContato`/
   `contato` viram um item de `contatos` com `por: 'gerente (importado)'` (só quando houve contato; "a
   contatar" não vira histórico), `recursos` vira a oportunidade "Recursos em andamento" (id fixo
   `gerente-recursos`), `utilPublica` e `sigef` viram `pesquisa.utilidade_publica` e `pesquisa.cadastro_estadual`
   (sem `itens`: a entidade segue "a avaliar"; texto que não diz a esfera fica só como aviso) e `temHomens`
   completa `publico.homens`; (b) liga as 7 fichas de `assoc_associacoes` à linha do mapa (`associacao_id`) por
   CNPJ e, sem CNPJ, por sigla + UF entre as linhas sem CNPJ, relatando as sem par e os conflitos sem tocá-los;
   (c) relata, por entidade, quantas leis da Biblioteca valem (federal + UF + cidade) e as UFs/cidades sem lei.
   No **Dossiê da associação**, a ficha ligada mostra os blocos do Gerente (`GerenteNoDossie`, reaproveitando o
   `DossieDaEntidade`), cada um com "origem: Gerente de Associações (plataforma)". Regra de exposição: a
   associação vê liderança, oportunidades e pesquisa de nível (a pesquisa some se a ativação recusou
   compartilhar o diagnóstico, D5); contatos, pontos de prioridade, decisão e `obs`/`obsContato` só o superadmin
   — o servidor nem os envia aos outros. Como o dossiê pode rodar na empresa da associação e a linha do mapa é
   da plataforma, a leitura usa `withoutGlobalScopes` com `// SUPERADMIN:` restrita à ficha da plataforma cujo
   `empresa_id` é a empresa da sessão (único, ADR 0464 D2) e à linha com o `associacao_id` dela — nunca outra.
   As leis do Gerente já estão na Biblioteca (`importarDoGerente`); no dossiê aparecem no bloco "Leis que se
   aplicam", sem bloco duplicado.

## Consequências

- Documentos da entidade são **links** (o `Modules/Arquivos` só tem padrão para a associação já cadastrada,
  `DocumentosDaAssociacao`); ao ativar, os links vão para as notas da ficha.
- O e-mail de convite não é enviado (não há canal no módulo); a tela avisa que a senha é criada pelo
  "Esqueci minha senha".
- `DossieController::mrosc()` (#11766) usava 1/2/3 anos para Município/**Estado**/União; corrigido no mesmo lote (US-ASSOC-032): Município 1, DF 2, Estado e União 3, igual ao `AlcanceMrosc`.
- Testes: `EntidadesDaPlataformaContratoTest` (MySQL, 98 plataforma × 99 outra) e `PrioridadeDaEntidadeTest`
  (puro), na lane verticais-pest; a D8 em `CompletarDossiesContratoTest` (98 plataforma × 99 empresa da
  associação; nunca a empresa 1).
- Ordem em produção depois do deploy: `php artisan associacoes:completar-dossies` (lê o relatório), depois
  `php artisan associacoes:completar-dossies --aplicar` (confirma). Rodar de novo não muda nada.

## Alternativas recusadas

- **Colunas JSON novas (`ficha`, `pesquisa`) em vez do `interno`.** Separaria do import do Gerente, mas o
  Dossiê da entidade lê o `interno`; duas fontes para o mesmo dado. Ficou o `interno` com as chaves
  preservadas no import.
- **Tela nova "Plataforma › Entidades" ao lado do Mapeamento.** Duas telas para a mesma lista; o [W] quer o
  documento/tela existente evoluído.
- **Pontuar o nível da pesquisa na prioridade.** Fora da regra pedida; o nível aparece na lista e no filtro.
