---
module: ServicoSocial
purpose: "Serviço social mais o laudo biopsicossocial conjunto, em que cada profissional assina só a sua seção. É o módulo que fecha a equiparação a PcD da Lei 15.176/2025 e a carteira da FCEE. Planejado pela ADR 0461; lote 5 em construção em Modules/ServicoSocial."
migracao_ui: "n/a — nasceu Inertia (sem Blade)"
contains:
  - "RascunhoJanaController — rascunho da Jana na seção do laudo, com revisão obrigatória (E1-04 · ADR 0478)"
  - "LaudosController — laudo conjunto em seções: lista, iniciar, seções, conclusão e assinaturas"
  - "CasoController — caso do assistente social: compartimento sigiloso, estudo social e parecer social"
  - "PerfisController — perfil CRESS e desligamento com transferência formal"
  - "Perfil CRESS do assistente social e compartimento sigiloso (Res. CFESS 556/2009), com auditoria e transferência formal no desligamento"
  - "Estudo social e parecer social no modelo CFESS, assinados com ICP-Brasil"
  - "Laudo conjunto em seções (Res. CFESS 557/2009): uma seção por profissão, assinada com ICP-Brasil só pelo seu profissional, e conclusão conjunta com todas as assinaturas"
  - "Ficha socioeconômica compatível com o CadÚnico, digitada da folha resumo — FichasSocioeconomicas, FichaSocioeconomica (ss_fichas_socioeconomicas, só inclusão), CasoController::registrarFicha — US-SS-005"
  - "Checklist de direitos com encaminhamentos à rede — Encaminhamentos (serviço), Encaminhamento (ss_encaminhamentos), CasoController::encaminhar/atualizarEncaminhamento; regras lidas do Modules/Direitos (ChecklistDireitos), sem catálogo próprio — US-SS-004"
not_contains:
  - "LaudosController — laudo conjunto em seções: lista, iniciar, seções, conclusão e assinaturas"
  - "CasoController — caso do assistente social: compartimento sigiloso, estudo social e parecer social"
  - "PerfisController — perfil CRESS e desligamento com transferência formal"
  - "Certificação da deficiência → quem conclui é a equipe; o laudo sai como subsídio técnico"
  - "Integração automática com o CadÚnico (não há API)"
  - "Laudo médico → Medicina (entra como seção, lido pelo Model do dono)"
  - "Seção funcional → TerapiaOcupacional; seção psicológica → Psicologia; seção do fisio → Modules/Fisio"
  - "Evidência funcional da seção da TO (série dos instrumentos e códigos CIF) → Modules/TerapiaOcupacional (lida pelo serviço SecaoFuncionalDoLaudo, US-TO-011)"
  - "Plano, equipe e instrumentos comuns → LinhaCuidado"
  - "Laudo SES-SC já emitido → continua no Modules/Fisio (US-FISIO-084 decide a migração)"
depends_on:
  - "LinhaCuidado"
  - "Direitos"
owner: W
status: ativo
related_adrs:
  - 0461-linha-cuidado-fibromialgia-modulos-multiprofissionais
---

# ServicoSocial

## Por que existe

A [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) decidiu que a linha de cuidado da fibromialgia é atendida por módulos separados, um por
profissão, sobre o núcleo LinhaCuidado. Cada módulo tem o seu prontuário, o seu sigilo, o seu plano de venda e a
sua documentação.

## Contém

- LaudosController — laudo conjunto em seções: lista, iniciar, seções, conclusão e assinaturas
- CasoController — caso do assistente social: compartimento sigiloso, estudo social e parecer social
- PerfisController — perfil CRESS e desligamento com transferência formal
- Perfil CRESS do assistente social e compartimento sigiloso (Res. CFESS 556/2009), com auditoria e transferência formal no desligamento
- Estudo social e parecer social no modelo CFESS, assinados com ICP-Brasil
- Laudo conjunto em seções (Res. CFESS 557/2009): uma seção por profissão, assinada com ICP-Brasil só pelo seu profissional, e conclusão conjunta com todas as assinaturas
- Ficha socioeconômica (compatível com o CadÚnico, importação manual da folha resumo)
- Checklist de direitos
- Encaminhamentos à rede com status

## Não contém

