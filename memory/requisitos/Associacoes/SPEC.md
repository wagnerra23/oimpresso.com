---
id: requisitos-associacoes-spec
module: Associacoes
status: ativo
version: "3.2"
last_updated: "2026-12-28"
lifecycle: em-construcao
related_adrs:
  - "0451-associacoes-rede-uniafibro-area-de-membros"
  - "0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado"
  - "0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464"
  - "0477-entidades-da-plataforma-pesquisa-e-ativacao"
  - "0475-espaco-por-tipo-de-empresa-associacao"
  - "0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma"
  - "0093-multi-tenant-isolation-tier-0"
  - "0358-doutrina-de-teste-tenant-98-supersede-0101"
  - "0478-laudo-rascunho-ia-revisao-obrigatoria-e-agenda-integrada"
  - "0476-vivafibro-cobranca-teste-gratis-e-somente-leitura"
  - "0473-campos-clinicos-cifrados-em-repouso"
owner: [W]
---

# Especificação funcional — Associações

> Convenção do ID: `US-ASSOC-NNN`. A ordem segue as ondas da [ADR 0451](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md).

## User stories

### US-ASSOC-001 · Camada de dados da rede — **P0**

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_11_13_000001_create_assoc_tables.php` · `Modules/Associacoes/Entities/` · `Modules/Associacoes/Services/AssociacoesAcesso.php` · `Modules/Associacoes/Tests/Feature/AssociacoesEsquemaContratoTest.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesEsquemaContratoTest.php` · `Modules/Associacoes/Tests/Feature/AssociacoesAcessoContratoTest.php`

**DoD:** as cinco tabelas têm business_id com FK; a regra de acesso (`AssociacoesAcesso`) libera só com o pacote e `associacoes.access`, e o representante vê só a associação dele, a diretoria (`associacoes.rede`) vê a rede; os models filtram por empresa (98 não vê 99); a mesma pessoa não entra duas vezes na rede; consentimento não se apaga (banco e Model) e se revoga com `revoked_at`; documento não se apaga pelo Model.

### US-ASSOC-002 · Associações e documentos, com a pendência de 30 dias — **P0**

**Implementado em:** `Modules/Associacoes/Http/Controllers/AssociacoesController.php` · `Modules/Associacoes/Http/Controllers/DocumentosAssociacaoController.php` · `Modules/Associacoes/Services/PendenciaDiretoria.php` · `Modules/Associacoes/Services/DocumentosDaAssociacao.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Index.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesTelaContratoTest.php`

Cadastro e lista das associações-membro (nome, cidade, região, CNPJ, representante, situação) e dos documentos (estatuto, ata da diretoria, certidão). Mudança de diretoria abre pendência; sem ata nova em 30 dias, ela aparece como atrasada. O representante vê só a associação dele (D4).

**DoD:** a lista e a ficha passam por `AssociacoesAcesso::restringir()` (diretoria vê a rede, representante só a dele, 98 não vê 99); gravar exige `associacoes.editar`, e criar associação e trocar representantes exige também `associacoes.rede`; documento com arquivo no `Modules/Arquivos`, sai da lista com motivo e nunca se apaga; mudança de diretoria abre pendência, ata da diretoria enviada fecha, e passado `associacoes.prazo_ata_diretoria_dias` ela fica atrasada (cálculo único em `PendenciaDiretoria`, que o painel da onda 5 reusa). Casos: `Modules/Associacoes/Resources/js/Pages/Associacoes/Index.casos.md` (UC-ASSOC-00..07).

### US-ASSOC-003 · Associadas com consentimento — **P0**

> owner: wagner · priority: p0 · status: done · done_at: 2026-12-01 · type: story

**Implementado em:** `Modules/Associacoes/Http/Controllers/AssociadasController.php` · `Modules/Associacoes/Services/Consentimentos.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx` · `Modules/Associacoes/Routes/web.php` · teste `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`

Cadastro da associada pelo contato do núcleo (nome, celular, cidade; sem CPF), com consentimento explícito por finalidade e celular mascarado nas listas.

- Lista em `/associacoes/associadas` com filtro por associação e situação; o celular sai mascarado do servidor e o nome só aparece para a diretoria da rede se a associada aceitou `visivel_rede` (D5).
- Cadastro pelo contato do núcleo: busca no servidor ou contato novo pelo `ContactUtil`, sem duplicar celular na empresa.
- Aceite por finalidade no cadastro (`associada` obrigatório; `whatsapp` e `visivel_rede` opcionais), na versão de `config('associacoes.consentimento_versoes')`. O Service `Consentimentos` (conceder, revogar, vigente) é o mesmo que o app da onda 6 vai usar.
- Desligar guarda situação e data; nada se apaga.
- A lista mostra, por associada, as autorizações vigentes por finalidade (só sim/não). Quem edita retira uma autorização opcional (`whatsapp`, `visivel_rede`) a pedido da associada: `POST /associacoes/associadas/{id}/consentimentos/{finalidade}/revogar` grava `revoked_at` pelo mesmo `Consentimentos`; `associada` não se retira ali (é Desligar).
- Casos: `Associadas.casos.md` (UC-ASSOCI-00..08).

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php`

**DoD:** a lista e o cadastro passam por `AssociacoesAcesso::restringir()` (na empresa da associação, a própria associação; na da plataforma, o representante só a associação dele; 98 não vê 99); o celular sai mascarado do servidor; na empresa da plataforma só o representante vê a associada (o aceite `visivel_rede` saiu na ADR 0469); sem o aceite `associada` o cadastro é recusado, e a versão gravada vem da config, nunca do request; gravar e desligar exigem `associacoes.editar`; desligar guarda situação e data, e consentimento não se apaga, só se revoga; a lista mostra as autorizações por finalidade e retirar uma opcional exige `associacoes.editar` e o alcance D4 (`associada` só sai por Desligar). Casos: `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.casos.md` (UC-ASSOCI-00..08).

### US-ASSOC-004 · Painel da associação — **P1**

> owner: wagner · priority: p1 · status: done · done_at: 2026-12-01 · type: story

**Implementado em:** `Modules/Associacoes/Http/Controllers/PainelController.php` · `Modules/Associacoes/Services/PendenciasDaRede.php` · `resources/js/Pages/Associacoes/Painel.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesPainelContratoTest.php`

**DoD:** `/associacoes` (menu Associações → Painel, PT-04) mostra associações por situação, cidades, associadas ativas (total e por associação) e as pendências de documentação: sem estatuto, sem ata da diretoria, certidão vencida, e diretoria que mudou sem ata nova (no prazo até `associacoes.prazo_ata_diretoria_dias`, depois atrasada). Só números e nomes de associação, nenhum dado pessoal de associada (D5). A associação vê os números da própria empresa; na empresa da plataforma o representante vê só os da associação dele (D4); nada vaza entre empresas (98 × 99). Props com `Inertia::defer`. Desde a ADR 0469 não há "diretoria da rede": a visão de todas as associações é o Painel da plataforma (US-ASSOC-026).

Quantas associações, cidades e associadas ativas, e as pendências de documentação.

### US-ASSOC-005 · Área da associada no site da Uniafibro e no app — **P1**

> owner: wagner · priority: p1 · status: done · done_at: 2026-12-01 · type: story

**Implementado em:** `Modules/Associacoes/Services/PortalAssociadaService.php`, `Modules/Associacoes/Http/Controllers/PortalAssociadaController.php`, `Modules/Associacoes/Http/Controllers/PortalLinkController.php`, `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx`, botão "Área" em `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx` (+ `area_ate` em `AssociadasController`)

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php` · `Modules/Associacoes/Tests/Feature/AssociadasContratoTest.php` (UC-ASSOCI-09)

**DoD:** link válido pede o PIN e não entrega dado antes dele; link de outra empresa, adulterado ou substituído é o mesmo estado vazio; 5 PINs errados travam por 30 min; PIN certo mostra nome, associação, situação, data de entrada e as autorizações; retirar autorização grava `revoked_at` sem apagar e `associada` não se retira pelo app; gerar e revogar o link exige `associacoes.editar` e alcance D4, nunca de outra empresa (98 × 99); o link gerado abre em `uniafibro.com.br`, onde o PIN funciona e o resto do site continua igual; a tela de associadas gera e revoga o link pelo botão "Área" e a lista só mostra até quando ele vale (nem token, nem PIN).

Link + PIN no padrão do portal do Fisio. O link abre em `uniafibro.com.br` (rota de domínio em `routes/web.php`, emenda D6 de 2026-11-14), e a mesma área segue no domínio que o app da Play já abre. A associada vê o próprio cadastro e os consentimentos, e pode revogar.

- Rota pública `/associacoes/m/{token}` (sem login, throttle): PIN → "Meus dados" (nome, associação, situação, data de entrada) → autorizações com "Retirar". Retirar grava `revoked_at`; `associada` só a associação encerra.
- Gerar/revogar: `POST|DELETE /associacoes/associadas/{id}/portal` (`associacoes.editar` + alcance D4). O botão "Área" fica na tela de associadas (UC-ASSOCI-09): mostra link e PIN uma vez, com copiar, e a lista diz só até quando o link vale.
- Token HMAC com o business assinado, PIN de 4 dígitos com trava de 5 erros / 30 min, só hashes em `assoc_portal_tokens`. "Lembrar este aparelho" entrou em 2026-12-04 (UC-AMB-20/21): cookie httpOnly cifrado, só o hash em `assoc_portal_devices`, 30 dias como no app do paciente; cai com link revogado/trocado ou associada desligada.
- Abre dentro do app só depois de o TWA da Play aceitar `/associacoes/m/` no intent-filter (hoje só `/fisio/p/`); até lá abre no navegador.
- Casos: `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md` (UC-AMB-01..07) e `Associadas.casos.md` (UC-ASSOCI-09) · Teste: `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php`.

### US-ASSOC-006 · Cada associação uma empresa — **P0**

> owner: wagner · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_12_02_000005_add_adesao_to_assoc_associacoes.php` · `Modules/Associacoes/Services/VinculoDaAssociacao.php` · `Modules/Associacoes/Services/EmpresaDaAssociacao.php` · `Modules/Associacoes/Services/AgregadoDaPlataforma.php` · `Modules/Associacoes/Services/AssociacoesAcesso.php` · `Modules/Associacoes/Http/Controllers/EmpresasDaRedeController.php` · `Modules/Associacoes/Console/DemoRedeCommand.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesEmpresasContratoTest.php` (UC-ASSOCE-00..07) · `Modules/Associacoes/Tests/Feature/AgregadoDaPlataformaContratoTest.php` (UC-PAINEL-06..09)

**Ajustada pela ADR 0469 (US-ASSOC-026):** a adesão por código, o `associacoes.rede`, a visão da "rede" e o aceite `visivel_rede` saíram; o que segue valendo desta US é o vínculo, o caminho único de criação e o isolamento. Texto original abaixo, como foi entregue no T1.

**Onda D (2026-12-04):** os dois "fica para depois" desta US. (1) Termo de operador LGPD: mecanismo de termo versionado com aceite por associação (quem, quando, versão e hash do texto) em `/associacoes/contrato-operador`, e a situação por associação na tela de empresas — o texto é **MINUTA, revisão jurídica pendente**, e só repete as ADRs 0463 D1 e 0469. **Implementado em:** `Modules/Associacoes/Services/ContratoDeOperador.php` · `Modules/Associacoes/Http/Controllers/ContratoOperadorController.php` · `Modules/Associacoes/Entities/AceiteContratoOperador.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/ContratoOperador.tsx` · `Modules/Associacoes/Http/Controllers/EmpresasDaRedeController.php`. **Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` (UC-CONTOP-01..03) · `Modules/Associacoes/Tests/Feature/AssociacoesEmpresasContratoTest.php` (UC-ASSOCE-08). (2) O seletor de empresa do profissional já existe no LinhaCuidado (US-LC-016 · ADR 0472). Falta: o texto definitivo depois da revisão jurídica.

**DoD:** a ficha da associação na federação aponta a empresa da associação (`empresa_id`, a coluna do #11766, agora única; gravada só pelo `VinculoDaAssociacao`); a associação adere com o código que a rede gera (vale 7 dias, só o hash no banco) e ganha a ficha dela na própria empresa; o superadmin vincula direto, e a empresa nasce por um caminho só, `EmpresaDaAssociacao::criar` (botão no dossiê, #11766), que termina no mesmo vínculo; o dossiê da rede não leva dado de associada nem dado clínico; o painel da rede lê associadas e planos ativos pelo `AgregadoDaRede` (só contagem, nome só com `visivel_rede` vigente, celular mascarado, nenhuma tabela clínica); `associacoes.rede` não vale na empresa de uma associação, e na federação a diretoria (e o Admin) não vê associada sem aceite; nenhum Model dos 11 módulos da linha deixa a empresa A ver a B (98 × 99); `associacoes:demo-rede` cria federação + 2 associações fictícias e recusa produção. **Fica para depois:** contrato de operador LGPD aceito na adesão; seletor de empresa para quem atende duas associações. Produção conferida em 2026-12-02: nada a migrar. ADR 0463 D1/D2 e ADR 0464.

### US-ASSOC-026 · Sem papel de rede: só a plataforma vê o agregado — **P0**

> owner: wagner · priority: p0 · status: done · done_at: 2026-12-02 · type: story

**Implementado em:** `Modules/Associacoes/Services/AgregadoDaPlataforma.php` · `Modules/Associacoes/Http/Controllers/PainelController.php` · `Modules/Associacoes/Services/AssociacoesAcesso.php` · `Modules/Associacoes/Http/Controllers/EmpresasDaRedeController.php` · `Modules/Associacoes/Http/Controllers/DataController.php` · `app/Support/Plataforma/AcessoDaPlataforma.php` · `resources/js/Pages/Associacoes/Painel.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AgregadoDaPlataformaContratoTest.php` (UC-PAINEL-06..09) · `Modules/Associacoes/Tests/Feature/AssociacoesEmpresasContratoTest.php` (UC-ASSOCE-00..07) · `Modules/Associacoes/Tests/Feature/AssociacoesAcessoContratoTest.php` · `Modules/Associacoes/Tests/Feature/AssociacoesPortalMembroContratoTest.php` (UC-AMB-04/05)

**DoD:** não existe mais `associacoes.rede` (nem no papel, nem na regra) nem adesão por código; o "Painel da plataforma" (`/associacoes/plataforma`) é só do superadmin fora da empresa de uma associação e mostra, por associação, associados ativos, planos ativos, módulos ligados na assinatura, pendências de documentação e o plano associacao/premium — sem nome de pessoa e sem tabela clínica (o `AgregadoDaPlataforma` lê só `assoc_associacoes`, `assoc_associadas` e a contagem de `lc_planos`); usuário de associação, mesmo o Admin dela, recebe 403 no painel da plataforma e na tela de empresas e não vê outra associação; o superadmin que abre dado clínico dentro da empresa de uma associação fica marcado (`suporte_plataforma`) no registro de acesso do LinhaCuidado, da Medicina e da Psicologia; o aceite `visivel_rede` não é mais pedido nem tem efeito, e os aceites gravados ficam na tabela; o grupo do sidebar de key `rede` aparece como ASSOCIAÇÃO; `associacoes:demo-rede` cria plataforma + 2 associações. ADR 0469.

### US-ASSOC-007 · Motor de documentos — **P0**

> owner: wagner · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_12_04_300001_create_assoc_motor_documentos_processos.php` · `Modules/Associacoes/Services/CatalogoDeDocumentos.php` · `Modules/Associacoes/Services/DocumentosDaAssociacao.php` · `Modules/Associacoes/Http/Controllers/DocumentosAssociacaoController.php` · `Modules/Associacoes/Http/Controllers/PortalDocumentosController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Documentos.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/MotorDeDocumentos.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusDocumentos.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` (UC-ASSOCD-07..10 · UC-AMDOC-01..03)

