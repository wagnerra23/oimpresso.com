<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Support\Privacy\PiiRedactor;
use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Jana\Ai\Agents\ImpostosPorNcmAgent;
use Modules\NfeBrasil\Exceptions\AliquotaInternaNaoCadastradaException;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Models\NfeIcmsUf;
use Modules\NfeBrasil\Models\NfeRevisaoContador;
use Modules\NfeBrasil\Models\NfeSugestaoFiscal;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Throwable;

/**
 * A IA propõe os impostos dos produtos e o contador confere (UC-NFTR-111 a 116; [W] 2027-01-01: "deveria ter um botão
 * para configurar os impostos pela ia PRO, e ser conferido pela contador").
 *
 *  1. A IA só classifica o NCM (ST, PIS/Cofins, reforma). Alíquota vem da regra que já existe, da tabela por UF, da
 *     configuração da empresa ou do regime; sem fonte, vira pergunta ao contador.
 *  2. A proposta mora em `nfe_sugestoes_fiscais` e na lista do contador. Regra e nota não mudam até ele aceitar.
 *  3. Aceitar grava a regra uma vez só, e recusa se a regra do NCM mudou depois da proposta.
 */
final class PropostaDeImpostos
{
    public const TIPO = 'proposta';

    /** NCMs por pedido: cabe em uma resposta da IA e em uma espera de tela. */
    public const POR_VEZ = 20;

    /** O cadastro aceita o NCM com ponto; a nota usa só os dígitos. */
    private const NCM = "REPLACE(REPLACE(p.ncm, '.', ''), ' ', '')";

    private const CST_SEM_ST = ['00', '20', '40', '41', '50', '51', '90'];
    private const CST_COM_ALIQUOTA = ['00', '20', '51', '90'];
    private const CSOSN_SEM_ST = ['101', '102', '103', '300', '400', '900'];

    public function __construct(
        private readonly LimiteDeIa $limite,
        private readonly NfeService $nfe,
        private readonly SituacoesDeNota $situacoes,
        private readonly PiiRedactor $semDados,
    ) {}

    /** @return array{criadas:int,iguais:int,faltam:int} */
    public function gerar(int $businessId, User $quem): array
    {
        $empresa = $this->empresa($businessId);
        $trava = Cache::lock("nfe-proposta-de-impostos:{$businessId}", 150);
        if (! $trava->get()) {
            throw ValidationException::withMessages(['ia' => 'A proposta já está sendo preparada. Espere terminar.']);
        }
        try {
            $ncms = $this->ncmsSemProposta($businessId);
            if ($ncms === []) {
                throw ValidationException::withMessages(['ia' => 'Não há produto novo para a IA olhar: todos os NCMs já têm proposta ou já foram aprovados. Produto sem NCM não entra.']);
            }
            $lote = array_slice($ncms, 0, self::POR_VEZ);
            $respostas = $this->perguntar($businessId, $lote, $empresa, (int) $quem->id);
            $criadas = $iguais = 0;
            foreach ($lote as $n) {
                // NCM que a IA não respondeu, ou respondeu fora do combinado, não vira proposta: volta no próximo pedido.
                $r = $this->validar($respostas[$n['ncm']] ?? null);
                if ($r !== null) {
                    $this->gravar($businessId, $n, $r, $empresa, $quem) ? $criadas++ : $iguais++;
                }
            }
            if ($criadas + $iguais === 0) {
                throw ValidationException::withMessages(['ia' => 'A IA não respondeu agora. Tente de novo em alguns minutos. Nada mudou.']);
            }
        } finally {
            $trava->release();
        }
        activity('nfe.tributacao')->causedBy($quem)->withProperties(['business_id' => $businessId, 'criadas' => $criadas, 'iguais' => $iguais])->log('proposta_ia.gerada');

        return ['criadas' => $criadas, 'iguais' => $iguais, 'faltam' => count($ncms) - $criadas - $iguais];
    }

