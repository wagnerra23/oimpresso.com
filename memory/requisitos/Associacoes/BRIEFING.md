---
id: requisitos-associacoes-briefing
module: Associacoes
status: em-construcao
status_nota: "ADR 0451 proposta em 2026-11-13; onda 2 = esqueleto + camada de dados (US-ASSOC-001), sem rota de negócio nem tela."
updated_at: "2026-12-28"
---

# BRIEFING — Associações

> **PR U2 (2026-12-03 · [ADR 0479](../../decisions/0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma.md), proposta):** app do associado com "Hoje" e barra inferior (5 destinos), busca de pessoas no espaço da associação e menu do espaço em 6 itens.

## O que é

Cadastro de uma rede de associações: as associações-membro e os documentos delas, as associadas
com consentimento LGPD por finalidade e a visão consolidada da rede. A primeira rede é a
Uniafibro-SC, em formação. Desde a [ADR 0464](../../decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md)
(lote T1, 2026-12-02) **cada associação é uma empresa** no oimpresso. Desde a
[ADR 0469](../../decisions/0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464.md)
(lote T2, mesmo dia) **não existe papel de rede**: só a plataforma (superadmin) vê o agregado.

## Estado

- **US-ASSOC-061 e 062 (2026-12-28):** a gestão recebe alimento doado com validade, entrega cestas (o que vence antes sai antes, a segunda no mês pede autorização) e empresta bens do Patrimônio a associado, com prazo, conserto e atraso na tela. As duas nascem desligadas. O estoque geral segue fora do espaço da associação (ADR 0475).
- **US-ASSOC-060 (2026-12-24):** a gestão da associação (`/associacoes/gestao`) cobre entrada com aprovação, categorias, acordo, assembleia com quórum, votação, eventos, contas, conselho, doações, voluntários e transparência. Cada função nasce desligada por empresa. Sair da associação encerra a cobrança, e marcar como pago quita só o que venceu.
- **PR U1 (ADR 0475, US-ASSOC-028, 2026-12-03):** a empresa de associação (flag `espaco_associacao` no
  pacote) vê só o **espaço da associação** — Início, Associados, Saúde, Direitos, Captação e Associação (até 6
  itens desde o U2 · ADR 0479; Documentos e Mensalidades nas abas de Associação; o Jurídico entra por Direitos); Vendas, Fiscal, Estoque e Produção não aparecem nem abrem pelo endereço. Início em
  `/associacoes/inicio` (5 blocos que levam à lista filtrada + 4 primeiros passos que marcam sozinhos),
  importar associados de planilha ou do WhatsApp com prévia, e a ficha única do associado (6 abas) aberta por
  Associados, Pacientes e Linha de cuidado. Linguagem neutra ("Associados"), celular primeiro (390 px, 44 px).
- **Decisão:** [ADR 0451](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md), D1–D7.
- **Código:** `Modules/Associacoes` com instalação 1-clique, pacote `associacoes_module` (desligado
  por padrão) e as tabelas `assoc_*` (US-ASSOC-001). Tela `/associacoes/lista` com a lista, a ficha, os
  documentos e a pendência de ata da diretoria (US-ASSOC-002).
- **Próximas ondas:** associações e documentos (US-ASSOC-002) → associadas (003) → painel (004) →
  área no app (005). Ordem e escopo no [SPEC](SPEC.md).
- **Prontidão (2026-12-01, [W] "faça todos"):** a ficha guarda a data de fundação e 6 documentos novos
  da Lei 13.019/2014 (art. 34); o painel mostra, por associação, o que já pode pedir, o que falta e a
  partir de quando cumpre o tempo de CNPJ (art. 33, V, a). Catálogo único em
  `resources/uniafibro/oportunidades.php`, o mesmo da página pública uniafibro.com.br/oportunidades.

