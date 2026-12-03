---
slug: 0476-vivafibro-cobranca-teste-gratis-e-somente-leitura
number: 476
title: "VivaFibro: a associação se cadastra sozinha, testa grátis sem cartão e, sem pagar, fica só leitura"
type: adr
status: proposto
authority: canonical
lifecycle: ativo
kind: decision
decided_by: [W]
decided_at: "2026-12-02"
module: null
quarter: 2026-Q4
tags: [associacoes, vivafibro, cobranca, recurringbilling, paymentgateway, nfse, lgpd, multi-tenant]
supersedes: []
superseded_by: []
related:
  - 0464-associacoes-cada-associacao-uma-empresa-rede-ve-agregado
  - 0469-associacoes-sem-papel-de-rede-plataforma-ve-agregado-emenda-0464
  - 0473-campos-clinicos-cifrados-em-repouso
  - 0093-multi-tenant-isolation-tier-0
pii: false
review_triggers:
  - "uma associação pedir cartão de crédito como forma de pagamento"
  - "a primeira associação inadimplente reclamar do modo só leitura"
  - "a tabela de preços mudar (decisão [W]): preço muda em config/vivafibro.php; os testes-trava C1-04 (VivaFibroVendaContratoTest) e UC-DOSSIE-02 (CobrancaVivaFibroTest) repetem a tabela de propósito e precisam ser atualizados juntos"
---

# ADR 0476 — VivaFibro: cadastro sozinho, teste grátis e só leitura sem pagamento

## Contexto

O plano de comercialização (aba "Comercialização", PR C1) pede que a associação compre a VivaFibro
sem passar pelo administrador: cadastro no vivafibro.com.br, teste grátis, cobrança Pix/boleto,
nota fiscal e contratos LGPD. Já existiam três peças: a criação da empresa da associação
(`EmpresaDaAssociacao`, ADR 0464), a assinatura em teste no RecurringBilling (`CobrancaVivaFibro`,
US-ASSOC-018) e os webhooks idempotentes do PaymentGateway/RecurringBilling. Faltava ligar as três
sem abrir um segundo caminho e decidir o que acontece quando o teste acaba sem pagamento.

## Decisão

**D1 — Um caminho só para criar a empresa.** O cadastro público (`/cadastro/vivafibro`,
`CadastroVivaFibro`) grava a ficha na empresa que vende (`config('vivafibro.empresa_vendedora')`) e
chama `EmpresaDaAssociacao::criar` — o mesmo serviço do superadmin. Cadastro repetido (mesmo CNPJ,
e-mail, usuário ou nome) é recusado antes de criar qualquer coisa. Tudo numa transação.

**D2 — Preço numa config só, cobrança no que já existe.** Planos, faixas (associados ativos),
ciclos (anual com desconto — multiplicador na config) e prazo do teste moram **só** em
`config/vivafibro.php` (sem fidelidade: não há o que configurar); `App\Services\VivaFibro\Planos` é o único leitor dos preços; ciclos, prazo do teste e
nomes também são lidos por `CobrancaVivaFibro` e pelo `CadastroVivaFibroController`. A assinatura nasce em
`trialing` no RecurringBilling, sem cartão. O comando `vivafibro:ciclo` (02:30, antes do
`rb:generate-invoices` das 03:00) vira o teste em cobrança **pré-paga** (a 1ª mensalidade vence no
último dia do teste) e, perto de cada vencimento, confere a faixa pelos associados ativos: a faixa
muda **no ciclo seguinte**, nunca numa fatura já emitida. O pagamento chega pelos webhooks Pix
(Inter) e boleto (Asaas) já existentes, com assinatura e idempotência deles; o `InvoicePaid` dispara
a NFS-e pelo Modules/NFSe (`EmitirNfseDaMensalidadeVivaFibro`), uma por fatura (marca
`nfse_despachada_em` e a chave de idempotência da nota na fatura). Sem configuração de NFS-e na vendedora,
não emite e avisa no log; o `vivafibro:ciclo` tenta de novo as pagas sem marca e as marcadas cujo job do
NFSe falhou de vez (linha `erro`) — linha `processando` ou `emitida` nunca é reenviada.
O plano do RecurringBilling grava o ciclo no vocabulário dele (mensal → `monthly`, anual → `yearly`;
nunca o nome em português, que o enum não aceita) e `fiscal_type = nfse`: a nota da mensalidade é só a
NFS-e — o NfeBrasil, que também ouve o `InvoicePaid`, não emite NF-e de produto para plano de serviço.
A migration `2026_12_03_000301` corrige planos `vivafibro-%` já gravados com ciclo inválido (idempotente).