**Entregue (onda C, 2026-12-04):** catálogo em código (quem envia, validade, formatos, sensível, esfera); situação enviado → em_conferencia → aceito | recusado com motivo visível; envio pela tela e pelo link + PIN; hash do arquivo; versão nova substitui sem apagar; trilha de quem abriu; aviso dos 30 dias na tela; sensível recusado e apontado para o app de saúde. **Fica para depois:** aviso ativo (WhatsApp/e-mail) dos 30 dias — hoje é aviso na tela; catálogo editável por empresa.

**DoD:** catálogo de tipos com quem envia, validade, formatos e marca de sensível; envio por foto ou PDF pela tela e pelo link + PIN; situação enviado → em conferência → aceito ou recusado, recusa com motivo visível a quem enviou; aviso 30 dias antes do vencimento; versão nova substitui sem apagar, com hash e trilha de quem viu; tipo sensível é recusado no módulo e vai para o NucleoPaciente. ADR 0463 D3.

### US-ASSOC-008 · Motor de processos — **P0**

> owner: wagner · priority: p0 · status: done · type: story

**Implementado em:** `Modules/Associacoes/Services/MotorDeProcessos.php` · `Modules/Associacoes/Entities/ProcessoModelo.php` · `Modules/Associacoes/Entities/Processo.php` · `Modules/Associacoes/Entities/ProcessoEvento.php` · `Modules/Associacoes/Http/Controllers/ProcessosController.php` · `Modules/Associacoes/Http/Controllers/InicioController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Processos.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Inicio.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` (UC-INICIO-10/11 · UC-ASSOCP-01/02)

**DoD:** modelo de processo com etapas, checklist de documentos (ligado à US-ASSOC-007), responsável e prazo; instância com linha do tempo; processo novo por cadastro, sem código; atraso aparece no painel e não bloqueia. ADR 0463 D4.

### US-ASSOC-009 · Processos da associação: entrada, diretoria, documentos em dia e cadastros oficiais — **P1**

> owner: wagner · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Associacoes/Services/ProntidaoDasCertidoes.php` · `Modules/Associacoes/Services/MotorDeProcessos.php` (modelos prontos) · `Modules/Associacoes/Http/Controllers/GestaoDaAssociacaoController.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` (UC-ASSOCD-11/12)

**Entregue (onda C):** as 5 certidões com prontidão por esfera pelo tempo de CNPJ; SIGEF, Transferegov, conselho municipal e utilidade pública (municipal e estadual) como modelos prontos de processo. **Falta:** modelos de entrada na plataforma e de diretoria/mandato como processo (a diretoria segue pela pendência da ADR 0451 D7).

**DoD:** modelos prontos para entrada na plataforma, diretoria e mandato (estende a US-ASSOC-002), as 5 certidões com prontidão por esfera pelo tempo de CNPJ, SIGEF, Transferegov, conselhos e utilidade pública. Meta da onda: 5 associações com prontidão verde. ADR 0463 D5.

### US-ASSOC-010 · Carteirinha e laudo da associada, sem Argus — **P1**

> owner: wagner · priority: p1 · status: doing · type: story

**Parte entregue (onda D, 2026-12-04):** "lançado no Argus" marcado pela pessoa da associação na etapa da emissão, sem integração (quando e por quem). **Implementado em:** `Modules/Associacoes/Services/PedidoDeCarteirinha.php` (`marcarArgus`, `argus`) · `Modules/Associacoes/Http/Controllers/CarteirinhaController.php` (`argus`) · `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx`. **Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` (UC-ASSOCI-23). Falta o resto do DoD (dossiê pelo link + PIN, agendamento, laudo conjunto).

**DoD:** dossiê com checklist pelo link + PIN; agendamento registrado; laudo conjunto em seções no ServicoSocial com saída no modelo da Deliberação 500/CIB/2026; a associação vê só a situação e abre o laudo só com autorização do titular; lançamento no Argus marcado como feito pela pessoa da associação, sem integração. Meta: 1 carteirinha do pedido à emissão. ADR 0463 D6 e ADR 0457 D5.

### US-ASSOC-011 · Do recurso à prestação de contas — **P1**

> owner: wagner · priority: p1 · status: done · done_at: 2026-12-04 · type: story

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_12_04_400001_add_gestao_parcerias_e_extras_to_assoc.php` (`assoc_atividades.plano_item`) · `Modules/Associacoes/Services/AtividadesDaAssociacao.php` (`porMeta`, `relatorioMesPdf`, `numerosDaParceria`) · `Modules/Associacoes/Http/Controllers/RelatoriosController.php` (`linkDaParceria`) · `Modules/Associacoes/Http/Controllers/PainelDaParceriaController.php` · `Modules/Associacoes/Resources/views/painel-parceria.blade.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PesquisasEParcerias.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` (UC-ASSOCA-09, UC-ASSOCR-20)

**Entregue na onda D:** a presença fica ligada à meta (o item do plano de trabalho no projeto da Captação já ligado à atividade) e o gabinete abre, por link assinado de 90 dias, um painel só com números somados (atividades, presenças, metas). A Captação segue dona do plano: aqui fica só o número do item, e o projeto é lido pelo contrato `ProjetosDaCaptacao` (ADR 0485 D5) — conferir que o item existe no plano exigiria um método novo no contrato, que ficou fora. A ligação emenda → projeto não sai do contrato atual: o painel é por projeto (a parceria).

**DoD:** emenda → plano de trabalho → parceria → execução (despesa com nota, comprovante e item do plano; presença ligada à meta) → prestação de contas em PDF, integrado ao `Modules/Captacao`; painel do gabinete só com agregados. Piloto: emenda de Capivari. ADR 0463 D5.

**Parte entregue no `Modules/Captacao` (sem duplicar aqui):** emenda até o pagamento (US-CAPT-006), plano de trabalho, despesa com nota, comprovante e item do plano, prazo e relatórios de execução do objeto e financeira em PDF (US-CAPT-004, `/captacao/prestacao`). Fica para esta US só a presença ligada à meta e o painel do gabinete com agregados.

### US-ASSOC-012 · Pedidos de direitos e atividades com presença — **P2**

> owner: wagner · priority: p2 · status: done · type: story

**Implementado em:** `Modules/Associacoes/Services/MotorDeProcessos.php` (modelos `direito_*`) · `Modules/Associacoes/Http/Controllers/PacienteDossieController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PedidosEConferencia.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` (UC-PACPR-01)

**Entregue (onda C):** pedidos de direito (IPVA/ICMS, CNH, INSS, passe livre, cota) pelo motor de processos, com checklist e o documento de apoio do site, na aba Direitos da ficha. **Falta:** encontros com presença pelo celular e relatório do mês. ⚠️ Convive com os pedidos do `Modules/Direitos` (US-DIREITOS-006, situação/perícia/recurso): aqui é o acompanhamento da associação; a unificação dos dois é decisão [W].

**Parte entregue (onda D, 2026-12-04):** presença marcada pelo celular no encontro (só o número, sem nome) e relatório do mês em PDF sem digitação. **Implementado em:** `Modules/Associacoes/Services/AtividadesDaAssociacao.php` (`marcarPresenca`, `relatorioMesPdf`) · `Modules/Associacoes/Http/Controllers/AtividadesController.php` (`presenca`, `relatorioMes`) · `Modules/Associacoes/Resources/views/pdf/relatorio-atividades-mes.blade.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PresencaPeloCelular.tsx`. **Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` (UC-ASSOCA-08/09). Falta: os modelos de pedido de direito (IPVA/ICMS, CNH, INSS, passe e cota).

**DoD:** modelos de processo para IPVA/ICMS, CNH, INSS, passe e cota, cada um com checklist e o modelo de documento do site; encontros com presença pelo celular e relatório do mês gerado sem digitação. ADR 0463 D5 e D6.

### US-ASSOC-013 · Preparar o laudo: folha-resumo, diário e conferência dos 7 itens — **P1**

> owner: wagner · priority: p1 · status: done · type: story

**Implementado em:** `Modules/Associacoes/Services/ConferenciaDoLaudoDaAssociada.php` · `Modules/Associacoes/Http/Controllers/ConferenciaDoLaudoController.php` · `Modules/Associacoes/Http/Controllers/PortalDocumentosController.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` (UC-PACLD-01)

**Entregue (onda C):** conferência dos 7 itens na ficha; a associação e a associada veem só "N de 7" e o que falta. **Falta:** folha-resumo (11 campos + PDF de 1 página) e diário de sintomas — dado de saúde da pessoa, precisa de casa no NucleoPaciente (ADR 0459) antes de existir; o diário depende da US-ASSOC-039.

