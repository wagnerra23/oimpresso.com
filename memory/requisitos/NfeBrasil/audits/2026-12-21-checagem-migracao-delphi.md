---
id: requisitos-nfe-brasil-audits-2026-12-21-checagem-migracao-delphi
---

# Checagem da NF-e para a migração · oimpresso × Delphi (WR2) · 2026-12-21

Pedido do [W] em 2026-12-21, a partir do relatório
[`2026-12-20-analise-suporte-whatsapp-clientes-delphi.md`](../../../sessions/2026-12-20-analise-suporte-whatsapp-clientes-delphi.md):
comparar o oimpresso com o Delphi em devolução, estorno, carta de correção, inutilização, aviso de
certificado vencendo e exportação mensal de XML ao contador. Tabela "tem / falta / parcial"; o que é
pequeno entra no mesmo PR, o que é grande fica listado.

**Como foi feito.** Só leitura. Lado Delphi: o schema Firebird em `memory/dominios/wr-comercial/` e os
fontes `.pas` do WR Comercial (fora do repo, pela skill `officeimpresso-source-analysis`). Não existe
`ANTI-REGRESSAO-*` de NF-e (o próprio `SDD-emissao-fiscal-v1.0.md` registra isso). Lado oimpresso:
código, rotas, telas e testes em `Modules/NfeBrasil`, `Modules/Fiscal` e `resources/js/Pages`.

## Tabela

| Capacidade | Delphi (WR2) | oimpresso | Situação | O que falta |
|---|---|---|---|---|
| **Devolução** (finalidade 4 + nota referenciada) | Tem. A finalidade 4 vira `fnDevolucao` e a chave da nota original vai em `NFref` (`NFe.Gerador.Base.pas`); exige a chave e retira as parcelas (`Controller.Venda.pas`). Colunas `VENDA.NF_FINALIDADE` e `NF_NREF`. | `DevolucaoService` (venda) e `DevolucaoCompraService` (compra); telas `SellReturn/Ocorrencias` e `PurchaseReturn` (drawer de NF-e de devolução). Testes: `NfeDevolucaoTest`, `NfeDevolucaoCompraTest`, `AcoesDevolucaoTest`. | **Tem, desligada** | Nada a codar. As flags `NFEBRASIL_DEVOLUCAO_PELA_VENDA` e `NFEBRASIL_DEVOLUCAO_COMPRA` nascem `false` e ligam por empresa depois do smoke (decisão [W], regra de valor). O botão "Emitir devolução" no painel da nota, que já tem rota (`/fiscal/acoes/nfe/{id}/devolucao`), é opcional. |
| **Estorno / ajuste** (finalidade 3) e **complementar** (finalidade 2) | Tem nota de ajuste (`fnAjuste`) e complementar (`fnComplementar`), com chave referenciada. Estorno de ICMS não aparece no fonte; o único estorno de imposto é o `gEstornoCred` de IBS/CBS da reforma. | Não emite finalidade 2 nem 3: o `finNFe` só recebe 1, 4 ou 5. "Estorno" no módulo é só o de PIS/COFINS dentro da devolução de compra. | **Falta** | **Grande** (abaixo). |
| **Carta de correção** (evento 110110) | Tem: evento `teCCe` com sequência, tela própria, coluna do protocolo na `NOTA_FISCAL`. | `NfeCartaCorrecaoService` (limite e sequência); ação no painel da nota (`AcoesNota.tsx`); sai na exportação CSV de `/fiscal/eventos`. Testes: `NfeCartaCorrecaoServiceTest`, `CartaCorrecaoEmitenteContratoTest`. | **Tem** | — |
| **Inutilização de numeração** | Tem: `Inutilizar(modelo, série, início, fim, justificativa)`, tela própria, colunas `NF_*_INUTILIZACAO`. | `NfeInutilizacaoService`; modal em `Fiscal/Nfe.tsx`. Testes: `NfeInutilizacaoServiceTest`, `InutilizacaoFaixaContratoTest`, `InutilizacaoAuthorizeRoleTest`. | **Tem** | — |
| **Aviso de certificado vencendo** | **Não funciona.** As opções `ALERTAR_VENCIMENTO` e `DIAS_ALERTA` estão declaradas, mas nenhum outro fonte as usa, e o aviso de "prestes a expirar" está comentado (`Controller.Venda.pas`). Só detecta certificado **já** vencido. | `fiscal:cert-health-check` diário às 06:30 grava alerta em `mcp_alertas_eventos` (limiar de 30 dias); KPI e alerta no Cockpit do Fiscal e validade em `/fiscal/config`. | **Parcial → feito neste PR** | Faltava avisar quem não abre `/fiscal`. **Feito:** e-mail ao dono da empresa por faixa (30, 15, 7, 1 dia e vencido), uma vez por faixa, atrás de `FISCAL_CERT_AVISO_EMAIL` (nasce desligado). UC-FCERT-08, `CertHealthCheckAvisoEmailTest`. |
| **XML mensal ao contador** | **Não exporta nem envia ZIP.** Põe o contador em `autXML` na emissão para ele baixar da SEFAZ (`NFe.Gerador.Base.pas`), com o cadastro em `EMPRESA.CONTADOR_*`. | `PacoteXmlContadorService` monta o ZIP das autorizadas e canceladas do mês e manda por e-mail, uma vez por empresa e mês (`nfe_envios_contador`); comando `nfe:enviar-xml-contador` agendado no dia 5 às 07:00 atrás de `NFEBRASIL_ENVIO_XML_CONTADOR=false`. Teste `EnviarXmlContadorTest`. ZIP por seleção na lista de notas. | **Parcial** | **Pequeno, em andamento no PR #12753** (abaixo): o drawer "Enviar à contabilidade" do Cockpit está com o botão desligado e dados de exemplo (é o aceite que falta na US-NFE-073). |