**D3 — Sem pagamento, só leitura; nunca refém. Ver o prontuário, registrar atendimento, anexar exames, ajustar o plano de cuidado, emitir e assinar documento clínico e agendar/desmarcar/marcar o atendimento na agenda nunca param; cadastros, financeiro e configurações param em só leitura.** Teste encerrado
sem pagamento, mensalidade vencida em aberto, ou assinatura atrasada/pausada/cancelada põem a empresa em
`somente_leitura` (`SituacaoAssinatura`). "Encerrado" e "vencida" só contam depois da **carência** de
`config('vivafibro.carencia_dias')` — **prazo em config/vivafibro.php, decisão provisória para [W] revisar** (vale também
para assinatura atrasada e pausada; **cancelada grava até o fim do período já pago** e depois para, com aviso próprio — "fale com a VivaFibro para
reativar" — e não "regularize o pagamento"; visita Inertia volta para a tela com o aviso no flash de erro): a fatura pré-paga nasce
no dia do vencimento e o boleto leva até 3 dias úteis para compensar. O middleware `SomenteLeituraSemAssinatura` (grupo `web`) deixa
passar todo GET/HEAD/OPTIONS — ler e exportar nunca param — e devolve **403 com o aviso** para qualquer
escrita, exceto sair, trocar a senha, o profissional trocar de associação (`profissional.empresas.entrar`),
a associação retirar a autorização LGPD de um associado (`associacoes.associadas.consentimentos.revogar`)
o profissional renovar/conferir o registro no conselho (`linha-cuidado.profissionais.registros.*` — sem ele não
escreve nem assina), o participante sair de um estudo (`fisio.pesquisa.participantes.saida` — é revogação), revogar o convite
dado a um profissional (`nucleopaciente.convites.revogar`), os cálculos, simulações e prévias que usam POST sem gravar (`direitos.simulador.calcular`,
`associacoes.associados.importar.previa`, `comvis.api.calcular`, `producao.aproveitamento.simular`, `vestuario.remarcacao.previa`,
`sells.icms-st`, `notification-templates.previa`, conferência de natureza e prévia de importação no NfeBrasil), as exportações que usam POST (`fisio.fiscal.lote-receita-saude`,
`nfe-brasil.emissoes.lote.xml`/`.danfe`, `sells.bulk-export` — exportar nunca para) e o associado retirar a autorização dada ao advogado (`juridico.autorizacoes.revogar`) — proteção do paciente
nunca para — e a **escrita clínica**. Regra do dono (inegociável): *cobrança nunca bloqueia o prontuário* — e isso
inclui GRAVAR e AGENDAR atendimento, ANEXAR exame e AJUSTAR o plano de cuidado. Passam, por lista fechada de nomes de rota (`CLINICAS` no
middleware, com teste-trava que exige rota registrada para cada nome): prontuário, evolução, registro,
laudo, SOAP, adendo e plano de Fisio, Medicina, Nutrição, Psicologia, Serviço Social, Terapia Ocupacional,
Educação Física e DiagnosticoFibro (avaliação, conferência, registro, assinatura e encerramento); emitir
documento clínico (atestado, receituário, declaração de comparecimento) e o certificado de quem assina;
a assinatura ICP-Brasil de documento clínico (`assinaturas.assinar`, LinhaCuidado); agendar, desmarcar
e marcar o atendimento na agenda (estados reais: confirmado, chegou, em_atendimento, realizado, faltou); anexar exame/documento ao paciente (Fisio)
e aceitar/recusar o que o paciente enviou (Fisio, NucleoPaciente); registrar e aceitar atendimento na
Clínica; criação, equipe, metas e ajuste do plano de cuidado (LinhaCuidado); pedir questionário ao paciente (Fisio); o termo de telessaúde da TO e a revogação
de autorização na Psicologia (proteção do paciente). Cadastros (paciente, profissional, médico),
financeiro e configurações — inclusive bloqueio de horário, lista de espera e configurações da agenda —
continuam parados. Superadmin e empresas sem assinatura VivaFibro não são afetados.
Nada é apagado por falta de pagamento. O pacote Associações da empresa (Superadmin) não expira por
falta de pagamento: quem controla a escrita é a assinatura do RecurringBilling.

**D4 — Aceite versionado antes de existir.** Sem aceitar termos de uso, política de privacidade e
contrato de operador de dados (associação controladora, plataforma operadora), não há empresa. Cada
aceite fica em `vivafibro_aceites` (append-only) com versão, data e o SHA-256 do texto aceito. Os
textos e o RIPD são publicados em `vivafibro.com.br/documentos/{termos|privacidade|operador|ripd}`;
versão vem só da config. Texto mudou = versão nova = aceite novo.

## Consequências

- Nenhum valor monetário fixo em código ou tela: a tela formata o que a config manda (C1-04).
- Teste e cobrança nunca tocam produção: credenciais `sandbox` e NFS-e despachada com o job falso
  nos testes (C1-05/06).
- O middleware só consulta em requisições de escrita de usuário autenticado: 1 consulta indexada para empresa
  sem assinatura VivaFibro; até 4 para empresa VivaFibro (o ramo de assinatura cancelada confere fatura paga e em aberto).
- Empresa com dado de saúde (pacote Fisio, espaço da associação, clínica, assinatura VivaFibro) não carrega o
  Microsoft Clarity e não manda conversa nem áudio do WhatsApp a provedor de IA (sem transcrição de áudio;
  resumir/perguntar/sugerir da caixa respondem 403 e somem da tela) — `App\Support\Saude\AnaliseDeTerceiros`.
  Os outros usos de IA (Jana, CRM, Financeiro, Ponto) não leem tabela dos módulos clínicos (conferido por busca
  de código); na Fisioterapia, só a transcrição de documentos e o assistente de pesquisa, ligados pela empresa.
- Alteração do superadmin em usuário/empresa de outra empresa (troca de senha, trancar, ativar) entra no
  painel de acessos, como o "entrar como" e o modo suporte.
- Os textos jurídicos nascem como **rascunho** para revisão de [E] antes do primeiro cliente pagar.

## Testes

C1-01..C1-08 e C1-11 em `Modules/Associacoes/Tests/Feature/VivaFibroVendaContratoTest.php`;
C1-07b (escrita clínica passa em só leitura; o resto continua 403) no mesmo arquivo; C1-09 e C1-10 em
`tests/Feature/VivaFibro/` (`DadoClinicoCifradoContratoTest.php` e `AcessoDaPlataformaContratoTest.php`);
C1-12 no E2E `e2e/vivafibro-cadastro.spec.ts`.
