---
module: LinhaCuidado
purpose: "Núcleo que todos os módulos da linha de cuidado usam: paciente comum (sobre o NucleoPaciente), plano de cuidado, equipe, metas, instrumentos comuns e painel de evolução. Não tem prontuário de nenhuma profissão. Planejado pela ADR 0461; lote 1 em construção em Modules/LinhaCuidado."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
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
not_contains:
  - "Prontuário de qualquer profissão → Medicina, Psicologia, Nutricao, Modules/Fisio, EducacaoFisica, TerapiaOcupacional, ServicoSocial"
  - "Receita → Medicina (só via Memed)"
  - "Laudo biopsicossocial por seção → ServicoSocial"
  - "Faturamento → ERP (Financeiro, NFSe)"
  - "Transferência do histórico entre empresas → Modules/NucleoPaciente (ADR 0459)"
  - "Apoio ao diagnóstico por IA → componente separado (ADR 0458)"
  - "Separar uma associação da outra → não é coluna aqui: cada associação é uma empresa e o escopo de empresa isola (ADR 0464 D1); a federação só conta planos pelo Associacoes/AgregadoDaRede"
depends_on:
  - "NucleoPaciente"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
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
| Paciente comum (`paciente_id`, o mesmo id dos `np_*` do NucleoPaciente) | Modules/Fisio (o portal do Fisio é o app do paciente, ADR 0461 D5) | Model `Modules\Fisio\Entities\Patient` e a relação `contact` dele, com o escopo de empresa do próprio Model | `Modules/LinhaCuidado/Services/PacientesDaLinha.php` (porta única) |
| Usuário do profissional e nome no histórico | núcleo (`App\User`) | Model do núcleo, filtrado pela empresa da sessão | `Modules/LinhaCuidado/Http/Controllers/PlanosController.php` · `EquipeController.php` |
| Pacote e permissão | núcleo (`App\Utils\ModuleUtil`) | serviço do núcleo | `Modules/LinhaCuidado/Services/LinhaCuidadoAcesso.php` |

`lc_planos.paciente_id` não tem FK para tabela de outro módulo. Sem o Fisio instalado, a tela avisa e não cria plano.
Para os módulos de profissão, o LinhaCuidado oferece o papel do usuário no plano por `LinhaCuidadoAcesso::membroDoUsuario()`.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