- **Lote T1 (ADR 0464, US-ASSOC-006):** a ficha da federação aponta a empresa da associação
  (`empresa_id`, a coluna do #11766, agora única); adesão por código em `/associacoes/empresas` (o
  superadmin vincula direto); criar a empresa é um caminho só, `EmpresaDaAssociacao` (botão no dossiê);
  o painel lê associadas e planos pelo `AgregadoDaRede` (único leitor entre empresas, nome só com
  `visivel_rede`, nada clínico); `associacoes.rede` só vale na federação, e lá a diretoria (e o Admin)
  não vê associada sem aceite. Teste de isolamento de todo Model dos 11 módulos da linha (98 × 99).
  Demonstração: `php artisan associacoes:demo-rede --aplicar` (recusa em produção).
- **Lote T2 (ADR 0469, US-ASSOC-026):** sem papel de rede. Saíram `associacoes.rede`, a adesão por
  código e o aceite `visivel_rede` (os aceites gravados ficam na tabela). O "Painel da plataforma"
  (`/associacoes/plataforma`, só superadmin) mostra por associação associados, planos ativos, módulos
  ligados, pendências e plano associacao/premium, sem nome de pessoa e sem dado clínico, pelo
  `AgregadoDaPlataforma`. Detalhe só entrando na empresa da associação (Modo Suporte); o registro de
  acesso do LinhaCuidado/Medicina/Psicologia marca `suporte_plataforma`. Sidebar: o grupo de key
  `rede` aparece como ASSOCIAÇÃO. A demonstração cria plataforma + 2 associações.
- **PR C2 · Associado (US-ASSOC-027):** a área do associado (`/associacoes/m/{token}`, a mesma da US-ASSOC-005)
  ganha carteirinha digital com QR conferível (`/associacoes/carteirinha/{codigo}`), o laudo nas 6 etapas
  e a situação do laudo da equipe (sem texto nem nota privada), o guia de direitos do Modules/Direitos e os
  documentos; autorizações dadas e retiradas pelo próprio associado valem na hora; avisos por WhatsApp só
  com aceite, pelo Modules/Whatsapp, **desligados por padrão** (`associacoes.avisos.ligado`). Passo do
  app da Play no [RUNBOOK do portal](RUNBOOK-portal-associado.md).
- **Pendente do T1:** contrato de operador LGPD (agora entre a plataforma e cada associação); seletor de empresa para quem atende duas
  associações (roadmap do plano VivaFibro).

- **Meus profissionais (PR C4 · ADR 0474 · US-ASSOC-029):** na área do associado, ele convida o profissional que cuida dele (link único por WhatsApp ou e-mail), escolhe as 4 permissões de cada um, muda e revoga na hora e vê quem abriu o quê. A ficha da associação vê só o fato do que o profissional escreveu no plano.
- **PR C1 — vender sozinho (US-ASSOC-033, ADR 0476/0473):** `/cadastro/vivafibro` cria a empresa
  pelo `EmpresaDaAssociacao` com teste grátis (prazo em config/vivafibro.php); preços só em `config/vivafibro.php`;
  `vivafibro:ciclo` (02:30) vira o teste em cobrança e confere a faixa; pagamento (Pix/boleto) emite
  NFS-e; sem pagamento a empresa fica só leitura (`SomenteLeituraSemAssinatura`); aceites em
  `vivafibro_aceites`. Depende de [W]: `VIVAFIBRO_EMPRESA_VENDEDORA` no .env de produção, credencial
  de gateway e configuração de NFS-e da WR Sistemas, revisão jurídica dos textos por [E].

## O que depende de [W]

- C2: incluir `/associacoes/m/` e `/associacoes/carteirinha/` no intent-filter do app da Play (repositório `oimpresso-app`) e publicar; ligar `associacoes.avisos.ligado` quando quiser que os avisos saiam.
- Criar a empresa da Uniafibro-SC no superadmin (pode ser sem CNPJ enquanto o registro não sai) e
  ligar o pacote para ela.

## Regras que não mudam