Vem do Manual nº 1, "Como conseguir um laudo médico que funcione", publicado no site em `/uniafibro/manuais/manual-1-laudo-que-funciona.pdf` (PR #11734). O que no manual é papel, no sistema vira a parte de cada associada, sempre pelo link + PIN (ADR 0463 D7).

- **Folha-resumo:** a associada preenche online os 11 campos da folha (finalidade; desde quando sente dor e o documento que prova; remédios já usados com período e resultado; terapias; quanto tempo aguenta sentada, em pé e andando; peso que carrega; crises por semana; o que deixou de fazer; quem ajuda e em quê; efeitos dos remédios) e baixa o PDF de uma página para levar ao médico. A finalidade escolhida (encosto no INSS, aposentadoria, carro, CNH, identidade, vaga, BPC, passe livre, remédio) mostra o lembrete do que aquele avaliador procura, o mesmo do capítulo "Um laudo para cada pedido".
- **Diário de sintomas:** um registro por dia, em até 2 minutos (dor de 0 a 10, horas de sono, o que não conseguiu fazer, quem ajudou). O resumo de 2 a 4 semanas (crises, dor média, sono médio, dias com ajuda) entra sozinho na folha-resumo.
- **Conferência do laudo:** a associada envia o laudo pelo motor de documentos (US-ASSOC-007) e a pessoa da associação confere os 7 itens do manual: diagnóstico com CID por extenso, data de início com documento, longo prazo, tratamento com resultado, limitações com números, efeitos dos remédios, assinatura com CRM e data recente. Item faltando vira recusa com o motivo visível a quem enviou.

**DoD:** folha, diário e laudo são dado sensível e ficam no NucleoPaciente (ADR 0463 D3, ADR 0459); a associação vê só a situação ("folha pronta", "laudo conferido: 6 de 7") e abre o conteúdo só com autorização do titular; o PDF da folha sai no layout da página 21 do manual; nada sem link + PIN; 98 não vê 99. Depende de US-ASSOC-007 e 008. ADR 0463 D3, D6 e D7.

### US-ASSOC-014 · Registrar onde o pedido travou — **P2**

> owner: wagner · priority: p2 · status: done · type: story

**Implementado em:** `Modules/Associacoes/Services/NegativasDosPedidos.php` · `Modules/Associacoes/Entities/NegativaDoPedido.php` · `Modules/Associacoes/Http/Controllers/PortalDocumentosController.php` · `Modules/Associacoes/Http/Controllers/RelatoriosController.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesMotorDocumentosProcessosContratoTest.php` (UC-AMB-50 · UC-ASSOCR-05 · UC-AMDOC-03)

**Entregue (onda C):** registro pela associada (link + PIN) com foto pelo motor de documentos; a associação vê só os números por órgão e etapa. **Falta:** agregado publicado para a rede por adesão e consentimento por finalidade antes de usar o caso num ofício.

Substitui o "conte pelo Instagram" do site: comentário público expõe dado de saúde.

- A associada (link + PIN) ou a pessoa da associação registra a negativa ligada ao pedido (US-ASSOC-012): órgão, cidade, etapa, o que disseram e a negativa por escrito como documento.
- A associação vê os casos dela por órgão e etapa. A visão de rede é só o agregado publicado por adesão (ADR 0463 D2), para levar a ofício, à Secretaria de Saúde, ao Detran ou a deputado.

**DoD:** nada de texto público; anexo pelo motor de documentos; agregado sem nome; consentimento por finalidade antes de usar o caso num ofício. ADR 0463 D2 e D6.

### US-ASSOC-015 · Dossiê, biblioteca de leis, mapeamento e preços VivaFibro — **P1**

> owner: wagner · priority: p1 · status: review · type: story · PR #11766

**Implementado em:** _pendente_ (falta a medida de [W] abaixo). **Código:** `Modules/Associacoes/Http/Controllers/RedePrivadaController.php` · `Modules/Associacoes/Http/Controllers/DossieController.php` · `config/vivafibro.php` · `app/Http/Controllers/UniafibroConteudoController.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php` · `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php`. Verde no run 48050229528 da lane Verticais no main (2026-12-08), sem nenhum teste do Associacoes pulado. **Falta para done (2026-12-08):** conferir em produção as contagens do DoD (221 entidades, 18 leis, 58 tarefas) e o dossiê da AGFESC — é leitura do banco de produção, não teste.

- Dossiê por associação (leis Brasil/UF/cidade, verbas pelo MROSC, documentos, projetos e emendas pelo CNPJ, Interno), Biblioteca de leis (publica no /direitos/leis) e Mapeamento + tarefas importados do Gerente.
- Preços no vivafibro.com.br: ver config/vivafibro.php (Associação e Premium, por faixa de associados ativos); teste grátis e desconto do anual também na config.

**DoD:** dossiê da AGFESC com leis e prazos MROSC certos; 221 entidades, 18 leis e 58 tarefas no sistema; /direitos/leis igual ao de antes.

### US-ASSOC-016 · Associação como empresa própria: dossiê só dela — **P1**

> owner: wagner · priority: p1 · estimate: 16h · status: review · type: story · blocked_by: US-ASSOC-015

**Implementado em:** _pendente_ (falta a medida de [W] abaixo). **Código:** `Modules/Associacoes/Http/Controllers/DossieController.php` · `Modules/Associacoes/Http/Controllers/RedePrivadaController.php` · `Modules/Associacoes/Http/Controllers/AssociacoesController.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesEmpresasContratoTest.php` (UC-ASSOCE-03: na empresa da associação nada da plataforma nem de outra associação; UC-ASSOCE-07: dossiê sem dado de associada) · `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php`. Verde no run 48050229528 da lane Verticais no main (2026-12-08), sem nenhum teste do Associacoes pulado. **Falta para done (2026-12-08):** a nota visual acima de 9,75 do DoD, medida por [W].

- A AGFESC entra na empresa dela e vê só o dossiê dela; não vê outras associações nem a aba Interno.
- Leis vêm da biblioteca central (config `uniafibro.business_leis`).
- O administrador cria a empresa da associação a partir da ficha e liga/desliga o Premium no painel dele; o plano vale na empresa da associação.

**DoD:** visão de rede só por adesão (ADR 0463); nenhum dado de associada sai da empresa dela; telas com nota visual acima de 9,75.

### US-ASSOC-017 · Entrada com a marca VivaFibro — **P1**

> owner: wagner · priority: p1 · estimate: 8h · status: review · type: story · blocked_by: US-ASSOC-016

**Implementado em:** _pendente_ (falta a medida de [W] abaixo). **Código:** `app/Support/Uniafibro/Marca.php` · `app/Support/Uniafibro/Layout.php`

**Testado em:** `tests/Feature/Site/VivaFibroEntradaTest.php` (UC-VFLOG-01/02). Verde no run 48050229528 da lane Verticais no main (2026-12-08), sem nenhum teste do Associacoes pulado. **Falta para done (2026-12-08):** a nota visual acima de 9,75 no computador e no celular, medida por [W].

- O "Entrar" do vivafibro.com.br abre o login VivaFibro; a associação nunca vê a marca oimpresso. Mesma autenticação; só pele e domínio mudam (`Marca::aplicar`).

**DoD:** nota visual acima de 9,75 no computador e no celular.

### US-ASSOC-018 · Cobrança dos planos VivaFibro — **P1**

> owner: wagner · priority: p1 · estimate: 16h · status: done · done_at: 2026-12-08 · type: story · blocked_by: US-ASSOC-016

**Implementado em:** `Modules/Associacoes/Services/CobrancaVivaFibro.php` · `config/vivafibro.php` · `Modules/RecurringBilling/Services/RegistrosDaCobrancaRecorrente.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/VivaFibroVendaContratoTest.php` (C1-01..C1-11: faixa por associados ativos, teste grátis e anual pela config, Pix/boleto pelo webhook sem dado de cartão, fim do teste e atraso caem para só leitura sem apagar dado) · `Modules/Associacoes/Tests/Feature/RegistrosDaCobrancaRecorrenteEquivalenciaTest.php`. Verde no run 48050229528 da lane Verticais no main (2026-12-08), sem nenhum teste do Associacoes pulado.

- Cobrança mensal por associação pela faixa de associados ativos (Pix/boleto), teste grátis e anual com desconto (prazo e multiplicador em config/vivafibro.php), sem fidelidade. Quem vende é a WR Sistemas.
- Inadimplente cai de Premium para sem plano (o dossiê fecha), sem apagar dados.

**DoD:** reusa a cobrança recorrente que o oimpresso já tem; nada de dado de cartão no sistema.

### US-ASSOC-019 · Portal do associado: carteirinha e laudo em 6 etapas — **P2**

> owner: wagner · priority: p2 · estimate: 16h · status: review · type: story · blocked_by: US-ASSOC-013

**Implementado em:** _pendente_ (falta a medida de [W] abaixo). **Código:** `Modules/Associacoes/Services/PedidoDeCarteirinha.php` · `Modules/Associacoes/Http/Controllers/CarteirinhaController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` (C2-03 · UC-AMB-12: laudo nas 6 etapas). Verde no run 48050229528 da lane Verticais no main (2026-12-08), sem nenhum teste do Associacoes pulado. **Falta para done (2026-12-08):** o laudo no modelo da Del. 500/CIB/2026 sai do ServicoSocial (dono, US-ASSOC-010) e a nota visual acima de 9,75 é medida por [W].

- O associado acompanha pedido → documentos → UBS → avaliação → laudo → carteirinha. Piloto AGFESC.

**DoD:** laudo no modelo da Del. 500/CIB/2026 e NT 001/2026 SES/FCEE; nota visual acima de 9,75.

### US-ASSOC-020 · Dossiê do paciente na associação: tela, duas camadas e dados que já existem — **P1**

> owner: wagner · priority: p1 · estimate: 16h · status: planned · type: story
> blocked_by: US-ASSOC-006, US-ASSOC-023

**DoD:** tela "Dossiê do paciente" da associação, feita com o componente `Dossie` da US-ASSOC-023 no perfil "associação" (cabeçalho com etiquetas de situação, abas, visão geral, Exportar PDF, Gerar plano individual); só a associação do associado acessa (escopo por empresa, ADR 0463 D1).
- **Duas camadas:** por padrão a associação vê presença, etapa da carteirinha, direitos e documentos. CID, dor 0–10 e laudo só aparecem depois do aceite do associado, com registro de quem aceitou, quando e o que liberou; revogável (ADR 0463 D6, ADR 0461, ADR 0459). Sem o aceite, os blocos clínicos aparecem fechados com "Pedir autorização ao associado".
- **Atendimentos** (juntado da antiga US-ASSOC-021): próximos 3 agendamentos, presença do trimestre, registro rápido (atendimento, dor 0–10, presença, observação) e gráfico da dor. Presença vem do motor da US-ASSOC-012; dor e observação ficam no LinhaCuidado (ADR 0461) e seguem as duas camadas.
- **Direitos e documentos:** lidos do dossiê da Direitos (US-DIREITOS-003, pronta) e do gerador de documentos (US-DIREITOS-004). Nenhuma tabela nova de direito ou documento na Associações.
- **Carteirinha:** mostra só a etapa em que o associado está, lida da US-ASSOC-010 (lado da associação) e da US-ASSOC-019 (portal do associado). Não duplica as 6 etapas.
- **Aposentadoria** (juntado da antiga US-ASSOC-022): mostra o resultado do simulador da LC 142 da Direitos (US-DIREITOS-005, pronto) e os 4 caminhos com status. Não cria outro simulador.
- Teste: associação B não abre dossiê da associação A; sem aceite, nenhuma resposta da API traz CID, dor ou laudo.
- Protótipo: `prototipo-ui/cowork/Wagner/prototipos/associacoes/DossiePaciente.dc.html` (ADR 0438). No protótipo os blocos clínicos aparecem abertos — é o estado **com** aceite; sem aceite eles nascem fechados.

### US-ASSOC-021 · Atendimentos no dossiê — **P1**

> owner: wagner · priority: p1 · status: cancelled · type: story

- Juntada na US-ASSOC-020 em 2026-12-02 (bloco Atendimentos) e no componente `Dossie` da US-ASSOC-023. Mesma agenda, registro rápido e gráfico; duas US iam gerar duas telas para o mesmo paciente.

### US-ASSOC-022 · Aposentadoria no dossiê pela LC 142/2013 — **P2**

> owner: wagner · priority: p2 · status: cancelled · type: story

- Juntada na US-ASSOC-020 em 2026-12-02. O simulador da LC 142 já existe na Direitos (US-DIREITOS-005, pronto) e o Jurídico já o usa (US-JURIDICO-006); o dossiê só mostra o resultado.

### US-ASSOC-023 · Dossiê de cada profissão: o paciente visto pela equipe clínica — **P1**

> owner: wagner · priority: p1 · estimate: 24h · status: doing · type: story
> blocked_by: US-ASSOC-006

**Andamento (2026-12-08):** fases 1 a 4 no main: #11831 (peças do dossiê no plano de cuidado), #11832 (Medicina e Psicologia), #11837 (Nutrição e Educação física), #11842 (Terapia ocupacional) e #11861 (Serviço social). Falta do DoD, por leitura de código em 2026-12-04: abas com contagem, cabeçalho do paciente com "quem vê", agenda, gráfico e registro rápido no bloco largo, e a nota visual. O dossiê do paciente (`LinhaCuidado/Dossie.tsx`) é o mais distante.

**Meta:** cada profissional abre o paciente e se acha num lugar só — o que é dele, o que a equipe liberou e o que falta — sem caçar em 7 módulos.

**Protótipo aprovado:** canvas "Navegação SAÚDE — proposta" (`https://claude.ai/artifact/EoRavxWfeUpTZFMqeAv9MB`), nota 9,8: o dossiê do paciente e os de Medicina, Psicologia, Nutrição, Educação física, Terapia ocupacional e Serviço social, todos no padrão da tela Dossiê do paciente (US-ASSOC-020). A Fisioterapia usa o mesmo molde. Copiar os `.dc.html` para `prototipo-ui/` antes do código (ADR 0438 D1).

**DoD:**
- Um componente `Dossie` só, para a tela da associação (US-ASSOC-020) e a da equipe clínica: cabeçalho do paciente, abas com contagem, bloco principal largo (agenda, gráfico com a piora em vermelho, registro rápido), trilha de etapas, duas colunas de linhas com selo. Duas telas separadas para o mesmo paciente acabam divergindo.
- Cada profissão entra pelo seu módulo e vê o dossiê com os campos dela no registro rápido (ex.: WPI e SSS na Medicina; dor antes e depois do treino na Educação física; "sigiloso" no Serviço social) e o bloco "O que este dossiê guarda" com a regra do conselho (CFM, CFP, CFN, CONFEF, COFFITO, CRESS).
- O registro sigiloso continua no módulo da profissão (ADR 0461 D4); a linha de cuidado mostra só o que cada um liberou. A associação nunca vê o dossiê clínico; vê o dela, com as duas camadas da US-ASSOC-020.
- Teste: psicóloga não abre o registro da nutrição; profissional fora da equipe do paciente recebe 403; nenhuma resposta traz registro sigiloso de outra profissão.
- Nota visual acima de 9,75 no computador e no celular.

### US-ASSOC-024 · Mensalidade das associadas no financeiro único — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-02 · type: story

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_12_02_000006_add_mensalidade_to_assoc_associacoes.php` · `Modules/Associacoes/Services/MensalidadesDaAssociada.php` · `Modules/Associacoes/Http/Controllers/AssociadasController.php` · `Modules/Associacoes/Http/Controllers/AssociacoesController.php` · `Modules/Associacoes/Entities/Associacao.php` · `Modules/Associacoes/Http/Controllers/MensalidadesController.php` · `Modules/Associacoes/Http/Controllers/GestaoDaAssociacaoController.php` · `Modules/Associacoes/Entities/Lembrete.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Mensalidades.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Lembretes.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Documentos.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PainelDaAssociacao.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesMensalidadeContratoTest.php` (UC-ASSOCI-11..18) · `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php` (UC-ASSOCM-00..06, UC-ASSOCL-00..02, UC-ASSOCD-00..04)

**DoD:** valor e dia da mensalidade na ficha da associação; "Gerar mensalidade" cria ou reaproveita o plano "Mensalidade <associação>" e a assinatura da associada na Cobrança Recorrente e lança o título no Financeiro pela porta CriaTituloAReceber (origem `recurring:<fatura>`, a mesma da Cobrança Recorrente). Cada associação é uma empresa ([W] 2026-12-02, ADR 0470 D0): o título cai no Financeiro da própria empresa, sem centro de custo por associação. Só a mensalidade lança título com `recurringbilling.titulo_no_financeiro` desligada (opção (a)). Situação em dia / atrasada (meses) / sem mensalidade e filtro de inadimplentes; nenhuma tabela financeira nova.

Pedido de [W] em 2026-12-02. ADR 0470. Telas do canvas aprovado (AssocFicha, AssocMensalidades, AssocLembretes, AssocDocumentos, AssocAssociada, CelularMensalidades) feitas: Painel em `/associacoes`, Mensalidades com KPIs e lote (marcar como pago = baixa no Financeiro; suspender = pausa na Cobrança Recorrente), Lembretes (config gravada), página da associada com abas. Falta: envio da 2ª via e dos lembretes (sem canal — o envio fica desligado e a tela avisa).

**Pagar pela área (2026-12-08):** o link PIX do portal que faltava saiu pelo link de pagamento do Financeiro (US-FIN-081): "Pagar a mensalidade" gera o link da mensalidade em aberto mais antiga e abre a página de Pix ou boleto, só com `financeiro.link_pagamento.enabled` ligado. **Implementado em:** `Modules/Associacoes/Http/Controllers/PortalAssociadaController.php` (`pagarMensalidade`) · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx`. **Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoPagarMensalidadeContratoTest.php` (UC-AMB-75/76).

### US-ASSOC-025 · Assembleias da associação — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-02 · type: story

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_12_02_000007_create_assoc_assembleias_tables.php` · `Modules/Associacoes/Entities/Assembleia.php` · `Modules/Associacoes/Entities/PresencaAssembleia.php` · `Modules/Associacoes/Services/AssembleiasDaAssociacao.php` · `Modules/Associacoes/Http/Controllers/AssembleiasController.php` · `Modules/Associacoes/Resources/views/pdf/ata-assembleia.blade.php` · `Modules/Associacoes/Entities/ConfirmacaoAssembleia.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias.tsx` · `Modules/Associacoes/Http/Controllers/PortalAssociadaController.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesAssembleiasContratoTest.php` (UC-ASSOCG-00..08) · `Modules/Associacoes/Tests/Feature/AssociacoesGestaoTelasContratoTest.php` (UC-ASSOCG-09..10)

**DoD:** lista da empresa em `/associacoes/assembleias`, sem escolher associação (ADR 0470 D0); convocar (ordinária/extraordinária, data, local, pauta, edital); presença entre as associadas ativas da associação; quórum presentes/ativas; registrar realizada ou cancelada; ata em PDF (DomPDF) guardada como documento `ata_assembleia` da associação; só a empresa da sessão; nome visível D5 mantido só na empresa legada com várias fichas.

Pedido de [W] em 2026-12-02. ADR 0470. Telas do canvas aprovado (AssocAssembleias, AssocConvocar, AssocAta, PortalAssociada) feitas: deliberações por item na ata, "Vou participar" no portal. Falta: ler os nomes da ata por IA (a diretoria é confirmada à mão) e o quórum mínimo por estatuto (a tela sugere metade + 1).
### US-ASSOC-027 · Portal do associado no app e no navegador (C2 · Comercialização) — **P1**

> owner: wagner · priority: p1 · estimate: 16h · status: done · done_at: 2026-12-08 · type: story
> blocked_by: US-ASSOC-005, US-ASSOC-019, US-ASSOC-020

**Implementado em:** `Modules/Associacoes/Http/Controllers/PortalAssociadaController.php` · `Modules/Associacoes/Services/PortalDoAssociado.php` · `Modules/Associacoes/Services/CarteirinhaConferivel.php` · `Modules/Associacoes/Http/Controllers/ConferirCarteirinhaController.php` · `Modules/Associacoes/Services/AvisosDoAssociado.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` (C2-01..C2-06 · UC-AMB-10..15) · `e2e/portal-associada/associado-c2.spec.ts` (C2-07) · `Modules/Associacoes/Tests/Feature/AssociadoJornadaCompletaContratoTest.php`. Verde no run 48050229528 da lane Verticais no main (2026-12-08), sem nenhum teste do Associacoes pulado. Fica fora deste repositório só o `/associacoes/m/` no intent-filter do app da Play ([RUNBOOK](RUNBOOK-portal-associado.md)).

**Meta:** o associado (gratuito, entra pela associação) abre a área dele no app ou no navegador e acha num lugar só a carteirinha, o andamento do laudo, os direitos e os documentos, e decide o que autoriza. É o PR C2 da aba "Comercialização" do plano (lista fechada C2-01..C2-07).

**DoD:**
- Mesma área da US-ASSOC-005 (`/associacoes/m/{token}`, link + PIN, 5 erros travam 30 min): nada de segundo portal. Depois do PIN, quatro blocos novos lidos do que já existe:
  - **Carteirinha digital** com QR. O QR leva um código assinado (HMAC próprio, `CarteirinhaConferivel`), não dado pessoal; abre `/associacoes/carteirinha/{codigo}` (também no site vivafibro.com.br). De fora mostra só "confere", a associação, as iniciais, o número e desde quando; logada na empresa da associação, a associação vê o nome completo. Associado desligado ou empresa sem o pacote: "não confere" na hora. Não substitui a CIPF da FCEE.
  - **Laudo nas 6 etapas** (o pedido da carteirinha da US-ASSOC-019, que a associação marca) e o **laudo da equipe** (ServicoSocial, dono): situação e quais profissões assinaram a sua parte. Nunca o texto de seção, a conclusão, `dados_modulo` nem nota privada de profissão.
  - **Guia de direitos** do Modules/Direitos (`GuiaDireitos`, o mesmo do site) e as leis da cidade (biblioteca central). Informativo, sem promessa de resultado.
  - **Documentos** que ele leva para a carteirinha, com entregue/falta pela etapa.
- **Autorizações** que ele mesmo dá e retira (WhatsApp, dossiê de saúde) com efeito imediato: retirada a de saúde, CID, dor e laudo somem do dossiê da associação no request seguinte. A filiação (`associada`) continua só pela associação (ADR 0451 D5). O site também aceita "Autorizar" (antes só retirava).
- **Avisos por WhatsApp** (prazos do Direitos — perícia amanhã e prazo de recurso perto do fim —, consultas de amanhã e etapa nova da carteirinha) só com o aceite `whatsapp` vigente, pelo contrato `AvisaClienteWhatsapp` do Modules/Whatsapp, um aviso por evento (`assoc_avisos`). Desligado por padrão (`associacoes.avisos.ligado`); ligar é decisão de [W]. Varredura diária `associacoes:avisos-whatsapp`.
- **App (TWA):** a rota já responde no domínio do site. Falta, fora deste repositório, o `/associacoes/m/` e o `/associacoes/carteirinha/` no intent-filter do app da Play — passo no [RUNBOOK](RUNBOOK-portal-associado.md).
- **Testes (lista fechada):** C2-01..C2-06 em `Modules/Associacoes/Tests/Feature/AssociadoPortalC2ContratoTest.php` (tenant 98 × 99, WhatsApp sempre dublê) e C2-07 em `e2e/portal-associada/associado-c2.spec.ts` (celular). Casos UC-AMB-10..16 em `Membro.casos.md`.
- **PR U2 ([ADR 0479](../../decisions/0479-usabilidade-tres-publicos-espaco-clinica-busca-plataforma.md), proposta):** depois do PIN o app começa pelo "Hoje" (o que fazer agora) e tem a barra inferior Hoje · Meu laudo · Meus direitos · Documentos · Carteirinha (carteirinha e etapa do laudo a 1 toque); o avatar leva à "Minha conta"; o topo mostra a associação da pessoa (não mais um nome fixo); letra ≥ 16 px e toque ≥ 44 px. Busca de pessoas no espaço da associação (`AssociadosNaBusca`) leva à ficha única. O menu do espaço da associação passa a 6 itens (Documentos e Mensalidades nas abas de "Associação"; o Jurídico entra por Direitos). Testes: `e2e/u2/usabilidade-u2.spec.ts` (U2-01, U2-03, U2-07, U2-08) e `Modules/Clinica/Tests/Feature/UsabilidadeU2ContratoTest.php` (U2-01, U2-02). Casos UC-AMB-18..19.

### US-ASSOC-033 · Vender sozinho: cadastro, cobrança, contratos e segurança (PR C1) — **P1**

> owner: wagner · priority: p1 · status: done · type: story · ADR 0476 · ADR 0473

- Cadastro no vivafibro.com.br (`/cadastro/vivafibro`) cria a empresa da associação pelo `EmpresaDaAssociacao`, com o pacote do plano e teste grátis (prazo em config/vivafibro.php), sem cartão.
- Planos da tabela aprovada (só em `config/vivafibro.php`), faixa por associados ativos que muda no ciclo seguinte, anual com desconto (multiplicador em config/vivafibro.php), sem fidelidade; Pix/boleto pelo PaymentGateway e RecurringBilling, NFS-e a cada pagamento.
- Proteção do paciente nunca para: retirar autorização LGPD (associação) e autorização dada ao advogado (`juridico.autorizacoes.revogar`) passam em só leitura.
- Fim do teste ou inadimplência: **ver o prontuário, registrar atendimento, anexar exames, ajustar o plano de cuidado, emitir e assinar documento clínico e agendar/desmarcar/marcar o atendimento na agenda nunca param; cadastros, financeiro e configurações param em só leitura** (403 com aviso; em visita Inertia, volta à tela com o aviso). Regra do dono: cobrança nunca bloqueia o prontuário — a escrita clínica (prontuário, evolução, registro, laudo, SOAP, adendo, plano) de Fisio, Medicina, Nutrição, Psicologia, Serviço Social, Terapia Ocupacional, Educação Física e DiagnosticoFibro, a emissão e a assinatura de documento clínico, anexar exame, registrar atendimento na Clínica, ajustar metas e plano de cuidado (LinhaCuidado), e agendar, desmarcar e marcar o atendimento na agenda continuam gravando; cadastros, financeiro e configurações param.
- Aceite versionado de termos, privacidade e contrato de operador; RIPD publicado.
- Texto clínico cifrado em repouso; backup com teste de restauração no RUNBOOK; acesso do superadmin a outra empresa registrado no painel de acessos.

**DoD:** C1-01..C1-12 verdes (lista fechada da aba "Comercialização"); nenhum valor fora da tabela; cobrança e NFS-e só em sandbox nos testes.

**Implementado em:** `Modules/Associacoes/Services/CadastroVivaFibro.php` · `Modules/Associacoes/Services/CobrancaVivaFibro.php` · `Modules/Associacoes/Listeners/EmitirNfseDaMensalidadeVivaFibro.php` · `app/Http/Middleware/SomenteLeituraSemAssinatura.php` · `resources/js/Pages/Site/CadastroVivaFibro.tsx` · teste `Modules/Associacoes/Tests/Feature/VivaFibroVendaContratoTest.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/VivaFibroVendaContratoTest.php` · `tests/Feature/VivaFibro/DadoClinicoCifradoContratoTest.php` · `tests/Feature/VivaFibro/AcessoDaPlataformaContratoTest.php` · `e2e/vivafibro-cadastro.spec.ts`

### US-ASSOC-031 · Dossiê da entidade antes de ser cliente — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-03 · type: story

**Implementado em:** `Modules/Associacoes/Services/DossieDaEntidade.php` · `Modules/Associacoes/Http/Controllers/EntidadeDossieController.php` · `Modules/Associacoes/Routes/web.php` · `Modules/Associacoes/Resources/views/pdf/dossie-entidade.blade.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/EntidadeDossie.tsx` · `resources/js/Components/shared/Dossie.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesDossieDaEntidadeContratoTest.php` (UC-ENTDOS-00..07)

**DoD:** `/associacoes/mapa/{id}/dossie` (rota `associacoes.mapa.dossie`) e `/associacoes/mapa/{id}/dossie.pdf` (DomPDF, A4) mostram, para uma entidade do mapeamento (`assoc_mapa`) que ainda não é cliente, o mesmo Dossiê das associações — peças comuns de `@/Components/shared/Dossie`, cada bloco com a origem do dado, "Levar para a conversa" (copia um resumo em texto) e "Baixar PDF (A4)". Blocos: Prontidão (catálogo de oportunidades × documentos anexados; prazos do MROSC, Lei 13.019/2014 art. 33, V, a: 1 ano Municípios, 2 DF, 3 Estados e União, com "a partir de dd/mm/aaaa"), Documentos e liderança, Oportunidades mapeadas (contagem = itens anotados), Pesquisa de nível (lê `interno.pesquisa`, armazenamento da ADR 0477; sem pesquisa, vazio), Contatos (histórico e próximo passo) e Leis que se aplicam (`BibliotecaDeLeis`). O `DossieDaEntidade` é puro e tolera `publico`/`interno` ausentes ou quebrados. Só o superadmin; linha de outra empresa responde 404 (ADR 0093). Quando já existe ficha com o mesmo CNPJ, aponta para o dossiê da associação.

Pedido de [W] em 2026-12-03 (lote 2, parte B). Protótipo PlatEntidadeDossie. Falta: o link "Dossiê" na ficha da entidade (lote 2, parte A).
### US-ASSOC-032 · Gestão da associação — dossiê, vazios, convocação e regra da mensalidade completa — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-03 · type: story

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_12_03_000201_add_gestao_completa_to_assoc.php` · `Modules/Associacoes/Entities/Associacao.php` · `Modules/Associacoes/Entities/Assembleia.php` · `Modules/Associacoes/Services/MensalidadesDaAssociada.php` · `Modules/Associacoes/Services/AssembleiasDaAssociacao.php` · `Modules/Associacoes/Http/Controllers/DossieController.php` · `Modules/Associacoes/Http/Controllers/GestaoDaAssociacaoController.php` · `Modules/Associacoes/Http/Controllers/PainelController.php` · `Modules/Associacoes/Http/Controllers/MensalidadesController.php` · `Modules/Associacoes/Http/Controllers/AssociadasController.php` · `Modules/Associacoes/Http/Controllers/AssembleiasController.php` · `Modules/Associacoes/Http/Controllers/PortalAssociadaController.php` · `resources/js/Components/shared/Dossie.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Dossie.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/VaziosDaGestao.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PainelDaAssociacao.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Mensalidades.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Assembleias.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Documentos.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Lembretes.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx` · `Modules/Associacoes/Services/GerenteNoDossie.php` (dados do Gerente no dossiê, lote 2 parte D)

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesGestaoCompletaContratoTest.php` (UC-ASSOCX-00..02, UC-ASSOCD-05..06, UC-ASSOCM-07..08, UC-ASSOCI-19..20, UC-ASSOCG-11..13, UC-ASSOCL-03, UC-AMB-10) · `tests/Unit/Associacoes/DossieDaRedeTest.php` (UC-DOSSIE-01) · `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` (UC-ASSOCX-03..04)

**DoD:** (1) dossiê da associação no visual aprovado (canvas AssocDossie): cabeçalho com etiquetas, faixa "Para que serve" e seis blocos com a origem do dado (Prontidão, Documentos e diretoria, Projetos e emendas, Finanças, Assembleias, Leis), feitos com o componente `Dossie` comum da US-ASSOC-023 (só ganhou `tranca` opcional e `origem` no cartão, compatíveis); PDF A4 pela impressão do navegador. (2) Telas vazias e de erro (canvas AssocVazios) em Painel, Associadas, Mensalidades, Assembleias, Documentos, Lembretes e portal: primeira vez com o próximo passo, busca/filtro sem resultado com limpar, sem permissão ("Esta área é da diretoria"), sem conta bancária e sem quórum. (3) Convocação (canvas AssocConvocar) com "Avisar as associadas por WhatsApp" — só monta a mensagem e o link wa.me para copiar/abrir; a tela diz que o envio automático não existe — e "Mostrar no portal da associada" (desligado, a assembleia some do portal e o "Vou participar" dá 404). (4) Regra da mensalidade (canvas AssocFicha) com "Conta que recebe" (conta do Financeiro da própria empresa; o "Marcar como pago" baixa nela, e volta para a primeira conta se ela for apagada) e "Gerar para novas associadas" (o cadastro já cria a assinatura; se o Financeiro recusar, o cadastro fica e a tela avisa). (5) Correção do MROSC no dossiê pela Lei 13.019, art. 33, V, a: Município 1 ano, Distrito Federal 2, Estado e União 3 (o Estado estava com 2).

Parte D (2026-12-03, pedido de [W] "importe o gerente de associações e as leis e todos os dados para o dossiê das associações"): com a ficha ligada ao mapeamento (`assoc_mapa.associacao_id`), o dossiê mostra os blocos do Gerente com a origem "Gerente de Associações (plataforma)" — a associação vê liderança, oportunidades e pesquisa de nível (esta só se o diagnóstico não foi recusado na ativação); contatos, prioridade, decisão e `obs`/`obsContato` só o superadmin. Na empresa da associação, a linha do mapa é lida pela ficha da plataforma vinculada (`empresa_id`, `withoutGlobalScopes` com `// SUPERADMIN:`), nunca outra.

Pedido de [W] em 2026-12-03 (lote 2, parte C). ADR 0470 — a seção de consequências dela não muda (append-only); o registro desta entrega fica aqui. Migration aditiva `2026_12_03_000201` (colunas com padrão; assembleias antigas continuam no portal). Falta: "Compartilhar com parceiro" do canvas (precisa de link público do dossiê), "Importar planilha" no vazio de Associadas (não há importador de associadas), "Abrir 2ª chamada" (a ata já registra as duas chamadas) e o envio automático do WhatsApp (sem canal ligado).
### US-ASSOC-030 · Plataforma · Entidades: prioridade de contato, pesquisa de nível e ativação — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-03 · type: story

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_12_03_000101_add_ativacao_to_assoc_mapa.php` · `Modules/Associacoes/Services/PrioridadeDaEntidade.php` · `Modules/Associacoes/Services/AlcanceMrosc.php` · `Modules/Associacoes/Services/PesquisaDeNivel.php` · `Modules/Associacoes/Services/EntidadesDaPlataforma.php` · `Modules/Associacoes/Services/AtivarEntidade.php` · `Modules/Associacoes/Services/ImportarPesquisaSc.php` · `Modules/Associacoes/Services/ImportarGerente.php` · `Modules/Associacoes/Console/ImportarPesquisaScCommand.php` · `Modules/Associacoes/Http/Controllers/RedePrivadaController.php` · `Modules/Associacoes/Http/Controllers/DataController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Mapa.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Entidade.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/entidades.ts` · `Modules/Associacoes/Services/CompletarDossies.php` · `Modules/Associacoes/Console/CompletarDossiesCommand.php` (migração do Gerente, lote 2 parte D)

**Testado em:** `Modules/Associacoes/Tests/Feature/EntidadesDaPlataformaContratoTest.php` (UC-ENT-00..07, UC-MAPA-04..06) · `Modules/Associacoes/Tests/Feature/PrioridadeDaEntidadeTest.php` (UC-MAPA-02..03, UC-ENT-04) · `Modules/Associacoes/Tests/Feature/CompletarDossiesContratoTest.php` (UC-ENT-08..12)

**DoD:** as 221 entidades de `assoc_mapa` (empresa da plataforma) em `/associacoes/mapa`, só superadmin, com coluna e ordenação por prioridade (SC +4, PR/RS +2; CNPJ +2; ≥ 1 ano +1, ≥ 3 anos +1; liderança +1; respondeu +4 ou enviada +1; homens +1; verificação +1) e fora da fila não-associações, núcleos, federação, as já na plataforma e as descartadas/"não contatar". Ficha `/associacoes/mapa/{id}` editável (dados, contatos e histórico, próximo passo, oportunidades, documentos por link), aba Pesquisa de nível (9 itens do nível 1, "Nível N · X de 9", data; MROSC art. 33 V a: 1 ano Município, 2 DF, 3 Estados e União, "pode pedir a partir de dd/mm/aaaa") e "Ativar como cliente" pelo `EmpresaDaAssociacao`, com confirmação e idempotente. Comando `associacoes:importar-pesquisa-sc {arquivo.csv}` (dry-run por padrão; grava com `--aplicar`). Tudo no `interno` no formato que o Dossiê da entidade lê; reimportar o Gerente não apaga.

Parte D (2026-12-03): `associacoes:completar-dossies {--business=1} {--aplicar}` — simulação por padrão, idempotente — normaliza o `interno` legado do Gerente (dataContato/canal/obsContato/contato → `contatos[]` com `por: 'gerente (importado)'`; recursos → `oportunidades[]` em andamento; utilPublica/sigef → `pesquisa.utilidade_publica`/`cadastro_estadual`; temHomens → `publico.homens`) sem apagar as chaves legadas, liga as fichas de `assoc_associacoes` ao mapa (CNPJ; sem CNPJ, sigla + UF) e relata as leis por entidade e as UFs/cidades sem lei. O import da pesquisa aceita "Próximo passo" e "Presidente / contato" e ignora as colunas calculadas do MROSC.

Pedido de [W] em 2026-12-02/03 (Lote 2, parte A). ADR 0477. Telas do canvas aprovado (PlatEntidades, PlatEntidadeFicha, PlatEntidadePesquisa, PlatEntidadeAtivar). Falta: pesos editáveis pela tela, upload de documento (hoje link) e envio do e-mail de convite (a presidente cria a senha pelo "Esqueci minha senha").

### US-ASSOC-028 · Experiência da associação: espaço, Início, primeiro uso, importar e ficha única (PR U1) — **P0**

> owner: claude · priority: p0 · status: done · done_at: 2026-12-03 · type: story

**Implementado em:** `config/espacos.php` · `app/Services/Espaco/EspacoDaEmpresa.php` · `app/Http/Middleware/RespeitaEspacoDaEmpresa.php` · `app/Services/ShellMenuBuilder.php` · `Modules/Associacoes/Services/InicioDaAssociacao.php` · `Modules/Associacoes/Services/ImportarAssociados.php` · `Modules/Associacoes/Services/FichaDoAssociado.php` · `Modules/Associacoes/Http/Controllers/InicioController.php` · `Modules/Associacoes/Http/Controllers/ImportarAssociadosController.php` · `Modules/Associacoes/Http/Controllers/PacienteDossieController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Inicio.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Importar.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.tsx` · `resources/js/Components/shared/LinkDoPaciente.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/EspacoDaAssociacaoU1ContratoTest.php` (U1-01..04, U1-06, U1-07) · `tests/js/u1-espaco-associacao.test.tsx` · `e2e/associacao/espaco-associacao.spec.ts` (U1-01..10: celular 390 px, cronômetro, axe, grade)

**DoD:** (lista fechada U1-01..U1-10, aba "Comercialização" do plano) a empresa com a flag `espaco_associacao` no pacote vê só Início, Associados, Saúde, Direitos, Jurídico, Captação, Documentos e Financeiro (desde o U2 · ADR 0479: Início, Associados, Saúde, Direitos, Captação e Associação — até 6 itens; Documentos e Mensalidades nas abas de Associação; o Jurídico entra por Direitos), e não abre Vendas, Fiscal, Estoque nem Produção nem pelo endereço (U1-01 · ADR 0475); o Início traz associados ativos, laudos por etapa, prazos de direitos da semana, pendências da diretoria e próximos encontros, e cada número abre a lista filtrada (U1-02); os 4 primeiros passos marcam sozinhos (U1-03); importar 200 associados de planilha em < 1 min com os duplicados na prévia e o aceite pendente (U1-04); cadastro à mão em até 3 telas e 60 s (U1-05); ficha única com 6 abas, cada uma com a permissão do módulo e a autorização da pessoa, aberta também por Pacientes e Linha de cuidado (U1-06); nenhuma tela vazia sem próximo passo e botão (U1-07); 390 px sem rolagem lateral e toque de 44 px (U1-08); axe sem violação séria nos dois temas (U1-09); grade de telas revisada com nota ≥ 9,75 (U1-10). Linguagem neutra ("Associados") e sem jargão.

Pedido de [W] em 2026-12-02 (avaliação 6/10 → meta 9,75). Fica para depois (achados do cadastro real de 02/12): campo do "outro pedido" e situação inicial com número do benefício no Direitos, profissional externo na equipe do plano e mensagens de validação com rótulo humano em todo o sistema.

### US-ASSOC-029 · Meus profissionais: o associado convida e decide o que cada um vê — **P0**

> owner: wagner · priority: p0 · status: done · type: story · ADR 0474 · PR C4 (C4-01, C4-04, C4-05, C4-08, C4-11)

**Implementado em:** `Modules/Associacoes/Http/Controllers/PortalProfissionaisController.php` · `Modules/Associacoes/Http/Controllers/ProfissionaisDoAssociadoController.php` · `Modules/Associacoes/Services/FonteDoAssociado.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais.tsx` · verificado@99cf2da (2026-12-03)

**Testado em:** `Modules/Clinica/Tests/Feature/ClinicaConviteContratoTest.php` · `Modules/Clinica/Tests/Feature/ClinicaCompartilhamentoContratoTest.php` · `Modules/Clinica/Tests/Feature/ClinicaFluxoIndicacaoContratoTest.php`

**Meta:** o associado indica o profissional que cuida dele, escolhe o que cada um vê e tira na hora.

**DoD:** na área do associado (mesmo link + PIN), "Meus profissionais" convida por WhatsApp ou e-mail com as
4 permissões, mostra a etapa de cada profissional, as chaves das permissões, "Retirar o acesso" e "Quem abriu
o quê"; o Associacoes entrega ao NucleoPaciente só etapas e documentos (`FonteDoAssociado`, FHIR); a ficha da
associação vê só o fato do que o profissional escreveu no plano. Casos:
`Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MeusProfissionais.casos.md` (UC-AMPROF-01..06).

### US-ASSOC-034 · Cadastro em 30 segundos pelo link e QR da associação (PR E1) — **P0**

> owner: wagner · priority: p0 · status: done · type: story · fase: Encantar e vender · ADR 0478

**Implementado em:** `Modules/Associacoes/Services/CadastroPeloLink.php` · `Modules/Associacoes/Jobs/ProcessarCadastroPeloLink.php` · `Modules/Associacoes/Database/Migrations/2026_12_03_100002_create_assoc_cadastros_pendentes.php` · `app/Contracts/Atendimento/AvisaClienteWhatsappSigiloso.php` · `app/Services/Pessoa/CelularDoContato.php` · `Modules/Associacoes/Services/EtapaDoLaudoDaAssociada.php` · `Modules/Associacoes/Http/Controllers/CadastroPeloLinkController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Cadastro.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/CadastroPeloLink.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/CadastroPeloLinkE1ContratoTest.php` (UC-ACAD-01..06, UC-ACQ-01..02, UC-FPRP-04) · `e2e/vivafibro-e1-encantar.spec.ts` (E1-01)

**Objetivo:** a pessoa aponta o celular para o QR da associação e chega ao "Recebemos" em até 30 s; confirma pelo WhatsApp do número com o PIN, marcando os aceites, vira associada e recebe o acesso à área; a mesma pessoa não vira dois contatos e associação, clínica e direitos leem a mesma ficha.

**DoD:**
- E1-01 · `Associacoes/Public/Cadastro` (UC-ACAD-01..04) e cartaz `Associacoes/CadastroPeloLink` (UC-ACQ-01..02); E2E no celular com cronômetro ≤ 30 s até o "Recebemos". Número novo também passa pela confirmação: o POST não cria contato — grava o pedido pendente com nome, cidade e celular cifrados e manda o link pelo `EnviaConviteWhatsappSigiloso`; contato (com o nome do pedido confirmado), associada e aceites nascem na confirmação com o PIN; 5 por hora por IP e 100 por dia por associação (UC-ACAD-02).
- E1-02 · `App\Services\Pessoa\CelularDoContato` (UC-ACAD-05..06): uma pessoa, um contato — o cadastro acha o contato que já existe pelo celular e não cria outro (a ficha única do associado é a `FichaDoAssociado` do U1); o celular é comparado como número nacional (sem DDI 55, com/sem nono dígito). Privacidade (LGPD): o POST só valida e enfileira `ProcessarCadastroPeloLink` (payload cifrado) e responde sempre o mesmo ("Recebemos…", situação `recebido` + o primeiro nome digitado) para celular novo, ficha existente ou associada antiga — sem PIN, link, nome da ficha ou "já faz parte" na tela, nas props, no status ou no tempo. O link + PIN vão só pelo `AvisaClienteWhatsappSigiloso` para o número da ficha (a conversa gravada guarda "PIN ••••"); 1 emissão a cada 10 min e 3 por dia por empresa + número, sem reemitir link vivo recente; sem canal, nada é emitido (associada antiga: a associação entrega pelo botão "Área"; pedido novo: fica pendente e a associação cadastra pela tela de associadas). Quem ainda não é associada — número novo ou ficha que já existe — vira pedido pendente (`assoc_cadastros_pendentes`) e recebe o link `/associacoes/confirmar/{token}` + PIN no WhatsApp do número; o POST não cria associada, não grava aceite e não completa ficha existente; a associada e os aceites (marcados pela dona) nascem só na confirmação com o PIN (5 erros travam 30 min; na 3ª trava o pedido deixa de valer; vence em 48 h). Limite, busca e criação sob lock por empresa + número canônico.
- E1-07 · `EtapaDoLaudoDaAssociada` implementa `App\Contracts\Saude\EtapaDoLaudo` (pedido da carteirinha só avança).

### US-ASSOC-035 · Atividades da associação e relatório de atividades em PDF — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-03 · type: story · canvas AssocAtividades + AssocRelatorioAtividades

**Implementado em:** `Modules/Associacoes/Database/Migrations/2026_12_03_200001_create_assoc_atividades_table.php` · `Modules/Associacoes/Entities/Atividade.php` · `Modules/Associacoes/Services/AtividadesDaAssociacao.php` · `Modules/Associacoes/Http/Controllers/AtividadesController.php` · `Modules/Associacoes/Resources/views/pdf/relatorio-atividades.blade.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Atividades.tsx` · `Modules/Associacoes/Http/Controllers/DataController.php` (aba Atividades)

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesAtividadesContratoTest.php` (UC-ASSOCA-00..07)

**DoD:** `/associacoes/atividades` lista as atividades do ano (data, atividade, tipo, responsável, projeto ligado, presentes, comprovação) com resumo, aviso das sem lista e agrupamento por projeto; registrar/editar exige `associacoes.editar`; projeto ligado só da Captação da mesma empresa; a lista de presença assinada vira documento `lista_presenca` da associação (trocar tira a anterior com motivo); "Gerar relatório de atividades" abre o PDF A4 do ano no mesmo gerador DomPDF da ata e, guardado, vira documento `relatorio_anual` (um por ano). Só números e nomes de atividade: nada de saúde e nenhuma lista nominal. Pedido de [W] (painel "O que já foi aplicado", 03/12/2026). Falta: registro fotográfico por upload (o canvas mostra fotos) e a lista nominal de presentes.

### US-ASSOC-036 · Relatórios da associação — **P2**

> owner: claude · priority: p2 · status: done · done_at: 2026-12-03 · type: story · canvas AssocRelatorios

**Implementado em:** `Modules/Associacoes/Http/Controllers/RelatoriosController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Relatorios.tsx` · `Modules/Associacoes/Http/Controllers/DataController.php` (aba Relatórios)

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesAtividadesContratoTest.php` (UC-ASSOCR-00..04)

**DoD:** `/associacoes/relatorios` conta associadas ativas, em dia, assembleias e atividades do ano e aponta para o relatório que cada tela já gera (associadas, planilha da inadimplência, PDF das atividades, assembleias e atas, prestação de contas da Captação quando instalada), com "Antes do relatório do ano" (associadas, documentos, atas, listas de presença). Só agregação de dado existente: nenhum valor calculado, nenhum nome de associada, nenhum dado de saúde. Falta: "Gerar relatório anual" consolidado e "Histórico de envios" do canvas.

### US-ASSOC-037 · Ficha da associada: documentos da carteirinha e mensalidade na forma do canvas — **P2**

> owner: claude · priority: p2 · status: done · done_at: 2026-12-03 · type: story · canvas AssocAssociadaDocs + AssocAssociada

**Implementado em:** `Modules/Associacoes/Services/PedidoDeCarteirinha.php` (validade + `pedidoDeDocumentos`; vieram do antigo DossieDoPaciente do Associacoes, apagado pela ADR 0485 D2) · `Modules/Associacoes/Http/Controllers/PacienteDossieController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Paciente.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacoesFichaDocumentosContratoTest.php` (UC-PACDOC-01..03, UC-PACMEN-01)

**DoD:** a aba Documentos da ficha mostra os documentos da carteirinha que antes só apareciam no portal, em tabela com situação e validade, "N de 4 enviados" e "Pedir documentos que faltam" (mensagem e link wa.me prontos só com WhatsApp autorizado pela associada; o sistema não envia). O cartão da mensalidade ganhou a forma do canvas (tabela Vencimento · Valor · Situação, nota da baixa no Financeiro, Pedir 2ª via, Ver no Financeiro, Marcar como pago, Suspender) sem nenhum cálculo novo: a prop segue a do `MensalidadesDaAssociada`. Falta: a aba "Mensalidade" separada do canvas (a e2e `espaco-associacao.spec.ts` fixa 6 abas; mexer nela é fora deste lote) e as colunas Origem / Enviado em (o pedido da carteirinha não guarda data por documento).

### US-ASSOC-038 · Minha aposentadoria: quanto tempo falta pela LC 142, sobre o extrato do CNIS — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-04 · type: story · protótipo AppAssociado (telas aposentadoria e aposSemCnis) · ADR 0486 D3

**Implementado em:** `Modules/Associacoes/Services/MinhaAposentadoria.php` · `Modules/Associacoes/Http/Controllers/PortalAposentadoriaController.php` · `Modules/Associacoes/Entities/Aposentadoria.php` (assoc_aposentadoria) · `Modules/Juridico/Services/SimulacaoDoCaso.php` (`simularDesde`) · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/MinhaAposentadoria.tsx` · atalho na Carteira de `Membro.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoAposentadoriaContratoTest.php` (UC-AMAPOS-01..06) · `Modules/Juridico/Tests/Feature/JuridicoSimulacaoDesdeContratoTest.php`

**DoD:** na área do associado (link + PIN), "Minha aposentadoria" pede o extrato do CNIS em PDF com os 3 passos do Meu INSS, lê os vínculos no servidor (LeitorCnis do Juridico, que passou a ler o layout em blocos do PDF real do Meu INSS — conferido em 2026-12-04 com um extrato real de 14 relações, todas lidas; o PDF não fica; vínculo antigo aberto sem remuneração conta só o dia de início), pergunta mulher ou homem, nascimento e desde quando tem a deficiência (mês e ano), e mostra o tempo registrado, com e sem deficiência, e quanto falta nos 3 graus e pela idade, pela regra do SimuladorLc142, com o selo "Estimativa". Troca o extrato, altera a data e apaga tudo. A associação não vê. Fora: valor do benefício, grau, conversão entre graus (advogado) e o botão "Falar com o advogado" (a área ainda não tem o contato do advogado).

### US-ASSOC-039 · Hoje com o diário do dia, perguntas opcionais e dia de crise — **P1**

> owner: wagner · priority: p1 · status: done · done_at: 2026-12-05 · type: story · protótipo AppAssociado (telas hoje, mais e crise)

**DoD:** o Hoje registra a dor em até 30 segundos, com perguntas opcionais uma por vez e "Estou em crise" em um toque, reaproveitando o check-in do portal da Fisio; as pendências da associação ficam num aviso abaixo. Casos UC-AAHOJE, UC-AAMAIS e UC-AACRISE em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md). Fora: "Avisar alguém de confiança" (ADR 0487 item 7).

