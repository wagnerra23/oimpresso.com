---
module: LinhaCuidado
purpose: "Núcleo que todos os módulos da linha de cuidado usam: paciente comum (sobre o NucleoPaciente), plano de cuidado, equipe, metas, instrumentos comuns e painel de evolução. Não tem prontuário de nenhuma profissão. Planejado pela ADR 0461; lote 1 em construção em Modules/LinhaCuidado."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "AlcanceDaLinha — implementa o contrato AlcanceDosPacientes do NucleoPaciente com a regra do Dossiê (carteira ou equipe) para a lista /pacientes (US-NP-017)"
  - "DossieController — Dossiê do paciente em /linha-cuidado/pacientes/{id} (ADR 0471)"
  - "Linha — a linha (fibromialgia é a 1ª), modelo FHIR CarePlan"
  - "Plano — plano compartilhado com metas e responsáveis (FHIR CarePlan) — PlanosController"
  - "Membro — equipe com papéis por conselho (CRM, CREFITO, CRP, CRN, CREF, CRESS) e coordenador do caso; paciente e cuidador fazem parte da equipe (FHIR CareTeam) — EquipeController"
  - "Meta — meta com dono e prazo (FHIR Goal) — MetasController"
  - "Instrumento comum — triagem ACR 2016 (WPI e SSS), FIQR, FSQ, PGIC, EVA nos marcos basal, 4, 8 e 12 semanas"
  - "Evolução publicada — o resumo que cada profissional libera no seu módulo"
  - "Mural de discussão de caso"
  - "Consentimento LGPD da linha de cuidado e log de todo acesso"
  - "Painel de evolução, linha do tempo e painel da carteira"
  - "DossieController + DossieDoPaciente — dossiê do paciente em /linha-cuidado/pacientes/{id}: plano, documentos, remédios e pedidos de direitos com a origem de cada dado (ADR 0466 lote N3 · ADR 0471)"
  - "Profissional em várias associações — convite (VinculoProfissional · ProfissionaisController), seletor de empresa (EmpresasDoProfissional · EmpresasDoProfissionalController) e corte imediato do vínculo removido (ADR 0472)"
  - "Registro do conselho conferido — serviço único ConferenciaDoConselho usado pelos 7 módulos de profissão, com driver de consulta (ADR 0472)"
  - "Assinatura ICP-Brasil de documento clínico — serviço único AssinaturaDeDocumento (AssinaturasController), contrato AssinadorIcpBrasil por fornecedor, hash e versão, nunca o texto clínico (ADR 0472)"
  - "ProfissionaisController — tela /linha-cuidado/profissionais: convite de profissional e registro de conselho conferido (ADR 0472)"
  - "EmpresasDoProfissionalController — seletor de empresa do profissional: lista e entrada na associação (ADR 0472)"
  - "AssinaturasController — documento a assinar, assinatura e situação por alvo (ADR 0472)"
  - "RespostasController — respostas dos instrumentos comuns nos marcos basal, 4, 8 e 12 semanas, com escore e agenda (US-LC-003)"
  - "EvolucoesController — evolução publicada no plano e consentimento LGPD da equipe (registrar e revogar), pela porta PublicacaoNaLinha (US-LC-006)"
  - "MuralController — mural de discussão de caso, só profissional da equipe escreve, só inclusão (US-LC-007)"
  - "TrilhaController — trilha educativa de neurociência da dor: lições concluídas pelo paciente (US-LC-009)"
  - "DossieController — Dossiê do paciente: tudo o que a equipe sabe, com a origem de cada dado, lido pela porta PacientesDaLinha (ADR 0466 D5 · ADR 0467 D1)"
not_contains:
  - "Prontuário de qualquer profissão → Medicina, Psicologia, Nutricao, Modules/Fisio, EducacaoFisica, TerapiaOcupacional, ServicoSocial"
  - "Receita → Medicina (só via Memed)"
  - "Laudo biopsicossocial por seção → ServicoSocial"
  - "Faturamento → ERP (Financeiro, NFSe)"
  - "Transferência do histórico entre empresas → Modules/NucleoPaciente (ADR 0459)"
  - "Apoio ao diagnóstico por IA → componente separado (ADR 0458)"
  - "Separar uma associação da outra → não é coluna aqui: cada associação é uma empresa e o escopo de empresa isola (ADR 0464 D1); a federação só conta planos pelo Associacoes/AgregadoDaRede"
  - "Pedidos e prazos do paciente → Modules/Direitos (o dossiê lê Pedido pelo Model do dono, com DireitosAcesso; ADR 0485 D2)"