    /** O que a tela mostra: a proposta aberta e todas as notas que o sistema tira. @return array<string,mixed> */
    public function painel(int $businessId): array
    {
        $propostas = DB::table('nfe_sugestoes_fiscais as s')
            ->join('nfe_revisoes_contador as v', fn ($j) => $j->on('v.sugestao_id', '=', 's.id')->on('v.business_id', '=', 's.business_id'))
            ->where('s.business_id', $businessId)->where('s.tipo', self::TIPO)->where('s.status', 'pendente')->whereIn('v.status', ['pendente', 'ajuste_pedido'])
            ->orderBy('s.alvo_id')->get(['s.id', 's.alvo_id', 's.valor_sugerido', 's.confianca', 's.motivo', 'v.diff', 'v.status', 'v.comentario'])
            ->map(fn ($l) => ['id' => $l->id, 'ncm' => self::ncm($l->alvo_id), 'confianca' => (float) $l->confianca, 'motivo' => $l->motivo, 'status' => $l->status, 'comentario' => $l->comentario,
                'mudancas' => json_decode((string) $l->diff, true) ?: []] + array_diff_key((array) json_decode((string) $l->valor_sugerido, true), ['regra' => 1]))->all();

        return [
            'propostas' => $propostas,
            'outras_notas' => $this->situacoes->outras($businessId),
            'faltam' => count($this->ncmsSemProposta($businessId)),
            'sem_ncm' => $this->produtos($businessId)->whereRaw('(p.ncm IS NULL OR ' . self::NCM . " NOT REGEXP '^[0-9]{8}$' OR " . self::NCM . " = '00000000')")->count(),
        ];
    }

    /** A empresa tira uma linha da proposta: sai também da lista do contador. */
    public function tirar(int $businessId, int $id, User $quem): void
    {
        DB::transaction(function () use ($businessId, $id, $quem): void {
            // Mesma ordem de trava do aceite (revisão, depois proposta).
            $r = NfeRevisaoContador::query()->where('business_id', $businessId)->where('sugestao_id', $id)->lockForUpdate()->firstOrFail();
            $s = NfeSugestaoFiscal::query()->where('business_id', $businessId)->where('tipo', self::TIPO)->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($s->status !== 'pendente') {
                throw ValidationException::withMessages(['status' => 'Esta proposta já foi decidida.']);
            }
            $s->forceFill(['status' => 'descartada', 'decidido_por' => $quem->id, 'decidido_em' => now()])->save();
            $r->forceFill(['status' => 'substituida'])->save();
            activity('nfe.tributacao')->causedBy($quem)->performedOn($s)->withProperties(['business_id' => $businessId])->log('proposta_ia.tirada');
        });
    }

    /**
     * O aceite do contador vira regra. Chamado dentro da transação do aceite, com a revisão já travada.
     *
     * @return int id da regra que passou a valer
     */
    public static function aplicar(NfeRevisaoContador $r): int
    {
        $biz = (int) $r->business_id;
        $s = NfeSugestaoFiscal::query()->withoutGlobalScopes()->where('business_id', $biz)->whereKey($r->sugestao_id)->lockForUpdate()->firstOrFail(); // SUPERADMIN: página do contador sem sessão, escopo no where
        $dados = $s->valor_sugerido['regra'] ?? null;
        if ($s->status !== 'pendente') {
            throw ValidationException::withMessages(['status' => 'Esta proposta já foi decidida.']);
        }
        if (! is_array($dados)) {
            throw ValidationException::withMessages(['status' => 'Este item é uma pergunta: responda no campo de texto.']);
        }
        $atual = self::regraAtual($biz, (string) $dados['ncm'], (string) $dados['uf_origem'], true);
        $antes = (array) ($s->valor_sugerido['antes'] ?? []);
        ksort($antes); // o MySQL devolve o JSON com as chaves em outra ordem
        if ((int) $atual?->id !== (int) $r->regra_anterior_id || ($atual !== null && self::foto($atual) !== $antes)) {
            throw ValidationException::withMessages(['status' => 'O imposto deste NCM mudou depois da proposta. Peça à empresa uma proposta nova.']);
        }
        $regra = RevisaoContadorService::semRegistrar(fn (): NfeFiscalRule => $atual !== null
            ? $atual->novaVersao($dados)
            : NfeFiscalRule::query()->create($dados + ['business_id' => $biz, 'valida_de' => now()->toDateString()]));
        $s->forceFill(['status' => 'aceita', 'decidido_em' => now(), 'confirmou_leitura' => true])->save();

        return (int) $regra->id;
    }