**Implementado em:** `Modules/NucleoPaciente/Database/Migrations/2026_12_05_100001_create_np_diario.php` · `Modules/NucleoPaciente/Entities/DiarioDoDia.php` · `Modules/NucleoPaciente/Services/Portal/DiarioDoApp.php` · `Modules/NucleoPaciente/Http/Controllers/App/HojeDoAppController.php` · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/_components/Hoje.tsx` · `Modules/Associacoes/Services/Portal/CartaoDaAssociacao.php` (pendências) · teste `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` (UC-AMB-24..27) — onda A. O diário mora no núcleo (`np_diario`), não em `fisio_checkins`: o check-in da Fisio exige ficha, programa e grava no prontuário; o daqui vale para quem não tem clínica. A tela reaproveita o desenho do check-in (escala 0–10 com âncoras, botões de 48 px), não o componente. UC-AACRISE-03 (a equipe vê a crise) sai pela permissão "Diário e remédios" (US-ASSOC-047).

**Testado em:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` (UC-AMB-24..27)

### US-ASSOC-040 · Meus exercícios do fisioterapeuta — **P1**

> owner: claude · priority: p1 · status: done · type: story · protótipo AppAssociado (tela exercicios · ADR 0447 e 0487)

**Implementado em:** `Modules/NucleoPaciente/Http/Controllers/App/SaudeDoAppController.php` (`exercicios`) · `Modules/NucleoPaciente/Contracts/FonteDeSaudeDoApp.php` · `Modules/Fisio/Services/Portal/SaudeDaFisioterapia.php` · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Exercicios.tsx` (rota `/paciente/{token}/saude/exercicios`)

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` (UC-AMB-40, UC-AMB-48)

