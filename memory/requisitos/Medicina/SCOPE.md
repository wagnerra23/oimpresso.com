---
module: Medicina
purpose: "Prontuário do médico (reumatologista, médico da dor, clínico/MFC, psiquiatra), com receita pela Memed e o laudo médico da Lei 15.176/2025. Planejado pela ADR 0461; lote 2 em construção em Modules/Medicina."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "Prontuário SOAP com CID-10 (M79.7 favorito), alergias e medicamentos em uso"
  - "Escores calculados: WPI e SSS (ACR 2016), FIQR, PHQ-9, GAD-7, ISI"
  - "Receita pela Memed embutida"
  - "Laudo médico da Lei 15.176 (CID, critérios, escores, limitações funcionais)"
  - "Atestado, pedido de exames e kit de exames de diagnóstico diferencial"
  - "Encaminhamento interno para a equipe"
not_contains:
  - "Prescritor próprio → receita só via Memed"
  - "Teleconsulta → fase 3 (Premium)"
  - "Prontuário de outras profissões → Psicologia, Nutricao, Modules/Fisio, EducacaoFisica, TerapiaOcupacional, ServicoSocial"
  - "Plano, equipe e instrumentos comuns → LinhaCuidado"
  - "Laudo biopsicossocial conjunto → ServicoSocial (o laudo médico entra como seção)"
depends_on:
  - "LinhaCuidado"
  - "Fisio (Documentos e assinatura, lote G)"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# Medicina

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- Prontuário SOAP com CID-10 (M79.7 favorito), alergias e medicamentos em uso
- Escores calculados: WPI e SSS (ACR 2016), FIQR, PHQ-9, GAD-7, ISI
- Receita pela Memed embutida
- Laudo médico da Lei 15.176 (CID, critérios, escores, limitações funcionais)
- Atestado, pedido de exames e kit de exames de diagnóstico diferencial
- Encaminhamento interno para a equipe

## Não contém

- Prescritor próprio → receita só via Memed
- Teleconsulta → fase 3 (Premium)
- Prontuário de outras profissões → Psicologia, Nutricao, Modules/Fisio, EducacaoFisica, TerapiaOcupacional, ServicoSocial
- Plano, equipe e instrumentos comuns → LinhaCuidado
- Laudo biopsicossocial conjunto → ServicoSocial (o laudo médico entra como seção)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Leituras de outros módulos (declaradas)

Nenhuma leitura de tabela de outro módulo. O que o Medicina usa de fora, e por onde:

| O quê | Dono | Por onde | Onde no código |
|---|---|---|---|
| Plano de cuidado, alcance (carteira × equipe) e papel do usuário na equipe | Modules/LinhaCuidado | Model `Modules\LinhaCuidado\Entities\Plano` e a porta que o LinhaCuidado oferece aos módulos de profissão: `LinhaCuidadoAcesso::planoOuFalha()`, `restringir()`, `membroDoUsuario()` e `pacoteAtivo()` | `Modules/Medicina/Services/MedicinaAcesso.php` · `Modules/Medicina/Http/Controllers/MedicinaController.php` |
| Nome do paciente comum | Modules/LinhaCuidado (porta única dele para o paciente) | `Modules\LinhaCuidado\Services\PacientesDaLinha::nome()/nomes()` | `Modules/Medicina/Services/PacienteDoPlano.php` |
| Contato do paciente (para achar a avaliação ACR 2016) | Modules/Fisio | Model `Modules\Fisio\Entities\Patient` (campo `contact_id`), com o escopo de empresa do próprio Model | `Modules/Medicina/Services/PacienteDoPlano.php` |
| WPI e SSS da avaliação ACR 2016 assinada | Modules/DiagnosticoFibro (núcleo regulado, ADR 0458 D7) | contrato do núcleo `App\Contracts\Prontuario\ForneceAvaliacaoAssinada` — nenhum dos dois módulos importa o outro | `Modules/Medicina/Services/AvaliacaoAcrAssinada.php` |
| Usuário do médico e nome no histórico | núcleo (`App\User`) | Model do núcleo, filtrado pela empresa da sessão | `Modules/Medicina/Http/Controllers/MedicosController.php` · `ProntuarioController.php` |
| Pacote e permissão | núcleo (`App\Utils\ModuleUtil`) | serviço do núcleo | `Modules/Medicina/Services/MedicinaAcesso.php` |

`med_registros.plano_id`, `med_*.paciente_id` não têm FK para tabela de outro módulo. Para o ServicoSocial (laudo conjunto, US-MED-004), o Medicina oferecerá o laudo pelo Model dele.

## Ponto de integração planejado

- Receita pela Memed (US-MED-002): `Modules/Medicina/Contracts/PrescricaoEletronica.php`, desligado (`medicina.memed.habilitado = false`) e sem implementação.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)
