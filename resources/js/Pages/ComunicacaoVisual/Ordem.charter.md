---
page: /comunicacao-visual/ordens/{id}
component: resources/js/Pages/ComunicacaoVisual/Ordem.tsx
owner: wagner
status: draft
parent_module: ComunicacaoVisual
related_prototype: n/a (o protótipo da CV não desenha a ficha da OS; a tela é a ficha de uma OS com o formulário de apontamento das etapas, montada do Design System, sem um Padrão de Tela que a descreva)
alcance:
  rota: /comunicacao-visual/ordens/{id}
  rota_nome: comunicacao-visual.ordem        # name() da rota — é o que o guard procura
  permission: comvis.os.view      # ou comvis.os.update_status; declaradas em DataController::user_permissions
  menu_hook: Modules/ComunicacaoVisual/Http/Controllers/DataController.php::modifyAdminMenu
  pacote: comunicacao_visual_module              # superadmin_package
tier: B
charter_version: 2
related_us: [US-COMVIS-004, US-COMVIS-007, US-COMVIS-020, US-COMVIS-024, US-COMVIS-025, US-COMVIS-026, US-COMVIS-027, US-COMVIS-028, US-COMVIS-029, US-COMVIS-030, US-COMVIS-034, US-COMVIS-035, US-COMVIS-036, US-COMVIS-037, US-COMVIS-038, US-COMVIS-043, US-COMVIS-045, US-COMVIS-046, US-COMVIS-048, US-COMVIS-049, US-COMVIS-054, US-COMVIS-060, US-COMVIS-081, US-COMVIS-082, US-COMVIS-083, US-COMVIS-084, US-COMVIS-085, US-COMVIS-086]
---

# Page Charter — ComunicacaoVisual/Ordem (DRAFT · ficha da OS)

> Contrato comportamental: [`Ordem.casos.md`](Ordem.casos.md). Irmã da lista [`Ordens.charter.md`](Ordens.charter.md):
> a lista diz ONDE cada OS está; a ficha diz O QUE produzir. Sobe de `draft` → `live` com sinal de produção.

## Persona-alvo

Quem produz na gráfica (impressão, acabamento) e o gerente que acompanha. Monitor do balcão ou celular na produção.

## Mission

Abrir a OS e saber o que fazer: as peças com medida, material e acabamento, a arte anexada, o prazo prometido, e
registrar o início e o fim de cada impressão. Até 2026-12-14 nenhuma tela mostrava as peças da OS, e a API de
apontamentos (US-COMVIS-004) não tinha tela ("Apontamentos — em breve" no hub).

## Goals — Features (faz)

- Cabeçalho: etapa, selo Atrasada, prazo prometido, data da entrega, orçamento de origem (link só para quem vê orçamento) e venda gerada (UC-CVOSF-01, 03, 07)
- Peças: descrição, material, largura × altura, quantidade, área e os acabamentos com a quantidade, sem preço (UC-CVOSF-02)
- Arquivos da OS: os que vieram do orçamento ao aprovar (UC-CVOSF-01) e os que chegam depois, com troca e remoção (UC-CVFIC-01)
- Avançar a etapa com os mesmos botões da lista, pela mesma API (`POST /comunicacao-visual/api/os/{id}/etapa`)
- Produção: iniciar o apontamento (peça e máquina opcionais), finalizar com os m² produzidos ou cancelar com motivo; começar numa OS na etapa Arte já liberada leva para Produção, na empresa que ligou (UC-CVFIC-10); um aberto por pessoa, e se ele está noutra OS a tela leva até lá (UC-CVOSF-04)
- Instalação: as instalações da OS com link para a tela de cada uma, e "Agendar instalação", que abre a Agenda com a OS já escolhida (UC-CVOSF-05)
- Recusa da API aparece no alerta "Não gravado"; pergunta da API (saldo em aberto, pendência) aparece numa janela, e a escolha fica no histórico (UC-CVFIC-04, 05)
- Função ligada e sem uso na OS vira botão em "Se precisar nesta OS" (UC-CVFIC-15)
- OS entregue e com venda: "Emitir NFS-e" abre a emissão com a parte de serviço da venda, só para quem tem `nfse.emit` (UC-CVOSF-10)
- Etapa que a Jana preencheu pela conversa: aviso com de → para, Salvar pela mesma API de avançar (com o id do rascunho) e Descartar; vencido só descarta (UC-CVOSF-09)

- Com a função ligada na empresa: remarcar, cancelar e "não deu" na instalação; terceiros; entrega em partes com etiqueta por volume; pendências antes de instalar; mudar o pedido (nova versão do orçamento) e cancelar a OS com o gasto à vista; e o histórico do que mudou (UC-CVMUD-01..15). Nasce tudo desligado
- Com a função ligada: parar esperando o cliente e voltar com o prazo ajustado, alteração de arte contada, retalho que serve, peça do cliente com estado e devolução, garantia e o aviso da conferência da arte (UC-CVDIA-01..08)
- Valor a cobrar aparece só para quem vê orçamento, e custo de terceiro só para quem cuida do custo
- Com as funções ligadas: mostra o que falta para produzir (arte e sinal), registra quem aprovou, o que saiu do estoque por esta OS, o que ainda sai na entrega e por que a peça gasta mais que a área dela (UC-CVBXA-11)
- Com `reserva_material` ligada: o que está guardado para a OS, o que falta, guardar e passar a vez (UC-CVRES-01..07)
- Com `metro_da_bobina` ligada: confirmar os metros que saíram da bobina, com previsto, real, diferença, perda com motivo e sobra; desfazer (UC-CVBOB-01..08)

## Non-Goals — Features (NÃO faz)

- ❌ Não mostra preço, custo nem margem (isso fica no orçamento)
- ❌ Não edita peças: a OS nasce do orçamento aprovado e é fiel a ele. Mudar o pedido abre uma versão nova na calculadora, e a OS só muda quando ela é aceita
- ❌ Não tem botão de faturar nem emite nota: com a função ligada a venda nasce na entrega; ela mora na Venda V3 e a nota na emissão da NFS-e; a ficha só leva até elas
- ❌ Não substitui o quadro do PCP (Modules/Producao)

## Alcance

Rota `comunicacao-visual.ordem` (`GET /comunicacao-visual/ordens/{id}`, `OrdemController::show`, dados de
`Services/FichaDaOs`). Chega-se pela lista das OS (o número é o link), pela tela do instalador ("Ver a OS") e pelo
aviso de apontamento aberto noutra OS. A aba ativa no topo é "Ordens de serviço". Pacote `comunicacao_visual_module`
(middleware `ComunicacaoVisualLiberado`). OS de outra empresa = 404.

## UX Targets

- Cabe em 360px (celular na produção) e em 1280px sem scroll horizontal
- Tudo eager: é uma OS só, e a produção precisa de tudo no primeiro paint

## Refs

- Padrão de Tela: nenhum (ficha + formulário de apontamento; a lista é a tela Ordens, PT-01) · Constituição UI v2: UI-0013 · primitivos de layout ADR 0253
- API de apontamentos: `Modules/ComunicacaoVisual/Http/Controllers/ApontamentoController.php`