    /** @return array{uf:string,cst:bool,regime:string,nome:string,padrao:array<string,mixed>} */
    private function empresa(int $businessId): array
    {
        $business = DB::table('business')->where('id', $businessId)->first();
        $config = NfeBusinessConfig::where('business_id', $businessId)->first();
        $padrao = (array) ($config?->tributacao_default ?? []);
        $regime = (string) ($config?->regime ?? '');
        $crt = $this->nfe->crtDaNota($business, []);
        $simples = in_array($regime, ['simples', 'mei'], true);
        if ($padrao === [] || (! $simples && ! in_array($regime, ['lucro_presumido', 'lucro_real'], true))) {
            throw ValidationException::withMessages(['ia' => 'Preencha antes a Configuração padrão, com o regime da empresa. É dela que a proposta parte.']);
        }
        if ($simples === ($crt === 3)) {
            throw ValidationException::withMessages(['ia' => 'O regime da Configuração padrão é diferente do regime do cadastro da empresa. Acerte os dois antes de pedir a proposta.']);
        }

        return [
            'uf' => $this->nfe->resolverEmitente($business, null, '55')['uf'], 'cst' => CoerenciaFiscalDoItem::usaCst($crt),
            'regime' => $simples ? 'SN' : ($regime === 'lucro_real' ? 'LR' : 'LP'),
            'nome' => ['simples' => $crt === 2 ? 'Simples Nacional acima do sublimite' : 'Simples Nacional', 'mei' => 'MEI', 'lucro_presumido' => 'Lucro Presumido', 'lucro_real' => 'Lucro Real'][$regime],
            'padrao' => $padrao,
        ];
    }

    /** Produtos ativos que saem em NF-e: o que a empresa marcou como serviço fica de fora. */
    private function produtos(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('products as p')->where('p.business_id', $businessId)->where('p.is_inactive', 0)->whereNull('p.deleted_at')->whereRaw("COALESCE(p.type, 'single') != 'modifier'")
            ->whereNotExists(fn ($q) => $q->from('nfe_naturezas_produto as n')->whereColumn('n.product_id', 'p.id')->whereColumn('n.business_id', 'p.business_id')->where('n.natureza', 'servico'));
    }

    /**
     * NCMs dos produtos, do mais usado ao menos, sem os que têm proposta aberta ou já aprovada pelo contador.
     *
     * @return list<array{ncm:string,produtos:int,origem:int}>
     */
    private function ncmsSemProposta(int $businessId): array
    {
        $feitas = DB::table('nfe_sugestoes_fiscais')->where('business_id', $businessId)->where('tipo', self::TIPO)
            // A alíquota da reforma muda por ano: o que já foi decidido volta a ser proposto no ano seguinte.
            ->where(fn ($q) => $q->where('status', 'pendente')->orWhere('created_at', '>=', now()->startOfYear()))
            ->get(['alvo_id', 'status'])->groupBy('status')->map(fn ($l) => $l->pluck('alvo_id')->map(fn ($id) => self::ncm($id))->flip());

        return $this->produtos($businessId)->whereRaw(self::NCM . " REGEXP '^[0-9]{8}$'")->whereRaw(self::NCM . " != '00000000'")
            ->groupByRaw(self::NCM)->orderByRaw('COUNT(*) DESC')->orderByRaw(self::NCM)
            ->selectRaw(self::NCM . ' as codigo, COUNT(*) as n, MAX(COALESCE(p.origem_mercadoria, 0)) as origem')->get()
            ->reject(fn ($l) => $feitas->only(['pendente', 'aceita', 'igual'])->contains(fn ($d) => $d->has($l->codigo)))
            // O que a empresa tirou fica por último: só volta quando não houver mais nada.
            ->sortBy(fn ($l) => (int) ($feitas->get('descartada')?->has($l->codigo) ?? false))
            ->map(fn ($l) => ['ncm' => (string) $l->codigo, 'produtos' => (int) $l->n, 'origem' => (int) $l->origem])->values()->all();
    }