**Achado fora das seis:** o oimpresso **não** põe o contador em `autXML` na NF-e; o Delphi põe. Mexe no
XML emitido, então pede smoke em homologação antes — item à parte.

## O que entrou neste PR

- **Aviso de certificado por e-mail** (UC-FCERT-08). `fiscal:cert-health-check` manda o e-mail ao dono
  da empresa do certificado quando ele entra numa faixa nova e grava a faixa no próprio evento do alerta.
  Desligado por padrão (`fiscal.cert_aviso_email`). Teste MySQL no CT 100, tenant 98 × 99, `Mail::fake`:
  6 passed.

## Pequenos que ficaram para o próximo PR

1. **Drawer "Enviar à contabilidade" com dado real** (US-NFE-073). Trocar os dados de exemplo do
   `CockpitController` por uma leitura de `nfe_envios_contador` da empresa (últimas competências),
   criar `POST /fiscal/acoes/contador/enviar` (permissão `fiscal.config.edit`, throttle) que chama o
   `PacoteXmlContadorService` (já idempotente) e ligar o botão do `SendToContabilDrawer.tsx`.
   Opcional: `GET` do ZIP do mês para quem não tem e-mail do contador. **Já está em andamento no
   [PR #12753](https://github.com/wagnerra23/oimpresso.com/pull/12753)** (botões Eventos e Enviar p/
   contabilidade na lista de NF-e, `ContabilidadeController`), aberto antes desta checagem — não duplicar.
2. **Botão "Emitir devolução" no painel da nota** — a rota já existe; aparece só com a nota autorizada
   e a flag da empresa ligada.

## Grande

- **NF-e de ajuste/estorno (finalidade 3) e complementar (finalidade 2).** Tipo novo de emissão: tela
  para escolher a finalidade e informar a chave referenciada, a regra do Delphi de retirar as parcelas,
  a montagem dos totais da nota de ajuste e smoke na SEFAZ. Mexe em valor declarado, então segue a
  regra mestre de valor (dupla prova e quadro antes→depois).
