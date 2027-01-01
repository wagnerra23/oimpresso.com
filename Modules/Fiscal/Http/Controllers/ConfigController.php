<?php

namespace Modules\Fiscal\Http\Controllers;

use App\Support\BR\CodigoDaCidade;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fiscal\Services\AvisoDeNota;
use Modules\NfeBrasil\Services\Emitente\CadastroDoEmitente;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeNaturezaProduto;
use Modules\NfeBrasil\Services\SeparacaoNotasDaVenda;
use Modules\NfeBrasil\Services\Tributacao\NaturezaFiscalService;
use Modules\NfeBrasil\Services\CadastroDaLojaEmissora;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Services\ModoContingencia;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Nfse\ListaServicoNacional;
use Modules\NfeBrasil\Services\Tributacao\AliquotasDaDas;
use Modules\NfeBrasil\Services\Tributacao\ContadorService;
use Modules\NFSe\Models\NfseProviderConfig;

/**
 * Cert/Cfg fiscal — UNIFICADO (sub-página 6 do design KB-9.75).
 *
 * Tela ÚNICA pra gestão de certificado A1 + ambiente SEFAZ + tributação.
 * Embute funcionalidade do Modules/NfeBrasil/Configuracao/Certificado (upload,
 * testar conexão, trocar ambiente) — forms apontam pros endpoints existentes
 * `/nfe-brasil/configuracao/certificado/*` (FormRequest valida permissão +
 * HasBusinessScope ADR 0093, ZERO duplicação de lógica).
 *
 * Permissão: superadmin OU fiscal.config.edit (+ nfe.configuracao.manage no
 * endpoint NfeBrasil pra mutações).
 */