- Certificação da deficiência → quem conclui é a equipe; o laudo sai como subsídio técnico
- Integração automática com o CadÚnico (não há API)
- Laudo médico → Medicina (entra como seção, lido pelo Model do dono)
- Seção funcional → TerapiaOcupacional; seção psicológica → Psicologia; seção do fisio → Modules/Fisio
- Plano, equipe e instrumentos comuns → LinhaCuidado
- Laudo SES-SC já emitido → continua no Modules/Fisio (US-FISIO-084 decide a migração)

## Fronteira

- Acesso a dado de outro módulo **só pelo Model do módulo dono**; nunca leitura direta de tabela alheia (ADR 0093).
- Sigilo do conselho fica dentro deste módulo; para a equipe sai só a seção que o assistente social assina no laudo conjunto.
- Paciente comum vem do NucleoPaciente, pelo LinhaCuidado.

## Leituras de outros módulos (declaradas)

Nenhuma leitura de tabela de outro módulo. O que o ServicoSocial usa de fora, e por onde:

| O quê | Dono | Por onde | Onde no código |
|---|---|---|---|
| Plano de cuidado, alcance do usuário (carteira × equipe) e coordenador | Modules/LinhaCuidado | Model `Modules\LinhaCuidado\Entities\Plano` e a regra do dono `LinhaCuidadoAcesso::restringir()` / `planoOuFalha()` / `ehCoordenador()` | `Modules/ServicoSocial/Services/ServicoSocialAcesso.php` |
| Papel do profissional no plano (médico, assistente social, psicólogo, fisio, TO) e conselho/registro/UF | Modules/LinhaCuidado | Model `Modules\LinhaCuidado\Entities\Membro` (escopo `ativos`) | `Modules/ServicoSocial/Services/ServicoSocialAcesso.php::membroComPapel()` |
| Nome do paciente comum | Modules/LinhaCuidado → Modules/Fisio | serviço do dono `Modules\LinhaCuidado\Services\PacientesDaLinha` | `Modules/ServicoSocial/Http/Controllers/LaudosController.php` · `CasoController.php` |
| Seção do fisioterapeuta (laudo SES-SC finalizado mais recente) | Modules/Fisio | Model `Modules\Fisio\Entities\LaudoBiopsicossocial` | `Modules/ServicoSocial/Services/Fontes/FonteFisio.php` |
| Seção da terapia ocupacional (evidência funcional com série e códigos CIF) | Modules/TerapiaOcupacional | serviço `Modules\TerapiaOcupacional\Services\SecaoFuncionalDoLaudo::resumo` e `TerapiaOcupacionalAcesso::pacoteAtivo` | `Modules/ServicoSocial/Services/Fontes/FonteTerapiaOcupacional.php` (US-TO-011) |
| Seções de médico e psicólogo | Medicina, Psicologia | contrato `Modules\ServicoSocial\Contracts\FonteDaSecao`, registrado em `servicosocial.secoes.<profissão>.fonte` | hoje texto livre do profissional; `Modules/ServicoSocial/Services/FontesDaSecao.php` |
| Usuário do profissional e nomes | núcleo (`App\User`) | Model do núcleo, filtrado pela empresa da sessão | `Modules/ServicoSocial/Http/Controllers/*` |
| Pacote e permissão | núcleo (`App\Utils\ModuleUtil`) | serviço do núcleo | `Modules/ServicoSocial/Services/ServicoSocialAcesso.php` |

`ss_*.plano_id` e `ss_*.paciente_id` não têm FK para tabela de outro módulo. O laudo SES-SC do Fisio
continua funcionando como antes; o laudo conjunto é o caminho preferido e só o lê.

## Referências

- [SPEC](SPEC.md) · [BRIEFING](BRIEFING.md) · [SUPERFICIE](SUPERFICIE.md)
- [ADR 0461](../../decisions/0461-linha-cuidado-fibromialgia-modulos-multiprofissionais.md) · [ADR 0459](../../decisions/0459-transferencia-historico-por-consentimento-modelo-fhir.md) · [ADR 0093](../../decisions/0093-multi-tenant-isolation-tier-0.md)

## E1 · Encantar e vender (ADR 0478 · PR E1)

- Dentro: o que a US do PR E1 deste módulo descreve no SPEC — dado entra uma vez, tudo anda sozinho, a IA só no rascunho com revisão.
- Fora: preço digitado, IA que conclua ou assine, qualquer dado real nos testes e telas.
