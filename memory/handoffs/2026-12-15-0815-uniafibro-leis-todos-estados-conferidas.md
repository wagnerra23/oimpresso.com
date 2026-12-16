---
date: "2026-12-15"
time: "08:15 BRT"
slug: "uniafibro-leis-todos-estados-conferidas"
tldr: "Leis de fibromialgia de todos os estados conferidas nos sites oficiais e guardadas só na VivaFibro (172 normas no arquivo de dados, PR #12464 em rascunho). Lei 18.928 corrigida no site. Histórico das revisões preservado. MA e AP não abriram daqui."
decided_by: [W]
cycle: null
prs: [12464]
next_steps:
  - "[W] revisar e mergear o PR #12464 (rascunho)"
  - "Conferir MA e AP (e o resto de ES, PE, RR) pelo Chrome numa sessão no computador do [W]: os sites recusam acesso vindo da nuvem"
  - "Confirmar com o gabinete do Ver. Josimar Pereira (Mamá) se a Frente Parlamentar de Florianópolis foi recriada em 2025"
---

# Uniafibro: leis de todos os estados conferidas, só na VivaFibro

## Estado MCP no momento

Servidor MCP `oimpresso` não conectou nesta sessão (proxy recusou o host), então `cycles-active`, `my-work` e
`decisions-search` não foram consultados. Sem task MCP associada; o trabalho veio de pedidos diretos do [W] no chat.
Handoff anterior mais recente: [2026-12-14 onda F](2026-12-14-1150-onda-f-backend-crm-ponto-rh-relatorios.md).

## O que aconteceu

- [W] decidiu: o levantamento de leis "vale ouro" e fica **só na VivaFibro**, nunca no site (`publicar_site=0`).
  O site só ganhou a correção da Lei SC 18.928 (TJSC, ADI julgada em 20/05/2026).
- Levantamento estado por estado, depois conferido norma a norma nos sites oficiais (Assembleias, Planalto,
  SINJ-DF, TJRR, saúde de RS/ES). Segunda tentativa nos estados que não abriram. MA e AP seguem sem acesso
  (20 tentativas em 25 min, conexão cortada pelo próprio site).
- [W] cobrou o histórico apagado: a seção 7 tinha sido trocada inteira e notas reescritas. Recuperado: versões
  antigas nas seções 7.1 e 8, notas antigas e número anterior de cada lei corrigida de volta no arquivo de dados.
- Página privada (artefato) com linha do tempo única do Brasil filtrável por estado, ranking com nota por estado
  e filtros. Não é publicada no site.

## Artefatos gerados

- `Modules/Associacoes/Resources/dados-leis-vivafibro.php` — 172 normas, importadas por
  `BibliotecaDeLeis::importarDaVivaFibro()` (nunca no site; teste UC-LEIS-03 em `tests/Unit/Associacoes/DossieDaRedeTest.php`).
- `memory/clientes/uniafibro/legislacao-fibromialgia.md` — §2 SC e §5 MS revisados, §7 tabela nacional com ✅/🟡,
  §7.1 histórico, §7.2 linha do tempo por estado, §8 versões antigas de SC e MS.
- `resources/uniafibro/rede.php` + `resources/uniafibro/direitos/lei-estadual-sc.md` — só a 18.928 no site.
- Página: https://claude.ai/artifact/NopXAwNU2qjGpPbVmWrb72 (privada do [W]).

## Persistência

- git: PR #12464 (rascunho), branch `claude/practical-davinci-iee2ea`. CI: só o check "crons de governança
  vivos?" falha, falha que não é deste PR e já comentada no PR.
- Ambiente de nuvem `oimpresso-pesquisa-sc`: sites de legislação dos 26 estados, DF e Planalto liberados.

## Próximos passos pra retomar

Abrir o PR #12464 e ler a seção 7 do levantamento; o que está 🟡 é o que falta conferir.

## Lições catalogadas

- Ao aplicar revisão em doc canônico, mover a versão antiga para uma seção de histórico em vez de substituir:
  [W] precisou perguntar "foi tirado o histórico?".
- Sites de Assembleia de vários estados recusam acesso vindo da nuvem; o caminho é o Chrome no computador do [W].

## Pointers detalhados

- Lei 15.176/2025 e o limite da equiparação: §1 e §7 de `legislacao-fibromialgia.md`.
- Frente Parlamentar de Florianópolis (Ato 013/2021): §3 do mesmo arquivo, com nota de confirmação.