- Tudo com `business_id` e escopo global (ADR 0093). Entre empresas, só o `AgregadoDaPlataforma` lê, só para o superadmin (ADR 0464 D4 · ADR 0469).
- Associada sem CPF e sem dado clínico; dado pessoal nunca em log, commit ou PR.
- Consentimento e documento não se apagam.
- **Decisões de [W] em 2026-12-02 (valem para toda sessão):**
  - Cada associação é uma empresa própria e vê só os seus associados. Não existe papel de rede (16h53): só a plataforma vê o agregado, sem nome nem dado clínico; detalhe só entrando na empresa, com registro.
  - Dossiê, Biblioteca de leis e Mapeamento são da administração do sistema (superadmin). A associação **Premium** abre só o próprio dossiê; a aba Interno é só do administrador.
  - A Biblioteca de leis é uma só (central) e alimenta o dossiê de toda associação e o /direitos/leis.
  - Preços: ver config/vivafibro.php (Associação e Premium, por faixa de associados ativos); teste grátis (prazo em config/vivafibro.php); anual com desconto (multiplicador em config/vivafibro.php); sem fidelidade; acima da última faixa ou rede, sob consulta. Quem vende é a WR Sistemas.
  - Ordem de entrega: US-ASSOC-015 → 016 → 017 → 018 → 019 (metas no SPEC).
  - Toda tela ou peça visual só é entregue com nota acima de 9,75, revisada em grade (computador e celular), com prévia antes de aplicar.

## Atualização 2026-12-03 · PR E1 (ADR 0478)

Entrou a parte "Encantar e vender": cadastro em 30 s pelo QR da associação, escalas no app antes da consulta, rascunho da Jana sempre marcado até revisão e assinatura, laudo conjunto com estado por seção e aviso "seu laudo ficou pronto", agenda em 3 toques com remarcar de um toque, rubrica de tecnologia do edital pela tabela aprovada e prontuário FHIR/PDF que vai e volta. Depende de C1–C4/U1 só por contratos (`EtapaDoLaudo`, `AvisaClienteWhatsapp`, `TabelaDePrecosAprovada`).

## Atualização 2026-12-03 · atividades, relatórios e ficha (US-ASSOC-035..037)

Entraram as abas **Atividades** (registro de oficinas, encontros, palestras, feiras e ações de rua, lista de presença assinada como documento e relatório de atividades em PDF A4 no gerador da ata) e **Relatórios** (só contagens e os caminhos para os relatórios que cada tela já gera). Na ficha da associada, a aba Documentos traz os documentos da carteirinha com validade e o pedido pronto para o WhatsApp autorizado, e o cartão da mensalidade ganhou a forma do canvas, sem cálculo novo. Ficam para depois: fotos das atividades, relatório anual consolidado e a aba Mensalidade separada.

## Go-live (produção real)

> Levantado em 2026-12-06 no código e no canon (`origin/main` em `cc81a8dfdb`). **Produção não foi medida**:
> o proxy da sessão recusou `oimpresso.com` e `vivafibro.com.br` (403 no CONNECT). "Ligado" abaixo = valor no
> código; o que está marcado no pacote de cada empresa só se vê no superadmin. Classes: **A** agente (PR) ·
> **B** ato ou decisão de [W] · **C** terceiro. Horas em horas-IA ([ADR 0106](../../decisions/0106-recalibracao-velocidade-fator-10x-ia-pair.md)).

**Já pronto no código (com casos e testes):** espaço da associação (U1), associados com importação e ficha,
documentos, assembleias, atividades, relatórios, mensalidade como assinatura da Cobrança Recorrente + título no
Financeiro, app do associado por um link só (`/paciente/{token}` + PIN, [ADR 0488](../../decisions/0488-associado-entra-pelo-app-do-paciente-um-link-so.md);
o link antigo `/associacoes/m/{token}` leva ao app), carteirinha com QR conferível, laudo nas 6 etapas,
guia de direitos, meus profissionais, cadastro pelo QR e venda sozinha `/cadastro/vivafibro`. Cadeia
US→UC→teste: 169 UC, 169 citados por teste (`_STATUS-GENERATED.md`).

**Ligado no código:** lembretes do app (`nucleopaciente.lembretes.ligado = true`, [W] 2026-12-05; cada pessoa liga
o seu). **Desligado por padrão:** pacotes `associacoes_module`, `espaco_associacao`, `nucleopaciente_module`,
`linhacuidado_module`, `direitos_module`; `associacoes.avisos.ligado = false`; `receita_pela_foto = false`;
`RB_TITULO_NO_FINANCEIRO`, `RB_COBRAR_PIX_AUTOMATICO`, `RB_MARCAR_FATURA_PAGA_POR_COBRANCA` = false (a
mensalidade da associada lança o título mesmo assim, `lancarTituloDaMensalidadeIgnorandoFlag`); `VIVAFIBRO_EMPRESA_VENDEDORA = 0`;
DiagnosticoFibro em modo desligado (produção só após notificação na Anvisa — fora deste go-live).

