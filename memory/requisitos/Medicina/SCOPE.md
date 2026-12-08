---
module: Medicina
purpose: "Prontuário do médico (reumatologista, médico da dor, clínico/MFC, psiquiatra), com receita pela Memed e o laudo médico da Lei 15.176/2025. Planejado pela ADR 0461; lote 2 em construção em Modules/Medicina."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "MedicinaController — pacientes da linha de cuidado no alcance do usuário (alcance do LinhaCuidado)"
  - "MedicosController — perfil do médico com CRM, UF, especialidade e RQE, cadastrado pela gestão"
  - "ProntuarioController — prontuário SOAP com CID-10 (M79.7 favorito), adendo, sigilo da nota de psiquiatria e log de acesso"
  - "AlergiasMedicamentosController — alergias e medicamentos em uso (inativar/suspender, nunca apagar)"
  - "EscoresController — escores calculados PHQ-9, GAD-7 e ISI"
  - "PublicacaoController — publica no plano da equipe o resumo e os escores que o médico liberar (US-MED-014)"
  - "DocumentosController — documentos médicos (laudo Lei 15.176, exames, encaminhamento, atestado) assinados com ICP-Brasil (US-MED-004/006/007)"
  - "VerificacaoController — verificação pública do documento médico pelo código do QR, só metadados (US-MED-007)"
  - "ReceitaController — receita pela Memed atrás de medicina.memed.habilitado: iniciar e trazer os itens como medicamentos em uso, sem dose (US-MED-002)"
  - "Services/AvaliacaoAcrAssinada — WPI e SSS da avaliação ACR 2016 assinada no DiagnosticoFibro (contrato do núcleo)"
  - "Services/MedicinaAcesso — regra única de acesso: só o médico da equipe com CRM escreve; psiquiatria só para médico"
  - "Contracts/PrescricaoEletronica — ponto de integração da receita pela Memed (desligado, US-MED-002)"
  - "DataController — pacote medicina_module, permissões e menu no grupo SAÚDE"
  - "InstallController — instalação 1-clique"
not_contains:
  - "Prescritor próprio → receita só via Memed"
  - "Teleconsulta → fase 3 (Premium)"
  - "Prontuário de outras profissões → Psicologia, Nutricao, Modules/Fisio, EducacaoFisica, TerapiaOcupacional, ServicoSocial"
  - "Plano, equipe e instrumentos comuns → LinhaCuidado"
  - "Laudo biopsicossocial conjunto → Modules/ServicoSocial (o laudo médico entra como seção pelo contrato FonteDaSecao, US-MED-004)"
depends_on:
  - "LinhaCuidado"
  - "NucleoPaciente"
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

- Prontuário SOAP com CID-10 (M79.7 favorito), adendo, alergias e medicamentos em uso (US-MED-001)
- Perfil do médico com CRM, cadastrado pela gestão (US-MED-001/005)
- Escores calculados: PHQ-9, GAD-7 e ISI; WPI e SSS lidos da avaliação assinada no DiagnosticoFibro (US-MED-003)
- Sigilo: só o médico da equipe escreve; nota de psiquiatria só para médico; log de todo acesso (US-MED-005)

## Planejado (roadmap do módulo)

- Receita pela Memed embutida (US-MED-002) — ponto de integração `Contracts/PrescricaoEletronica`
- Laudo médico da Lei 15.176 (US-MED-004), kit de exames e encaminhamento interno (US-MED-006), atestado com QR do ITI (US-MED-007) — dependem dos documentos e da assinatura do Fisio (lote G)
- Publicar no plano da equipe o resumo e os escores que o médico liberar (US-MED-014) — depende da US-LC-006

## Não contém

- Prescritor próprio → receita só via Memed
- Teleconsulta → fase 3 (Premium)
- Prontuário de outras profissões → Psicologia, Nutricao, Modules/Fisio, EducacaoFisica, TerapiaOcupacional, ServicoSocial
- Plano, equipe e instrumentos comuns → LinhaCuidado
- Laudo biopsicossocial conjunto → ServicoSocial (o laudo médico entra como seção)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só o que o profissional publicar no LinhaCuidado.
- Paciente comum vem do NucleoPaciente: o nome pelo LinhaCuidado e o contato pelo Model do núcleo (`PacienteDoPlano`, ADR 0466 lote N2).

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
