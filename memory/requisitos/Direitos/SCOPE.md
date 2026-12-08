---
module: Direitos
purpose: "Ensina a pessoa com fibromialgia a buscar os próprios direitos e gera os documentos, com instrução de preenchimento campo a campo. O guia e o checklist são gratuitos e públicos; o premium (dossiê, gerador, simulador LC 142, prazos e avisos) é um pacote por empresa, desligado por padrão. Planejado pela ADR 0461; lote D1 em Modules/Direitos."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "Guia e checklist gratuitos — GuiaController, GuiaDireitos, ChecklistDireitos"
  - "Dossiê do paciente — DossieController, LaudosDoDossie"
  - "Gerador de documentos com instrução campo a campo — DocumentosController, ModelosDeDocumento"
  - "Simulador de tempo da LC 142 — SimuladorController, SimuladorLc142"
  - "Pedidos e prazos com aviso pelo WhatsApp — PedidosController, AcompanhamentoDePedido"
  - "Exportar o dossiê de direitos em PDF com a autorização do paciente no app — DossieController::exportar, ExportacaoDoDossie, Portal/AutorizacaoDoDossie (contrato AutorizacoesDoPortal do NucleoPaciente; consentimento no ConsentimentoDoApp do dono, saída na auditoria do núcleo) — US-DIREITOS-009"
  - "Instalação 1-clique, pacote e menu — InstallController, DataController"
not_contains:
  - "Parecer jurídico, petição, recurso pronto e valor de benefício → advogado (Juridico)"
  - "Laudo biopsicossocial conjunto → ServicoSocial (lido pelo Model do dono)"
  - "Laudo médico, atestado PcD e relatório para a CNH → Medicina"
  - "Plano de cuidado, equipe, paciente e o Dossiê do paciente → Modules/LinhaCuidado (os pedidos e prazos entram no dossiê como seção, pelo contrato SecaoDoDossie implementado em SecaoDireitosDoDossie — ADR 0485 D2)"
  - "Envio de WhatsApp → Modules/Whatsapp (contrato AvisaClienteWhatsapp)"
  - "Consentimento do paciente e auditoria de quem levou os dados → Modules/NucleoPaciente (Models ConsentimentoDoApp e Auditoria; sem tabela própria)"
  - "Páginas públicas do site da Uniafibro (/direitos) → routes/web.php (UniafibroConteudoController)"
depends_on:
  - "LinhaCuidado"
  - "ServicoSocial"
  - "Whatsapp"
  - "NucleoPaciente"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0462-sidebar-grupos-saude-e-rede-emenda-0180
---

# Direitos

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha
de cuidado da fibromialgia é atendida por módulos separados sobre o núcleo LinhaCuidado. O Direitos é o
módulo que transforma o laudo em pedido: ensina o caminho, gera o documento e acompanha o prazo.

A informação geral é gratuita (é a missão da associação e o que traz gente para o sistema); o que é
personalizado com os dados da pessoa é premium.

## Contém

- Guia e checklist gratuitos — GuiaController, GuiaDireitos, ChecklistDireitos
- Dossiê do paciente — DossieController, LaudosDoDossie
- Gerador de documentos com instrução campo a campo — DocumentosController, ModelosDeDocumento
- Simulador de tempo da LC 142 — SimuladorController, SimuladorLc142
- Pedidos e prazos com aviso pelo WhatsApp — PedidosController, AcompanhamentoDePedido
- Instalação 1-clique, pacote e menu — InstallController, DataController

## Não contém

- Parecer jurídico, petição, recurso pronto e valor de benefício → advogado (Juridico)
- Laudo biopsicossocial conjunto → ServicoSocial (lido pelo Model do dono)
- Laudo médico, atestado PcD e relatório para a CNH → Medicina
- Plano de cuidado, equipe e paciente → LinhaCuidado
- Envio de WhatsApp → Modules/Whatsapp (contrato AvisaClienteWhatsapp)
- Páginas públicas do site da Uniafibro (/direitos) → routes/web.php (UniafibroConteudoController)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model ou serviço do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- O prefixo de rota é `/meus-direitos`: o `/direitos` pertence ao site da Uniafibro.
- Nenhum texto do módulo é parecer jurídico nem promete resultado (Lei 8.906/1994, art. 1º, II): todo texto traz o aviso de caráter educativo (`direitos.aviso_educativo`).
- O guia e o checklist não guardam dado pessoal; as respostas ficam no navegador.

## Models e serviços de outro módulo que este módulo usa

Só estes, e só para ler (nenhuma escrita em tabela alheia):

| Dono | Model / serviço | Para quê |
|---|---|---|
| LinhaCuidado | `Modules\LinhaCuidado\Entities\Plano` | o plano de cuidado do paciente (o dossiê é do plano) |
| LinhaCuidado | `Modules\LinhaCuidado\Services\LinhaCuidadoAcesso` (`restringir`, `planoOuFalha`, `pacoteAtivo`) | o alcance de planos é o mesmo do LinhaCuidado; o premium exige o pacote dele |
| LinhaCuidado | `Modules\LinhaCuidado\Services\PacientesDaLinha` (`nome`, `nomes`, `contato`) | nome do paciente e o contato para o aviso (o LinhaCuidado lê pelo Model do Fisio, dono do cadastro). `contato()` foi acrescentado neste lote |
| ServicoSocial | `Modules\ServicoSocial\Entities\Laudo` | situação e link do laudo conjunto do plano; o conteúdo fica no ServicoSocial |
| núcleo | `App\Contracts\Atendimento\AvisaClienteWhatsapp` | aviso de perícia e decisão; ligado pelo Modules/Whatsapp |

As tabelas `dr_*` guardam `plano_id` e `paciente_id` sem FK para `lc_planos` nem para o paciente (ADR 0461 D5).

## O que este módulo expõe a outro módulo

| Quem lê | Serviço deste módulo | Para quê |
|---|---|---|
| ServicoSocial (US-SS-004, encaminhamentos) | `Modules\Direitos\Services\ChecklistDireitos` | as regras versionadas do checklist de direitos; o ServicoSocial faz o encaminhamento à rede, sem catálogo próprio |

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md) · [SUPERFICIE](SUPERFICIE.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0462](../../decisions/0462-sidebar-grupos-saude-e-rede-emenda-0180.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
