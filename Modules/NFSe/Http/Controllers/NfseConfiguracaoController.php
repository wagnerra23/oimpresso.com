<?php

namespace Modules\NFSe\Http\Controllers;

use App\Scopes\ScopeByBusiness;
use App\Support\BR\CodigoDaCidade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Services\Nfse\ListaServicoNacional;
use Modules\NfeBrasil\Services\SeparacaoNotasDaVenda;

/**
 * POST /nfse/configuracao — ambiente da NFS-e e dados do prestador, por empresa.
 *
 * A tela é a aba "Ambiente e certificado" de /fiscal/config. Até aqui estes campos só
 * mudavam no banco (achado B4 da auditoria NFSe, 2026-11-18).
 *
 * Campos expostos = só os que a emissão LÊ (NfseEmissaoService::montarPayload/emitir):
 * ambiente, municipio_codigo_ibge, prestador_cnpj, prestador_im, serie_default, cnae.
 * `lc116_codigo_default` e `aliquota_iss` entraram em 2026-12-31 (UC-FCFG-38): sem eles na tela, a
 * empresa nova não emitia sozinha. Não mudam conta nenhuma: são o código e o percentual que a nota já
 * lia do banco. Quem não manda os dois campos não os altera.
 * `aliquota_simples_nacional` entrou por decisão [W] 2026-12-21 ("Aprovo a opção (a)"): não muda
 * cálculo nenhum, é o percentual que o ME/EPP declara na DPS (pTotTribSN), vindo do contador.
 *
 * A mesma alíquota nasce PROVISÓRIA: sem a confirmação de quem conferiu o ME/EPP não vai para produção
 * (decisão [W] 2026-12-28, "Fazer a trava"). Mudar o número pede confirmar de novo.
 *
 * Empresa = a da sessão. Nenhum business_id do request é lido (ADR 0093).
 *
 * Trocar o ambiente segue a mesma trava da NF-e (CertificadoController::updateAmbiente):
 * permissão `fiscal.config.ambiente` + o nome do destino digitado + motivo de 15+
 * caracteres, e a troca vira evento de auditoria. Editar só os dados do prestador pede
 * `fiscal.config.edit`, o mesmo gate da tela.
 */