    /**
     * @param list<array{ncm:string,produtos:int,origem:int}> $lote
     * @param array{uf:string,nome:string,...} $empresa
     * @return array<string,array<string,mixed>> por NCM
     */
    private function perguntar(int $businessId, array $lote, array $empresa, int $userId): array
    {
        $ncms = array_column($lote, 'ncm');
        $nomes = $this->produtos($businessId)->whereIn(DB::raw(self::NCM), $ncms)->orderBy('p.id')->selectRaw(self::NCM . ' as codigo, p.name')->get()->groupBy('codigo');
        $descricoes = NcmOficial::carregada() ? DB::table('nfe_ncm_oficial')->whereIn('codigo', $ncms)->pluck('descricao', 'codigo') : collect();
        // Vai o NCM e até 3 nomes de produto: nem preço, nem cliente, nem documento, nem o nome da empresa.
        $dados = array_map(fn (string $ncm): array => ['ncm' => $ncm, 'descricao' => $descricoes[$ncm] ?? null,
            'produtos' => $nomes->get($ncm, collect())->take(3)->map(fn ($p) => mb_substr($this->semDados->redact((string) $p->name), 0, 80))->values()->all()], $ncms);
        $agente = new ImpostosPorNcmAgent($dados, $empresa['uf'], $empresa['nome']);
        try {
            $itens = $this->limite->usar($businessId, 'fiscal.proposta_impostos', fn () => $agente->prompt($agente->montarPrompt(), timeout: 120)['itens'] ?? [], $userId);
        } catch (LimiteDeIaAtingido $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['ia' => 'A IA não respondeu agora. Tente de novo em alguns minutos. Nada mudou.']);
        }