**Falta:** a câmera que conta repetições no aparelho — não existe contador no Fisio nem no app (só o consentimento `camera`); fica no backlog do `Membro.casos.md`. A entrada pela barra do app é da onda A.

**DoD:** o associado vê o programa prescrito, com versão leve em dia ruim e câmera que só conta repetições; sem IA que monte ou corrija treino até a notificação à Anvisa. Casos UC-AAEXE em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md).

**Fica em backlog (casos `[BACKLOG]` em Membro.casos.md, não nesta US entregue):** a câmera que conta repetições (não existe contador no Fisio nem no app — peça nova, ADR 0447).

### US-ASSOC-041 · Documentos pela foto e Meus remédios — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-04 · type: story · protótipo AppAssociado (tela documentos · ADR 0487)

**Implementado em:** `Modules/NucleoPaciente/Http/Controllers/App/SaudeDoAppController.php` · `Modules/NucleoPaciente/Services/Saude/DocumentosDeSaude.php` · `Modules/NucleoPaciente/Services/Saude/RemediosDoApp.php` · `Modules/NucleoPaciente/Entities/DocumentoDeSaude.php` (np_saude_documentos) · `Modules/NucleoPaciente/Entities/Remedio.php` (np_remedios) · `Modules/NucleoPaciente/Contracts/LeitorDeReceita.php` (sem implementação; `nucleopaciente.saude.receita_pela_foto = false`) · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Documentos.tsx`

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` (UC-AMB-41, 42, 43, 48)