depends_on:
  - "NucleoPaciente"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0472-profissional-varias-associacoes-conselho-conferido-assinatura-icp
---

# LinhaCuidado

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Linha — a linha (fibromialgia é a 1ª), modelo FHIR CarePlan
- Plano — plano compartilhado com metas e responsáveis (FHIR CarePlan) — PlanosController
- Membro — equipe com papéis por conselho (CRM, CREFITO, CRP, CRN, CREF, CRESS) e coordenador do caso; paciente e cuidador fazem parte da equipe (FHIR CareTeam) — EquipeController
- Meta — meta com dono e prazo (FHIR Goal) — MetasController
- Instrumento comum — triagem ACR 2016 (WPI e SSS), FIQR, FSQ, PGIC, EVA nos marcos basal, 4, 8 e 12 semanas
- Evolução publicada — o resumo que cada profissional libera no seu módulo
- Mural de discussão de caso
- Consentimento LGPD da linha de cuidado e log de todo acesso
- Painel de evolução, linha do tempo e painel da carteira
- Profissional em várias associações: convite, seletor de empresa e corte imediato do vínculo removido (ADR 0472)
- Registro do conselho conferido: serviço único `ConferenciaDoConselho` para os 7 módulos de profissão (ADR 0472)
- Assinatura ICP-Brasil de documento clínico: serviço único `AssinaturaDeDocumento` + contrato `AssinadorIcpBrasil` (ADR 0472)

## Não contém

- Prontuário de qualquer profissão → Medicina, Psicologia, Nutricao, Modules/Fisio, EducacaoFisica, TerapiaOcupacional, ServicoSocial
- Receita → Medicina (só via Memed)
- Laudo biopsicossocial por seção → ServicoSocial
- Faturamento → ERP (Financeiro, NFSe)
- Transferência do histórico entre empresas → Modules/NucleoPaciente (ADR 0459)
- Apoio ao diagnóstico por IA → componente separado (ADR 0458)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Este módulo não guarda registro sigiloso de profissão: o sigilo fica no módulo de cada profissão, e o LinhaCuidado recebe só o resumo que o profissional liberou.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Leituras de outros módulos (declaradas)

Nenhuma leitura de tabela de outro módulo. O que o LinhaCuidado usa de fora, e por onde:

| O quê | Dono | Por onde | Onde no código |
|---|---|---|---|
| Paciente comum (`paciente_id` = `np_pacientes.id`) | Modules/NucleoPaciente (ADR 0466, lote N2) | Model `Modules\NucleoPaciente\Entities\Paciente` e a relação `contact` dele, com o escopo de empresa do próprio Model | `Modules/LinhaCuidado/Services/PacientesDaLinha.php` (porta única) |
| Ficha de fisioterapia (queixa, marcadores, documentos, remédios, check-in) | Modules/Fisio (mesmo id do paciente) | Models do Fisio, com o `business_id` da sessão explícito | `Modules/LinhaCuidado/Services/PacientesDaLinha.php` |
| Usuário do profissional e nome no histórico | núcleo (`App\User`) | Model do núcleo, filtrado pela empresa da sessão | `Modules/LinhaCuidado/Http/Controllers/PlanosController.php` · `EquipeController.php` |
| Pacote e permissão | núcleo (`App\Utils\ModuleUtil`) | serviço do núcleo | `Modules/LinhaCuidado/Services/LinhaCuidadoAcesso.php` |
| Usuário do profissional em outra empresa (vínculo) | núcleo (`App\User`) | Model do núcleo, só os usuários dos vínculos do próprio login de origem; nunca dado clínico | `Modules/LinhaCuidado/Services/Profissional/EmpresasDoProfissional.php` |
| Documento clínico a assinar | Nutricao, Medicina, ServicoSocial | contrato `DocumentoAssinavel` implementado e registrado pelo módulo dono (`AlvosAssinaveis`); o LinhaCuidado nunca lê a tabela deles | `Modules/LinhaCuidado/Services/Assinatura/AssinaturaDeDocumento.php` |

`lc_planos.paciente_id` não tem FK para tabela de outro módulo. Sem o Fisio instalado, a tela avisa e não cria plano.
Para os módulos de profissão, o LinhaCuidado oferece o papel do usuário no plano por `LinhaCuidadoAcesso::membroDoUsuario()`, o direito de escrever pelo conselho conferido por `ConferenciaDoConselho::podeEscreverNaProfissao()` e a assinatura pelo `AssinaturaDeDocumento` (ADR 0472).

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