class NfseConfiguracaoController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $superadmin = $user && $user->can('superadmin');

        if (! $superadmin && ! ($user && $user->can('fiscal.config.edit'))) {
            abort(403, 'Exige fiscal.config.edit');
        }

        $businessId = (int) $request->session()->get('business.id', 0);
        if ($businessId === 0) {
            return back()->withErrors(['nfse_ambiente' => 'Sessão sem empresa.']);
        }

        // "Vitória/ES" vale tanto quanto o código: ninguém sabe o código do IBGE de cor.
        $cidade = trim((string) $request->input('municipio_codigo_ibge'));
        if (preg_match('~^(.+?)\s*[/,-]\s*([A-Za-z]{2})$~u', $cidade, $m) === 1) {
            $request->merge(['municipio_codigo_ibge' => CodigoDaCidade::achar(strtoupper($m[2]), $m[1]) ?? $cidade]);
        }
        $request->merge([
            'prestador_cnpj' => $request->filled('prestador_cnpj')
                ? preg_replace('/\D/', '', (string) $request->input('prestador_cnpj'))
                : null,
        ]);

        $dados = $request->validate([
            'ambiente'              => 'required|in:homologacao,producao',
            'municipio_codigo_ibge' => ['bail', 'required', 'digits:7', fn (string $campo, mixed $v, \Closure $falha) => CodigoDaCidade::existe($v) || $falha('Este código não é de uma cidade. Confira os 7 números.')],
            'prestador_cnpj'        => 'nullable|digits:14',
            'prestador_im'          => 'nullable|string|max:20',
            // Série da DPS é numérica (TSSerieDPS); fora disso a emissão manda '1'.
            'serie_default'         => 'nullable|digits_between:1,5',
            'cnae'                  => 'nullable|string|max:10',
            // pTotTribSN da DPS do ME/EPP (TSDec2V2): percentual com até 2 casas, menor que 100.
            'aliquota_simples_nacional' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
            'aliquota_simples_confirmada' => ['nullable', 'boolean'],
            // O serviço padrão pelo código nacional de 6 dígitos (item, subitem e desdobro): dele sai o código da LC 116.
            'servico'               => ['nullable', 'digits:6', fn (string $campo, mixed $v, \Closure $falha) => isset(app(ListaServicoNacional::class)->todos()[$v]) || $falha('Escolha um serviço da lista nacional.')],
            // Em pontos (5 = 5%), como a prefeitura escreve. Teto da LC 116/2003, art. 8º, II.
            'aliquota_iss'          => ['nullable', 'numeric', 'min:0', 'max:5', 'decimal:0,2'],
            // ISS dos outros serviços que a empresa vende (UC-FCFG-40). Vazio = tira a alíquota gravada.
            'iss_por_servico'            => ['nullable', 'array', 'max:50'],
            'iss_por_servico.*.codigo'   => ['required', 'distinct', fn (string $campo, mixed $v, \Closure $falha) => app(ListaServicoNacional::class)->desdobros((string) $v) !== [] || $falha('Este código não está na lista nacional de serviços.')],
            'iss_por_servico.*.aliquota' => ['nullable', 'numeric', 'min:0', 'max:5', 'decimal:0,2'],
        ], [
            'aliquota_iss.max'      => 'O ISS é de no máximo 5% (LC 116/2003).',
            'aliquota_iss.decimal'  => 'A alíquota do ISS tem no máximo 2 casas decimais.',
            'iss_por_servico.*.aliquota.max'     => 'O ISS é de no máximo 5% (LC 116/2003).',
            'iss_por_servico.*.aliquota.decimal' => 'A alíquota do ISS tem no máximo 2 casas decimais.',
            'municipio_codigo_ibge.digits' => 'Não achei esta cidade. Escreva a cidade e o estado, como Vitória/ES, ou o código do IBGE com 7 números.',
            'prestador_cnpj.digits'        => 'O CNPJ do prestador tem 14 dígitos.',
            'serie_default.digits_between' => 'A série da DPS é numérica (até 5 dígitos).',
            'aliquota_simples_nacional.max' => 'A alíquota do Simples é um percentual abaixo de 100.',
            'aliquota_simples_nacional.decimal' => 'A alíquota do Simples tem no máximo 2 casas decimais.',
        ]);

        // SUPERADMIN: business_id explícito da sessão; o escopo global não acrescenta nada
        // e no modo `aberto` do ContextoEmpresa ele não filtra fora de request.
        $config = NfseProviderConfig::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->first();

        $ambienteAntes = $config?->ambiente ?? 'homologacao';
        $ambienteNovo = $dados['ambiente'];
        $trocaAmbiente = $ambienteAntes !== $ambienteNovo;

        $motivo = null;
        if ($trocaAmbiente) {
            if (! $superadmin && ! $user->can('fiscal.config.ambiente')) {
                abort(403, 'Exige fiscal.config.ambiente');
            }

            $label = $ambienteNovo === 'producao' ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO';
            $cerimonia = $request->validate([
                'motivo'      => 'required|string|min:15|max:255',
                'confirmacao' => 'required|string|max:40',
            ], [
                'motivo.required'      => 'Escreva o motivo da troca — ele fica registrado na auditoria.',
                'motivo.min'           => 'O motivo precisa de pelo menos 15 caracteres.',
                'confirmacao.required' => "Digite {$label} para confirmar.",
            ]);

            // Case- e acento-insensível, como na NF-e. Str::ascii usa mapa fixo, não locale.
            if (mb_strtoupper(Str::ascii(trim($cerimonia['confirmacao']))) !== mb_strtoupper(Str::ascii($label))) {
                return back()->withInput()->withErrors([
                    'confirmacao' => "A confirmação não bate: digite {$label} para trocar. Nada foi alterado.",
                ]);
            }
            $motivo = $cerimonia['motivo'];
        }

        $aliquotaSn = $dados['aliquota_simples_nacional'] ?? null;
        $confirmada = $aliquotaSn !== null && $request->boolean('aliquota_simples_confirmada');
        if ($ambienteNovo === 'producao' && ! $confirmada && $this->optanteDoSimples($businessId)) {
            return back()->withInput()->withErrors($aliquotaSn === null
                ? ['aliquota_simples_nacional' => 'Informe a alíquota efetiva do Simples antes de usar a produção. Nada foi alterado.']
                : ['aliquota_simples_confirmada' => 'Esta alíquota ainda é provisória. Confira o valor no extrato do último DAS e marque a confirmação para usar a produção. Nada foi alterado.']);
        }
        // Mesmo número já confirmado: a data da confirmação fica.
        $jaConfirmada = $confirmada && $config?->aliquota_simples_confirmada_em !== null
            && (string) $config->aliquota_simples_nacional === number_format((float) $aliquotaSn, 2, '.', '');

        $config ??= new NfseProviderConfig(['business_id' => $businessId]);
        $config->business_id = $businessId;
        $config->forceFill([
            'ambiente'              => $ambienteNovo,
            'municipio_codigo_ibge' => $dados['municipio_codigo_ibge'],
            'prestador_cnpj'        => $dados['prestador_cnpj'] ?? null,
            'prestador_im'          => $dados['prestador_im'] ?? null,
            'serie_default'         => $dados['serie_default'] ?? '1',
            'cnae'                  => $dados['cnae'] ?? null,
            'aliquota_simples_nacional' => $aliquotaSn,
            'aliquota_simples_confirmada_em' => $jaConfirmada
                ? $config->aliquota_simples_confirmada_em
                : ($confirmada ? now() : null),
        ]);

        if ($request->has('aliquota_iss')) {
            $config->aliquota_iss = ($dados['aliquota_iss'] ?? null) === null ? null : number_format((float) $dados['aliquota_iss'] / 100, 4, '.', '');
        }
        // Lista vazia = a tela não perguntou (um serviço só, Simples ou MEI): o que está gravado fica.
        if (($dados['iss_por_servico'] ?? []) !== []) {
            $config->aliquotas_por_servico = collect($dados['iss_por_servico'])->filter(fn (array $s): bool => ($s['aliquota'] ?? null) !== null)
                ->mapWithKeys(fn (array $s): array => [SeparacaoNotasDaVenda::codigo((string) $s['codigo']) => number_format((float) $s['aliquota'] / 100, 4, '.', '')])->all() ?: null;
        }
        $trocouServico = false;
        if (($dados['servico'] ?? null) !== null) {
            $codigo = ((int) substr($dados['servico'], 0, 2)) . '.' . substr($dados['servico'], 2, 2);
            $trocouServico = $config->ctrib_nac_default !== null && $config->ctrib_nac_default !== $dados['servico'];
            // A NBS e a classificação do IBS e da CBS são do serviço, não da empresa: as do serviço antigo não valem para o novo.
            $config->forceFill(['lc116_codigo_default' => $codigo, 'ctrib_nac_default' => $dados['servico']]
                + ($trocouServico ? ['nbs_default' => null, 'ibscbs_cst' => null, 'ibscbs_cclasstrib' => null, 'ibscbs_cindop' => null] : []));
        }

        // A emissão usa o certificado do `cert_id` (o mesmo A1 da NF-e). Config criada por
        // esta tela nasceria sem ele e toda emissão falharia em "Nenhum certificado A1".
        // Só preenche quando vazio: troca de certificado não é assunto deste endpoint.
        if (! $config->cert_id) {
            // SUPERADMIN: business_id explícito da sessão.
            $config->cert_id = NfeCertificado::withoutGlobalScopes()
                ->where('business_id', $businessId)
                ->where('ativo', true)
                ->orderByDesc('valido_ate')
                ->value('id');
        }

        $config->save();

        if ($confirmada && ! $jaConfirmada) {
            activity('nfse.config')
                ->causedBy($user)
                ->withProperties(['business_id' => $businessId, 'aliquota' => $aliquotaSn])
                ->log('nfse.aliquota_simples_confirmada');
        }

        if ($trocaAmbiente) {
            activity('nfse.config')
                ->causedBy($user)
                ->withProperties([
                    'business_id'   => $businessId,
                    'ambiente_de'   => $ambienteAntes,
                    'ambiente_para' => $ambienteNovo,
                    'motivo'        => $motivo,
                ])
                ->log('nfse.ambiente_alterado');
        }

        return back()->with('success', $trocaAmbiente
            ? 'Ambiente da NFS-e alterado para ' . ($ambienteNovo === 'producao' ? 'PRODUÇÃO' : 'HOMOLOGAÇÃO') . '.'
            : 'Dados da NFS-e salvos.' . ($trocouServico ? ' O serviço mudou: preencha de novo a classificação do IBS e da CBS, que era do anterior.' : ''));
    }

    /**
     * GET /nfse/servicos?q=placa — serviços da lista nacional pelo nome ou pelo código, para quem não sabe o número (UC-FCFG-38).
     * Lista pública, sem dado de empresa; o gate é o da tela que a usa ou o da emissão.
     */
    public function servicos(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->can('superadmin') || $user->can('fiscal.config.edit') || $user->can('nfse.emit') || $user->can('nfe.tributacao.manage')), 403);

        return response()->json(['servicos' => app(ListaServicoNacional::class)->buscar(mb_substr((string) $request->query('q', ''), 0, 60))]);
    }

    /** ME/EPP: o único regime que manda a alíquota do Simples na nota (SnNfseAdapter::totTrib). */
    private function optanteDoSimples(int $businessId): bool
    {
        // SUPERADMIN: business_id explícito da sessão.
        return NfeBusinessConfig::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)->value('regime') === 'simples';
    }

    /**
     * POST /nfse/configuracao/classificacao — classificação do serviço padrão no leiaute RTC da
     * NFS-e Nacional (US-NFSE-024). Mesmo gate da tela (`fiscal.config.edit`); empresa = a da sessão.
     *
     * Tamanhos pelo XSD oficial v1.01 (`Modules/NfeBrasil/Resources/schemas/nfse/v1.01/`):
     * cTribNac 6 (TSCodTribNac: 2 item + 2 subitem da LC 116 + 2 desdobro), NBS 9 (TSCodNBS),
     * CST 3, cClassTrib 6 e cIndOp 6 (TCRTCInfoIBSCBS / TSRTCCodIndOp). O cClassTrib começa pelo CST
     * (tabela de CST e cClassTrib do IBS e da CBS) e o cTribNac começa pelo item e subitem do serviço
     * padrão. CST, cClassTrib e cIndOp vão juntos: o grupo IBSCBS pela metade a emissão recusa
     * (SnNfseAdapter::ibsCbs). São códigos de classificação, não valor: o imposto é calculado pela Sefin.
     */
    public function classificacao(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! ($user && ($user->can('superadmin') || $user->can('fiscal.config.edit')))) {
            abort(403, 'Exige fiscal.config.edit');
        }

        $businessId = (int) $request->session()->get('business.id', 0);
        if ($businessId === 0) {
            return back()->withErrors(['ibscbs_cst' => 'Sessão sem empresa.']);
        }

        // SUPERADMIN: business_id explícito da sessão, como no update().
        $config = NfseProviderConfig::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->first();
        if (! $config) {
            return back()->withErrors(['ctrib_nac_default' => 'Salve antes o ambiente e o prestador da NFS-e.']);
        }

        $campos = ['ctrib_nac_default', 'nbs_default', 'ibscbs_cst', 'ibscbs_cclasstrib', 'ibscbs_cindop'];
        // Aceita com máscara ("1.2301.92.00"): grava só os dígitos.
        $request->merge(collect($campos)->mapWithKeys(fn (string $c) => [
            $c => (preg_replace('/\D/', '', (string) $request->input($c)) ?? '') ?: null,
        ])->all());

        $grupo = 'required_with:ibscbs_cst,ibscbs_cclasstrib,ibscbs_cindop';
        $validador = validator($request->only($campos), [
            'ctrib_nac_default' => ['nullable', 'digits:6'],
            'nbs_default'       => ['nullable', 'digits:9'],
            'ibscbs_cst'        => ['nullable', $grupo, 'digits:3'],
            'ibscbs_cclasstrib' => ['nullable', $grupo, 'digits:6'],
            'ibscbs_cindop'     => ['nullable', $grupo, 'digits:6'],
        ], [
            'ctrib_nac_default.digits' => 'O cTribNac tem 6 dígitos: item, subitem da LC 116 e desdobro.',
            'nbs_default.digits'       => 'A NBS tem 9 dígitos.',
            'ibscbs_cst.digits'        => 'O CST do IBS/CBS tem 3 dígitos.',
            'ibscbs_cclasstrib.digits' => 'O cClassTrib tem 6 dígitos.',
            'ibscbs_cindop.digits'     => 'O cIndOp tem 6 dígitos.',
            'required_with'            => 'CST, cClassTrib e cIndOp vão juntos: preencha os três ou nenhum.',
        ]);
        $validador->after(function (Validator $v) use ($request, $config) {
            $cst = (string) $request->input('ibscbs_cst');
            $classTrib = (string) $request->input('ibscbs_cclasstrib');
            if (strlen($cst) === 3 && strlen($classTrib) === 6 && ! str_starts_with($classTrib, $cst)) {
                $v->errors()->add('ibscbs_cclasstrib', "O cClassTrib começa pelo CST ({$cst}).");
            }
            $cTribNac = (string) $request->input('ctrib_nac_default');
            if (strlen($cTribNac) === 6
                && preg_match('/^(\d{1,2})\.(\d{1,2})$/', (string) $config->lc116_codigo_default, $m)) {
                $prefixo = sprintf('%02d%02d', (int) $m[1], (int) $m[2]);
                if (! str_starts_with($cTribNac, $prefixo)) {
                    $v->errors()->add('ctrib_nac_default', "O cTribNac começa por {$prefixo}, o item {$config->lc116_codigo_default} da LC 116 do serviço padrão.");
                }
            }
        });
        $dados = $validador->validate();

        $config->forceFill(array_merge(array_fill_keys($campos, null), $dados))->save();

        return back()->with('success', 'Classificação da NFS-e salva.');
    }
}