**Nota:** Meus remédios fica no núcleo (`np_remedios`), separado de `fisio_patient_medications` (lista da clínica, com `created_by` de usuário e mostrada na ficha a quem tem `fisio.access` na empresa — que pode ser a própria associação). Sem leitor de receita configurado, a conferência abre vazia e a pessoa escreve olhando a foto; ligar a leitura é decisão após a consultoria (ADR 0487 item 3).

**DoD:** foto em um toque com o tipo, nada se apaga, e a lista de remédios da própria pessoa, com a receita lida pela foto e conferida item a item (desligada até a consultoria confirmar). Casos UC-AADOC e UC-AAREM em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md).

### US-ASSOC-042 · Resultado do exame digitado pela pessoa — **P2**

> owner: claude · priority: p2 · status: done · done_at: 2026-12-04 · type: story · protótipo AppAssociado (tela exame)

**Implementado em:** `Modules/NucleoPaciente/Services/Saude/DocumentosDeSaude.php` (`digitarExame`) · `Modules/NucleoPaciente/Http/Controllers/App/SaudeDoAppController.php` (`digitarExame`) · `Documentos.tsx`

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` (UC-AMB-44)

**Falta:** corrigir sem perder (UC-AAEXA-03) — hoje digitar de novo é recusado.

**DoD:** o valor digitado fica ao lado da foto, marcado "digitado por você", sem faixa nem interpretação. Casos UC-AAEXA em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md).

### US-ASSOC-043 · Relatório para a consulta, linha do tempo e meu histórico — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-04 · type: story · protótipo AppAssociado (telas relatorio e linha · ADR 0457 D3)

**Implementado em:** `Modules/NucleoPaciente/Services/Saude/RelatorioDoApp.php` · `Modules/NucleoPaciente/Services/Saude/FontesDeSaude.php` · `Modules/NucleoPaciente/Resources/views/pdf/relatorio-saude.blade.php` · `Modules/Fisio/Services/Portal/SaudeDaFisioterapia.php` (diário e links do histórico) · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/Saude/Relatorio.tsx` · `Linha.tsx`

**Testado em:** `Modules/NucleoPaciente/Tests/Feature/SaudeDoAppContratoTest.php` (UC-AMB-45, 46, 47, 48)