class ConfigController extends Controller
{
    public function index(Request $request): Response
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.config.edit')) {
            abort(403, 'Sem permissão fiscal.config.edit');
        }

        // Aba ativa via rota (?tab=) — barra canônica PageHeaderTabs navega por href
        // (padronização DS Onda 3). Whitelist server-side; default 'cert'.
        $activeTab = (string) $request->query('tab', 'cert');
        if (! in_array($activeTab, ['cert', 'series', 'ambiente', 'sped'], true)) {
            $activeTab = 'cert';
        }

        $businessId = (int) $request->session()->get('business.id');
        $cnpjBusinessSession = (string) $request->session()->get('business.tax_number_1', '');

        // Cert ativo do business (escopo via HasBusinessScope global)
        $cert = NfeCertificado::query()
            ->where('ativo', true)
            ->orderByDesc('valido_ate')
            ->first();

        $config = NfeBusinessConfig::query()->first();

        $painel = $this->montarPainelFiscal($businessId, $cnpjBusinessSession);

        $certPayload = null;
        if ($cert) {
            $dias = $cert->valido_ate
                ? (int) now()->startOfDay()->diffInDays($cert->valido_ate, false)
                : null;

            $alerta = self::alertaValidade($dias);

            // Fallback CNPJ titular (cert antigo pode ter vazio). A chave do painel é
            // `cnpjBusiness` — até 2026-11-05 isto lia `cnpj_business`, que não existe:
            // o fallback nunca chegava à tela, e o acesso à chave inexistente vira
            // ErrorException no Laravel quando o cert não tem CNPJ (UC-FCFG-11).
            $cnpjTitularRaw = $cert->cnpj_titular ?: '';
            $cnpjTitularFallback = $cnpjTitularRaw === '' ? ($painel['cnpjBusiness'] ?? null) : null;

            $certPayload = [
                'uuid'                  => $cert->uuid,
                'cnpjTitular'           => $cert->cnpj_titular,
                'cnpjTitularFallback'   => $cnpjTitularFallback,
                'validoAteIso'          => $cert->valido_ate?->toIso8601String(),
                'validoAteBr'           => $cert->valido_ate?->format('d/m/Y'),
                'diasRestantes'         => $dias,
                'alerta'                => $alerta,
                'ativo'                 => (bool) $cert->ativo,
            ];
        }

        return Inertia::render('Fiscal/Config', [
            'activeTab' => $activeTab,
            'certificado' => $certPayload,
            'config' => $config ? [
                'regime'              => $config->regime ?? 'lucro_presumido',
                'autoEmissionEnabled' => (bool) ($config->auto_emission_enabled ?? false),
                'tributacaoDefault'   => $config->tributacao_default ?? [],
                // US-NFE-006 / ADR TECH-0002 — estado da contingência SEFAZ deste tenant.
                // `diasAtiva` vem CALCULADO NO SERVIDOR de propósito: a ADR mitiga o risco
                // "tenant esquece ligado" com um aviso de DURAÇÃO, e duração calculada no
                // browser dependeria do relógio da máquina do operador.
                'contingencia'        => [
                    'ativa'        => (bool) ($config->em_contingencia ?? false),
                    'ativadaEmIso' => $config->contingencia_ativada_em?->toIso8601String(),
                    'ativadaEmBr'  => $config->contingencia_ativada_em?->format('d/m/Y H:i'),
                    'diasAtiva'    => $config->contingencia_ativada_em
                        ? (int) $config->contingencia_ativada_em->diffInDays(now())
                        : null,
                    'motivo'       => $config->contingencia_motivo,
                    // US-NFE-071 — modo escolhido (nulo = epec, o de antes da escolha) e a
                    // SEFAZ Virtual da UF do emitente, para a tela indicar qual SVC vale.
                    // A recusa da SVC errada é do ContingenciaService, não da tela.
                    'modo'         => $config->contingencia_modo ?: ModoContingencia::EPEC,
                    'svcDaUf'      => ModoContingencia::svcDaUf($painel['uf'] ?? null),
                    'uf'           => $painel['uf'] ?? null,
                ],
            ] : null,
            // Painel fiscal — espelha CertificadoController::status() do NfeBrasil
            'painel' => $painel,
            // Gate das duas ações de risco (trocar ambiente · substituir certificado).
            // Isto é ESPELHO, pra tela dizer o motivo em texto em vez de mostrar botão
            // cinza sem explicação. Quem RECUSA de verdade é o servidor, em
            // CertificadoController::garantirGateAmbiente — a tela não é a barreira.
            'podeTrocarAmbiente' => (bool) (
                auth()->user()->can('superadmin')
                || auth()->user()->can('fiscal.config.ambiente')
            ),
            // Card "Envio de documentos" (4º card da região `fiscal-config-cert-regime`).
            // LEITURA REAL das flags que governam os listeners que mandam o DANFE:
            // `EnviarDanfePorEmail` (NFe 55) e `EnviarDanfeNFCePorEmail` (NFC-e 65).
            // Ambas vivem em Modules/NfeBrasil/Config/config.php — são de DEPLOY, não
            // por business; a tela DIZ isso em texto, porque um selo por-empresa aqui
            // mentiria sobre o escopo.
            // Desde 2026-11-19 cada empresa pode escolher (`email_danfe_nfe/nfce`); sem
            // escolha vale a chave do servidor. `*Ativo` é o que de fato acontece.
            'envioDocumentos' => [
                'nfeAtivo'     => NfeBusinessConfig::envioDanfeAtivo($businessId, '55'),
                'nfceAtivo'    => NfeBusinessConfig::envioDanfeAtivo($businessId, '65'),
                'nfeEscolha'   => $config?->email_danfe_nfe,
                'nfceEscolha'  => $config?->email_danfe_nfce,
                'nfePadrao'    => (bool) config('nfebrasil.email_danfe_on_autorizada', true),
                'nfcePadrao'   => (bool) config('nfebrasil.email_danfe_nfce_on_autorizada', false),
                'temConfig'    => (bool) $config,
            ],
            'funcoes' => $this->funcoesPayload($businessId),
            // Alíquotas da DAS por competência (UC-FCFG-42). Só a aba do certificado mostra.
            'aliquotasDaDas' => $activeTab === 'cert' ? app(AliquotasDaDas::class)->quadro($businessId) : null,
            'emitente' => CadastroDoEmitente::ler($businessId),
            // Lojas que emitem com CNPJ próprio (UC-FCFG-39). Só a aba do ambiente mostra.
            'lojasEmissoras' => $activeTab === 'ambiente' ? app(CadastroDaLojaEmissora::class)->listar($businessId) : null,
            'notasDeTeste' => NotasDeTesteController::payload($businessId),
            // Contador da empresa (playbook Fiscal thread 15c). Null = não cadastrado.
            'contador' => $this->contadorPayload($businessId),
            // NFS-e: ambiente + prestador (nfse_provider_configs), editados em
            // POST /nfse/configuracao. Null = módulo NFSe ausente neste deploy.
            'nfse' => $this->nfsePayload($businessId),
            // Aba "Séries" — LEITURA REAL (decisão [W] 2026-08-24, feita 2026-11-19):
            // as séries que o emissor usa de fato e o próximo número que ele daria.
            'series' => $this->seriesFiscais($businessId, (string) ($painel['serieNfe'] ?? '1')),
        ]);
    }

    /**
     * POST /fiscal/config/contador — cadastro do contador (playbook Fiscal thread 15c · D-CONTADOR).
     * Mesmo gate da tela. Salvar também cria o papel `Contador#{business}`, se ainda não existir.
     */
    public function salvarContador(Request $request, ContadorService $service): RedirectResponse
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.config.edit')) {
            abort(403, 'Sem permissão fiscal.config.edit');
        }
        $dados = $request->validate([
            'nome'  => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191'],
            'crc'   => ['nullable', 'string', 'max:40'],
        ]);

        $service->salvar((int) $request->session()->get('business.id'), $dados, (int) auth()->id());

        return back()->with('status', ['success' => 1, 'msg' => 'Contador salvo.']);
    }

    /**
     * POST /fiscal/config/envio — liga, desliga ou devolve ao padrão do servidor o envio
     * automático do DANFE desta empresa. Mesmo gate da tela. Sem configuração fiscal
     * (regime) a empresa não tem onde guardar a escolha: recusa em vez de criar uma
     * configuração com regime padrão, que mudaria a emissão.
     */
    public function salvarEnvio(Request $request): RedirectResponse
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.config.edit')) {
            abort(403, 'Sem permissão fiscal.config.edit');
        }
        $dados = $request->validate([
            'nfe'  => ['required', 'in:padrao,ligado,desligado'],
            'nfce' => ['required', 'in:padrao,ligado,desligado'],
        ]);

        $businessId = (int) $request->session()->get('business.id');
        // SUPERADMIN: business_id explícito da sessão; nunca do request.
        $config = NfeBusinessConfig::withoutGlobalScopes()->where('business_id', $businessId)->first();
        if (! $config) {
            return back()->withErrors(['nfe' => 'Configure o regime fiscal da empresa antes de escolher o envio.']);
        }

        $valor = fn (string $v) => $v === 'padrao' ? null : $v === 'ligado';
        $config->email_danfe_nfe = $valor($dados['nfe']);
        $config->email_danfe_nfce = $valor($dados['nfce']);
        $config->save();

        return back()->with('status', ['success' => 1, 'msg' => 'Envio de documentos salvo.']);
    }

    /** @return array{lista:list<array{chave:string,texto:string,ligada:bool}>,tributosPct:float,pedidoCampo:string,autorizados:list<string>,simplesAnexo:string,simplesRbt12:float,spedAtividade:string,spedPerfil:string,spedCodReceita:string,spedSaldoCredor:float,difalCompraBase:string,aviso:array{url:string,segredo:string}} */
    private function funcoesPayload(int $businessId): array
    {
        $ligadas = FuncoesDoFiscal::ligadas($businessId);
        $ajustes = FuncoesDoFiscal::ajustes($businessId);

        return [
            'lista' => array_map(
                fn (string $chave, string $texto) => ['chave' => $chave, 'texto' => $texto, 'ligada' => in_array($chave, $ligadas, true)],
                array_keys(FuncoesDoFiscal::disponiveis()),
                FuncoesDoFiscal::disponiveis(),
            ),
            'tributosPct' => (float) $ajustes['tributos_pct'],
            'pedidoCampo' => (string) $ajustes['pedido_campo'],
            'autorizados' => $ajustes['autorizados'],
            'simplesAnexo' => (string) $ajustes['simples_anexo'],
            'simplesRbt12' => (float) $ajustes['simples_rbt12'],
            'spedAtividade' => (string) $ajustes['sped_atividade'],
            'spedPerfil' => (string) $ajustes['sped_perfil'],
            'spedCodReceita' => (string) $ajustes['sped_cod_receita'],
            'spedSaldoCredor' => (float) $ajustes['sped_saldo_credor'],
            'difalCompraBase' => (string) $ajustes['difal_compra_base'],
            'aviso' => AvisoDeNota::destino($businessId),
        ];
    }

    /** POST /fiscal/config/funcoes — liga e desliga as funções da nota da empresa da sessão. */
    public function salvarFuncoes(Request $request): RedirectResponse
    {
        if (! auth()->user()->can('superadmin') && ! auth()->user()->can('fiscal.config.edit')) {
            abort(403, 'Sem permissão fiscal.config.edit');
        }
        $dados = $request->validate([
            'ligadas'      => ['present', 'array'],
            'ligadas.*'    => ['string', 'in:' . implode(',', array_keys(FuncoesDoFiscal::disponiveis()))],
            'tributos_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pedido_campo' => ['nullable', 'string', 'in:' . implode(',', FuncoesDoFiscal::CAMPOS_DO_PEDIDO)],
            'autorizados'  => ['nullable', 'string', 'max:300'],
            'simples_anexo' => ['nullable', 'string', 'in:I,II'],
            'simples_rbt12' => ['nullable', 'numeric', 'min:0', 'max:4800000'],
            'sped_atividade' => ['nullable', 'string', 'in:revenda,industria'],
            'sped_perfil' => ['nullable', 'string', 'in:A,B'],
            'sped_cod_receita' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z.\-]*$/'],
            'sped_saldo_credor' => ['nullable', 'numeric', 'min:0'],
            'difal_compra_base' => ['nullable', 'string', 'in:dupla,unica'],
            'aviso_url' => ['nullable', 'string', 'max:500'],
        ]);
        $businessId = (int) $request->session()->get('business.id');
        try {
            AvisoDeNota::apontar($businessId, in_array('aviso_nota', $dados['ligadas'], true), (string) ($dados['aviso_url'] ?? ''), (int) $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['aviso_url' => $e->getMessage()]);
        }
        try {
            FuncoesDoFiscal::definir($businessId, $dados['ligadas'], array_filter([
                'tributos_pct' => (float) ($dados['tributos_pct'] ?? 0),
                'pedido_campo' => $dados['pedido_campo'] ?? null,
                'simples_anexo' => $dados['simples_anexo'] ?? null,
                'simples_rbt12' => (float) ($dados['simples_rbt12'] ?? 0),
                'sped_atividade' => $dados['sped_atividade'] ?? null,
                'sped_perfil' => $dados['sped_perfil'] ?? null,
                'sped_cod_receita' => (string) ($dados['sped_cod_receita'] ?? ''),
                'sped_saldo_credor' => (float) ($dados['sped_saldo_credor'] ?? 0),
                'difal_compra_base' => $dados['difal_compra_base'] ?? null,
                'autorizados'  => preg_split('/[,;\s]+/', (string) ($dados['autorizados'] ?? ''), -1, PREG_SPLIT_NO_EMPTY),
            ], fn ($v) => $v !== null));
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['autorizados' => $e->getMessage()]);
        }
        activity('fiscal.config')->causedBy($request->user())
            ->withProperties(['business_id' => $businessId, 'ligadas' => $dados['ligadas']])->log('funcoes.salvas');

        return back()->with('status', ['success' => 1, 'msg' => 'Funções da nota salvas.']);
    }

    /**
     * Tom da validade do certificado: vencido (dia anterior a hoje), perto de vencer
     * (de hoje até 30 dias) ou tranquilo. Sem data de validade, sem tom.
     * Limiares travados pelo UC-FCFG-17.
     */
    public static function alertaValidade(?int $dias): ?string
    {
        if ($dias === null) {
            return null;
        }

        return $dias < 0 ? 'vencido' : ($dias <= 30 ? 'proximo_vencimento' : 'ok');
    }

    /** @return array{nome: string, email: string, crc: string|null, papel: string}|null */
    /**
     * Ambiente e prestador da NFS-e desta empresa — campo separado de `business.ambiente`,
     * que é o da NF-e. `existe=false` = empresa ainda sem configuração (a emissão recusa).
     */
    private function nfsePayload(int $businessId): ?array
    {
        if (! class_exists(NfseProviderConfig::class) || ! Schema::hasTable('nfse_provider_configs')) {
            return null;
        }

        // SUPERADMIN: business_id explícito da sessão, mesmo critério do NfseEmissaoService.
        $c = NfseProviderConfig::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->first();

        // Ainda sem configuração: a cidade e o CNPJ do cadastro da empresa já vêm preenchidos.
        $empresa = $c === null ? DB::table('business as b')->leftJoin('cidades as d', 'd.id', '=', 'b.cidade_id')->where('b.id', $businessId)->first(['b.cnpj', 'd.officeimpresso_codigo']) : null;
        $municipio = $c?->municipio_codigo_ibge ?? ($empresa?->officeimpresso_codigo !== null ? (string) $empresa->officeimpresso_codigo : null);
        $nome = CodigoDaCidade::nome($municipio);

        return [
            'existe'        => (bool) $c,
            'ambiente'      => $c?->ambiente ?? 'homologacao',
            'municipioIbge' => $municipio,
            'municipioNome' => $nome === null ? null : $nome . '/' . CodigoDaCidade::uf($municipio),
            'prestadorCnpj' => $c?->prestador_cnpj ?? ((preg_replace('/\D/', '', (string) $empresa?->cnpj) ?? '') ?: null),
            'prestadorIm'   => $c?->prestador_im,
            // A coluna nasceu com o padrão "RPS" e o POST só aceita número; a emissão já usa
            // "1" no lugar de série não numérica (NfseEmissaoService). UC-FCFG-23.
            'serie'         => preg_match('/^\d{1,5}$/', (string) $c?->serie_default) === 1 ? (string) $c->serie_default : '1',
            'cnae'          => $c?->cnae,
            // Serviço padrão e ISS, em pontos (5 = 5%). Vazios, a emissão recusa e manda para cá (UC-FCFG-38).
            'servico'       => $this->servicoPadrao($c),
            'aliquotaIss'   => $c?->aliquota_iss !== null ? rtrim(rtrim(number_format((float) $c->aliquota_iss * 100, 2, '.', ''), '0'), '.') : null,
            'outrosServicos' => $this->outrosServicos($businessId, $c),
            'temCertificado' => (bool) $c?->cert_id,
            // pTotTribSN da DPS do ME/EPP; vazio = a emissão do ME/EPP recusa antes da Sefin.
            'aliquotaSimplesNacional' => $c?->aliquota_simples_nacional !== null
                ? number_format((float) $c->aliquota_simples_nacional, 2, '.', '')
                : null,
            // Nulo = provisória: a produção do ME/EPP fica bloqueada (UC-FCFG-36).
            'aliquotaSimplesConfirmadaEm' => $c?->aliquota_simples_confirmada_em?->format('d/m/Y'),
            // Classificação do serviço padrão no leiaute RTC (US-NFSE-024), editada em
            // POST /nfse/configuracao/classificacao.
            'classificacao' => [
                'lc116'      => $c?->lc116_codigo_default,
                'cTribNac'   => $c?->ctrib_nac_default,
                'nbs'        => $c?->nbs_default,
                'cst'        => $c?->ibscbs_cst,
                'cClassTrib' => $c?->ibscbs_cclasstrib,
                'cIndOp'     => $c?->ibscbs_cindop,
            ],
        ];
    }

    /** @return array{codigo:?string,lc116:string,descricao:?string}|null o serviço gravado; código nulo quando o item tem mais de um desdobro e falta escolher */
    private function servicoPadrao(?NfseProviderConfig $c): ?array
    {
        $lc116 = (string) $c?->lc116_codigo_default;
        if ($lc116 === '') {
            return null;
        }
        $opcoes = app(ListaServicoNacional::class)->desdobros($lc116);
        $codigo = (string) $c?->ctrib_nac_default ?: (count($opcoes) === 1 ? (string) array_key_first($opcoes) : '');

        return ['codigo' => $codigo ?: null, 'lc116' => $lc116, 'descricao' => $opcoes[$codigo] ?? null];
    }

    /**
     * Os serviços que a empresa vende além do padrão, com o ISS de cada um em pontos. Só quando o ISS segue a tabela da
     * cidade: dentro do Simples e no MEI vale um só, e a tela não pergunta (UC-FCFG-40).
     *
     * @return list<array{codigo:string,descricao:string,aliquota:?string}>
     */
    private function outrosServicos(int $businessId, ?NfseProviderConfig $c): array
    {
        if (! NfseProviderConfig::issPelaTabelaDaCidade($businessId)) {
            return [];
        }
        $gravadas = $c?->aliquotas_por_servico ?? [];
        // SUPERADMIN: business_id explícito da sessão.
        $usados = NaturezaFiscalService::disponivel() ? NfeNaturezaProduto::withoutGlobalScopes()->where('business_id', $businessId)
            ->where('natureza', 'servico')->whereNotNull('codigo_servico')->distinct()->pluck('codigo_servico')->all() : [];
        $padrao = SeparacaoNotasDaVenda::codigo((string) $c?->lc116_codigo_default);
        $codigos = array_unique(array_map(fn ($cod): string => SeparacaoNotasDaVenda::codigo((string) $cod), [...$usados, ...array_keys($gravadas)]));
        natsort($codigos);
        $lista = app(ListaServicoNacional::class);

        return array_values(array_map(fn (string $cod): array => [
            'codigo' => $cod,
            'descricao' => (string) (array_values($lista->desdobros($cod))[0] ?? ''),
            'aliquota' => isset($gravadas[$cod]) ? rtrim(rtrim(number_format((float) $gravadas[$cod] * 100, 2, '.', ''), '0'), '.') : null,
        ], array_filter($codigos, fn (string $cod): bool => $cod !== '' && $cod !== $padrao)));
    }

    private function contadorPayload(int $businessId): ?array
    {
        $c = app(ContadorService::class)->doBusiness($businessId);

        return $c === null ? null : [
            'nome' => $c->nome, 'email' => $c->email, 'crc' => $c->crc,
            'papel' => ContadorService::nomePapel($businessId),
        ];
    }

    /**
     * Séries fiscais reais da empresa — espelha o que o NfeService usa na emissão:
     * a série padrão da matriz por modelo (`business.numero_serie_nfe` e `numero_serie_nfce`), as
     * séries próprias de cada local emissor (`nfe_locais_emissores`), e qualquer
     * série que já tenha nota emitida sem estar em nenhum dos dois.
     *
     * O próximo número segue `NfeService::proximoNumeroLocked` sem o lock (aqui é
     * só leitura): maior número emitido no par modelo+série, inclusive notas
     * excluídas, e na série padrão o contador do modelo (`business.ultimo_numero_nfe`/`_nfce`).
     *
     * @return array<int, array{modelo:int, serie:string, proximo:int, filial:string, emitidas:int}>
     */
    protected function seriesFiscais(int $businessId, string $seriePadrao): array
    {
        $negocio = DB::table('business')->where('id', $businessId)->first();
        $padrao = ['55' => $seriePadrao, '65' => NfeService::serieDoNegocio($negocio, '65')];
        $ultimoLegado = [
            '55' => (int) ($negocio->ultimo_numero_nfe ?? 0),
            '65' => (int) ($negocio->{NfeService::colunaUltimoNumero('65')} ?? 0),
        ];

        // SUPERADMIN: leitura por business_id explícito da sessão (query builder, sem escopo global).
        $emitidas = Schema::hasTable('nfe_emissoes')
            ? DB::table('nfe_emissoes')
                ->where('business_id', $businessId)
                ->whereIn('modelo', ['55', '65'])
                ->whereNull('metadata->teste')
                ->groupBy('modelo', 'serie')
                ->get([
                    'modelo', 'serie',
                    DB::raw('MAX(numero) as ultimo'),
                    DB::raw('COUNT(*) as total'),
                ])
            : collect();

        $porChave = [];
        foreach ($emitidas as $e) {
            $porChave[$e->modelo.'|'.$e->serie] = ['ultimo' => (int) $e->ultimo, 'total' => (int) $e->total];
        }

        $linhas = [];
        $add = function (string $modelo, string $serie, string $filial) use (&$linhas, &$porChave, $padrao, $ultimoLegado) {
            $chave = $modelo.'|'.$serie;
            if (isset($linhas[$chave])) {
                return;
            }
            $ultimo = $porChave[$chave]['ultimo'] ?? 0;
            if ($serie === ($padrao[$modelo] ?? null)) {
                $ultimo = max($ultimo, $ultimoLegado[$modelo]);
            }
            $linhas[$chave] = [
                'modelo'   => (int) $modelo,
                'serie'    => $serie,
                'proximo'  => $ultimo + 1,
                'filial'   => $filial,
                'emitidas' => $porChave[$chave]['total'] ?? 0,
            ];
        };

        $add('55', $padrao['55'], 'Empresa (série padrão)');
        $add('65', $padrao['65'], 'Empresa (série padrão)');

        if (Schema::hasTable('nfe_locais_emissores')) {
            $locais = DB::table('nfe_locais_emissores as l')
                ->leftJoin('business_locations as bl', function ($j) {
                    $j->on('bl.id', '=', 'l.location_id')->on('bl.business_id', '=', 'l.business_id');
                })
                ->where('l.business_id', $businessId)
                ->orderBy('l.id')
                ->get(['l.serie_nfe', 'l.serie_nfce', 'bl.name']);

            foreach ($locais as $l) {
                $nome = (string) ($l->name ?? 'Loja sem nome');
                if ($l->serie_nfe !== null && $l->serie_nfe !== '') {
                    $add('55', (string) $l->serie_nfe, $nome);
                }
                if ($l->serie_nfce !== null && $l->serie_nfce !== '') {
                    $add('65', (string) $l->serie_nfce, $nome);
                }
            }
        }

        foreach ($porChave as $chave => $_) {
            [$modelo, $serie] = explode('|', $chave, 2);
            $add($modelo, $serie, 'Sem cadastro (só notas emitidas)');
        }

        return array_values($linhas);
    }

    /**
     * Coleta dados consolidados pra painel fiscal — espelha
     * Modules\NfeBrasil\Http\Controllers\CertificadoController::montarPainelFiscal.
     *
     * Inclui: CNPJ + razão social + regime + numeração NFe + tributação default
     * + UF/cidade + ambiente SEFAZ (1=produção, 2=homologação).
     *
     * Defensivo — colunas opcionais não quebram se ausentes.
     *
     * @return array<string, mixed>
     */
    private function montarPainelFiscal(int $businessId, string $cnpjBusinessSession): array
    {
        $business = DB::table('business')->where('id', $businessId)->first();
        $config   = DB::table('nfe_business_configs')->where('business_id', $businessId)->first();
        $location = DB::table('business_locations')
            ->where('business_id', $businessId)
            ->orderBy('id')
            ->first();

        $tributacao = $config?->tributacao_default
            ? json_decode($config->tributacao_default, true)
            : null;

        $serie  = (string) ($business->numero_serie_nfe ?? '1');
        $ultimo = (int) ($business->ultimo_numero_nfe ?? 0);

        return [
            'cnpjBusiness'   => $cnpjBusinessSession ?: ($business->cnpj ?? null),
            'razaoSocial'    => $business->name ?? null,
            'regime'         => $config?->regime,
            // A mesma ordem da emissão (NfeService): o padrão do Fiscal, depois o antigo do cadastro.
            'ncmPadrao'      => $tributacao['ncm_default'] ?? $business->ncm_padrao ?? null,
            'serieNfe'       => $serie,
            'ultimoNumero'   => $ultimo,
            'proximoNumero'  => $ultimo + 1,
            'cfopDefault'    => $tributacao['cfop'] ?? null,
            'csosnDefault'   => $tributacao['csosn'] ?? null,
            'cstDefault'     => $tributacao['cst'] ?? null,
            'uf'             => $location?->state ?? null,
            'cidade'         => $location?->city ?? null,
            'ambiente'       => (int) ($business->ambiente ?? 2),
        ];
    }
}