**Bloqueadores:**
1. **Mensalidade em duplicata** — no CI de 2026-12-06 o UC-ASSOCI-12 e o UC-ASSOCM-01 caíram de forma intermitente:
   gerar 2× criou 2 `fin_titulos` onde o contrato exige 1. Outro agente investiga. Sem isto a cobrança não entra.
2. **A associada não tem como pagar sozinha.** A mensalidade vira título, mas não há Pix nem boleto da associada:
   a "2ª via" do lote é `TODO` em `MensalidadesController::lote` (só registra no log) e a baixa é manual ("marcar como pago").
   Gerar o mês também é manual (botão; só a associada nova gera sozinha, US-ASSOC-032).
3. **App da Play não abre o link.** A seção 1 do [RUNBOOK do portal](RUNBOOK-portal-associado.md) pede o
   intent-filter; com o link único, o caminho principal passou a ser `/paciente/`.
4. **Textos jurídicos em rascunho** — `resources/vivafibro/documentos/contrato-operador-de-dados.md` diz
   "rascunho para revisão jurídica ([E])"; idem termos e privacidade.

**Ordem de execução:**

| # | Item | Classe | Horas | Dono / onde |
|---|---|---|---|---|
| 1 | Consertar a duplicata da mensalidade (bloqueador 1) | A | 2 | `Services/MensalidadesDaAssociada.php::gerar` — em curso noutro agente |
| 2 | Pix/boleto da mensalidade da associada pelo PaymentGateway, ligado ao título; 2ª via pelo WhatsApp com modelo de cobrança | A | 8 | `MensalidadesDaAssociada` + `Modules/PaymentGateway`; mexe em valor: dupla prova + antes→depois (regra mestre) |
| 3 | Agendar "gerar as mensalidades do mês" (hoje só botão) | A | 1 | `AssociacoesServiceProvider` schedule, `live` |
| 4 | UC que prove o Painel (US-ASSOC-004 entregue sem contrato) | A | 1 | `Painel` casos + teste |
| 5 | Ratificar ADR 0475, 0479, 0481 (propostas; o espaço e a barra do app já estão no código) | B | — | [W] |
| 6 | Revisar termos, privacidade, contrato de operador e RIPD | B | — | [E] |
| 7 | Criar a empresa da associação no superadmin e marcar os pacotes do item "Desligado" (+ Financeiro, Cobrança Recorrente, Whatsapp) | B | — | [W] |
| 8 | Conta de recebimento da associação (Inter/Asaas) e credenciais no gateway da empresa dela | C | — | associação + banco |
| 9 | Valor da mensalidade na ficha; aceite do contrato de operador; canal WhatsApp da empresa conectado | C | — | diretoria da associação |
| 10 | Intent-filter `/paciente/`, `/associacoes/m/`, `/associacoes/carteirinha/` + `assetlinks.json` no domínio do link + build | A (código no `oimpresso-app`) · B (publicar) | 1 | [RUNBOOK §1](RUNBOOK-portal-associado.md); domínio do link `vivafibro.com.br` não medido daqui |
| 11 | Revisão da Play e faixa de produção | C | — | Google Play |
| 12 | Importar associados reais, gerar links do app e enviar | B/C | — | associação, com [W] |
| 13 | Ligar `associacoes.avisos.ligado` (conferir antes `fisio:confirmacoes`, aviso em dobro) | B | — | [W] |
| 14 | Para vender a outras associações: `VIVAFIBRO_EMPRESA_VENDEDORA` no `.env`, gateway e NFS-e da WR Sistemas | B | — | [W] |

Sem os itens 2 e 8, dá para entrar no ar com a mensalidade recebida fora do sistema e baixada à mão — decisão de [W].