**Nota:** o histórico em PDF, FHIR e o envio por código são os do portal da Fisio (mesmo token e PIN), só para quem tem ficha. "Dias com ajuda" sai "não perguntado no diário": o check-in do Fisio não pergunta (o contrato já tem o campo `ajuda`). A linha do tempo traz as próximas consultas (o contrato de agenda só entrega as futuras).

**DoD:** PDF de 30 ou 90 dias só com contagens, histórico em PDF e FHIR, envio a uma clínica por código e a linha do tempo do que a pessoa registrou. Reaproveita UC-FPP-63/64 e UC-FEH. Casos UC-AAREL e UC-AALIN em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md).

### US-ASSOC-044 · Exames com desconto — **P2**

> owner: wagner · priority: p2 · status: done · done_at: 2026-12-04 · type: story · protótipo AppAssociado (tela descontos)

**Implementado em:** `Modules/Associacoes/Entities/ParceiroExame.php` · `Modules/Associacoes/Services/DescontosDaAssociacao.php` · `Modules/Associacoes/Http/Controllers/PortalExtrasController.php` · `Modules/Associacoes/Http/Controllers/ParaOAssociadoController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` (UC-AMB-60/61) · `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` (UC-PARAAS-01)

**Nota:** o casos.md decidiu que a expressão "plano de saúde" não aparece em lugar nenhum, nem para negar — diverge do UC-AADES-02 do CASOS-APP-ASSOCIADO ("a tela diz 'não é plano de saúde'"); vale o casos.md. Falta: confirmar presença na coleta em grupo.

**DoD:** parceiros, preço com desconto, coleta em grupo e caminho pelo SUS, sem nunca chamar de plano de saúde (cartilha ANS 2025). Casos UC-AADES em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md).

### US-ASSOC-045 · Pesquisa da associação, só somada — **P2**

> owner: wagner · priority: p2 · status: done · done_at: 2026-12-04 · type: story · protótipo AppAssociado (tela pesquisa)

**Implementado em:** `Modules/Associacoes/Entities/Pesquisa.php` · `Modules/Associacoes/Entities/PesquisaResposta.php` · `Modules/Associacoes/Services/PesquisasDaAssociacao.php` · `Modules/Associacoes/Http/Controllers/PortalExtrasController.php` · `Modules/Associacoes/Http/Controllers/RelatoriosController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PesquisasEParcerias.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` (UC-AMB-62, UC-AMEXT-01/02) · `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` (UC-ASSOCR-21)

**DoD:** resposta opcional, a associação vê só totais com 5 ou mais respostas, e a pessoa pode retirar a dela. Casos UC-AAPESQ em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md).

### US-ASSOC-046 · Aulas em grupo pelo Premium e tela do Plano da associação — **P2**

> owner: wagner · priority: p2 · status: doing · type: story · protótipo AppAssociado (telas grupos e AssocPlano · ADR 0483 e 0486)

**Parte entregue (onda D, 2026-12-04):** regra de acesso, turma e inscrição (só Premium, até 6, avaliação antes da 1ª aula guardando só a data, mensalidade em aberto não tira a vaga, nenhum inscrito vê o outro, nunca oferta de compra) e o Plano da associação no Início. **Implementado em:** `Modules/Associacoes/Entities/Aula.php` · `Modules/Associacoes/Entities/AulaInscricao.php` · `Modules/Associacoes/Entities/AulaAvaliacao.php` · `Modules/Associacoes/Services/AulasEmGrupo.php` · `Modules/Associacoes/Services/PlanoDaAssociacao.php` · `Modules/Associacoes/Http/Controllers/PortalExtrasController.php` · `Modules/Associacoes/Http/Controllers/ParaOAssociadoController.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/PlanoDaAssociacao.tsx`. **Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoExtrasDoAppContratoTest.php` (UC-AMB-63/64) · `Modules/Associacoes/Tests/Feature/AssociacoesGestaoParceriasExtrasContratoTest.php` (UC-PARAAS-02, UC-INICIO-30). Falta: o vídeo ao vivo (câmera só para a fisioterapeuta pelo token do vídeo) e o registro de cada presente no prontuário — a regra da câmera está exposta em `AulasEmGrupo::REGRA_CAMERA` para esse lote.

**DoD:** aula ao vivo até 6 pessoas, avaliação antes da primeira, câmera só para a fisioterapeuta e mensalidade em aberto sem perder a vaga; o associado nunca vê oferta. Casos UC-AAGRP e UC-AAPLANO em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md). Fora: "Entender a dor" (ADR 0487 item 7).

### US-ASSOC-047 · Barra nova, Minha conta com lembretes e 5ª permissão da equipe — **P1**

> owner: wagner · priority: p1 · status: done · type: story · protótipo AppAssociado (telas conta e equipe · ADR 0487)

**DoD:** barra Hoje · Exercícios · Documentos · Relatório · Carteira, mensalidade, assembleia e direitos na Minha conta, lembrete do diário e lembrete de remédio só para quem ligar, e a permissão "Diário e remédios" desligada por padrão. Casos UC-AABARRA, UC-AACONTA e UC-AAEQ em [CASOS-APP-ASSOCIADO.md](CASOS-APP-ASSOCIADO.md).

**Implementado em:** `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/_components/Hoje.tsx` (barra, lembretes) · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/App.tsx` (Minha conta) · `Modules/NucleoPaciente/Services/Portal/LembretesDoApp.php` · `Modules/NucleoPaciente/Jobs/EnviarLembretesDoAppJob.php` · `Modules/NucleoPaciente/Console/LembretesDoAppCommand.php` · `Modules/NucleoPaciente/Entities/Compartilhamento.php` (`ver_diario`) · `Modules/NucleoPaciente/Support/LeituraCompartilhada.php` (seção `diario`) · teste `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` (UC-AMB-28..30, UC-AMPROF-07) — onda A, parcial. **Horário escolhido (2026-12-08):** cada lembrete sai no horário que a pessoa escolhe (de meia em meia hora, de 07:00 a 21:30; sem escolha, o da config), com a varredura de meia em meia hora. **Implementado em:** `Modules/NucleoPaciente/Database/Migrations/2026_12_08_200001_add_horario_to_np_lembretes.php` · `Modules/NucleoPaciente/Services/Portal/LembretesDoApp.php` (`horarios`, `quemRecebe`) · `Modules/NucleoPaciente/Jobs/EnviarLembretesDoAppJob.php` · `Modules/NucleoPaciente/Resources/js/Pages/NucleoPaciente/Public/_components/Hoje.tsx` (`Lembretes`). **Testado em:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` (UC-AMB-77, UC-AACONTA-04). **Falta:** o "PARAR" pela resposta do WhatsApp; a barra nova vale no app do paciente — a área `/associacoes/m` mantém a barra antiga (UC-AMB-18) até virar só cartão; Exercícios e Relatório ficam "em breve" até US-ASSOC-040/043. Envio desligado por `nucleopaciente.lembretes.ligado` (decisão [W] ligar).

**Testado em:** `Modules/Associacoes/Tests/Feature/HojeDoAssociadoNoAppContratoTest.php` (UC-AMB-28..30, UC-AMPROF-07)

### US-ASSOC-048 · Voucher dos parceiros, pedido pelo associado — **P1**

> owner: wagner · priority: p1 · status: done · done_at: 2026-12-08 · type: story · pedido [W] 2026-12-08 (vouchers da Santa Cannabis e da Provida)

**Problema:** o associado vê os descontos dos parceiros, mas não tem o que levar ao parceiro além da carteirinha, e a associação não sabe quantos usaram. A tabela da Provida é de consultas por especialidade, que a lista de exames não comportava.

**Regra:** o associado pede o voucher pelo app. Desconto sai liberado na hora, por 30 dias; parceiro marcado para aprovação (gratuidade ou vagas, como a Santa Cannabis) espera a associação aprovar ou recusar com motivo. Mensalidade atrasada não pede; associação sem mensalidade não bloqueia. O voucher abre numa página para imprimir ou salvar em PDF, com QR que leva à conferência pública (só iniciais e número da carteirinha). Nunca "plano de saúde" nem "cobertura".

**DoD:** parceiro com tipo (exame ou consulta), preço particular e "exige aprovação"; pedir, ver a situação e imprimir pelo app; fila de aprovação e contagem de liberados na tela Para o associado; conferência pelo QR; isolamento 98 × 99.

**Implementado em:** `Modules/Associacoes/Services/VouchersDosParceiros.php` · `Modules/Associacoes/Entities/Voucher.php` · `Modules/Associacoes/Database/Migrations/2026_12_08_100001_add_vouchers_dos_parceiros_to_assoc.php` · `Modules/Associacoes/Http/Controllers/PortalExtrasController.php` · `Modules/Associacoes/Http/Controllers/ConferirVoucherController.php` · `Modules/Associacoes/Http/Controllers/ParaOAssociadoController.php` · `Modules/Associacoes/Resources/views/voucher.blade.php` · `Modules/Associacoes/Resources/views/conferir-voucher.blade.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherContratoTest.php` (UC-AMB-65..68, UC-AMEXT-03, UC-PARAAS-04/05)

**Falta:** o parceiro marcar o voucher como usado (hoje a contagem é de liberados, não de atendimentos), e cadastrar a tabela de consultas em lote (hoje é uma linha por especialidade). O uso virou a US-ASSOC-049.

### US-ASSOC-049 · O parceiro marca o voucher como usado — **P1**

> owner: wagner · priority: p1 · status: done · done_at: 2026-12-08 · type: story · follow-up da US-ASSOC-048 (pedido [W] 2026-12-08)

**Problema:** o voucher liberado vale 30 dias e pode ser mostrado várias vezes; o parceiro não tem como registrar o atendimento e a associação só conta liberados.

**Regra:** cada voucher ganha um código de uso de 6 números que só o associado vê (no app e no voucher impresso). O parceiro, sem login, abre a página do QR e digita esse código: o voucher passa a "usado" e não vale mais. Escolha do código em vez de PIN do parceiro: o parceiro não tem cadastro de acesso (um "parceiro" é só um nome nas linhas de serviço), então um PIN por parceiro exigiria cadastro novo e repassar o PIN a cada atendente; o código do associado prova que o associado está no atendimento, e quem só viu o QR não marca. Código errado conta tentativa; com 10 erradas o voucher não aceita mais pela página (rota com throttle de 10 por minuto). A troca de status é condicional (`WHERE status = liberado`), então dois cliques não usam duas vezes. Usado deixa pedir outro voucher.

**DoD:** código de uso no app e no impresso; marcar o uso na página do QR; "Usado em" para o associado; usados por parceiro na tela Para o associado; isolamento 98 × 99.

**Implementado em:** `Modules/Associacoes/Services/VouchersDosParceiros.php` (`marcarUsado`, `usadosPorParceiro`) · `Modules/Associacoes/Http/Controllers/ConferirVoucherController.php` (`usar`) · `Modules/Associacoes/Database/Migrations/2026_12_08_150001_add_uso_to_assoc_vouchers.php` · `Modules/Associacoes/Resources/views/conferir-voucher.blade.php` · `Modules/Associacoes/Resources/views/voucher.blade.php` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoVoucherUsoContratoTest.php` (UC-AMB-69/70, UC-AMEXT-04, UC-PARAAS-06)

### US-ASSOC-050 · Colar a tabela de preços do parceiro de uma vez — **P1**

> owner: wagner · priority: p1 · status: done · done_at: 2026-12-08 · type: story · follow-up da US-ASSOC-048 (pedido [W] 2026-12-08)

**Problema:** a tabela de um parceiro como a Provida tem dezenas de especialidades; cadastrar uma por uma na tela Para o associado não serve.

**Regra:** a associação cola as linhas da planilha (procedimento, preço da associação, preço particular opcional; tab, ponto e vírgula ou barra) e escolhe parceiro, tipo e se exige aprovação. O preço é lido em pt-BR sem ambiguidade (vírgula é decimal; ponto só é milhar seguido de grupos de 3 dígitos; formato com vírgula de milhar é erro). Antes de gravar, a tela mostra a prévia que o servidor leu: o que é novo e o que atualiza, com o preço de antes → o de depois. Qualquer linha errada impede gravar tudo. Procedimento que já existe no mesmo parceiro e associação tem o preço atualizado, não é duplicado. No máximo 300 linhas por vez.

**DoD:** botão "Colar tabela do parceiro"; prévia com antes → depois; gravar tudo ou nada; isolamento 98 × 99; `associacoes.editar` para prévia e gravar.