        return collect(is_array($itens) ? $itens : [])->filter(fn ($i) => is_array($i) && in_array($i['ncm'] ?? null, $ncms, true))->keyBy('ncm')->all();
    }

    /** A resposta é dado não confiável: fora das opções, descarta. @return array{st:string,pc:string,reforma:string,confianca:float,motivo:string,base:string,pergunta:string}|null */
    private function validar(mixed $i): ?array
    {
        if (! is_array($i) || ! in_array($i['icms_st'] ?? null, ['sem_st', 'ja_retido', 'empresa_retem', 'duvida'], true)
            || ! in_array($i['pis_cofins'] ?? null, ['normal', 'monofasico', 'aliquota_zero', 'duvida'], true)
            || ! in_array($i['reforma'] ?? null, ['integral', 'reducao', 'duvida'], true) || trim((string) ($i['motivo'] ?? '')) === '') {
            return null;
        }
        $texto = fn (string $c, int $max): string => mb_substr(trim((string) ($i[$c] ?? '')), 0, $max);

        return ['st' => $i['icms_st'], 'pc' => $i['pis_cofins'], 'reforma' => $i['reforma'], 'confianca' => max(0.0, min(1.0, (float) ($i['confianca'] ?? 0))),
            'motivo' => $texto('motivo', 600), 'base' => $texto('base_legal', 300), 'pergunta' => $texto('pergunta', 400)];
    }

    /**
     * @param array{ncm:string,produtos:int,origem:int} $n
     * @param array<string,mixed> $r
     * @param array<string,mixed> $empresa
     * @return bool false = a regra de hoje já é a proposta
     */
    private function gravar(int $biz, array $n, array $r, array $empresa, User $quem): bool
    {
        $atual = self::regraAtual($biz, $n['ncm'], $empresa['uf']);
        $perguntas = $r['pergunta'] === '' ? [] : [$r['pergunta']];
        $regra = $this->montar($biz, $n['ncm'], $atual, $r, $empresa, $perguntas);
        $porEstado = NfeFiscalRule::query()->where('business_id', $biz)->where('ncm', $n['ncm'])->where('uf_origem', $empresa['uf'])->whereNotNull('uf_destino')->vigenteEm(now()->toDateString())->count();
        if ($porEstado > 0) {
            $perguntas[] = "Este NCM já tem regra própria para {$porEstado} destino(s). Elas continuam valendo nesses estados.";
        }

        $diff = [];
        $situacoes = [];
        if ($regra !== null) {
            foreach ($regra as $c => $para) {
                $para = $c === 'metadata' ? ($para['fora_do_estado'] ?? null) : RevisaoContadorService::normalizar($para);
                $de = $atual === null ? null : ($c === 'metadata' ? ($atual->metadata['fora_do_estado'] ?? null) : RevisaoContadorService::normalizar($atual->getAttribute($c)));
                if ($de !== $para) {
                    $diff[$c === 'metadata' ? 'fora_do_estado' : $c] = [$de, $para];
                }
            }
            $modelo = $atual?->replicate() ?? new NfeFiscalRule();
            $situacoes = $this->situacoes->daVenda($modelo->forceFill($regra + ['business_id' => $biz]), $n['origem']);
        }
        $linha = ['business_id' => $biz, 'tipo' => self::TIPO, 'alvo_tipo' => 'ncm', 'alvo_id' => (int) $n['ncm'], 'confianca' => $r['confianca'], 'motivo' => $r['motivo'],
            'risco' => 'alto', 'status' => 'pendente', 'valor_sugerido' => ['regra' => $regra, 'antes' => $atual === null ? null : self::foto($atual), 'situacoes' => $situacoes, 'perguntas' => $perguntas,
                'base_legal' => $r['base'], 'produtos' => $n['produtos'], 'uf' => $empresa['uf'], 'so_pergunta' => $regra === null]];
        if ($regra !== null && $diff === [] && $perguntas === []) {
            NfeSugestaoFiscal::query()->create(['status' => 'igual'] + $linha);

            return false;
        }
        DB::transaction(function () use ($biz, $linha, $diff, $atual, $quem): void {
            $s = NfeSugestaoFiscal::query()->create($linha);
            NfeRevisaoContador::query()->create(['business_id' => $biz, 'sugestao_id' => $s->id, 'regra_anterior_id' => $atual?->id, 'origem' => 'jana', 'autor_id' => $quem->id, 'diff' => $diff, 'status' => 'pendente']);
        });

        return true;
    }

    /**
     * Da classificação à regra. Null = falta número ou decisão que só o contador tem.
     *
     * @param array<string,mixed> $r
     * @param array<string,mixed> $empresa
     * @param list<string> $perguntas
     * @return array<string,mixed>|null
     */
    private function montar(int $biz, string $ncm, ?NfeFiscalRule $atual, array $r, array $empresa, array &$perguntas): ?array
    {
        $padrao = $empresa['padrao'];
        $fabrica = ($atual?->cfop ?? $padrao['cfop'] ?? '') === '5101';
        if ($r['st'] === 'duvida') {
            $perguntas[] = 'Este produto tem ICMS-ST neste estado? Se tem, o imposto já vem retido na compra ou é a empresa que retém?';

            return null;
        }
        if ($r['st'] === 'empresa_retem' || ($r['st'] === 'ja_retido' && ($fabrica || ! empty($padrao['substituto_tributario'])))) {
            $perguntas[] = 'A empresa parece reter o ICMS-ST deste produto. Qual é a MVA e a alíquota interna?';

            return null;
        }

        $regra = ['ncm' => $ncm, 'uf_origem' => $empresa['uf'], 'uf_destino' => null, 'metadata' => ['fora_do_estado' => 'tabela'] + (array) ($atual?->metadata ?? [])];
        $cst = substr(str_pad((string) ($atual?->cst ?? ''), 2, '0', STR_PAD_LEFT), -2);
        if ($r['st'] === 'ja_retido') {
            $regra += ['cfop' => '5405', 'csosn' => $empresa['cst'] ? null : '500', 'cst' => $empresa['cst'] ? '60' : null, 'aliquota_icms' => 0.0, 'mva' => null];
            $perguntas[] = 'Com ICMS-ST já retido, a venda para outro estado precisa de regra própria. Enquanto ela não existir, essa nota não sai.';
        } elseif (! $empresa['cst']) {
            $csosn = collect([$atual?->csosn, $padrao['csosn'] ?? null])->first(fn ($c) => in_array((string) $c, self::CSOSN_SEM_ST, true)) ?? '102';
            $regra += ['cfop' => $fabrica ? '5101' : '5102', 'csosn' => (string) $csosn, 'cst' => null, 'aliquota_icms' => (string) $csosn === '900' ? (float) ($atual?->aliquota_icms ?? 0) : 0.0, 'mva' => null];
        } else {
            $mantem = $atual?->cst !== null && in_array($cst, self::CST_SEM_ST, true);
            $cst = $mantem ? $cst : '00';
            $aliquota = in_array($cst, self::CST_COM_ALIQUOTA, true) ? $this->icmsInterno($biz, $empresa['uf'], $mantem ? $atual : null, $padrao) : 0.0;
            if ($aliquota === null) {
                $perguntas[] = "Qual é a alíquota interna de ICMS deste produto em {$empresa['uf']}? Ela não está cadastrada.";

                return null;
            }
            $regra += ['cfop' => $fabrica ? '5101' : '5102', 'csosn' => null, 'cst' => $cst, 'aliquota_icms' => $aliquota, 'mva' => null];
        }

        return $regra + $this->pisCofins($atual, $r['pc'], $empresa, $perguntas) + $this->ipi($atual, $padrao, $fabrica, $perguntas) + $this->reforma($atual, $r['reforma'], $empresa, $perguntas);
    }

    /** Interna que já vale para o NCM, a da tabela do estado, ou a da Configuração padrão. @param array<string,mixed> $padrao */
    private function icmsInterno(int $biz, string $uf, ?NfeFiscalRule $atual, array $padrao): ?float
    {
        if ($atual !== null && $atual->aliquota_icms > 0) {
            return (float) $atual->aliquota_icms;
        }
        try {
            return NfeIcmsUf::aliquotaInterna($biz, $uf, $uf);
        } catch (AliquotaInternaNaoCadastradaException) {
            return (float) ($padrao['aliquota_icms'] ?? 0) > 0 ? (float) $padrao['aliquota_icms'] : null;
        }
    }

    /**
     * @param array<string,mixed> $empresa
     * @param list<string> $perguntas
     * @return array<string,mixed>
     */
    private function pisCofins(?NfeFiscalRule $atual, string $pc, array $empresa, array &$perguntas): array
    {
        $mesmo = fn (?string $cst, float $pis, float $cofins): array => ['cst_pis' => $cst, 'cst_cofins' => $cst, 'aliquota_pis' => $pis, 'aliquota_cofins' => $cofins];
        if ($pc === 'duvida') {
            $perguntas[] = 'Este produto é monofásico ou de alíquota zero no PIS e na Cofins? Até a resposta, a proposta segue o que vale hoje.';
            if ($atual !== null) {
                return $atual->only(['cst_pis', 'cst_cofins', 'aliquota_pis', 'aliquota_cofins']);
            }
        }
        if ($pc === 'monofasico' || $pc === 'aliquota_zero') {
            return $mesmo($pc === 'monofasico' ? '04' : '06', 0.0, 0.0);
        }
        $doRegime = MotorTributarioService::PIS_COFINS_DO_REGIME[$empresa['regime']] ?? null;

        // No Simples o PIS e a Cofins vão no DAS: 49, sem valor, como nas outras notas da empresa.
        return $doRegime === null ? $mesmo('49', 0.0, 0.0) : $mesmo('01', $doRegime['pis'], $doRegime['cofins']);
    }

    /**
     * @param array<string,mixed> $padrao
     * @param list<string> $perguntas
     * @return array<string,mixed>
     */
    private function ipi(?NfeFiscalRule $atual, array $padrao, bool $fabrica, array &$perguntas): array
    {
        $ipi = (float) ($atual !== null ? $atual->aliquota_ipi : ($padrao['aliquota_ipi'] ?? 0));
        if ($fabrica && $ipi <= 0) {
            $perguntas[] = 'A empresa fabrica este produto: ele tem IPI? A proposta sai sem IPI.';
        }

        return ['aliquota_ipi' => $ipi];
    }

    /**
     * @param array<string,mixed> $empresa
     * @param list<string> $perguntas
     * @return array<string,mixed>
     */
    private function reforma(?NfeFiscalRule $atual, string $reforma, array $empresa, array &$perguntas): array
    {
        $campos = ['c_class_trib', 'cst_ibs', 'cst_cbs', 'aliquota_ibs', 'aliquota_cbs'];
        if ($empresa['regime'] === 'SN') {
            return $atual?->only($campos) ?? [];
        }
        if ($reforma !== 'integral') {
            $perguntas[] = 'Este produto pode ter redução ou isenção de IBS e CBS (LC 214/2025). Confirme a classificação.';
            if ($atual?->c_class_trib !== null) {
                return $atual->only($campos);
            }
        }
        $linha = config('nfebrasil.ibs_cbs_por_ano', [])[now()->year] ?? [];
        if (empty($linha['ibs']) || empty($linha['cbs'])) {
            $perguntas[] = 'O IBS e a CBS deste ano ainda não têm alíquota cadastrada: confirme antes de aprovar.';

            return $atual?->only($campos) ?? [];
        }

        return ['c_class_trib' => '000001', 'cst_ibs' => '000', 'cst_cbs' => '000', 'aliquota_ibs' => (float) $linha['ibs'], 'aliquota_cbs' => (float) $linha['cbs']];
    }

    /** A regra que a proposta substitui: a do NCM para todos os destinos, sem operação nem regime próprios. */
    private static function regraAtual(int $biz, string $ncm, string $uf, bool $travar = false): ?NfeFiscalRule
    {
        return NfeFiscalRule::query()->withoutGlobalScope(\App\Scopes\ScopeByBusiness::class)->where('business_id', $biz) // SUPERADMIN: página do contador sem sessão, escopo no where
            ->where('ncm', $ncm)->where('uf_origem', $uf)->whereNull('uf_destino')->whereNull('operacao_id')->whereNull('crt')
            ->vigenteEm(now()->toDateString())->orderBy('id')->when($travar, fn ($q) => $q->lockForUpdate())->first();
    }

    /** O que a regra dizia quando a proposta foi feita, para o aceite saber se alguém a mudou no lugar. @return array<string,mixed> */
    private static function foto(NfeFiscalRule $r): array
    {
        $f = [];
        foreach ([...RevisaoContadorService::CAMPOS, 'cst_pis', 'cst_cofins', 'reducao_base'] as $c) {
            $v = RevisaoContadorService::normalizar($r->getAttribute($c));
            $f[$c] = $v === null ? null : (string) $v;
        }
        ksort($f);

        return $f;
    }

    public static function ncm(int|string $alvo): string
    {
        return str_pad((string) $alvo, 8, '0', STR_PAD_LEFT);
    }
}