**Implementado em:** `Modules/Associacoes/Services/TabelaDoParceiro.php` · `Modules/Associacoes/Http/Controllers/ParaOAssociadoController.php` (`previaTabela`, `gravarTabela`) · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/ColarTabelaDoParceiro.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociacaoTabelaDoParceiroContratoTest.php` (UC-PARAAS-07..09)

### US-ASSOC-051 · Descontos agrupados por parceiro — **P2**

> owner: wagner · priority: p2 · status: done · done_at: 2026-12-08 · type: story · pedido [W] 2026-12-08

**Problema:** com a tabela de um parceiro como a Provida, a lista de descontos ficava ordenada por serviço e o mesmo parceiro aparecia espalhado; nem o associado nem a associação viam "o que a Provida oferece" junto.

**Regra:** o servidor entrega a lista ordenada por parceiro (no app: consultas antes dos exames; na associação: ativos antes dos fora do app). As duas telas mostram um título por parceiro e os serviços dele embaixo; maiúsculas e espaços diferentes no nome caem no mesmo grupo.

**DoD:** agrupado no app do associado e na tela Para o associado; isolamento 98 × 99.

**Implementado em:** `Modules/Associacoes/Services/DescontosDaAssociacao.php` (ordem) · `Modules/Associacoes/Resources/js/Pages/Associacoes/_components/porParceiro.ts` · `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.tsx` · `Modules/Associacoes/Resources/js/Pages/Associacoes/ParaOAssociado.tsx`

**Testado em:** `Modules/Associacoes/Tests/Feature/AssociadoDescontosPorParceiroContratoTest.php` (UC-AMB-71, UC-PARAAS-10)

### US-ASSOC-060 · Gestão da associação: quadro social, votação, contas, doações, eventos e voluntários — **P1**

> owner: claude · priority: p1 · status: done · done_at: 2026-12-24 · type: story

**Implementado em:** `Modules/Associacoes/Http/Controllers/GestaoAssociativaController.php` · `Modules/Associacoes/Http/Controllers/GestaoAssociativaAcoesController.php` · `Modules/Associacoes/Http/Controllers/PortasDaAssociacaoController.php` · `Modules/Associacoes/Services/`

**Testado em:** `Modules/Associacoes/Tests/Feature/GestaoDaAssociacaoVidaContratoTest.php`

**Objetivo:** a diretoria cuida de quem entra e sai, decide em assembleia e presta contas pelo mesmo lugar.

**DoD:**
- com a função ligada, quem se desliga deixa de ser cobrado; sem ela, a tela avisa que a cobrança segue; quem volta não paga os meses fora;
- acordo de atrasados nunca convive com a mensalidade paga: ou entra um, ou o outro;
- página de transparência com cada item da Lei 13.019/2014, art. 11, e o que ainda falta informar;
- voto secreto: a associação vê que a pessoa votou, não em quem, e cada um confere o próprio recibo;
- exclusão de associado passa por motivo, defesa e recurso (Código Civil, art. 57);
- cada função nasce desligada e a empresa liga em Gestão › Funções; desligada, a rota responde 404;
- tudo por `business_id`, provado na empresa 98 contra a 99;
- o sistema prepara o texto e a pessoa envia: nada sai sozinho para paciente, associado ou cliente.

**Casos:** `resources/js/Pages/Gestao/Painel.casos.md`.

### US-ASSOC-061 · Alimentos doados e cestas — **P1**

> owner: claude · priority: p1 · status: review · type: story

**Implementado em:** `Modules/Associacoes/Services/AlimentosDoados.php` · `Modules/Associacoes/Http/Controllers/AlimentosDoadosController.php` · `Modules/Associacoes/Services/AvisosDaGestao.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/AlimentosDoadosContratoTest.php`

**Objetivo:** receber alimento doado com a validade, entregar cestas às famílias atendidas e prestar contas ao doador.

**DoD:**
- nasce desligada (Gestão › Funções › Alimentos doados e cestas); desligada, a rota responde 404;
- sai primeiro o que vence antes; vencido não entra em cesta;
- segunda cesta no mês para a mesma família só com permissão própria e motivo;
- cancelar devolve aos mesmos lotes uma vez só;
- nome e telefone da família cifrados, fora do ajuste de estoque, da trilha e do endereço; quem só recebe alimento não vê família;
- o estoque geral continua fora do espaço da associação (ADR 0475): o saldo é o do núcleo, movido pelo `MovimentoInterno`, e a associação só vê alimento e cesta.

**Antes → depois** (dados fictícios): 120 pacotes − 10 vencidos − 40 cestas × 2 = 30 no saldo da filial e na soma dos lotes. Desligada, nada muda.

**Casos:** `resources/js/Pages/Gestao/Painel.casos.md`, UC-ASSOCV-45 a 50.

### US-ASSOC-062 · Empréstimo de bens a associado — **P1**

> owner: claude · priority: p1 · status: review · type: story

**Implementado em:** `Modules/Associacoes/Services/EmprestimosAoAssociado.php` · `Modules/Associacoes/Http/Controllers/EmprestimosController.php` · `Modules/AssetManagement/Services/EmprestimosDoPatrimonio.php` · `app/Contracts/Patrimonio/EmprestimoDeBens.php`

**Testado em:** `Modules/Associacoes/Tests/Feature/EmprestimoAoAssociadoContratoTest.php`

**Objetivo:** emprestar cadeira de rodas e outros bens a um associado, com prazo, devolução e aviso de atraso.

**DoD:**
- nasce desligada (Gestão › Funções › Empréstimo de bens a associados); os bens são os do Patrimônio, sem segundo cadastro;
- só associado ativo leva; nunca sai mais do que há livre;
- na devolução separa o que vai para conserto, que só volta a ficar livre quando fica pronto;
- véspera e atraso aparecem na tela com nome e telefone e, no Início, só a quantidade; o sistema não manda mensagem.

**Antes → depois** (dados fictícios): 10 cadeiras − 7 emprestadas − 1 no conserto = 2 livres; voltam 2: 5 emprestadas e 4 livres.

**Casos:** `resources/js/Pages/Gestao/Painel.casos.md`, UC-ASSOCV-51 a 54.

## Histórico

- 2026-11-13 · v1.0 — criado com a onda 2 da ADR 0451; US-ASSOC-001 entregue (camada de dados), 002 a 005 planejadas.
- 2026-12-01 · v1.1 — US-ASSOC-003 fechada (lote A1): autorizações por finalidade na lista e retirar autorização opcional pela tela (UC-ASSOCI-08); status done.
- 2026-12-01 · v1.2 — ADR 0463: cada associação uma empresa, motor de documentos e motor de processos; US-ASSOC-006 a 012 planejadas.
- 2026-12-01 · v1.3 — lote A2: US-ASSOC-004 fechada (painel da rede, UC-PAINEL-00..05) e US-ASSOC-005 fechada com o botão "Área" na tela de associadas (UC-ASSOCI-09); status done nas duas. Pendente fora do código: o TWA da Play aceitar `/associacoes/m/` no intent-filter.
- 2026-12-01 · v1.4 — US-ASSOC-013 e 014 planejadas a partir do Manual nº 1: folha-resumo e diário online, conferência dos 7 itens do laudo e registro de onde o pedido travou.
- 2026-12-02 · v1.5 — VivaFibro comercial em 5 PRs: US-ASSOC-015 (dossiê, biblioteca, mapeamento e preços, PR #11766) e 016 a 019 planejadas, cada uma com meta de aceite.
- 2026-12-02 · v1.6 — lote T1 (ADR 0464), rebaseado sobre o #11766: US-ASSOC-006 done — vínculo associação↔empresa, adesão por código, agregado da rede, `associacoes.rede` só na federação, isolamento provado nos 11 módulos da linha. Vínculo unificado na `empresa_id` do #11766 (sem coluna paralela) e criação da empresa só pelo `EmpresaDaAssociacao`.
- 2026-12-02 · v1.7 — US-ASSOC-020 a 022 planejadas: dossiê do paciente com acesso em duas camadas (decisão [W] 2026-12-02: sem aceite do associado a associação vê presença, etapas, direitos e documentos; CID, dor e laudo só com aceite registrado e revogável), atendimentos com dor de 0 a 10 e aposentadoria pela LC 142/2013.
- 2026-12-02 · v1.8 — US-ASSOC-023 planejada: dossiê de cada profissão a partir do protótipo dos 7 dossiês (canvas Navegação SAÚDE, nota 9,8), num componente `Dossie` único com o da associação (decisão [W] 2026-12-02: "o dossiê de cada profissão é fundamental para se achar").
- 2026-12-02 · v1.9 — US-ASSOC-021 e 022 canceladas e juntadas na US-ASSOC-020, que passa a ler direitos e documentos da Direitos (US-DIREITOS-003/004), o simulador da LC 142 (US-DIREITOS-005) e a etapa da carteirinha (US-ASSOC-010/019); US-ASSOC-023 vira o componente base e a 020 depende dela. 62h → 40h.
- 2026-12-02 · v2.0 — lote T2 (ADR 0469): sem papel de rede. US-ASSOC-026 done — painel da plataforma só superadmin (agregado sem nome nem dado clínico), `associacoes.rede`, adesão por código e `visivel_rede` retirados, marca de acesso da plataforma nos registros clínicos, grupo do sidebar ASSOCIAÇÃO. US-ASSOC-004 vira "Painel da associação"; US-ASSOC-006 ajustada.
- 2026-12-02 · v2.1 — ADR 0470: US-ASSOC-024 (mensalidade) e 025 (assembleias) com as telas do canvas aprovado.
- 2026-12-03 · v3.0 — US-ASSOC-035 (atividades + relatório A4), 036 (relatórios) e 037 (documentos e mensalidade na ficha) a partir do painel "O que já foi aplicado" de 03/12/2026.
- 2026-12-03 · v2.2 — US-ASSOC-027 (PR C2 · Comercialização): portal do associado com carteirinha digital conferível por QR, laudo da equipe sem nota privada, guia de direitos, documentos, autorizações com efeito imediato e avisos por WhatsApp só com aceite (desligados por padrão). Testes C2-01..C2-07.
- 2026-12-03 · v2.3 — US-ASSOC-031 done: dossiê da entidade antes de ser cliente (tela e PDF A4, só superadmin), no componente comum do Dossiê.
- 2026-12-03 · v2.4 — US-ASSOC-032 done: dossiê da associação no visual aprovado, telas vazias, chaves da convocação (WhatsApp sem envio automático; portal), conta que recebe e gerar para novas associadas; MROSC corrigido (Estado e União 3 anos, DF 2).
- 2026-12-03 · v2.5 — ADR 0477: US-ASSOC-030 done — Plataforma · Entidades (prioridade de contato, ficha, pesquisa de nível com MROSC, ativar como cliente, import da pesquisa SC).
- 2026-12-03 · v2.6 — lote 2 parte D: migração do Gerente para os dossiês (`associacoes:completar-dossies`, US-ASSOC-030) e dados do Gerente no dossiê da associação com exposição por papel (US-ASSOC-032).
- 2026-12-03 · v2.7 — PR U1 (ADR 0475): US-ASSOC-028 done — espaço da associação por configuração do pacote, Início com 5 blocos, primeiro uso em 4 passos, importar associados (planilha e WhatsApp) e ficha única com 6 abas.
- 2026-12-03 · v2.8 — US-ASSOC-033 (PR C1 "Vender sozinho"): cadastro público, cobrança por faixa com virada de ciclo, NFS-e no pagamento, só leitura sem pagamento, aceites versionados, cifra do texto clínico (ADR 0476 e 0473).
- 2026-12-04 · v3.1 — US-ASSOC-039 a 047 planejadas: as telas do app do associado que existem só no protótipo, com os casos de uso em CASOS-APP-ASSOCIADO.md para [W] aprovar antes do código.

- 2026-12-03 · PR C4 (ADR 0474): US-ASSOC-029 done — "Meus profissionais" na área do associado e a ficha da associação com o fato do que a clínica escreveu no plano. `EmpresaDaAssociacao` passa a criar a empresa por `NovaEmpresa` (mesmo caminho da clínica).
- 2026-12-03 · PR U2 (ADR 0479, proposta): app do associado com Hoje e barra inferior, busca de pessoas e menu do espaço em 6 itens (nota na US-ASSOC-027).
- 2026-12-03 · v2.9 — US-ASSOC-034 entregue (PR E1 · ADR 0478): cadastro em 30 s pelo link e QR da associação (resposta sempre igual, acesso só pelo WhatsApp da ficha, confirmação por PIN da ficha que já existia), busca do contato pelo celular nacional e etapa do laudo pelo contrato.
- 2026-12-04 · onda D — US-ASSOC-011, 044 e 045 fechadas; 006 ganha o termo de operador (minuta) com aceite por associação; 010 (Argus), 012 (presença e relatório do mês) e 046 (regras das aulas e Plano no Início) parciais.
- 2026-12-08 · v3.2 — US-ASSOC-048 (voucher dos parceiros) entregue: pedido pelo app, liberação automática no desconto e aprovação da associação na gratuidade, impressão com QR e conferência pública.
- 2026-12-08 · v3.3 — US-ASSOC-049: o parceiro marca o voucher como usado na página do QR, com o código de uso de 6 números do associado.
- 2026-12-08 · v3.4 — US-ASSOC-050: a tabela de preços do parceiro colada de uma vez, com prévia de antes → depois.
- 2026-12-08 · v3.5 — US-ASSOC-051: a lista de descontos agrupada por parceiro, para o associado e para a associação.
- 2026-12-24 · v3.2 — US-ASSOC-060 entregue: gestão da associação, tudo desligado de nascença.

## Referências

- [ADR 0451 — área de membros da rede Uniafibro](../../decisions/0451-associacoes-rede-uniafibro-area-de-membros.md)
- [ADR 0463 — cada associação uma empresa; documentos e processos](../../decisions/0463-associacoes-cada-associacao-uma-empresa-documentos-e-processos.md)
- [ADR 0464 — cada associação uma empresa; a rede vê agregado](../../decisions/0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado.md)
- [ADR 0469 — sem papel de rede; a plataforma vê só o agregado](../../decisions/0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464.md)
- [ADR 0477 — Plataforma · Entidades: prioridade, pesquisa de nível e ativação](../../decisions/0477-entidades-da-plataforma-pesquisa-e-ativacao.md)
- [ADR 0475 — espaço por tipo de empresa](../../decisions/0475-espaco-por-tipo-de-empresa-associacao.md)
- [ADR 0093 — multi-tenant Tier 0](../../decisions/0093-multi-tenant-isolation-tier-0.md)
- [ADR 0358 — doutrina de teste tenant 98](../../decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md)
- [SCOPE](SCOPE.md) · [BRIEFING](BRIEFING.md)
**Fica em backlog (não nesta US entregue):** horário próprio do lembrete do remédio, "PARAR" pela resposta do WhatsApp e a barra nova também na área `/associacoes/m` (hoje vale no app `/paciente`).
- 2026-12-28 · v3.2 — US-ASSOC-061 (alimentos doados e cestas) e US-ASSOC-062 (empréstimo de bens a associado) escritas com código e testes; cada função nasce desligada.
